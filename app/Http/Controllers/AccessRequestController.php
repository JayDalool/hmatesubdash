<?php

namespace App\Http\Controllers;

use App\Mail\AccessRequested;
use App\Models\AccessRequest;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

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
        $show = $request->query('show', 'open');
        $requests = AccessRequest::with(['client', 'branch', 'technician', 'approver'])
            ->when($show === 'open', fn ($q) => $q->where(fn ($q) => $q->whereIn('status', ['pending', 'approved', 'active'])
                ->orWhere(fn ($q) => $q->whereNotNull('started_at')->whereNull('work_performed'))))
            ->when($show === 'mine', fn ($q) => $q->where(fn ($q) => $q->where('technician_user_id', $request->user()->id)->orWhere('requested_by_user_id', $request->user()->id)))
            ->when($request->integer('client_id'), fn ($q, $id) => $q->where('client_id', $id))
            ->latest('id')->paginate(30)->withQueryString();

        return view('access.index', compact('requests', 'show'));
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
            'client_id' => 'required|exists:clients,id',
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('client_id', $request->input('client_id'))],
            'installation_id' => ['nullable', Rule::exists('installations', 'id')->where('client_id', $request->input('client_id'))],
            'ticket_id' => ['nullable', Rule::exists('tickets', 'id')->where('client_id', $request->input('client_id'))],
            'environment' => 'required|in:production,test,training',
            'reason' => 'required|string|max:5000',
            'scope' => 'required|string|max:5000',
            'requested_minutes' => 'required|integer|min:15|max:' . (60 * 24 * 7),
            'technician_user_id' => ['required', Rule::in($this->usersWith('access.request')->pluck('id')->all())],
        ]);

        $access = new AccessRequest($data);
        $access->number = AccessRequest::nextNumber();
        $access->requested_by_user_id = $request->user()->id;
        $access->save();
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
            'password' => 'required|current_password',
        ], ['decision_note.required_if' => 'Give a reason when rejecting.', 'password.current_password' => 'The password is incorrect.']);

        $values = ['approver_user_id' => $user->id, 'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null];
        if ($data['decision'] === 'approve') {
            $values += ['status' => 'approved', 'approved_minutes' => (int) $data['approved_minutes'], 'expires_at' => now()->addMinutes((int) $data['approved_minutes'])];
        } else {
            $values['status'] = 'rejected';
        }
        $this->transition($access, ['pending'], $values, 'This request was decided or cancelled by someone else just now.');
        $this->log($access, $data['decision'] === 'approve' ? "Approved for {$access->approved_minutes} minutes" : 'Rejected');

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
            'password' => 'required|current_password',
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
