<?php

use App\Mail\PaymentsOverdue;
use App\Models\BackupTarget;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Installation;
use App\Models\Ticket;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\TicketWebhooks;
use Carbon\Carbon;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

// The office runs on Asia/Amman (UTC+3, set with APP_TIMEZONE); the suite runs on UTC
// (phpunit.xml). These cover the hours where the UTC date and the Amman date differ.
beforeEach(function () {
    $this->previousTimezone = date_default_timezone_get();
    // APP_TIMEZONE=Asia/Amman as config/app.php reads it, applied as Laravel's LoadConfiguration
    // does. (Booting a second app would lose the in-memory test database.)
    config(['app.timezone' => configFileWithEnv('app', 'APP_TIMEZONE', 'Asia/Amman')['timezone']]);
    date_default_timezone_set(config('app.timezone'));
    // 22:30 UTC on 10 January is 01:30 on 11 January in Amman. Given in the app zone: with a UTC
    // test "now", Carbon would read times from the database as UTC (it takes the test now's zone).
    Carbon::setTestNow(Carbon::parse('2027-01-10T22:30:00Z')->setTimezone(config('app.timezone')));
});

afterEach(function () {
    Carbon::setTestNow();
    TicketWebhooks::$resolver = null;
    config(['app.timezone' => $this->previousTimezone]);
    date_default_timezone_set($this->previousTimezone);
});

// Loads a config file as it would be with one more environment variable set.
function configFileWithEnv(string $file, string $name, string $value): array
{
    $previous = $_SERVER[$name] ?? null;
    $_SERVER[$name] = $value;
    try {
        return require base_path("config/{$file}.php");
    } finally {
        if ($previous === null) {
            unset($_SERVER[$name]);
        } else {
            $_SERVER[$name] = $previous;
        }
    }
}

test('config/app.php takes the timezone from APP_TIMEZONE', function () {
    expect(configFileWithEnv('app', 'APP_TIMEZONE', 'Asia/Amman')['timezone'])->toBe('Asia/Amman');
});

test('an APP_TIMEZONE that is not a zone name stops the app with a clear message', function (string $timezone) {
    config(['app.timezone' => $timezone]);

    expect(fn () => (new AppServiceProvider(app()))->register())->toThrow(
        RuntimeException::class,
        "APP_TIMEZONE \"{$timezone}\" is not a time zone name. Set a name such as Asia/Amman in .env (an offset such as +03:00 belongs in DB_TIMEZONE). "
        . 'If the configuration is cached, also delete bootstrap/cache/config.php: php artisan config:clear does not run while this is wrong.'
    );
})->with(['+03:00', 'Amman', 'asia/amman', '']);

test('zone names are accepted', function (string $timezone) {
    config(['app.timezone' => $timezone]);

    expect(fn () => (new AppServiceProvider(app()))->register())->not->toThrow(RuntimeException::class);
})->with(['UTC', 'Asia/Amman', 'Asia/Qatar', 'Etc/UTC']);

test('the MySQL and MariaDB connections take their time zone from DB_TIMEZONE', function () {
    $connections = configFileWithEnv('database', 'DB_TIMEZONE', '+03:00')['connections'];
    expect($connections['mysql']['timezone'])->toBe('+03:00')->and($connections['mariadb']['timezone'])->toBe('+03:00');

    // An empty DB_TIMEZONE= is unset: SET time_zone='' would fail on every connection.
    $connections = configFileWithEnv('database', 'DB_TIMEZONE', '')['connections'];
    expect($connections['mysql']['timezone'])->toBeNull()->and($connections['mariadb']['timezone'])->toBeNull();
});

