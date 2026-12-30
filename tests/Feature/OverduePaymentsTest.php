<?php

use App\Mail\PaymentsOverdue;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Payment;
use App\Models\User;
use App\Support\Overview;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Carbon::setTestNow('2027-01-10 10:00:00');
    Mail::fake();
    config(['commercial.overdue_notify' => ['accounts@example.com']]);
});

afterEach(fn () => Carbon::setTestNow());

// $instalments: [due date, amount, description, invoice reference]; $paid: one payment of that total.
function overdueContract(Client $client, array $instalments, float $paid = 0, array $attributes = []): Contract
{
    $contract = new Contract($attributes + [
        'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2026-11-01',
        'start_date' => '2026-11-01', 'value' => collect($instalments)->sum(1), 'currency' => 'USD',
    ]);
    $contract->number = Contract::nextNumber();
    $contract->save();
    foreach ($instalments as $row) {
        $contract->instalments()->create(['due_date' => $row[0], 'amount' => $row[1], 'description' => $row[2] ?? null, 'invoice_reference' => $row[3] ?? null]);
    }
    if ($paid > 0) {
        Payment::create(['client_id' => $client->id, 'contract_id' => $contract->id, 'amount' => $paid, 'paid_at' => '2026-12-20', 'currency' => $contract->currency]);
    }

    return $contract;
}

// Today is 2027-01-10. Two instalments are overdue: the draft's setup fee and the rest of the
// active contract's second instalment.
function overdueData(): array
{
    $olive = Client::factory()->create(['name' => 'Olive Clinic']);
    $harbor = Client::factory()->create(['name' => 'Harbor Dental']);

    // 400 paid: the first instalment in full, 100 of the second. The third is due today, the fourth later.
    $active = overdueContract($olive, [['2026-12-01', 300], ['2026-12-15', 300], ['2027-01-10', 300], ['2027-02-01', 300]], 400);
    $draft = overdueContract($harbor, [['2026-11-20', 500, 'Setup fee', 'INV-1001'], ['2027-03-01', 500]], 0, ['status' => 'draft', 'currency' => 'JOD']);
    // Partly paid, not yet due.
    overdueContract($harbor, [['2027-01-20', 500]], 100);
    // Closed contracts: their unpaid instalments are not chased, as on the dashboard.
    foreach (['completed', 'cancelled', 'terminated'] as $status) {
        overdueContract($olive, [['2026-12-01', 999]], 0, ['status' => $status]);
    }

    return [$active, $draft];
}

test('the daily list holds only instalments past their due date on open contracts, oldest first, with what is still owed', function () {
    [$active, $draft] = overdueData();

    $this->artisan('payments:overdue')->expectsOutput('Overdue instalments: 2')->expectsOutput('Report emailed.')->assertSuccessful();

    Mail::assertSentCount(1);
    Mail::assertSent(PaymentsOverdue::class, function (PaymentsOverdue $mail) use ($active, $draft) {
        expect($mail->hasTo('accounts@example.com'))->toBeTrue()
            ->and($mail->instalments->map(fn ($i) => [$i->contract_id, $i->due_date->toDateString(), $i->outstanding()])->all())->toBe([
                [$draft->id, '2026-11-20', 500.0],
                [$active->id, '2026-12-15', 200.0],
            ])
            ->and($mail->totals)->toBe(['JOD' => 500.0, 'USD' => 200.0]);

        return true;
    });
});

test('the email total is the dashboard overdue figure', function () {
    overdueData();
    // An open contract with nothing overdue adds a zero for its currency on the dashboard.
    overdueContract(Client::factory()->create(), [['2027-05-01', 50]], 0, ['currency' => 'EUR']);

    $this->artisan('payments:overdue')->assertSuccessful();

    $dashboard = Overview::for(User::factory()->role('admin')->create())['commercial']['overdue'];
    Mail::assertSent(PaymentsOverdue::class, fn (PaymentsOverdue $mail) => $mail->totals === array_filter($dashboard));
    expect($dashboard)->toBe(['EUR' => 0.0, 'JOD' => 500.0, 'USD' => 200.0]);
});

test('the email lists each instalment with its contract link, the totals and the contracts list', function () {
    [$active, $draft] = overdueData();
    $this->artisan('payments:overdue');

    $mail = Mail::sent(PaymentsOverdue::class)->sole();
    $mail->assertHasSubject('Overdue payments: 2 (500.00 JOD · 200.00 USD)');
    $mail->assertSeeInOrderInHtml([
        '2 instalments on 2 contracts past the due date, oldest first.',
        'Harbor Dental', route('contracts.show', $draft), $draft->number, '(draft)', 'Setup fee · invoice INV-1001', '2026-11-20', '51', '500.00 JOD',
        'Olive Clinic', route('contracts.show', $active), $active->number, '2 of 4', '2026-12-15', '26', '200.00 USD',
        'Total overdue:', '500.00 JOD · 200.00 USD',
        route('contracts.index', ['view' => 'overdue']), 'Open overdue contracts',
    ], false);
    $mail->assertDontSeeInHtml('999.00');
});

