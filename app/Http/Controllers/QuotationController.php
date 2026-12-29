<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contract;
use App\Models\DocumentNumber;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Support\ListPage;
use App\Support\Settings;
use App\Models\SubscriptionPlan;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class QuotationController extends Controller
{
    public function index(Request $request)
    {
        // The old status select is the views now; its address still works.
        $status = $request->query('status');
        if (is_string($status) && array_key_exists($status, Quotation::STATUSES) && ! $request->has('view')) {
            return redirect(ListPage::url(['status' => null, 'view' => $status]));
        }

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        // Only clients that have quotations are worth filtering by.
        $clients = Client::whereIn('id', Quotation::select('client_id'))->orderBy('name')->pluck('name', 'id');
        $client = $request->query('client_id');
        $client = is_string($client) && $clients->has($client) ? (int) $client : null;

        $filtered = fn () => Quotation::query()
            ->when($client, fn ($q) => $q->where('client_id', $client))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"))));

        // Each view shows the quotations whose status reads as it does: a draft or sent one past its
        // valid-until date reads Expired (Quotation::isExpired), so it is under Expired only.
        $expired = fn ($q) => $q->whereIn('status', ['draft', 'sent'])->whereDate('valid_until', '<', today());
        $undecided = fn ($q, string $status) => $q->where('status', $status)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()));
        $scopes = [
            'all' => fn ($q) => $q,
            'draft' => fn ($q) => $undecided($q, 'draft'),
            'sent' => fn ($q) => $undecided($q, 'sent'),
            'expired' => $expired,
            'accepted' => fn ($q) => $q->where('status', 'accepted'),
            'rejected' => fn ($q) => $q->where('status', 'rejected'),
        ];
        $labels = ['all' => 'All', 'expired' => 'Expired'] + Quotation::STATUSES;
        $views = collect($scopes)->map(fn ($scope, $key) => [$labels[$key], $scope($filtered())->count(), $key === 'expired' ? 'warning' : null])->all();
        $view = ListPage::view($request, $views);

        $columns = ['issued' => 'desc', 'client' => 'asc', 'valid' => 'asc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'issued');

        $quotations = ListPage::paginateQuery($scopes[$view]($filtered())->with(['client:id,name', 'items'])
            // $dir is asc or desc (ListPage::sort), never the request's own text.
            ->when($sort === 'client', fn ($q) => $q->orderBy(Client::selectRaw('lower(name)')->whereColumn('clients.id', 'quotations.client_id'), $dir))
            ->when($sort === 'valid', fn ($q) => $q->orderByRaw('valid_until is null')->orderBy('valid_until', $dir))
            // Ties, and the default: the latest issued first, as before.
            ->orderBy('issue_date', $sort === 'issued' ? $dir : 'desc')->orderBy('id', $sort === 'issued' ? $dir : 'desc'));

        return view('quotations.index', [
            'quotations' => $quotations,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'clients' => $clients,
            'client' => $client,
        ]);
    }

    public function create(Request $request)
    {
        $quotation = new Quotation([
            'client_id' => $request->integer('client_id') ?: null,
            'issue_date' => today(),
            'valid_until' => today()->addDays(30),
            'currency' => Settings::currency(),
            'tax_percent' => 0,
        ]);
        // From a converted lead: its expected value is shown beside the form for reference.
        $lead = $request->integer('lead_id') && $request->user()->can('leads.view') ? Lead::find($request->integer('lead_id')) : null;

        return view('quotations.form', $this->formData($quotation) + ['lead' => $lead]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $quotation = DB::transaction(function () use ($data, $request) {
            $quotation = new Quotation(collect($data)->except('items')->all());
            $quotation->status = 'draft';
            $quotation->created_by_user_id = $request->user()->id;
            DocumentNumber::save($quotation, 'Q');
            $quotation->items()->createMany($data['items']);

            return $quotation;
        });

        $this->log($quotation, 'created');

        return redirect()->route('quotations.show', $quotation)->with('success', "Quotation {$quotation->number} created.");
    }

    public function show(Quotation $quotation)
    {
        $quotation->load(['client', 'items.product', 'items.plan', 'items.branch', 'contract', 'attachments.uploadedBy', 'createdBy']);

        return view('quotations.show', compact('quotation'));
    }

    public function edit(Quotation $quotation)
    {
        if (! $quotation->isEditable()) {
            return redirect()->route('quotations.show', $quotation)->with('error', 'Accepted or rejected quotations cannot be changed.');
        }

        $quotation->load('items');

        return view('quotations.form', $this->formData($quotation));
    }

    public function update(Request $request, Quotation $quotation)
    {
        if (! $quotation->isEditable()) {
            return redirect()->route('quotations.show', $quotation)->with('error', 'Accepted or rejected quotations cannot be changed.');
        }

        $data = $this->validated($request);

        DB::transaction(function () use ($quotation, $data) {
            $quotation->update(collect($data)->except('items')->all());
            $quotation->items()->delete();
            $quotation->items()->createMany($data['items']);
        });

        $this->log($quotation, 'updated');

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation updated.');
    }

    public function destroy(Quotation $quotation)
    {
        if ($quotation->status === 'accepted') {
            return back()->with('error', 'An accepted quotation has a contract and cannot be deleted.');
        }

        $this->log($quotation, 'deleted');
        Attachment::deleteFor($quotation->getMorphClass(), [$quotation->id]);
        $quotation->delete();

        return redirect()->route('quotations.index')->with('success', "Quotation {$quotation->number} deleted.");
    }

    public function markSent(Quotation $quotation)
    {
        if ($quotation->status !== 'draft') {
            return back()->with('error', 'Only a draft quotation can be marked as sent.');
        }

        $quotation->update(['status' => 'sent']);
        $this->log($quotation, 'sent');

        return back()->with('success', 'Quotation marked as sent.');
    }

    public function reject(Request $request, Quotation $quotation)
    {
        if (! $quotation->isEditable()) {
            return back()->with('error', 'This quotation is already decided.');
        }

        $data = $request->validate(['reason' => 'nullable|string|max:1000']);

        // Accept and reject can be clicked at the same moment (two users, or a double click): the
        // row lock makes the second one see the first one's decision.
        $decided = DB::transaction(function () use ($quotation) {
            $current = Quotation::whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            if (! $current->isEditable()) {
                return false;
            }
            $current->forceFill(['status' => 'rejected', 'decided_at' => now()])->save();

            return true;
        });

        if (! $decided) {
            return back()->with('error', 'This quotation is already decided.');
        }

        $this->log($quotation, 'rejected', ['reason' => $data['reason'] ?? null]);

        return back()->with('success', 'Quotation marked as rejected.');
    }

    /**
     * Accepting creates the contract and one subscription per quoted line, linked to the
     * contract, so nothing is typed in twice. The contract starts with one instalment for the
     * full value; the schedule can be split on the contract page.
     */
    public function accept(Request $request, Quotation $quotation)
    {
        if (! $quotation->isEditable()) {
            return back()->with('error', 'This quotation is already decided.');
        }
        if ($quotation->isExpired()) {
            return back()->with('error', 'This quotation is past its valid-until date. Edit the date first if the client still accepts it.');
        }

        $data = $request->validate([
            'start_date' => 'required|date',
            'create_subscriptions' => 'sometimes|boolean',
        ]);

        $quotation->load('items.plan');
        $start = Carbon::parse($data['start_date']);

        // One saved before the save checked these limits can come to more than the contract or a
        // subscription holds. Refused here, before anything is written.
        if ($overLimits = $quotation->overLimits($request->boolean('create_subscriptions', true))) {
            return back()->with('error', 'This quotation cannot be accepted as it is. ' . implode(' ', $overLimits)
                . (isset($overLimits['total']) ? ' Edit the quotation first.' : ' Edit the quotation first, or accept it without creating subscriptions.'));
        }

        try {
            $contract = DB::transaction(fn () => $this->createContract($quotation, $start, $request));
        } catch (UniqueConstraintViolationException $e) {
            // contracts.quotation_id is unique: another accept of this quotation got there first.
            // Any other unique clash (a contract number) is a real error, not a decided quotation.
            // (The message names quotation_id either way, as a column of the insert.)
            if (! Contract::where('quotation_id', $quotation->id)->exists()) {
                throw $e;
            }
            $contract = null;
        }

        if (! $contract) {
            return back()->with('error', 'This quotation is already decided.');
        }

        $this->log($quotation, 'accepted', ['contract' => $contract->number]);

        return redirect()->route('contracts.show', $contract)
            ->with('success', "Quotation accepted. Contract {$contract->number} created; check the payment schedule.");
    }

    // Runs inside the accept transaction. Null when the quotation was decided in the meantime.
    private function createContract(Quotation $quotation, Carbon $start, Request $request): ?Contract
    {
        if (! Quotation::whereKey($quotation->id)->lockForUpdate()->firstOrFail()->isEditable()) {
            return null;
        }

        $end = $quotation->items
            ->map(fn ($item) => $this->endOf($start, $item->term, $item->periods))
            ->max();

        $contract = new Contract([
            'client_id' => $quotation->client_id,
            'quotation_id' => $quotation->id,
            'status' => 'active',
            'issue_date' => today(),
            'start_date' => $start,
            'end_date' => $end,
            'value' => $quotation->total(),
            'currency' => $quotation->currency,
            'notes' => $quotation->notes,
        ]);
        $contract->created_by_user_id = $request->user()->id;
        DocumentNumber::save($contract, 'C');

        $contract->instalments()->create([
            'due_date' => $start,
            'amount' => $contract->value,
            'description' => 'Full contract value',
        ]);

        if ($request->boolean('create_subscriptions', true)) {
            foreach ($quotation->items as $item) {
                $subscription = ClientProductSubscription::create([
                    'client_id' => $quotation->client_id,
                    'branch_id' => $item->branch_id,
                    'product_id' => $item->product_id,
                    'subscription_plan_id' => $item->subscription_plan_id,
                    'contract_id' => $contract->id,
                    'term' => $item->term,
                    'start_date' => $start,
                    'end_date' => $this->endOf($start, $item->term, $item->periods),
                    'list_price' => $item->listPrice(),
                    'discount_percent' => $item->discount_percent,
                    'price' => $item->pricePerTerm(),
                    'status' => 'active',
                    'notes' => "From quotation {$quotation->number}" . ($item->description ? ": {$item->description}" : ''),
                ]);

                // Same record the licenses screen writes, so the timeline and activity log show it.
                ClientProductSubscriptionLog::create([
                    'client_product_subscription_id' => $subscription->id,
                    'client_id' => $subscription->client_id,
                    'product_id' => $subscription->product_id,
                    'changed_by_user_id' => $request->user()->id,
                    'action' => 'created',
                    'effective_date' => $start,
                    'new_values' => $subscription->only(['subscription_plan_id', 'term', 'start_date', 'end_date', 'price', 'status']),
                    'note' => "From quotation {$quotation->number}, contract {$contract->number}",
                ]);
            }
        }

        $quotation->forceFill(['status' => 'accepted', 'decided_at' => now()])->save();

        return $contract;
    }

    private function endOf(Carbon $start, string $term, int $periods): Carbon
    {
        // No overflow: a contract from 31 January runs to 28 February, not 3 March.
        return $term === 'annual' ? $start->copy()->addYearsNoOverflow($periods) : $start->copy()->addMonthsNoOverflow($periods);
    }

    private function validated(Request $request): array
    {
        // One currency (decided 2026-12): new quotations take the Settings currency, existing keep theirs.
        $request->merge(['currency' => $request->route('quotation')?->currency ?? Settings::currency()]);

        $validator = validator($request->all(), [
            // integer: exists alone accepts a list of ids (client_id[]=1), which cannot be saved.
            'client_id' => 'required|integer|exists:clients,id',
            'issue_date' => 'required|date',
            // A list for the issue date (issue_date[]=x) is refused by its own rule; compared with, it is an error.
            'valid_until' => ['nullable', 'date', Rule::when(! is_array($request->input('issue_date')), 'after_or_equal:issue_date')],
            'currency' => 'required|string|size:3|alpha',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string|max:5000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.subscription_plan_id' => 'nullable|integer|exists:subscription_plans,id',
            'items.*.branch_id' => [
                'nullable', 'integer',
                Rule::exists('branches', 'id')->where('client_id', $request->input('client_id')),
            ],
            'items.*.description' => 'nullable|string|max:255',
            'items.*.term' => 'required|in:monthly,annual',
            'items.*.periods' => 'required|integer|min:1|max:120',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
            'items.*.unit_price' => 'required|numeric|min:0|max:99999999.99', // a subscription price; × quantity is checked below
            'items.*.discount_percent' => 'nullable|numeric|min:0|max:100',
        ], [], [
            'client_id' => 'client',
            'tax_percent' => 'tax / fees %',
            'notes' => 'notes and terms',
            'items' => 'quotation lines',
            'items.*.product_id' => 'product',
            'items.*.subscription_plan_id' => 'plan',
            'items.*.branch_id' => 'branch',
            'items.*.description' => 'line description',
            'items.*.term' => 'term',
            'items.*.periods' => 'number of terms',
            'items.*.quantity' => 'quantity',
            'items.*.unit_price' => 'price per term',
            'items.*.discount_percent' => 'discount',
        ]);

        // Lines are named by their place in the list sent, as the form's summary names them, not by
        // their keys: a key can be text (items[foo]) or leave gaps.
        $lines = array_filter((array) $request->input('items', []), 'is_array');

        // A plan must belong to the product on the same line.
        $validator->after(function (Validator $validator) use ($lines) {
            foreach (array_keys($lines) as $n => $i) {
                $item = $lines[$i];
                if (! empty($item['subscription_plan_id'])) {
                    $planProduct = SubscriptionPlan::whereKey($item['subscription_plan_id'])->value('product_id');
                    // A tampered list (items[0][product_id][]=x) is no product; its own rule refuses it.
                    $product = is_scalar($item['product_id'] ?? null) ? (string) $item['product_id'] : '';
                    if ((string) $planProduct !== $product) {
                        $validator->errors()->add("items.{$i}.subscription_plan_id", 'Line ' . ($n + 1) . ': the plan belongs to a different product.');
                    }
                }
            }
        });

        // What accepting would write that its columns cannot hold (Quotation::overLimits()): a line
        // once its own numbers are valid, the total once every line's and the tax are.
        $validator->after(function (Validator $validator) use ($request, $lines) {
            $numbers = ['unit_price', 'quantity', 'periods', 'discount_percent'];
            $valid = collect();
            foreach (array_keys($lines) as $n => $i) {
                if (collect($numbers)->contains(fn ($field) => $validator->errors()->has("items.{$i}.{$field}"))) {
                    continue;
                }
                $line = new QuotationItem([
                    'unit_price' => (float) $lines[$i]['unit_price'],
                    'quantity' => (int) $lines[$i]['quantity'],
                    'periods' => (int) $lines[$i]['periods'],
                    'discount_percent' => (float) ($lines[$i]['discount_percent'] ?? 0),
                ]);
                if ($line->isOverLimit()) {
                    $validator->errors()->add("items.{$i}.unit_price", QuotationItem::overLimitMessage($n + 1));
                }
                $valid->push($line);
            }

            if ($valid->count() < count((array) $request->input('items', [])) || $validator->errors()->has('tax_percent')) {
                return;
            }
            $quotation = (new Quotation(['tax_percent' => (float) $request->input('tax_percent')]))->setRelation('items', $valid);
            if ($message = $quotation->overLimits(withSubscriptions: false)['total'] ?? null) {
                $validator->errors()->add('total', $message);
            }
        });

        $data = $validator->validate();
        $data['tax_percent'] = $data['tax_percent'] ?? 0;
        $data['items'] = collect($data['items'])->map(fn ($item) => [
            'product_id' => $item['product_id'],
            'subscription_plan_id' => $item['subscription_plan_id'] ?? null,
            'branch_id' => $item['branch_id'] ?? null,
            'description' => $item['description'] ?? null,
            'term' => $item['term'],
            'periods' => $item['periods'],
            'quantity' => $item['quantity'],
            'unit_price' => $item['unit_price'],
            'discount_percent' => $item['discount_percent'] ?? 0,
        ])->values()->all();

        return $data;
    }

    private function formData(Quotation $quotation): array
    {
        return [
            'quotation' => $quotation,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'plans' => SubscriptionPlan::orderBy('name')->get(['id', 'name', 'product_id', 'price']),
            'branches' => Branch::orderBy('name')->get(['id', 'name', 'client_id']),
        ];
    }

    private function log(Quotation $quotation, string $event, array $extra = []): void
    {
        activity('commercial')
            ->causedBy(auth()->user())
            ->performedOn($quotation)
            ->withProperties(['number' => $quotation->number, 'client_id' => $quotation->client_id] + $extra)
            ->log("Quotation {$event}");
    }
}
