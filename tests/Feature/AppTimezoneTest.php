<?php

use App\Mail\PaymentsOverdue;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Installation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

// The office runs on Asia/Amman (UTC+3, set with APP_TIMEZONE); the suite runs on UTC
// (phpunit.xml). These cover the hours where the UTC date and the Amman date differ.
beforeEach(function () {
    $this->previousTimezone = date_default_timezone_get();
    config(['app.timezone' => 'Asia/Amman']);
    date_default_timezone_set('Asia/Amman');
    // 22:30 UTC on 10 January is 01:30 on 11 January in Amman. Given in Amman time: with a UTC
    // test "now", Carbon would read times from the database as UTC (it takes the test now's zone).
    Carbon::setTestNow(Carbon::parse('2027-01-10T22:30:00Z')->setTimezone('Asia/Amman'));
});

afterEach(function () {
    Carbon::setTestNow();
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

test('the MySQL and MariaDB connections take their time zone from DB_TIMEZONE', function () {
    $connections = configFileWithEnv('database', 'DB_TIMEZONE', '+03:00')['connections'];
    expect($connections['mysql']['timezone'])->toBe('+03:00')->and($connections['mariadb']['timezone'])->toBe('+03:00');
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

test('API times carry the Amman offset and the same instant', function () {
    Http::preventStrayRequests();
    Mail::fake();
    $client = Client::factory()->create();
    $installation = Installation::create(['client_id' => $client->id, 'name' => 'Main', 'instance_id' => 'hm-1', 'status' => 'active']);
    $key = $installation->issueApiKey();

    $ticket = $this->withToken($key)->postJson('/api/v1/tickets', ['external_id' => 'HM-1', 'subject' => 'Printer', 'body' => 'Not printing'])
        ->assertCreated()->assertJsonPath('updated_at', '2027-01-11T01:30:00+03:00')->json();
    expect(Carbon::parse($ticket['created_at'])->utc()->toIso8601String())->toBe('2027-01-10T22:30:00+00:00');

    // A time sent in UTC is converted to the same moment, not read as Amman wall-clock time.
    $this->withToken($key)->postJson('/api/v1/backups', ['name' => 'Nightly', 'status' => 'successful', 'last_success_at' => '2027-01-10T20:00:00Z'])
        ->assertCreated()->assertJsonPath('last_success_at', '2027-01-10T23:00:00+03:00');
});
