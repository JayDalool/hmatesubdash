<?php

use App\Mail\SubscriptionEndingReminder;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contact;
use App\Models\ReminderLog;
use App\Models\User;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    Carbon::setTestNow('2026-12-28 08:00:00');
    // Most tests here cover the customer emails, so they are switched on; the default (JCT's own
    // address only) is tested at the end.
    config(['reminders.days_before_end' => [30, 14, 3], 'reminders.recipients' => null, 'reminders.email_customers' => true]);
});

afterEach(fn () => Carbon::setTestNow());

function clientWithContact(string $email = 'billing@clinic.test'): Client
{
    $client = Client::factory()->create();
    $client->contacts()->create(['name' => 'Billing', 'email' => $email]);

    return $client;
}

test('each reminder day is emailed once, and a rerun sends nothing new', function () {
    $client = clientWithContact();
    $subscription = ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-01-27']); // 30 days

    $this->artisan('reminders:send')->assertSuccessful();
    $this->artisan('reminders:send')->assertSuccessful();

    Mail::assertSent(SubscriptionEndingReminder::class, 1);
    Mail::assertSent(SubscriptionEndingReminder::class, fn ($mail) => $mail->hasTo('billing@clinic.test') && $mail->daysLeft === 30);
    expect(ReminderLog::where('remindable_id', $subscription->id)->pluck('kind')->all())->toBe(['ends_in_30']);

    Carbon::setTestNow('2027-01-13 08:00:00'); // 14 days left
    $this->artisan('reminders:send');
    Carbon::setTestNow('2027-01-24 08:00:00'); // 3 days left
    $this->artisan('reminders:send');
    Carbon::setTestNow('2027-01-25 08:00:00'); // 2 days left: 3-day reminder already sent
    $this->artisan('reminders:send');

    Mail::assertSent(SubscriptionEndingReminder::class, 3);
    expect(ReminderLog::where('remindable_id', $subscription->id)->orderBy('id')->pluck('kind')->all())
        ->toBe(['ends_in_30', 'ends_in_14', 'ends_in_3']);
});

test('a subscription renewed in place is reminded again before its new end date', function () {
    $client = clientWithContact();
    $subscription = ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-01-27']);
    $this->artisan('reminders:send');

    $subscription->update(['end_date' => '2028-01-27']); // renewed on the same row
    Carbon::setTestNow('2027-12-28 08:00:00'); // 30 days before the new end
    $this->artisan('reminders:send')->assertSuccessful();

    Mail::assertSent(SubscriptionEndingReminder::class, 2);
    expect(ReminderLog::orderBy('id')->get()->map(fn ($log) => $log->end_date->toDateString())->all())
        ->toBe(['2027-01-27', '2028-01-27']);
});

test('two subscriptions to one product that start together are both reminded', function () {
    $client = clientWithContact();
    $short = ClientProductSubscription::factory()->for($client)->create(['start_date' => '2026-12-01', 'end_date' => '2027-01-27']);
    ClientProductSubscription::factory()->for($client)->create(['product_id' => $short->product_id, 'start_date' => '2026-12-01', 'end_date' => '2027-12-01']);

    $this->artisan('reminders:send');

    expect(ReminderLog::where('remindable_id', $short->id)->count())->toBe(1);
});

test('a failed send is reported and does not stop the reminders after it', function () {
    $bad = clientWithContact('bad@clinic.test');
    ClientProductSubscription::factory()->for($bad)->create(['end_date' => '2027-01-27']);
    $good = clientWithContact('good@clinic.test');
    $goodSubscription = ClientProductSubscription::factory()->for($good)->create(['end_date' => '2027-01-27']);

    $fake = Mail::getFacadeRoot();
    Mail::swap(new class($fake) {
        public function __construct(private $fake) {}

        public function to($users)
        {
            if (collect($users)->contains('bad@clinic.test')) {
                return new class {
                    public function bcc($users) { return $this; }

                    public function send($mailable) { throw new RuntimeException('550 mailbox unavailable'); }
                };
            }

            return $this->fake->to($users);
        }

        public function __call($method, $arguments) { return $this->fake->{$method}(...$arguments); }
    });

    $this->artisan('reminders:send')->assertFailed();

    $fake->assertSent(SubscriptionEndingReminder::class, fn ($mail) => $mail->hasTo('good@clinic.test'));
    expect(ReminderLog::pluck('remindable_id')->all())->toBe([$goodSubscription->id]);
});

