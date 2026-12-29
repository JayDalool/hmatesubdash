<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\DocumentNumber;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\TicketDesk;
use App\Services\TicketWebhooks;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $staff = $this->staff();
        $query = fn (string $name) => is_string($request->query($name)) ? trim($request->query($name)) : '';
        $search = $query('q');
        $status = array_key_exists($query('status'), config('tickets.statuses')) ? $query('status') : null;
        $priority = array_key_exists($query('priority'), config('tickets.priorities')) ? $query('priority') : null;
        // 'none' (unassigned) or a user's id.
        $assigned = $query('assigned') === 'none' || ctype_digit($query('assigned')) ? $query('assigned') : null;
        // The client and installation pages link here with ?client_id=. The filter then shows which
        // client the list is for, offering the clients that have tickets and the one asked for.
        $clients = Client::whereIn('id', Ticket::select('client_id'))
            ->when(ctype_digit($query('client_id')), fn ($q) => $q->orWhere('id', (int) $query('client_id')))
            ->orderBy('name')->pluck('name', 'id');
        $client = $clients->has($query('client_id')) ? (int) $query('client_id') : null;
        // No menu sets it, but a link may.
        $department = in_array($query('department'), config('tickets.departments'), true) ? $query('department') : null;

        $filtered = fn () => Ticket::query()
            ->when($status, fn ($q, $v) => $q->where('status', $v))
            ->when($priority, fn ($q, $v) => $q->where('priority', $v))
            ->when($department, fn ($q, $v) => $q->where('department', $v))
            ->when($client, fn ($q, $v) => $q->where('client_id', $v))
            ->when($assigned === 'none', fn ($q) => $q->whereNull('assigned_user_id'))
            ->when($assigned && $assigned !== 'none', fn ($q) => $q->where('assigned_user_id', (int) $assigned))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhere('subject', 'like', "%{$search}%")
                ->orWhere('external_id', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"))));

        // The open tickets for the current search and filters: the counts of the views and the
        // count line. Past target is worked out from the priority's targets (Ticket::isOverdue).
        $open = $filtered()->whereIn('status', Ticket::OPEN_STATUSES)
            ->get(['id', 'status', 'priority', 'created_at', 'first_response_at', 'assigned_user_id', 'escalated_at']);
        $views = [
            'open' => ['All open', $open->count(), null],
            'mine' => ['Mine', $open->where('assigned_user_id', $user->id)->count(), null],
            'escalated' => ['Escalated', $open->whereNotNull('escalated_at')->count(), 'critical'],
            // Every closed ticket too, so no count.
            'all' => ['All', null, null],
        ];
        $view = ListPage::view($request, $views);

        $columns = ['priority' => 'desc', 'received' => 'asc', 'activity' => 'desc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'priority');

        $tickets = $filtered()->with(['client:id,name', 'branch:id,name', 'assignee:id,name'])
            ->when($view !== 'all', fn ($q) => $q->whereIn('status', Ticket::OPEN_STATUSES))
            ->when($view === 'mine', fn ($q) => $q->where('assigned_user_id', $user->id))
            ->when($view === 'escalated', fn ($q) => $q->whereNotNull('escalated_at'))
            // $dir is asc or desc (ListPage::sort), never the request's own text.
            ->when($sort === 'priority', fn ($q) => $q
                // Most urgent first (desc), then the longest waiting: the inbox's order.
                ->orderByRaw("case priority when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end " . ($dir === 'desc' ? 'asc' : 'desc'))
                ->orderBy('created_at')->orderBy('id'))
            ->when($sort === 'received', fn ($q) => $q->orderBy('created_at', $dir)->orderBy('id', $dir))
            ->when($sort === 'activity', fn ($q) => $q->orderByRaw('last_activity_at is null')->orderBy('last_activity_at', $dir)->orderBy('id', $dir))
            ->paginate(ListPage::PER_PAGE)->withQueryString();

        // Open tickets by status for the status filter, as the old status line showed them.
        $byStatus = Ticket::whereIn('status', Ticket::OPEN_STATUSES)->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');

        return view('tickets.index', [
            'tickets' => $tickets,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'open' => $open->count(),
            'pastTarget' => $open->filter->isOverdue()->count(),
            'unassigned' => $open->whereNull('assigned_user_id')->count(),
            'filters' => ['status' => $status, 'priority' => $priority, 'assigned' => $assigned, 'client_id' => $client, 'department' => $department],
            'byStatus' => $byStatus,
            'staff' => $staff,
            'clients' => $clients,
        ]);
    }

    public function create(Request $request)
    {
        return view('tickets.create', [
            'clientId' => $request->integer('client_id') ?: null,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name', 'client_id']),
        ]);
    }

    // A ticket taken by phone or email. It stays in HUB; there is no H-Mate ticket to sync with.
    public function store(Request $request)
    {
        $data = $request->validate([
            // integer: exists alone accepts a list of ids (branch_id[]=1), which cannot be saved.
            'client_id' => 'required|integer|exists:clients,id',
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:20000',
            'priority' => ['required', Rule::in(array_keys(config('tickets.priorities')))],
            'category' => 'nullable|string|max:100',
            'reporter_name' => 'nullable|string|max:255',
            'reporter_email' => 'nullable|email|max:255',
        ], [], [
            // As the Log a ticket form names them: "The client field is required."
            'client_id' => 'client',
            'branch_id' => 'branch',
            'body' => 'report',
            'reporter_name' => "reporter's name",
            'reporter_email' => "reporter's email",
        ]);

        $ticket = DB::transaction(function () use ($data, $request) {
            $ticket = new Ticket(collect($data)->except('body')->all() + ['source' => 'manual', 'status' => 'new']);
            $ticket->last_activity_at = now();
            DocumentNumber::save($ticket, 'T');
            $ticket->messages()->create([
                'author_type' => 'customer',
                'author_name' => $data['reporter_name'] ?? null,
                'body' => $data['body'],
            ]);

            return $ticket;
        });

        activity('tickets')->causedBy($request->user())->performedOn($ticket)
            ->withProperties(['number' => $ticket->number])->log('Ticket logged by staff');

        return redirect()->route('tickets.show', $ticket)->with('success', "Ticket {$ticket->number} created.");
    }

    public function show(Ticket $ticket)
    {
        $ticket->load(['client', 'branch', 'installation', 'subscription.product', 'subscription.plan', 'assignee', 'messages.user', 'messages.attachments', 'deliveries']);

        $history = Activity::where('subject_type', $ticket->getMorphClass())
            ->where('subject_id', $ticket->id)
            ->with('causer')
            ->latest('id')
            ->limit(50)
            ->get();

        return view('tickets.show', ['ticket' => $ticket, 'history' => $history, 'staff' => $this->staff()]);
    }

    public function reply(Request $request, Ticket $ticket)
    {
        $data = $request->validate([
            'body' => 'required|string|max:20000',
            'internal' => 'sometimes|boolean',
            'status_after' => ['nullable', Rule::in(array_keys(config('tickets.statuses')))],
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:' . config('tickets.api.max_attachment_kb') . '|mimes:' . implode(',', config('commercial.attachment_types')),
        ]);

        $internal = $request->boolean('internal');
        [, $delivery] = TicketDesk::staffReply($ticket, $request->user(), $data['body'], $internal, $data['status_after'] ?? null, $request->file('files', []));

        [$level, $note] = match (true) {
            $internal => ['success', 'Internal note added.'],
            $delivery === null => ['success', 'Reply saved. This ticket is not linked to H-Mate, so contact the customer directly.'],
            $delivery->status === 'delivered' => ['success', 'Reply sent to the customer\'s H-Mate.'],
            default => ['error', 'Reply saved, but H-Mate did not accept it yet (' . ($delivery->last_error ?? 'no response') . '). HUB will keep retrying.'],
        };

        return redirect()->route('tickets.show', $ticket)->with($level, $note);
    }

    // Support cannot open the installation page, so failed replies can be retried from here too.
    public function retryDelivery(Ticket $ticket, WebhookDelivery $delivery)
    {
        [$level, $message] = TicketWebhooks::retryByHand($delivery);

        return redirect()->route('tickets.show', $ticket)->with($level, $message);
    }

    public function update(Request $request, Ticket $ticket)
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(config('tickets.statuses')))],
            'priority' => ['sometimes', Rule::in(array_keys(config('tickets.priorities')))],
            'department' => ['sometimes', 'nullable', Rule::in(config('tickets.departments'))],
            'assigned_user_id' => ['sometimes', 'nullable', Rule::in($this->staff()->pluck('id')->all())],
            'category' => 'sometimes|nullable|string|max:100',
            'escalated' => 'sometimes|boolean',
        ]);

        TicketDesk::update($ticket, $data, $request->user());

        return redirect()->route('tickets.show', $ticket)->with('success', 'Ticket updated.');
    }

    // People who can work tickets.
    private function staff()
    {
        return User::orderBy('name')->get()->filter(fn (User $u) => $u->hasPermission('tickets.edit'))->values();
    }
}
