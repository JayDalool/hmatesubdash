<?php

use App\Mail\AccessRequested;
use App\Models\AccessRequest;
use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Carbon::setTestNow('2027-01-10 09:00:00');
    Mail::fake();
    $this->client = Client::factory()->create();
    $this->tech = User::factory()->create(['role' => 'technical', 'name' => 'Tariq Tech']);
    $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Ops Admin', 'email' => 'approver@example.test']);
});

afterEach(fn () => Carbon::setTestNow());

function requestAccess($test, array $overrides = [])
{
    return $test->actingAs($test->tech)->post(route('access.store'), $overrides + [
        'client_id' => $test->client->id, 'environment' => 'production', 'reason' => 'Printer service crashes',
        'scope' => 'Restart print spooler, read logs', 'requested_minutes' => 120, 'technician_user_id' => $test->tech->id,
    ]);
}

function makeTicket(int $clientId): Ticket
{
    $ticket = new Ticket(['client_id' => $clientId, 'source' => 'manual', 'subject' => 'Slow', 'priority' => 'high', 'status' => 'open']);
    $ticket->forceFill(['number' => Ticket::nextNumber(), 'client_id' => $clientId])->save();

    return $ticket;
}

function decide($test, AccessRequest $access, array $data, ?User $as = null)
{
    return $test->actingAs($as ?? $test->admin)->post(route('access.decide', $access), $data + ['password' => 'password']);
}

test('a request is approved for a limited time, used, and closed with a work summary', function () {
    requestAccess($this)->assertSessionHasNoErrors();
    $access = AccessRequest::sole();
    expect($access->status)->toBe('pending')->and($access->number)->toBe('A-2027-0001');
    Mail::assertSent(AccessRequested::class, fn ($m) => $m->hasTo('approver@example.test'));

    // The technician cannot start before approval.
    $this->post(route('access.start', $access))->assertSessionHas('error');

    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60])->assertSessionHasNoErrors();
    $access->refresh();
    expect($access->status)->toBe('approved')
        ->and($access->approver_user_id)->toBe($this->admin->id)
        ->and($access->expires_at->toDateTimeString())->toBe('2027-01-10 10:00:00');

    // Only the named technician starts and closes the session.
    $other = User::factory()->create(['role' => 'technical']);
    $this->actingAs($other)->post(route('access.start', $access))->assertForbidden();
    $this->actingAs($this->tech)->post(route('access.start', $access))->assertSessionHas('success');
    expect($access->fresh()->status)->toBe('active');

    $this->post(route('access.close', $access), ['work_performed' => 'Restarted spooler'])->assertSessionHasErrors(['actions_taken', 'outcome']);
    Carbon::setTestNow('2027-01-10 09:40:00');
    $this->post(route('access.close', $access), [
        'work_performed' => 'Restarted spooler', 'actions_taken' => 'Cleared queue, restarted service', 'outcome' => 'resolved',
    ])->assertSessionHasNoErrors();

    $access->refresh();
    expect($access->status)->toBe('closed')->and($access->durationMinutes())->toBe(40);
    expect(Activity::where('log_name', 'access')->where('subject_id', $access->id)->pluck('description')->all())->toBe([
        'Access requested', 'Approved for 60 minutes', 'Session started', 'Session closed with work summary',
    ]);

    $this->get(route('access.show', $access))->assertOk()->assertSee('Cleared queue')->assertSee('Approved for 60 minutes')->assertSee('(40 min)');
});

test('a request number taken at the same moment moves to the next one', function () {
    // Another request stores A-2027-0001 right after this one read the last number.
    $raced = false;
    DB::listen(function ($query) use (&$raced) {
        if (! $raced && preg_match('/from [`"]access_requests[`"]/', $query->sql) && str_contains($query->sql, 'like')) {
            $raced = true;
            DB::table('access_requests')->insert([
                'number' => 'A-2027-0001', 'client_id' => $this->client->id, 'reason' => 'x', 'scope' => 'y',
                'requested_minutes' => 30, 'requested_by_user_id' => $this->admin->id, 'technician_user_id' => $this->tech->id,
            ]);
        }
    });

    requestAccess($this)->assertSessionHasNoErrors();
    expect(AccessRequest::where('requested_by_user_id', $this->tech->id)->sole()->number)->toBe('A-2027-0002');
});

