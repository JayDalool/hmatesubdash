<?php

use App\Mail\AccessDecided;
use App\Mail\AccessRequested;
use App\Models\AccessRequest;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VaultCredential;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    Carbon::setTestNow('2027-01-10 09:00:00');
    Mail::fake();
    $this->client = Client::factory()->create();
    $this->tech = User::factory()->create(['role' => 'technical', 'name' => 'Tariq Tech']);
    $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Ops Admin', 'email' => 'approver@example.test']);
});

afterEach(fn () => Carbon::setTestNow());

function requestAccess($test, array $overrides = [], ?User $as = null)
{
    return $test->actingAs($as ?? $test->tech)->post(route('access.store'), $overrides + [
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

test('the requester and the technician are emailed the approval', function () {
    $this->tech->forceFill(['email' => 'tech@example.com'])->save();
    $support = User::factory()->create(['role' => 'support', 'email' => 'requester@example.com']);
    requestAccess($this, [], $support)->assertSessionHasNoErrors();
    $access = AccessRequest::sole();

    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60])->assertSessionHas('success', 'Access approved.');

    Mail::assertSent(AccessDecided::class, 1);
    Mail::assertSent(AccessDecided::class, fn ($m) => count($m->to) === 2
        && $m->hasTo('requester@example.com') && $m->hasTo('tech@example.com') && ! $m->hasTo('approver@example.test')
        && $m->access->status === 'approved'
        && $m->hasSubject("Approved: live access A-2027-0001 (60 min) for {$this->client->name}"));
});

test('a rejection is emailed once with its reason when the requester is the technician', function () {
    requestAccess($this);
    $access = AccessRequest::sole();

    decide($this, $access, ['decision' => 'reject', 'decision_note' => 'Use the test server'])->assertSessionHas('success', 'Request rejected.');

    Mail::assertSent(AccessDecided::class, 1);
    $mail = Mail::sent(AccessDecided::class)->sole();
    expect($mail->to)->toHaveCount(1)
        ->and($mail->hasTo($this->tech->email))->toBeTrue()
        ->and($mail->hasSubject("Rejected: live access A-2027-0001 for {$this->client->name}"))->toBeTrue()
        ->and($mail->render())->toContain('Use the test server');
});

test('the decision email skips users without an email and disabled users', function () {
    $noEmail = User::factory()->create(['role' => 'support', 'email' => '']);
    requestAccess($this, [], $noEmail);
    decide($this, AccessRequest::sole(), ['decision' => 'approve', 'approved_minutes' => 60]);
    Mail::assertSent(AccessDecided::class, fn ($m) => count($m->to) === 1 && $m->hasTo($this->tech->email));

    // The technician was disabled after asking: the requester is still told.
    $support = User::factory()->create(['role' => 'support', 'email' => 'requester@example.com']);
    requestAccess($this, [], $support);
    $this->tech->forceFill(['role' => 'disabled'])->save();
    decide($this, AccessRequest::latest('id')->first(), ['decision' => 'reject', 'decision_note' => 'Not needed']);
    Mail::assertSent(AccessDecided::class, fn ($m) => $m->access->status === 'rejected' && count($m->to) === 1 && $m->hasTo('requester@example.com'));

    // The technician asked for themselves and was disabled since: nobody is left to tell.
    $this->tech->forceFill(['role' => 'technical'])->save();
    requestAccess($this);
    $this->tech->forceFill(['role' => 'disabled'])->save();
    decide($this, AccessRequest::latest('id')->first(), ['decision' => 'approve', 'approved_minutes' => 60])->assertSessionHas('success');
    Mail::assertSent(AccessDecided::class, 2);
});

test('the decision email skips users who can no longer open the request', function () {
    // The requester moved to a role without live access: the technician is still told.
    $this->tech->forceFill(['email' => 'tech@example.com'])->save();
    $support = User::factory()->create(['role' => 'support', 'email' => 'requester@example.com']);
    requestAccess($this, [], $support);
    $support->forceFill(['role' => 'staff'])->save();
    $access = AccessRequest::sole();
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60])->assertSessionHas('success');
    Mail::assertSent(AccessDecided::class, fn ($m) => count($m->to) === 1 && $m->hasTo('tech@example.com'));
    $this->actingAs($support)->get(route('access.show', $access))->assertForbidden();

    // The technician asked for themselves and has had access.view taken away: nobody is left to tell.
    requestAccess($this);
    $this->tech->forceFill(['revoked_permissions' => ['access.view']])->save();
    decide($this, AccessRequest::latest('id')->first(), ['decision' => 'reject', 'decision_note' => 'Not needed'])->assertSessionHas('success');
    Mail::assertSent(AccessDecided::class, 1);
});

