<?php

use App\Mail\BackupsAtRisk;
use App\Models\BackupTarget;
use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use App\Models\VaultCredential;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->client = Client::factory()->create();
    $this->tech = User::factory()->create(['role' => 'technical']);
});

function storeCredential($test, array $overrides = [])
{
    return $test->post(route('vault.store'), $overrides + [
        'client_id' => $test->client->id, 'label' => 'Server administrator', 'kind' => 'server',
        'username' => 'administrator', 'host' => '10.0.0.5', 'secret' => 'S3cret-Pass!',
    ]);
}

test('secrets are stored encrypted and never appear in lists, JSON or the client page', function () {
    $this->actingAs($this->tech);
    storeCredential($this)->assertSessionHasNoErrors();

    $credential = VaultCredential::sole();
    expect($credential->getRawOriginal('secret'))->not->toContain('S3cret-Pass!')
        ->and($credential->secret)->toBe('S3cret-Pass!')
        ->and($credential->toArray())->not->toHaveKey('secret')
        ->and($credential->toJson())->not->toContain('S3cret-Pass!');

    $this->get(route('vault.index'))->assertOk()->assertSee('Server administrator')->assertDontSee('S3cret-Pass!');
    $this->get(route('clients.show', $this->client))->assertOk()->assertDontSee('S3cret-Pass!');
});

test('revealing a secret needs the permission and a recent password check, and is logged', function () {
    $this->actingAs($this->tech);
    storeCredential($this);
    $credential = VaultCredential::sole();

    $this->get(route('vault.reveal', $credential))->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('vault.reveal', $credential))
        ->assertOk()->assertSee('S3cret-Pass!', false)
        ->assertHeader('Cache-Control', 'no-store, private');

    $log = Activity::where('log_name', 'vault')->where('description', 'Credential revealed')->sole();
    expect($log->causer_id)->toBe($this->tech->id)
        ->and($log->subject_id)->toBe($credential->id)
        ->and($log->properties['ip'])->not->toBeNull()
        ->and($credential->fresh()->last_revealed_at)->not->toBeNull();

    // A custom role with the masked list only cannot reveal or change anything.
    config(['permissions.roles.listonly' => ['label' => 'List only', 'permissions' => ['credentials.view']]]);
    $this->actingAs(User::factory()->create(['role' => 'listonly']))->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('vault.index'))->assertOk()->assertDontSee(route('vault.reveal', $credential));
    $this->get(route('vault.reveal', $credential))->assertForbidden();
    $this->get(route('vault.edit', $credential))->assertForbidden();

    // Sales, support and read-only users have no vault access at all.
    foreach (['staff', 'viewer', 'support'] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get(route('vault.index'))->assertForbidden();
    }
});

test('changing and deleting credentials is logged, and an empty secret keeps the old one', function () {
    $this->actingAs($this->tech);
    storeCredential($this);
    $credential = VaultCredential::sole();
    $changedAt = $credential->secret_changed_at;

    $this->travel(1)->minutes();
    $this->put(route('vault.update', $credential), ['client_id' => $this->client->id, 'label' => 'Server admin', 'kind' => 'server', 'secret' => ''])
        ->assertSessionHasNoErrors();
    expect($credential->fresh()->secret)->toBe('S3cret-Pass!')
        ->and($credential->fresh()->secret_changed_at->equalTo($changedAt))->toBeTrue();

    $this->put(route('vault.update', $credential), ['client_id' => $this->client->id, 'label' => 'Server admin', 'kind' => 'server', 'secret' => 'New-Pass-2'])
        ->assertSessionHasNoErrors();
    expect($credential->fresh()->secret)->toBe('New-Pass-2');

    $this->delete(route('vault.destroy', $credential));
    expect(VaultCredential::count())->toBe(0);

    expect(Activity::where('log_name', 'vault')->pluck('description')->all())->toBe([
        'Credential created', 'Credential details changed', 'Credential changed (new secret)', 'Credential deleted',
    ]);
    // The log never holds the secret itself.
    expect(Activity::where('log_name', 'vault')->get()->toJson())->not->toContain('Pass');
});