test('"today" for instalments is the Amman date, not the UTC date', function () {
    Mail::fake();
    config(['commercial.overdue_notify' => ['accounts@example.com']]);
    expect(today()->toDateString())->toBe('2027-01-11');

    $client = Client::factory()->create();
    $contract = new Contract([
        'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2026-12-01',
        'start_date' => '2026-12-01', 'value' => 200, 'currency' => 'USD',
    ]);
    $contract->number = Contract::nextNumber();
    $contract->save();
    // Due on the 10th: still "today" in UTC, but yesterday in Amman.
    $yesterday = $contract->instalments()->create(['due_date' => '2027-01-10', 'amount' => 100]);
    $today = $contract->instalments()->create(['due_date' => '2027-01-11', 'amount' => 100]);

    $statuses = $contract->fresh()->schedule()->mapWithKeys(fn ($i) => [$i->id => $i->status()]);
    expect($statuses[$yesterday->id])->toBe('overdue')->and($statuses[$today->id])->toBe('due');

    $this->artisan('payments:overdue')->expectsOutput('Overdue instalments: 1')->assertSuccessful();
    Mail::assertSent(PaymentsOverdue::class, fn ($m) => $m->instalments->pluck('id')->all() === [$yesterday->id]);
});

test('API answers and webhooks send times in UTC, whatever APP_TIMEZONE is', function () {
    Http::fake(['hmate.example.test/*' => Http::response(['ok' => true], 200)]);
    Mail::fake();
    TicketWebhooks::$resolver = fn () => ['93.184.215.14'];
    $client = Client::factory()->create();
    $installation = Installation::create([
        'client_id' => $client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active',
        'webhook_url' => 'https://hmate.example.test/api/hub/webhook',
    ]);
    $key = $installation->issueApiKey();
    $installation->issueWebhookSecret();

    $this->withToken($key)->postJson('/api/v1/tickets', ['external_id' => 'HM-1', 'subject' => 'Printer', 'body' => 'Not printing'])
        ->assertCreated()->assertJsonPath('created_at', '2027-01-10T22:30:00+00:00')->assertJsonPath('updated_at', '2027-01-10T22:30:00+00:00');
    $this->withToken($key)->getJson('/api/v1/tickets/HM-1')->assertOk()->assertJsonPath('messages.0.created_at', '2027-01-10T22:30:00+00:00');

    Carbon::setTestNow(Carbon::parse('2027-01-10T22:45:00Z')->setTimezone(config('app.timezone')));
    $this->actingAs(User::factory()->create(['role' => 'support']))
        ->post(route('tickets.reply', Ticket::sole()), ['body' => 'Restart it', 'internal' => 0])->assertSessionHasNoErrors();
    Http::assertSent(fn (HttpRequest $r) => $r['message']['created_at'] === '2027-01-10T22:45:00+00:00'
        && $r['ticket']['updated_at'] === '2027-01-10T22:45:00+00:00');
});

test('a backup time from the API is read as UTC without an offset and converted with one', function () {
    $client = Client::factory()->create();
    $installation = Installation::create(['client_id' => $client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active']);
    $key = $installation->issueApiKey();
    $report = fn (string $name, string $at) => $this->withToken($key)->postJson('/api/v1/backups', ['name' => $name, 'status' => 'successful', 'last_success_at' => $at]);

    // 20:00 with no offset is 20:00 UTC (23:00 in Amman), not 20:00 in Amman.
    $report('Nightly', '2027-01-10T20:00:00')->assertCreated()->assertJsonPath('last_success_at', '2027-01-10T20:00:00+00:00');
    expect(BackupTarget::where('name', 'Nightly')->sole()->last_success_at->toIso8601String())->toBe('2027-01-10T23:00:00+03:00');

    $report('Offsite', '2027-01-10T14:00:00+02:00')->assertCreated()->assertJsonPath('last_success_at', '2027-01-10T12:00:00+00:00');

    // Now is 22:30 UTC: 23:00 without an offset is in the future (as Amman time it would be 20:00 UTC).
    $report('Weekly', '2027-01-10T23:00:00')->assertStatus(422)
        ->assertJsonValidationErrors(['last_success_at' => 'The last success at field must be a date before or equal to now.']);
    $report('Weekly', '2027-01-10T22:30:01Z')->assertStatus(422)->assertJsonValidationErrors('last_success_at');
    // Judged in whole seconds, as before_or_equal:now did: later in the current second is not the future.
    $report('Weekly', '2027-01-10T22:30:00.999999Z')->assertCreated();
    $report('Weekly', '2027-01-10T22:30:00')->assertOk();
});
