<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Models\AccessRequest;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Support\ClientPage;
use App\Support\ListPage;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $canTickets = $user->can('tickets.view');
        $canCommercial = $user->can('commercial.view');

        // Everything the columns need, loaded up front so the number of queries does not grow with
        // the number of clients. Open tickets and overdue amounts only for users who may see them.
        $query = Client::query()
            ->withCount('branches')
            ->with(['clientSubscriptions', 'productSubscriptions.plan', 'productSubscriptions.product'])
            ->when($canTickets, fn ($q) => $q->withCount(['tickets as open_tickets_count' => fn ($t) => $t->whereIn('status', Ticket::OPEN_STATUSES)]))
            ->when($canCommercial, fn ($q) => $q->with(['contracts.instalments', 'contracts.payments']));

        if ($search !== '') {
            $query->where(function ($q) use ($search, $user) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");

                // Searching by host would reveal database details to users who cannot see them.
                if ($user->can('credentials.view')) {
                    $q->orWhere('db_host', 'like', "%{$search}%");
                }
            });
        }

        // A client's status comes from its licenses' dates (calculated, not stored), so the views,
        // the sort and the pages are worked out here over every matching client. JCT has tens to
        // low hundreds of clients, which is fine to hold in memory.
        $rows = $query->get()->map(fn (Client $client) => $this->listRow($client, $canTickets, $canCommercial));

        $viewOf = fn (array $row) => in_array($row['status'], ClientProductSubscription::MANUAL_STATUSES, true) ? 'suspended' : $row['status'];
        $counts = $rows->countBy($viewOf);
        $views = [
            'all' => ['All', $rows->count(), null],
            'active' => ['Active', $counts->get('active', 0), null],
            'expiring' => ['Expiring', $counts->get('expiring', 0), 'warning'],
            'expired' => ['Expired', $counts->get('expired', 0), 'critical'],
            'suspended' => ['Suspended or cancelled', $counts->get('suspended', 0), null],
            'none' => ['No license', $counts->get('none', 0), null],
        ];
        $view = ListPage::view($request, $views);

        // A column the user cannot see cannot be sorted by either.
        $columns = ['name' => 'asc', 'renewal' => 'asc']
            + ($canTickets ? ['tickets' => 'desc'] : [])
            + ($canCommercial ? ['overdue' => 'desc'] : []);
        [$sort, $dir] = ListPage::sort($request, $columns, 'name');
        $currency = Settings::currency();
        $key = match ($sort) {
            'name' => fn ($row) => mb_strtolower($row['client']->name),
            // The date the column shows: the next renewal, or when the last license ended.
            'renewal' => fn ($row) => $row['renewal']?->end_date->toDateString(),
            'tickets' => fn ($row) => $row['open_tickets'],
            // Amounts in different currencies are not added: the Settings currency decides, the
            // others only break ties.
            'overdue' => fn ($row) => [$row['overdue'][$currency] ?? 0, array_sum($row['overdue']) - ($row['overdue'][$currency] ?? 0)],
        };

        $shown = $view === 'all' ? $rows : $rows->filter(fn ($row) => $viewOf($row) === $view);
        $clients = ListPage::paginate(
            ListPage::sortRows($shown, $key, $dir, fn ($row) => [mb_strtolower($row['client']->name), $row['client']->id]),
            $request
        );

        return view('clients.index', [
            'clients' => $clients,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'total' => $rows->count(),
            'running' => $rows->where('running', '>', 0)->count(),
            'canTickets' => $canTickets,
            'canCommercial' => $canCommercial,
        ]);
    }

    // One row of the clients list. 'renewal' is the license the Next renewal column shows: the next
    // one to renew (the client page's rule), or else the latest one if it has expired ('ended').
    private function listRow(Client $client, bool $tickets, bool $commercial): array
    {
        $licenses = $client->productSubscriptions;
        $next = ClientPage::nextRenewal($licenses);
        $latest = $next ? null : $licenses->filter(fn ($s) => $s->end_date)->sortBy(fn ($s) => [$s->end_date->toDateString(), $s->id])->last();
        $ended = $latest?->calculated_status === 'expired' ? $latest : null;

        return [
            'client' => $client,
            'status' => $client->subscriptionStatus(),
            'licenses' => $licenses->count(),
            'running' => $licenses->filter(fn ($s) => in_array($s->calculated_status, ['active', 'expiring'], true))->count(),
            'renewal' => $next ?? $ended,
            'ended' => $ended !== null,
            'open_tickets' => $tickets ? (int) $client->open_tickets_count : null,
            'overdue' => $commercial
                ? array_filter(Money::byCurrency($client->contracts->filter->isOpen(), fn ($c) => $c->overdueAmount(), fn ($c) => $c->currency), fn ($v) => $v > 0)
                : [],
        ];
    }

    public function create()
    {
        $plans = SubscriptionPlan::all();

        return view('clients.create', compact('plans'));
    }

    public function store(StoreClientRequest $request)
    {
        Client::create($this->withoutCredentialsUnlessAllowed($request->validated()));

        return redirect()
            ->route('clients.index')
            ->with('success', 'Client created successfully.');
    }

    public function edit(Client $client)
    {
        $plans = SubscriptionPlan::all();

        return view('clients.edit', compact('client', 'plans'));
    }

    public function update(UpdateClientRequest $request, Client $client)
    {
        $data = $request->validated();
        $data['suspended_features'] = $request->suspended_features ?? [];

        $client->update($data);
        $client->refresh();

        return redirect()
            ->route('clients.index')
            ->with('success', 'Client updated successfully.');
    }

    public function destroy(Client $client)
    {
        // Live-access requests are the audit trail of who worked on the client's servers; the
        // foreign key keeps them, so the client stays too.
        if (AccessRequest::where('client_id', $client->id)->exists()) {
            return back()->with('error', 'This client has live-access requests on record, which are kept for the audit trail, so it cannot be deleted.');
        }

        // The database would delete these with the client (cascade), and with them the money
        // history. They have their own delete rules; the client goes only once they are gone.
        $records = array_filter([
            'quotation' => $client->quotations()->count(),
            'contract' => $client->contracts()->count(),
            'payment' => $client->payments()->count(),
            'ticket' => \App\Models\Ticket::where('client_id', $client->id)->count(),
        ]);
        if ($records) {
            $list = collect($records)->map(fn ($count, $name) => $count . ' ' . \Illuminate\Support\Str::plural($name, $count))->join(', ', ' and ');

            return back()->with('error', "{$client->name} has {$list}. They would be deleted with the client, so it cannot be deleted while they exist.");
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($client) {
            Attachment::deleteFor($client->getMorphClass(), [$client->id]);
            $client->delete();
        });

        return redirect()
            ->route('clients.index')
            ->with('success', 'Client deleted.');
    }

    public function show(Request $request, Client $client)
    {
        $page = ClientPage::for($client, $request->user());
        // ?tab= first, then a tab a redirect asked for; old tab names still work.
        $tab = ClientPage::tab($page['tabs'], $request->query('tab'), session('tab'));

        return view('clients.show', compact('client', 'page', 'tab'));
    }
}