test('a credential cannot be linked to another client\'s installation', function () {
    $other = Installation::create(['client_id' => Client::factory()->create()->id, 'name' => 'Other', 'instance_id' => 'hm-x', 'status' => 'active']);
    $this->actingAs($this->tech);
    storeCredential($this, ['installation_id' => $other->id])->assertSessionHasErrors('installation_id');
});

test('backup health: failed, out of date, not configured and OK', function () {
    Carbon::setTestNow('2027-01-10 12:00:00');
    config(['backups.grace_hours' => 12]);
    $target = BackupTarget::create(['client_id' => $this->client->id, 'name' => 'Nightly', 'type' => 'nas', 'expected_every_hours' => 24]);

    expect($target->health())->toBe('unknown');

    $target->record('successful', null, null, 'manual', $this->tech);
    expect($target->health())->toBe('ok')->and($target->last_success_at->toDateTimeString())->toBe('2027-01-10 12:00:00');

    Carbon::setTestNow('2027-01-11 23:00:00'); // 35h later: still inside 24h + 12h
    expect($target->fresh()->health())->toBe('ok');
    Carbon::setTestNow('2027-01-12 01:00:00'); // 37h later
    expect($target->fresh()->health())->toBe('outdated');

    // A failure does not erase the last success.
    $target->record('failed', null, 'Disk full', 'manual', $this->tech);
    expect($target->fresh()->health())->toBe('failed')
        ->and($target->fresh()->last_success_at->toDateTimeString())->toBe('2027-01-10 12:00:00')
        ->and($target->checks()->count())->toBe(2);

    $target->record('not_configured', null, null, 'manual', $this->tech);
    expect($target->fresh()->health())->toBe('not_configured');
    Carbon::setTestNow();
});

test('staff record results and follow-ups, and the list shows coverage and overdue items', function () {
    Carbon::setTestNow('2027-01-10 12:00:00');
    $this->actingAs($this->tech);
    $this->post(route('backups.store'), [
        'client_id' => $this->client->id, 'name' => 'Nightly dump', 'type' => 'local', 'expected_every_hours' => 24, 'status' => 'pending',
    ])->assertSessionHasNoErrors();
    $target = BackupTarget::sole();

    $this->post(route('backups.record', $target), ['status' => 'failed', 'note' => 'Disk full'])->assertSessionHasNoErrors();
    $this->post(route('backups.followups.store', $target), ['action' => 'Replace disk', 'assigned_user_id' => $this->tech->id, 'due_date' => '2027-01-09'])->assertSessionHasNoErrors();
    $this->post(route('backups.followups.store', $target), ['action' => 'Nope', 'assigned_user_id' => User::factory()->create(['role' => 'viewer'])->id])
        ->assertSessionHasErrors('assigned_user_id');

    Client::factory()->create(); // a client with no backup recorded

    $this->get(route('backups.index'))->assertOk()
        ->assertSeeText('1 backup tracked · 1 needs attention · 1 client with no backup recorded · 1 overdue follow-up')
        ->assertViewHas('views', fn ($views) => $views['ok'][1] === 0 && $views['at_risk'][1] === 1);
    $this->get(route('backups.show', $target))->assertOk()->assertSee('Disk full')->assertSee('overdue');

    $followup = $target->followups()->sole();
    $this->post(route('backup-followups.resolve', $followup), ['resolution_note' => 'Disk replaced'])->assertSessionHasNoErrors();
    expect($followup->fresh()->resolved_at)->not->toBeNull();

    $this->post(route('backups.record', $target), ['status' => 'successful'])->assertSessionHasNoErrors();
    $this->get(route('backups.index', ['show' => 'at_risk']))->assertRedirect(route('backups.index', ['view' => 'at_risk']));
    $this->get(route('backups.index', ['view' => 'at_risk']))->assertOk()->assertDontSee('Nightly dump');

    // Support can look but not change.
    $support = User::factory()->create(['role' => 'support']);
    $this->actingAs($support)->get(route('backups.show', $target))->assertOk()->assertDontSee('Record a result');
    $this->post(route('backups.record', $target), ['status' => 'failed'])->assertForbidden();
    Carbon::setTestNow();
});

