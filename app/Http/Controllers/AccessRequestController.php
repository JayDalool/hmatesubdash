<?php

namespace App\Http\Controllers;

use App\Mail\AccessDecided;
use App\Mail\AccessRequested;
use App\Models\AccessRequest;
use App\Models\Branch;
use App\Models\Client;
use App\Models\DocumentNumber;
use App\Models\Installation;
use App\Models\Ticket;
use App\Models\User;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Access to live customer environments. HUB is the approval and audit record: the network access
 * itself (Tailscale) is granted by hand for the approved window. See docs/live-access.md.
 *
 * Rules: the approver can be neither the requester nor the technician; approving, rejecting and
 * revoking need the approver's current password; access ends at expires_at, on revoke, or when the session is closed;
 * closing needs a work summary; records are never edited after a decision or deleted.
 */
class AccessRequestController extends Controller
{
    public function index(Request $request)
    {
        // The list used ?show=open|mine|all; bookmarks land on the same view.
        if ($request->has('show')) {
            return redirect()->route('access.index', array_filter(
                ['view' => in_array($request->query('show'), ['mine', 'all'], true) ? $request->query('show') : null] + Arr::except($request->query(), 'show'),
                fn ($value) => $value !== null && $value !== ''
            ));
        }

        $userId = $request->user()->id;
        $query = fn (string $name) => is_string($request->query($name)) ? trim($request->query($name)) : '';
        $search = $query('q');
        $status = array_key_exists($query('status'), AccessRequest::STATUSES) ? $query('status') : null;
        // The client page links here with ?client_id=. The filter then shows which client the list
        // is for, offering the clients that have requests and the one asked for.
        $clients = Client::whereIn('id', AccessRequest::select('client_id'))
            ->when(ctype_digit($query('client_id')), fn ($q) => $q->orWhere('id', (int) $query('client_id')))
            ->orderBy('name')->pluck('name', 'id');
        $client = $clients->has($query('client_id')) ? (int) $query('client_id') : null;

        $filtered = fn () => AccessRequest::query()
            ->when($status, fn ($q, $v) => $q->where('status', $v))
            ->when($client, fn ($q, $v) => $q->where('client_id', $v))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhere('reason', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"))));

        // Open: waiting, approved or in session, or started and still owing its work summary.
        $scopes = [
            'open' => fn ($q) => $q->where(fn ($q) => $q->whereIn('status', ['pending', 'approved', 'active'])
                ->orWhere(fn ($q) => $q->whereNotNull('started_at')->whereNull('work_performed'))),
            'pending' => fn ($q) => $q->where('status', 'pending'),
            'mine' => fn ($q) => $q->where(fn ($q) => $q->where('technician_user_id', $userId)->orWhere('requested_by_user_id', $userId)),
            'all' => fn ($q) => $q,
        ];
        $views = [
            'open' => ['Open', $scopes['open']($filtered())->count(), null],
            'pending' => ['Waiting for approval', $scopes['pending']($filtered())->count(), 'warning'],
            'mine' => ['Mine', $scopes['mine']($filtered())->count(), null],
            'all' => ['All history', $scopes['all']($filtered())->count(), null],
        ];
        $view = ListPage::view($request, $views);

        $columns = ['number' => 'desc', 'client' => 'asc', 'window' => 'desc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'number');

        // $dir is asc or desc (ListPage::sort), never the request's own text.
        $requests = ListPage::paginateQuery($scopes[$view]($filtered())->with(['client:id,name', 'branch:id,name', 'technician:id,name'])
            ->when($sort === 'number', fn ($q) => $q->orderBy('id', $dir))
            ->when($sort === 'client', fn ($q) => $q->orderBy(Client::select('name')->whereColumn('clients.id', 'access_requests.client_id'), $dir)->orderByDesc('id'))
            // The start the Window column shows; requests not yet decided go last either way.
            ->when($sort === 'window', fn ($q) => $q->orderByRaw('coalesce(started_at, decided_at) is null')->orderByRaw('coalesce(started_at, decided_at) ' . $dir)->orderByDesc('id')));

        return view('access.index', [
            'requests' => $requests,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
            'status' => $status,
            'clients' => $clients,
            'client' => $client,
            'missingSummary' => $filtered()->whereNotNull('started_at')->whereNull('work_performed')->whereIn('status', AccessRequest::ENDED_UNCLOSED)->count(),
        ]);
    }

    public function create(Request $request)
    {
        $ticket = $request->integer('ticket_id') ? Ticket::find($request->integer('ticket_id')) : null;

        return view('access.create', [
            'access' => new AccessRequest([
                'client_id' => $ticket?->client_id ?? ($request->integer('client_id') ?: null),
                'branch_id' => $ticket?->branch_id,
                'installation_id' => $ticket?->installation_id,
                'ticket_id' => $ticket?->id,
                'requested_minutes' => 60,
                'technician_user_id' => $request->user()->id,
            ]),
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name', 'client_id']),
            'installations' => Installation::where('status', 'active')->orderBy('name')->get(['id', 'name', 'client_id']),
            'technicians' => $this->usersWith('access.request'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            // integer: exists alone accepts a list of ids (branch_id[]=1), which cannot be saved.
            'client_id' => 'required|integer|exists:clients,id',
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'installation_id' => ['nullable', 'integer', Rule::exists('installations', 'id')->where('client_id', $request->input('client_id'))],
            'ticket_id' => ['nullable', 'integer', Rule::exists('tickets', 'id')->where('client_id', $request->input('client_id'))],
            'environment' => 'required|in:production,test,training',
            'reason' => 'required|string|max:5000',
            'scope' => 'required|string|max:5000',
            'requested_minutes' => 'required|integer|min:15|max:' . (60 * 24 * 7),
            'technician_user_id' => ['required', Rule::in($this->usersWith('access.request')->pluck('id')->all())],
        ], [], [
            // As the request form names them: "The customer field is required."
            'client_id' => 'customer',
            'branch_id' => 'branch',
            'installation_id' => 'target installation',
            'ticket_id' => 'ticket',
            'technician_user_id' => 'technician',
            'requested_minutes' => 'duration',
        ]);

        $access = new AccessRequest($data);
        $access->requested_by_user_id = $request->user()->id;
        // Set here, not left to the column default, so the log entry below records it.
        $access->status = 'pending';
        DocumentNumber::save($access, 'A');
        $this->log($access, 'Access requested');

        $approvers = $this->usersWith('access.approve')
            ->reject(fn (User $u) => in_array($u->id, [$access->requested_by_user_id, $access->technician_user_id], true))
            ->pluck('email')->filter()->values();
        if ($approvers->isNotEmpty()) {
            Mail::to($approvers->all())->send(new AccessRequested($access->load('client', 'requester', 'technician')));
        }

        return redirect()->route('access.show', $access)->with('success', "Request {$access->number} sent for approval.");
    }

    public function show(AccessRequest $access)
    {
        $access->load(['client', 'branch', 'installation', 'ticket', 'requester', 'technician', 'approver', 'endedBy']);
        $history = \Spatie\Activitylog\Models\Activity::with('causer')
            ->where('log_name', 'access')->where('subject_type', $access->getMorphClass())->where('subject_id', $access->id)
            ->oldest('id')->get();

        return view('access.show', compact('access', 'history'));
    }

    public function decide(Request $request, AccessRequest $access)
    {
        $user = $request->user();
        abort_unless($access->status === 'pending', 409, 'This request has already been decided.');
        abort_if(in_array($user->id, [$access->requested_by_user_id, $access->technician_user_id], true), 403, 'You cannot approve a request you made or will carry out.');

        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'approved_minutes' => 'nullable|required_if:decision,approve|integer|min:15|max:' . $access->requested_minutes,
            'decision_note' => 'nullable|required_if:decision,reject|string|max:2000',
            // bail|string: current_password checks a list (password[]=x) as a password, which is an error.
            'password' => 'bail|required|string|current_password',
        ], ['decision_note.required_if' => 'Give a reason when rejecting.', 'password.current_password' => 'The password is incorrect.']);

        $values = ['approver_user_id' => $user->id, 'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null];
        if ($data['decision'] === 'approve') {
            $values += ['status' => 'approved', 'approved_minutes' => (int) $data['approved_minutes'], 'expires_at' => now()->addMinutes((int) $data['approved_minutes'])];
        } else {
            $values['status'] = 'rejected';
        }
        $this->transition($access, ['pending'], $values, 'This request was decided or cancelled by someone else just now.');
        $this->log($access, $data['decision'] === 'approve' ? "Approved for {$access->approved_minutes} minutes" : 'Rejected');

        // The requester and the technician (often the same person; Mail drops the repeated address)
        // hear of the decision if they can still open the request it links to (a disabled user has
        // no permissions). The approver is neither (checked above). The decision is saved: a
        // mail error is reported, not shown as a failed decision.
        $access->load('client', 'branch', 'requester', 'technician', 'approver');
        $recipients = collect([$access->requester, $access->technician])
            ->filter(fn (User $u) => $u->hasPermission('access.view'))->pluck('email')->filter()->values();
        if ($recipients->isNotEmpty()) {
            try {
                Mail::to($recipients->all())->send(new AccessDecided($access));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('access.show', $access)->with('success', $data['decision'] === 'approve' ? 'Access approved.' : 'Request rejected.');
    }

    public function start(Request $request, AccessRequest $access)
    {
        abort_unless($request->user()->id === $access->technician_user_id, 403, 'Only the named technician can start the session.');
        if ($access->status !== 'approved' || ! $access->isLive()) {
            return back()->with('error', 'This access is not approved or has expired.');
        }

        $this->transition($access, ['approved'], ['status' => 'active', 'started_at' => now()], 'This access was revoked or ended just now.',
            fn ($q) => $q->where('expires_at', '>', now()));
        $this->log($access, 'Session started');

        return redirect()->route('access.show', $access)->with('success', 'Session started. Access ends at ' . $access->expires_at->format('H:i') . '.');
    }

    // Closing an active session, or writing the summary owed after it expired or was revoked.
    public function close(Request $request, AccessRequest $access)
    {
        abort_unless($request->user()->id === $access->technician_user_id, 403, 'Only the technician who did the work can write the summary.');
        abort_unless($access->status === 'active' || $access->needsSummary(), 409, 'There is no session to close.');

        $data = $request->validate([
            'work_performed' => 'required|string|max:10000',
            'actions_taken' => 'required|string|max:10000',
            'outcome' => ['required', Rule::in(array_keys(AccessRequest::OUTCOMES))],
            'follow_up' => 'nullable|string|max:5000',
        ]);

        // Only the first summary counts. If the session was revoked or expired while this was being
        // written, it keeps that ending and the summary it is owed is recorded.
        $unwritten = fn ($q) => $q->whereNotNull('started_at')->whereNull('work_performed');
        $closed = $this->tryTransition($access, ['active'], $data + ['status' => 'closed', 'ended_at' => now(), 'ended_by_user_id' => $request->user()->id], $unwritten);
        if (! $closed) {
            $this->transition($access, ['revoked', 'expired'], $data, 'The work summary for this session has already been written.', $unwritten);
        }
        $this->log($access, $closed ? 'Session closed with work summary' : 'Work summary recorded');

        return redirect()->route('access.show', $access)->with('success', 'Work summary saved.');
    }

    public function revoke(Request $request, AccessRequest $access)
    {
        abort_unless(in_array($access->status, AccessRequest::LIVE, true), 409, 'This access is not live.');
        $data = $request->validate([
            'end_reason' => 'required|string|max:2000',
            'password' => 'bail|required|string|current_password',
        ], ['password.current_password' => 'The password is incorrect.']);

        $this->transition($access, AccessRequest::LIVE, [
            'status' => 'revoked', 'ended_at' => now(), 'ended_by_user_id' => $request->user()->id, 'end_reason' => $data['end_reason'],
        ], 'This access ended just now, before the revoke.');
        $this->log($access, 'Access revoked: ' . $data['end_reason']);

        return redirect()->route('access.show', $access)->with('success', 'Access revoked. Remove the network access now if it was granted.');
    }

    public function cancel(Request $request, AccessRequest $access)
    {
        abort_unless($request->user()->id === $access->requested_by_user_id, 403);
        abort_unless($access->status === 'pending', 409, 'Only a request waiting for approval can be cancelled.');

        $this->transition($access, ['pending'], ['status' => 'cancelled'], 'This request was decided just now and can no longer be cancelled.');
        $this->log($access, 'Request cancelled');

        return redirect()->route('access.show', $access)->with('success', 'Request cancelled.');
    }

    // Each change is written only if the row is still in the state it was checked in. Without
    // this, two people acting at once both succeed and the second silently overwrites the first
    // (a revoked session restarted, a cancelled request approved). The second gets a 409.
    private function transition(AccessRequest $access, array $from, array $values, string $conflict, ?callable $also = null): void
    {
        abort_unless($this->tryTransition($access, $from, $values, $also), 409, $conflict);
    }

    private function tryTransition(AccessRequest $access, array $from, array $values, ?callable $also = null): bool
    {
        $query = AccessRequest::whereKey($access->id)->whereIn('status', $from);
        if ($also) {
            $also($query);
        }
        $changed = $query->update($values);
        if ($changed) {
            $access->forceFill($values)->syncOriginal();
        }

        return $changed > 0;
    }

    private function usersWith(string $permission)
    {
        return User::orderBy('name')->get()->filter(fn (User $u) => $u->hasPermission($permission))->values();
    }

    private function log(AccessRequest $access, string $message): void
    {
        activity('access')->causedBy(auth()->user())->performedOn($access)
            ->withProperties(['number' => $access->number, 'client_id' => $access->client_id, 'status' => $access->status, 'ip' => request()->ip()])
            ->log($message);
    }
}