test('nobody approves their own request, approval needs the password, and a decided request stays decided', function () {
    // An admin who is also the technician cannot approve.
    $this->actingAs($this->admin)->post(route('access.store'), [
        'client_id' => $this->client->id, 'environment' => 'production', 'reason' => 'x', 'scope' => 'y',
        'requested_minutes' => 60, 'technician_user_id' => $this->admin->id,
    ])->assertSessionHasNoErrors();
    $own = AccessRequest::sole();
    Mail::assertNothingSent(); // the only approver is the requester
    decide($this, $own, ['decision' => 'approve', 'approved_minutes' => 60])->assertForbidden();

    requestAccess($this);
    $access = AccessRequest::latest('id')->first();
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60, 'password' => 'wrong'])->assertSessionHasErrors('password');
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 500])->assertSessionHasErrors('approved_minutes'); // more than requested
    decide($this, $access, ['decision' => 'reject'])->assertSessionHasErrors('decision_note');
    decide($this, $access, ['decision' => 'reject', 'decision_note' => 'Use the test server'])->assertSessionHasNoErrors();
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60])->assertStatus(409);
    expect($access->fresh()->status)->toBe('rejected');

    // Technicians cannot approve at all.
    requestAccess($this);
    decide($this, AccessRequest::latest('id')->first(), ['decision' => 'approve', 'approved_minutes' => 60], User::factory()->create(['role' => 'technical']))->assertForbidden();
});

test('access expires on time and the summary is still owed; revoke ends it at once', function () {
    requestAccess($this);
    $access = AccessRequest::sole();
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 30]);
    $this->actingAs($this->tech)->post(route('access.start', $access));
    // In progress: it is closed with its summary, so nothing is owed yet.
    expect($access->fresh()->needsSummary())->toBeFalse();
    $this->get(route('access.index'))->assertSee($access->number)->assertDontSee('Work summary missing');

    Carbon::setTestNow('2027-01-10 09:31:00');
    $this->artisan('access:expire')->expectsOutput('Expired: 1')->assertSuccessful();
    $access->refresh();
    expect($access->status)->toBe('expired')->and($access->needsSummary())->toBeTrue()
        ->and($access->ended_at->toDateTimeString())->toBe('2027-01-10 09:30:00');

    $this->get(route('access.index'))->assertSee($access->number)->assertSee('Work summary missing');
    $this->post(route('access.close', $access), ['work_performed' => 'Checked logs', 'actions_taken' => 'None', 'outcome' => 'no_action'])->assertSessionHasNoErrors();
    expect($access->fresh()->status)->toBe('expired')->and($access->fresh()->needsSummary())->toBeFalse();
    $this->post(route('access.start', $access))->assertSessionHas('error');

    requestAccess($this);
    $second = AccessRequest::latest('id')->first();
    decide($this, $second, ['decision' => 'approve', 'approved_minutes' => 60]);
    $this->actingAs($this->admin)->post(route('access.revoke', $second), ['end_reason' => 'Security concern', 'password' => 'password'])->assertSessionHasNoErrors();
    expect($second->fresh()->status)->toBe('revoked')->and($second->fresh()->ended_by_user_id)->toBe($this->admin->id);
    $this->actingAs($this->tech)->post(route('access.start', $second))->assertSessionHas('error');
});

test('a request from a ticket carries the ticket, and requests can only target the chosen customer', function () {
    $ticket = makeTicket($this->client->id);
    $this->actingAs($this->tech)->get(route('tickets.show', $ticket))->assertSee(route('access.create', ['ticket_id' => $ticket->id]));
    $this->get(route('access.create', ['ticket_id' => $ticket->id]))->assertOk()->assertSee('The ticket is linked to this request.');

    requestAccess($this, ['ticket_id' => $ticket->id])->assertSessionHasNoErrors();
    expect(AccessRequest::sole()->ticket_id)->toBe($ticket->id);

    $otherTicket = makeTicket(Client::factory()->create()->id);
    requestAccess($this, ['ticket_id' => $otherTicket->id])->assertSessionHasErrors('ticket_id');
});

test('who can see and request access', function () {
    requestAccess($this);
    $access = AccessRequest::sole();
    $support = User::factory()->create(['role' => 'support']);
    $this->actingAs($support)->get(route('access.show', $access))->assertOk();
    foreach (['staff', 'viewer'] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get(route('access.index'))->assertForbidden();
    }
    // Only the requester cancels, and only while pending.
    $this->actingAs($support)->post(route('access.cancel', $access))->assertForbidden();
    $this->actingAs($this->tech)->post(route('access.cancel', $access))->assertSessionHas('success');
    expect($access->fresh()->status)->toBe('cancelled');
});

