<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Client;
use App\Models\Contract;
use App\Models\DocumentNumber;
use App\Support\ListPage;
use App\Support\Money;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContractController extends Controller
{
    public function index(Request $request)
    {
        // The old status select and "Overdue only" box are views now; their addresses still work.
        $status = $request->query('status');
        $old = $request->boolean('overdue') ? 'overdue' : (is_string($status) && array_key_exists($status, Contract::STATUSES) ? $status : null);
        if ($old && ! $request->has('view')) {
            return redirect(ListPage::url(['overdue' => null, 'status' => null, 'view' => $old]));
        }

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        // Only clients that have contracts are worth filtering by.
        $clients = Client::whereIn('id', Contract::select('client_id'))->orderBy('name')->pluck('name', 'id');
        $client = $request->query('client_id');
        $client = is_string($client) && $clients->has($client) ? (int) $client : null;

        $contracts = Contract::with(['client:id,name', 'instalments', 'payments'])
            ->when($client, fn ($q) => $q->where('client_id', $client))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"))))
            ->get();

        // Overdue, balance and next due come from the payment schedule (calculated, not stored), so
        // the views, the sort and the pages are worked out here over every matching contract.
        $rows = $contracts->map(fn (Contract $c) => [
            'contract' => $c,
            'paid' => $c->paidTotal(),
            'balance' => $c->balance(),
            'overdue' => $c->overdueAmount(),
            'next' => $c->nextDue(),
        ]);

        $counts = $rows->countBy(fn ($row) => $row['contract']->status);
        $views = ['all' => ['All', $rows->count(), null], 'overdue' => ['Overdue', $rows->where('overdue', '>', 0)->count(), 'critical']];
        foreach (Contract::STATUSES as $status => $label) {
            $views[$status] = [$label, $counts->get($status, 0), null];
        }
        $view = ListPage::view($request, $views);

        $columns = ['start' => 'desc', 'client' => 'asc', 'value' => 'desc', 'balance' => 'desc', 'overdue' => 'desc', 'next' => 'asc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'start');
        $key = match ($sort) {
            'start' => fn ($row) => $row['contract']->start_date->toDateString(),
            'client' => fn ($row) => mb_strtolower($row['contract']->client?->name ?? ''),
            'value' => fn ($row) => (float) $row['contract']->value,
            'balance' => fn ($row) => $row['balance'],
            'overdue' => fn ($row) => $row['overdue'],
            'next' => fn ($row) => $row['next']?->due_date->toDateString(),
        };

        $shown = match ($view) {
            'all' => $rows,
            'overdue' => $rows->where('overdue', '>', 0),
            default => $rows->filter(fn ($row) => $row['contract']->status === $view),
        };
        // Ties: the latest start first, as the list was ordered before.
        $then = fn ($row) => [-$row['contract']->start_date->getTimestamp(), -$row['contract']->id];

        // Totals of the draft and active contracts in the view, per currency.
        $open = $shown->filter(fn ($row) => $row['contract']->isOpen());
        $currency = fn ($row) => $row['contract']->currency;
        $totals = [
            'value' => Money::byCurrency($open, fn ($row) => $row['contract']->value, $currency),
            'paid' => Money::byCurrency($open, fn ($row) => $row['paid'], $currency),
            'balance' => Money::byCurrency($open, fn ($row) => $row['balance'], $currency),
            'overdue' => Money::byCurrency($open, fn ($row) => $row['overdue'], $currency),
        ];

        return view('contracts.index', [
            'contracts' => ListPage::paginate(ListPage::sortRows($shown, $key, $dir, $then), $request),
            'totals' => $totals,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'clients' => $clients,
            'client' => $client,
            'open' => $rows->filter(fn ($row) => $row['contract']->isOpen())->count(),
        ]);
    }

    public function create(Request $request)
    {
        $contract = new Contract([
            'client_id' => $request->integer('client_id') ?: null,
            'status' => 'active',
            'issue_date' => today(),
            'start_date' => today(),
            'currency' => Settings::currency(),
        ]);

        return view('contracts.form', ['contract' => $contract, 'clients' => Client::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $contract = DB::transaction(function () use ($data, $request) {
            $contract = new Contract($data);
            $contract->created_by_user_id = $request->user()->id;
            DocumentNumber::save($contract, 'C');

            $contract->instalments()->create([
                'due_date' => $contract->start_date,
                'amount' => $contract->value,
                'description' => 'Full contract value',
            ]);

            return $contract;
        });

        $this->log($contract, 'created');

        return redirect()->route('contracts.show', $contract)->with('success', "Contract {$contract->number} created. Split the payment schedule below if it is paid in instalments.");
    }

    public function show(Contract $contract)
    {
        $contract->load([
            'client.branches', 'quotation', 'instalments', 'payments.branch', 'payments.attachments',
            'subscriptions.product', 'subscriptions.plan', 'subscriptions.branch',
            'attachments.uploadedBy', 'createdBy',
        ]);

        return view('contracts.show', [
            'contract' => $contract,
            'schedule' => $contract->schedule(),
        ]);
    }

    public function edit(Contract $contract)
    {
        return view('contracts.form', ['contract' => $contract, 'clients' => Client::orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, Contract $contract)
    {
        $data = $this->validated($request, $contract);
        $old = $contract->only(array_keys($data));

        $contract->update($data);

        $changed = collect($data)->filter(fn ($v, $k) => (string) $v !== (string) ($old[$k] instanceof Carbon ? $old[$k]->toDateString() : $old[$k]))->keys()->all();
        $this->log($contract, 'updated', ['changed' => $changed]);

        return redirect()->route('contracts.show', $contract)->with('success', 'Contract updated.');
    }

    public function destroy(Contract $contract)
    {
        if ($contract->payments()->exists()) {
            return back()->with('error', 'This contract has payments recorded against it. Cancel or terminate it instead of deleting it.');
        }
        // Deleting would leave the quotation accepted with no contract, or the subscriptions with
        // no record of what was agreed.
        if ($contract->quotation_id || $contract->subscriptions()->exists()) {
            return back()->with('error', 'This contract came from an accepted quotation or has subscriptions linked to it. Cancel or terminate it instead of deleting it.');
        }

        $this->log($contract, 'deleted');
        Attachment::deleteFor($contract->getMorphClass(), [$contract->id]);
        $contract->delete();

        return redirect()->route('contracts.index')->with('success', "Contract {$contract->number} deleted.");
    }

    private function validated(Request $request, ?Contract $contract = null): array
    {
        // One currency: new contracts take the Settings currency, existing ones keep theirs.
        $request->merge(['currency' => $contract?->currency ?? Settings::currency()]);

        return $request->validate([
            'client_id' => [
                'required', 'integer', 'exists:clients,id',
                // Payments, subscriptions and the quotation belong to the client; the contract cannot
                // move away from them.
                Rule::when($contract && ($contract->quotation_id || $contract->payments()->exists() || $contract->subscriptions()->exists()),
                    [Rule::in([$contract?->client_id])]),
            ],
            'status' => ['required', Rule::in(array_keys(Contract::STATUSES))],
            'issue_date' => 'required|date',
            'start_date' => 'required|date',
            // A list for the start date (start_date[]=x) is refused by its own rule; compared with, it is an error.
            'end_date' => ['nullable', 'date', Rule::when(! is_array($request->input('start_date')), 'after_or_equal:start_date')],
            'value' => 'required|numeric|min:0|max:9999999999.99', // decimal(12,2)
            'currency' => 'required|string|size:3|alpha',
            'terms' => 'nullable|string|max:10000',
            'notes' => 'nullable|string|max:5000',
            'status_reason' => 'nullable|required_if:status,cancelled,terminated|string|max:1000',
        ], [
            'status_reason.required_if' => 'Give a reason when a contract is cancelled or terminated.',
            'client_id.in' => 'This contract has payments, subscriptions or a quotation for this client, so its client cannot change.',
        ], [
            'client_id' => 'client',
            'status_reason' => 'reason',
            'notes' => 'internal notes',
        ]);
    }

    private function log(Contract $contract, string $event, array $extra = []): void
    {
        activity('commercial')
            ->causedBy(auth()->user())
            ->performedOn($contract)
            ->withProperties(['number' => $contract->number, 'client_id' => $contract->client_id, 'status' => $contract->status] + $extra)
            ->log("Contract {$event}");
    }
}