test('an installation can report its own backup results through the API', function () {
    $installation = Installation::create(['client_id' => $this->client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active']);
    $key = $installation->issueApiKey();

    $this->withToken($key)->postJson('/api/v1/backups', ['name' => 'Nightly', 'type' => 'nas', 'status' => 'successful', 'last_success_at' => now()->subHour()->toIso8601String()])
        ->assertCreated()->assertJsonPath('health', 'ok');
    $this->withToken($key)->postJson('/api/v1/backups', ['name' => 'Nightly', 'status' => 'failed', 'note' => 'NAS offline'])
        ->assertOk()->assertJsonPath('health', 'failed');
    $this->withToken($key)->postJson('/api/v1/backups', ['name' => 'Nightly', 'status' => 'great'])->assertStatus(422);

    $target = BackupTarget::sole();
    expect($target->client_id)->toBe($this->client->id)
        ->and($target->checks()->pluck('source')->unique()->all())->toBe(['api']);
});

test('the daily report emails backups that need attention', function () {
    config(['backups.notify' => ['it@jct.test']]);
    Mail::fake();
    $target = BackupTarget::create(['client_id' => $this->client->id, 'name' => 'Nightly', 'type' => 'nas', 'expected_every_hours' => 24]);
    $target->record('successful', null, null, 'manual', null);

    $this->artisan('backups:report')->expectsOutput('Backups at risk: 0')->assertSuccessful();
    Mail::assertNothingSent();

    $target->record('failed', null, null, 'manual', null);
    $this->artisan('backups:report')->assertSuccessful();
    Mail::assertSent(BackupsAtRisk::class, fn ($m) => $m->hasTo('it@jct.test') && $m->targets->count() === 1);
});

test('installation server profile is saved and the screens render', function () {
    $this->actingAs($this->tech);
    $installation = Installation::create(['client_id' => $this->client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active']);
    $this->put(route('installations.update', $installation), [
        'client_id' => $this->client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active',
        'environment' => 'production', 'hosting' => 'on_premise', 'operating_system' => 'Windows Server 2022', 'ram_gb' => 32,
        'tailscale_name' => 'clinic-main',
    ])->assertSessionHasNoErrors();

    $this->get(route('installations.show', $installation))->assertOk()->assertSee('Windows Server 2022')->assertSee('32 GB')->assertSee('clinic-main');
    $this->get(route('vault.create', ['client_id' => $this->client->id]))->assertOk();
    $this->get(route('backups.create'))->assertOk();
    $this->get(route('backups.index'))->assertOk();
});

test('backup times sent with a UTC offset are stored as the same moment', function () {
    Carbon::setTestNow('2027-01-10 22:00:00'); // app time is UTC
    config(['backups.grace_hours' => 12]);
    $installation = Installation::create(['client_id' => $this->client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active']);
    $key = $installation->issueApiKey();
    $report = fn (array $data) => $this->withToken($key)->postJson('/api/v1/backups', $data + ['status' => 'successful']);

    $report(['name' => 'Nightly', 'last_success_at' => '2027-01-10T14:00:00+02:00'])
        ->assertCreated()->assertJsonPath('last_success_at', '2027-01-10T12:00:00+00:00');
    $report(['name' => 'Nightly', 'last_success_at' => '2027-01-10T09:00:00-05:00'])
        ->assertOk()->assertJsonPath('last_success_at', '2027-01-10T14:00:00+00:00');
    expect(BackupTarget::sole()->checks()->first()->last_success_at->toDateTimeString())->toBe('2027-01-10 14:00:00');

    // Read as wall-clock time this looks 23 hours old; it ran 37 hours ago, past 24h + 12h grace.
    $report(['name' => 'Offsite', 'last_success_at' => '2027-01-09T23:00:00+14:00'])
        ->assertCreated()->assertJsonPath('health', 'outdated')->assertJsonPath('last_success_at', '2027-01-09T09:00:00+00:00');

    // "Not in the future" is judged on the moment, not the wall clock.
    $report(['name' => 'Offsite', 'last_success_at' => '2027-01-10T20:00:00-05:00'])->assertStatus(422)->assertJsonValidationErrors('last_success_at');
    $report(['name' => 'Offsite', 'last_success_at' => '2027-01-11T08:00:00+14:00'])->assertOk()->assertJsonPath('health', 'ok')
        ->assertJsonPath('last_success_at', '2027-01-10T18:00:00+00:00');
    Carbon::setTestNow();
});

test('a backup time entered by staff with a UTC offset is stored as the same moment', function () {
    Carbon::setTestNow('2027-01-10 22:00:00');
    $this->actingAs($this->tech);
    $target = BackupTarget::create(['client_id' => $this->client->id, 'name' => 'Nightly', 'type' => 'nas', 'expected_every_hours' => 24]);

    $this->post(route('backups.record', $target), ['status' => 'successful', 'last_success_at' => '2027-01-10T08:00'])->assertSessionHasNoErrors();
    expect($target->fresh()->last_success_at->toDateTimeString())->toBe('2027-01-10 08:00:00');

    $this->post(route('backups.record', $target), ['status' => 'successful', 'last_success_at' => '2027-01-10T14:00:00+02:00'])->assertSessionHasNoErrors();
    expect($target->fresh()->last_success_at->toDateTimeString())->toBe('2027-01-10 12:00:00');
    Carbon::setTestNow();
});

test('a vault form that fails validation does not keep the secret in the session', function () {
    $this->actingAs($this->tech);
    storeCredential($this, ['label' => ''])->assertSessionHasErrors('label');

    expect(session()->getOldInput('secret'))->toBeNull()
        ->and(session()->getOldInput('username'))->toBe('administrator')
        ->and(json_encode(session()->all()))->not->toContain('S3cret-Pass!');
});

test('two reports for a new backup sent at the same time make one backup record', function () {
    $installation = Installation::create(['client_id' => $this->client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active']);
    $key = $installation->issueApiKey();

    // The other report stores the record after this one looked for it and before it inserts.
    $done = false;
    DB::beforeStartingTransaction(function () use (&$done, $installation) {
        if (! $done) {
            $done = true;
            DB::table('backup_targets')->insert([
                'client_id' => $this->client->id, 'installation_id' => $installation->id, 'name' => 'Nightly', 'type' => 'nas',
                'expected_every_hours' => 24, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    $this->withToken($key)->postJson('/api/v1/backups', ['name' => 'Nightly', 'status' => 'successful'])
        ->assertOk()->assertJsonPath('health', 'ok');
    expect(BackupTarget::count())->toBe(1)->and(BackupTarget::sole()->checks()->count())->toBe(1);
});

test('backup names are unique per installation, and capacity fits the column', function () {
    $this->actingAs($this->tech);
    $installation = Installation::create(['client_id' => $this->client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active']);
    $form = ['client_id' => $this->client->id, 'name' => 'Nightly', 'type' => 'nas', 'expected_every_hours' => 24, 'status' => 'pending'];

    $this->post(route('backups.store'), $form + ['installation_id' => $installation->id])->assertSessionHasNoErrors();
    $this->post(route('backups.store'), $form + ['installation_id' => $installation->id])->assertSessionHasErrors('name');
    $target = BackupTarget::sole();
    $this->put(route('backups.update', $target), $form + ['installation_id' => $installation->id, 'location' => 'Rack 2'])->assertSessionHasNoErrors();

    // Without an installation the same name is fine, e.g. for another client.
    $this->post(route('backups.store'), $form)->assertSessionHasNoErrors();
    $this->post(route('backups.store'), $form)->assertSessionHasNoErrors();
    expect(BackupTarget::count())->toBe(3);

    $this->put(route('backups.update', $target), $form + ['installation_id' => $installation->id, 'capacity_gb' => 4294967296])->assertSessionHasErrors('capacity_gb');
    $this->put(route('backups.update', $target), $form + ['installation_id' => $installation->id, 'capacity_gb' => 4294967295])->assertSessionHasNoErrors();
    expect($target->fresh()->capacity_gb)->toBe(4294967295);
});