// Calls an action with a request loaded before another person changed the row, as when two
// people act on the same request at once.
function actOnStale($test, User $as, string $action, AccessRequest $stale, array $input = [])
{
    $test->actingAs($as);
    $request = \Illuminate\Http\Request::create('/', 'POST', $input);
    $request->setUserResolver(fn () => $as);

    return app(\App\Http\Controllers\AccessRequestController::class)->{$action}($request, $stale);
}

function expectConflict(callable $call): void
{
    expect($call)->toThrow(fn (\Symfony\Component\HttpKernel\Exception\HttpException $e) => expect($e->getStatusCode())->toBe(409));
}

function accessLog(AccessRequest $access): array
{
    return Activity::where('log_name', 'access')->where('subject_id', $access->id)->pluck('description')->all();
}

test('when two people change a request at once, the first change wins and the second gets a conflict', function () {
    $otherAdmin = User::factory()->create(['role' => 'admin']);

    // Revoke lands while the technician is starting the session.
    requestAccess($this);
    $access = AccessRequest::sole();
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60]);
    $stale = $access->fresh();
    $this->actingAs($this->admin)->post(route('access.revoke', $access), ['end_reason' => 'Wrong server', 'password' => 'password']);
    expectConflict(fn () => actOnStale($this, $this->tech, 'start', $stale));
    expect($access->fresh()->status)->toBe('revoked')->and($access->fresh()->started_at)->toBeNull()
        ->and(accessLog($access))->not->toContain('Session started');

    // The requester cancels while an admin is approving.
    requestAccess($this);
    $access = AccessRequest::latest('id')->first();
    $stale = $access->fresh();
    $this->actingAs($this->tech)->post(route('access.cancel', $access))->assertSessionHas('success');
    expectConflict(fn () => actOnStale($this, $this->admin, 'decide', $stale, ['decision' => 'approve', 'approved_minutes' => 60, 'password' => 'password']));
    $access->refresh();
    expect($access->status)->toBe('cancelled')->and($access->approver_user_id)->toBeNull()->and($access->expires_at)->toBeNull();

    // An admin approves while the requester is cancelling.
    requestAccess($this);
    $access = AccessRequest::latest('id')->first();
    $stale = $access->fresh();
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60]);
    expectConflict(fn () => actOnStale($this, $this->tech, 'cancel', $stale));
    expect($access->fresh()->status)->toBe('approved');

    // Two approvers decide at once: the first decision stands.
    requestAccess($this);
    $access = AccessRequest::latest('id')->first();
    $stale = $access->fresh();
    decide($this, $access, ['decision' => 'reject', 'decision_note' => 'Use the test server'], $otherAdmin);
    expectConflict(fn () => actOnStale($this, $this->admin, 'decide', $stale, ['decision' => 'approve', 'approved_minutes' => 60, 'password' => 'password']));
    $access->refresh();
    expect($access->status)->toBe('rejected')->and($access->approver_user_id)->toBe($otherAdmin->id)
        ->and(accessLog($access))->toBe(['Access requested', 'Rejected']);
});

test('a session revoked or closed underneath keeps that ending', function () {
    requestAccess($this);
    $access = AccessRequest::sole();
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60]);
    $this->actingAs($this->tech)->post(route('access.start', $access));
    $summary = ['work_performed' => 'Checked logs', 'actions_taken' => 'None', 'outcome' => 'no_action'];

    // A second revoke of the same session is refused, not recorded twice.
    $stale = $access->fresh();
    $this->actingAs($this->admin)->post(route('access.revoke', $access), ['end_reason' => 'Security concern', 'password' => 'password']);
    expectConflict(fn () => actOnStale($this, $this->admin, 'revoke', $stale, ['end_reason' => 'Again', 'password' => 'password']));
    expect($access->fresh()->end_reason)->toBe('Security concern');

    // The technician closes a session that was revoked meanwhile: it stays revoked, and the
    // summary owed after a revoke is still saved.
    actOnStale($this, $this->tech, 'close', $stale, $summary);
    $access->refresh();
    expect($access->status)->toBe('revoked')->and($access->ended_by_user_id)->toBe($this->admin->id)
        ->and($access->work_performed)->toBe('Checked logs')
        ->and(accessLog($access))->toContain('Work summary recorded')->not->toContain('Session closed with work summary');

    // A summary written twice at once keeps the first.
    expectConflict(fn () => actOnStale($this, $this->tech, 'close', $stale, ['work_performed' => 'Other'] + $summary));
    expect($access->fresh()->work_performed)->toBe('Checked logs');

    // The expiry job does not overwrite a session closed after it read the row.
    requestAccess($this);
    $second = AccessRequest::latest('id')->first();
    decide($this, $second, ['decision' => 'approve', 'approved_minutes' => 30]);
    $this->actingAs($this->tech)->post(route('access.start', $second));
    Carbon::setTestNow('2027-01-10 09:31:00');
    $closedUnderneath = false;
    AccessRequest::retrieved(function () use (&$closedUnderneath, $second, $summary) {
        if (! $closedUnderneath) {
            $closedUnderneath = true;
            AccessRequest::whereKey($second->id)->update(['status' => 'closed', 'ended_at' => now()] + $summary);
        }
    });
    $this->artisan('access:expire')->expectsOutput('Expired: 0')->assertSuccessful();
    expect($second->fresh()->status)->toBe('closed')->and($second->fresh()->ended_at->toDateTimeString())->toBe('2027-01-10 09:31:00')
        ->and(accessLog($second))->not->toContain('Access expired');
});

