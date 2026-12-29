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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only(['q', 'status', 'priority', 'assigned', 'client_id', 'department', 'view']);
        $view = $filters['view'] ?? 'open';

        $query = Ticket::with(['client', 'branch', 'assignee'])
            ->when($view === 'open', fn ($q) => $q->whereIn('status', Ticket::OPEN_STATUSES))
            ->when($view === 'mine', fn ($q) => $q->where('assigned_user_id', $request->user()->id)->whereIn('status', Ticket::OPEN_STATUSES))
            ->when($view === 'escalated', fn ($q) => $q->whereNotNull('escalated_at')->whereIn('status', Ticket::OPEN_STATUSES))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))
            ->when($filters['department'] ?? null, fn ($q, $v) => $q->where('department', $v))
            ->when($filters['client_id'] ?? null, fn ($q, $v) => $q->where('client_id', $v))
            ->when(($filters['assigned'] ?? null) === 'none', fn ($q) => $q->whereNull('assigned_user_id'))
            ->when(is_numeric($filters['assigned'] ?? null), fn ($q) => $q->where('assigned_user_id', $filters['assigned']))
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$s}%")
                ->orWhere('subject', 'like', "%{$s}%")
                ->orWhere('external_id', 'like', "%{$s}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$s}%"))));

        // Critical first, then the longest waiting.
        $tickets = $query
            ->orderByRaw("case priority when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")
            ->orderBy('created_at')
            ->paginate(30)->withQueryString();

        $counts = Ticket::whereIn('status', Ticket::OPEN_STATUSES)->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');

        return view('tickets.index', [
            'tickets' => $tickets,
            'filters' => $filters,
            'view' => $view,
            'counts' => $counts,
            'staff' => $this->staff(),
            'clients' => Client::orderBy('name')->get(['id', 'name']),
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
            'client_id' => 'required|exists:clients,id',
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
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