test('a missed day sends only the nearest reminder still ahead', function () {
    $client = clientWithContact();
    ClientProductSubscription::factory()->for($client)->create(['end_date' => '2026-12-30']); // added 2 days before the end

    $this->artisan('reminders:send');

    Mail::assertSent(SubscriptionEndingReminder::class, 1);
    expect(ReminderLog::sole()->kind)->toBe('ends_in_3');
});

test('suspended, renewed, far-off and ended subscriptions get no reminder', function () {
    $client = clientWithContact();
    ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-01-05', 'status' => 'suspended']);
    ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-06-01']);
    ClientProductSubscription::factory()->for($client)->create(['end_date' => '2026-12-27']);

    // Renewed as a new row that runs past the old one.
    $renewedClient = clientWithContact('renewed@clinic.test');
    $old = ClientProductSubscription::factory()->for($renewedClient)->create(['start_date' => '2026-01-05', 'end_date' => '2027-01-05']);
    ClientProductSubscription::factory()->for($renewedClient)->create(['product_id' => $old->product_id, 'start_date' => '2027-01-05', 'end_date' => '2028-01-05']);

    $this->artisan('reminders:send')->assertSuccessful();

    Mail::assertNothingSent();
    expect(ReminderLog::count())->toBe(0);
});

test('branch subscriptions go to branch contacts, falling back to the client contacts', function () {
    $client = clientWithContact('head-office@clinic.test');
    $north = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $south = Branch::create(['client_id' => $client->id, 'name' => 'South']);
    $client->contacts()->create(['branch_id' => $north->id, 'name' => 'North desk', 'email' => 'north@clinic.test']);
    ClientProductSubscription::factory()->for($client)->create(['branch_id' => $north->id, 'end_date' => '2027-01-05']);
    ClientProductSubscription::factory()->for($client)->create(['branch_id' => $south->id, 'end_date' => '2027-01-05']);

    $this->artisan('reminders:send');

    Mail::assertSent(SubscriptionEndingReminder::class, fn ($mail) => $mail->hasTo('north@clinic.test') && ! $mail->hasTo('head-office@clinic.test'));
    Mail::assertSent(SubscriptionEndingReminder::class, fn ($mail) => $mail->subscription->branch_id === $south->id && $mail->hasTo('head-office@clinic.test'));
});

test('no contact email means no send and no log, so it is retried once a contact is added', function () {
    $client = Client::factory()->create();
    ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-01-05']);

    $this->artisan('reminders:send')->expectsOutputToContain('no customer contact with an email')->assertSuccessful();
    Mail::assertNothingSent();

    $client->contacts()->create(['name' => 'Billing', 'email' => 'late@clinic.test']);
    $this->artisan('reminders:send');
    Mail::assertSent(SubscriptionEndingReminder::class, 1);
});

test('dry run lists reminders without sending or recording them, and the copy address is bcc', function () {
    $client = clientWithContact();
    ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-01-05']);

    $this->artisan('reminders:send --dry-run')->expectsOutputToContain('Would send ends_in_14')->assertSuccessful();
    Mail::assertNothingSent();
    expect(ReminderLog::count())->toBe(0);

    config(['reminders.recipients' => 'accounts@jct.test']);
    $this->artisan('reminders:send');
    Mail::assertSent(SubscriptionEndingReminder::class, fn ($mail) => $mail->hasTo('billing@clinic.test') && $mail->hasBcc('accounts@jct.test') && $mail->forCustomer);
});