test('a technician who is also an approver is not asked to approve their own work', function () {
    $otherAdmin = User::factory()->create(['role' => 'admin', 'email' => 'second-approver@example.test']);

    // Form fields arrive as strings.
    requestAccess($this, ['technician_user_id' => (string) $this->admin->id])->assertSessionHasNoErrors();
    $access = AccessRequest::sole();

    expect($access->technician_user_id)->toBe($this->admin->id);
    Mail::assertSent(AccessRequested::class, fn ($m) => $m->hasTo('second-approver@example.test') && ! $m->hasTo('approver@example.test'));
});

test('a client named in access requests cannot be deleted, so the audit trail stays', function () {
    requestAccess($this);

    $this->actingAs($this->admin)->from(route('clients.edit', $this->client))->delete(route('clients.destroy', $this->client))
        ->assertRedirect(route('clients.edit', $this->client))->assertSessionHas('error');
    expect(Client::find($this->client->id))->not->toBeNull();
    $this->get(route('clients.edit', $this->client))->assertSee('kept for the audit trail, so it cannot be deleted');

    // Without access requests, a client can still be deleted.
    $unused = Client::factory()->create();
    $this->actingAs($this->admin)->delete(route('clients.destroy', $unused))->assertSessionHas('success');
    expect(Client::find($unused->id))->toBeNull();
});

// Each entry records the status the request has after that action, as the expiry job does.
test('each access log entry records the status after its action', function () {
    $statuses = fn (AccessRequest $access) => Activity::where('log_name', 'access')->where('subject_id', $access->id)->oldest('id')
        ->get()->map(fn ($a) => [$a->description, $a->properties['status']])->all();
    $summary = ['work_performed' => 'Checked logs', 'actions_taken' => 'None', 'outcome' => 'no_action'];

    requestAccess($this);
    $closed = AccessRequest::latest('id')->first();
    decide($this, $closed, ['decision' => 'approve', 'approved_minutes' => 60]);
    $this->actingAs($this->tech)->post(route('access.start', $closed));
    $this->post(route('access.close', $closed), $summary)->assertSessionHasNoErrors();
    expect($statuses($closed))->toBe([
        ['Access requested', 'pending'], ['Approved for 60 minutes', 'approved'], ['Session started', 'active'], ['Session closed with work summary', 'closed'],
    ]);

    requestAccess($this);
    $rejected = AccessRequest::latest('id')->first();
    decide($this, $rejected, ['decision' => 'reject', 'decision_note' => 'Use the test server']);
    expect($statuses($rejected))->toBe([['Access requested', 'pending'], ['Rejected', 'rejected']]);

    requestAccess($this);
    $cancelled = AccessRequest::latest('id')->first();
    $this->actingAs($this->tech)->post(route('access.cancel', $cancelled))->assertSessionHas('success');
    expect($statuses($cancelled))->toBe([['Access requested', 'pending'], ['Request cancelled', 'cancelled']]);

    // A revoked session keeps that status when its summary is written afterwards.
    requestAccess($this);
    $revoked = AccessRequest::latest('id')->first();
    decide($this, $revoked, ['decision' => 'approve', 'approved_minutes' => 60]);
    $this->actingAs($this->tech)->post(route('access.start', $revoked));
    $this->actingAs($this->admin)->post(route('access.revoke', $revoked), ['end_reason' => 'Security concern', 'password' => 'password'])->assertSessionHasNoErrors();
    $this->actingAs($this->tech)->post(route('access.close', $revoked), $summary)->assertSessionHasNoErrors();
    expect($statuses($revoked))->toBe([
        ['Access requested', 'pending'], ['Approved for 60 minutes', 'approved'], ['Session started', 'active'],
        ['Access revoked: Security concern', 'revoked'], ['Work summary recorded', 'revoked'],
    ]);
});