test('the contracts and their schedules are loaded once, however many there are', function () {
    overdueData();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $this->artisan('payments:overdue')->assertSuccessful();

    $from = fn (string $table) => collect($queries)->filter(fn ($sql) => preg_match('/from [`"]?' . $table . '[`"]?(\s|$)/', $sql))->count();
    expect($from('contracts'))->toBe(1)->and($from('payment_instalments'))->toBe(1)
        ->and($from('payments'))->toBe(1)->and($from('clients'))->toBe(1);
});

test('nothing is sent when nothing is overdue or no address is set', function () {
    $client = Client::factory()->create();
    overdueContract($client, [['2026-12-01', 100], ['2027-01-10', 100], ['2027-02-01', 100]], 100);

    $this->artisan('payments:overdue')->expectsOutput('Overdue instalments: 0')->doesntExpectOutput('Report emailed.')->assertSuccessful();
    Mail::assertNothingSent();

    overdueContract($client, [['2026-12-01', 100]]);
    config(['commercial.overdue_notify' => []]);
    $this->artisan('payments:overdue')->expectsOutput('Overdue instalments: 1')->doesntExpectOutput('Report emailed.')->assertSuccessful();
    Mail::assertNothingSent();
});

test('the Settings addresses replace the .env ones once saved, even when saved empty', function () {
    overdueContract(Client::factory()->create(), [['2026-12-01', 100]]);

    Settings::put(['payments.overdue_notify' => 'finance@example.com, ledger@example.com']);
    $this->artisan('payments:overdue');
    Mail::assertSent(PaymentsOverdue::class, fn ($mail) => $mail->hasTo('finance@example.com') && $mail->hasTo('ledger@example.com') && ! $mail->hasTo('accounts@example.com'));

    Settings::put(['payments.overdue_notify' => '']);
    $this->artisan('payments:overdue')->doesntExpectOutput('Report emailed.');
    Mail::assertSentCount(1);
});

test('the Settings page shows and saves the overdue list addresses and refuses an invalid one', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    $edit = route('settings.edit');
    $field = function () use ($edit) {
        $dom = new DOMDocument;
        @$dom->loadHTML($this->get($edit)->getContent());

        return (new DOMXPath($dom))->query("//input[@id='overdue_notify'][@name='overdue_notify']")->item(0);
    };

    // Until saved, the .env addresses show.
    $this->get($edit)->assertOk()->assertSeeInOrder(['Other notifications', 'Daily list of backups needing attention', 'Daily list of overdue payments', 'Contract instalments past their due date.', 'Money']);
    expect($field()->getAttribute('value'))->toBe('accounts@example.com');

    $this->put(route('settings.update'), ['currency' => 'usd', 'reminder_days' => '30', 'overdue_notify' => ' finance@example.com , ledger@example.com, finance@example.com'])
        ->assertSessionHasNoErrors()->assertRedirect($edit);
    expect(Settings::overdueNotify())->toBe(['finance@example.com', 'ledger@example.com'])
        ->and($field()->getAttribute('value'))->toBe('finance@example.com, ledger@example.com')
        ->and(\Spatie\Activitylog\Models\Activity::where('log_name', 'settings')->latest('id')->first()->properties['new']['payments.overdue_notify'])
        ->toBe('finance@example.com, ledger@example.com');

    $this->from($edit)->put(route('settings.update'), ['currency' => 'usd', 'reminder_days' => '30', 'overdue_notify' => 'finance@example.com, nope'])
        ->assertRedirect($edit)->assertSessionHasErrors(['overdue_notify' => '"nope" is not a valid email address.']);
    $this->from($edit)->put(route('settings.update'), ['currency' => 'usd', 'reminder_days' => '30', 'overdue_notify' => str_repeat('a', 1001)])
        ->assertSessionHasErrors(['overdue_notify' => 'The overdue payment list addresses field must not be greater than 1000 characters.']);
    expect(Settings::overdueNotify())->toBe(['finance@example.com', 'ledger@example.com']);

    $this->put(route('settings.update'), ['currency' => 'usd', 'reminder_days' => '30', 'overdue_notify' => ''])->assertSessionHasNoErrors();
    expect(Settings::overdueNotify())->toBe([]);
});

test('the scheduler runs the overdue list daily at the reminder time, once', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'payments:overdue'));

    [$hour, $minute] = array_map('intval', explode(':', config('reminders.send_at')));
    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe("{$minute} {$hour} * * *")
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});