test('by default reminders go only to the address on the Settings page', function () {
    config(['reminders.email_customers' => false, 'reminders.recipients' => 'from-env@jct.test']);
    $client = clientWithContact();
    ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-01-27']); // 30 days

    Settings::put(['reminders.recipients' => 'manager@jct.test', 'reminders.days' => '30, 7', 'reminders.email_customers' => '0']);
    $this->artisan('reminders:send')->assertSuccessful();

    Mail::assertSent(SubscriptionEndingReminder::class, fn ($mail) => $mail->hasTo('manager@jct.test')
        && ! $mail->hasTo('billing@clinic.test') && ! $mail->hasTo('from-env@jct.test') && ! $mail->forCustomer
        && str_contains($mail->envelope()->subject, $mail->subscription->client->name));
    Mail::assertSent(SubscriptionEndingReminder::class, 1);

    // The days come from Settings too: 14 days left is not a reminder day any more, 7 is.
    Carbon::setTestNow('2027-01-13 08:00:00');
    $this->artisan('reminders:send');
    Mail::assertSent(SubscriptionEndingReminder::class, 1);
    Carbon::setTestNow('2027-01-20 08:00:00');
    $this->artisan('reminders:send');
    Mail::assertSent(SubscriptionEndingReminder::class, 2);

    // No address set and customers off: nothing is sent and the run says why.
    Settings::put(['reminders.recipients' => '']);
    ClientProductSubscription::factory()->for(clientWithContact('other@clinic.test'))->create(['end_date' => '2027-01-21']);
    $this->artisan('reminders:send')->expectsOutputToContain('No reminder address set on the Settings page');
});

test('admins change settings, every address is checked, and changes are logged', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin);

    $this->get(route('settings.edit'))->assertOk()->assertSee('Send reminders to');

    $this->put(route('settings.update'), ['currency' => 'usd', 'reminder_recipients' => 'manager@jct.test, nope', 'reminder_days' => '30, 7'])
        ->assertSessionHasErrors('reminder_recipients');
    $this->put(route('settings.update'), ['currency' => 'usd', 'reminder_recipients' => 'manager@jct.test', 'reminder_days' => 'soon'])
        ->assertSessionHasErrors('reminder_days');

    $this->put(route('settings.update'), [
        'currency' => 'jod', 'reminder_recipients' => ' manager@jct.test , accounts@jct.test', 'reminder_days' => '7, 30, 7',
        'remind_customers' => '1', 'ticket_notify' => 'support@jct.test', 'backup_notify' => '',
    ])->assertSessionHasNoErrors();

    expect(Settings::currency())->toBe('JOD')
        ->and(Settings::reminderRecipients())->toBe(['manager@jct.test', 'accounts@jct.test'])
        ->and(Settings::reminderDays())->toBe([30, 7])
        ->and(Settings::remindCustomers())->toBeTrue()
        ->and(Settings::ticketNotify())->toBe(['support@jct.test'])
        ->and(Settings::backupNotify())->toBe([]);

    $log = \Spatie\Activitylog\Models\Activity::where('log_name', 'settings')->sole();
    expect($log->causer_id)->toBe($admin->id)->and($log->properties['new']['currency'])->toBe('JOD');

    foreach (['staff', 'technical', 'support', 'viewer'] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get(route('settings.edit'))->assertForbidden();
    }
});

test('the reminder email renders and the scheduler runs the command daily', function () {
    $client = clientWithContact();
    $subscription = ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-01-05', 'price' => 499]);

    $html = (new SubscriptionEndingReminder($subscription->load('product', 'plan'), 8))->render();
    expect($html)->toContain($client->name)->toContain('499.00')->toContain('5 January 2027');

    $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command);
    expect($events->contains(fn ($c) => str_contains($c, 'reminders:send')))->toBeTrue();
});

test('sent reminders are listed on the client history tab', function () {
    $this->actingAs(\App\Models\User::factory()->create());
    $client = clientWithContact();
    ClientProductSubscription::factory()->for($client)->create(['end_date' => '2027-01-05']);
    $this->artisan('reminders:send');

    $this->get(route('clients.show', $client))->assertOk()
        ->assertSee('Reminders sent')
        ->assertSee('Ends in 14 days')
        ->assertSee('billing@clinic.test');
});