test('a refused or lost decision sends no email', function () {
    // The approver is the technician.
    requestAccess($this, ['technician_user_id' => $this->admin->id], $this->admin);
    decide($this, AccessRequest::sole(), ['decision' => 'approve', 'approved_minutes' => 60])->assertForbidden();

    requestAccess($this);
    $access = AccessRequest::latest('id')->first();
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60, 'password' => 'wrong'])->assertSessionHasErrors('password');
    decide($this, $access, ['decision' => 'reject'])->assertSessionHasErrors('decision_note');
    Mail::assertNotSent(AccessDecided::class);

    // Two approvers at once: only the decision that was saved is emailed.
    $stale = $access->fresh();
    decide($this, $access, ['decision' => 'reject', 'decision_note' => 'Use the test server'], User::factory()->create(['role' => 'admin']));
    expectConflict(fn () => actOnStale($this, $this->admin, 'decide', $stale, ['decision' => 'approve', 'approved_minutes' => 60, 'password' => 'password']));
    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60])->assertStatus(409);
    Mail::assertSent(AccessDecided::class, 1);
    Mail::assertSent(AccessDecided::class, fn ($m) => $m->access->status === 'rejected');
});

test('a decision is saved and confirmed when its email cannot be sent', function () {
    Exceptions::fake();
    requestAccess($this);
    $access = AccessRequest::sole();
    Mail::shouldReceive('to')->andThrow(new TransportException('Connection refused'));

    decide($this, $access, ['decision' => 'approve', 'approved_minutes' => 60])
        ->assertRedirect(route('access.show', $access))->assertSessionHas('success', 'Access approved.');

    expect($access->fresh()->status)->toBe('approved')->and(accessLog($access))->toContain('Approved for 60 minutes');
    Exceptions::assertReported(TransportException::class);
});

test('the decision email shows the decision and no password or credential', function () {
    $this->client->update(['name' => 'Northside Clinic']);
    $branch = Branch::create(['client_id' => $this->client->id, 'name' => 'North']);
    VaultCredential::forceCreate(['client_id' => $this->client->id, 'label' => 'Server admin', 'kind' => 'server', 'secret' => 'Fake-Secret-4q7z']);
    $text = fn (string $html) => preg_replace('/\s+/', ' ', strip_tags($html));
    $noSecrets = fn (string $html) => expect($html)->not->toContain('Fake-Secret-4q7z')->not->toContain($this->admin->password)
        ->and(stripos($html, 'password'))->toBeFalse()->and(stripos($html, 'credential'))->toBeFalse();

    requestAccess($this, ['branch_id' => $branch->id]);
    $approved = AccessRequest::sole();
    decide($this, $approved, ['decision' => 'approve', 'approved_minutes' => 60, 'decision_note' => 'Read the logs only']);
    $html = Mail::sent(AccessDecided::class)->sole()->render();
    expect($text($html))->toContain('Live access A-2027-0001 approved')
        ->toContain('Ops Admin approved 60 minutes (of 120 asked) of access to Northside Clinic · North (production) for Tariq Tech.')
        ->toContain('ends at 2027-01-10 10:00.')->toContain('Tariq Tech starts the session from JCT HUB (Start session on the request)')
        ->toContain('Note: Read the logs only')
        ->and($html)->toContain(route('access.show', $approved));
    $noSecrets($html);

    requestAccess($this);
    $rejected = AccessRequest::latest('id')->first();
    decide($this, $rejected, ['decision' => 'reject', 'decision_note' => 'Use the test server']);
    $html = Mail::sent(AccessDecided::class, fn ($m) => $m->access->is($rejected))->sole()->render();
    expect($text($html))->toContain('Live access A-2027-0002 rejected')
        ->toContain('Ops Admin rejected the request for access to Northside Clinic (production).')
        ->toContain('Reason: Use the test server')->not->toContain('Start session')->not->toContain('ends at')
        ->and($html)->toContain(route('access.show', $rejected));
    $noSecrets($html);
});
