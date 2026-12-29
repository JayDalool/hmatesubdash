<?php

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Chart;
use App\Support\Overview;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Today is Monday 15 March 2027 in every test here.
beforeEach(function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
    $this->client = Client::factory()->create(['name' => 'Bright Smile Clinic']);
});

afterEach(fn () => Carbon::setTestNow());

function dashTicket(Client $client, string $subject, string $priority, string $created, string $status = 'new'): Ticket
{
    $ticket = new Ticket(['client_id' => $client->id, 'source' => 'manual', 'subject' => $subject, 'priority' => $priority, 'status' => $status]);
    $ticket->forceFill(['number' => Ticket::nextNumber(), 'client_id' => $client->id, 'created_at' => $created])->save();

    return $ticket;
}

function dashContract(Client $client, float $value, string $due, float $paid = 0): Contract
{
    $contract = new Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => $value, 'currency' => 'USD']);
    $contract->number = Contract::nextNumber();
    $contract->save();
    $contract->instalments()->create(['due_date' => $due, 'amount' => $value]);
    if ($paid) {
        Payment::create(['client_id' => $client->id, 'contract_id' => $contract->id, 'amount' => $paid, 'paid_at' => '2027-01-02']);
    }

    return $contract;
}

function dashBackup(Client $client, string $name, string $status, ?string $lastSuccess): BackupTarget
{
    $target = BackupTarget::create(['client_id' => $client->id, 'name' => $name, 'type' => 'nas', 'expected_every_hours' => 24]);
    $target->record($status, $lastSuccess ? Carbon::parse($lastSuccess) : null, null, 'manual', null);

    return $target;
}

function dashAccess(Client $client, string $created): AccessRequest
{
    $tech = User::factory()->role('technical')->create();
    $access = new AccessRequest(['client_id' => $client->id, 'environment' => 'production', 'reason' => 'Check printer', 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id]);
    $access->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id, 'status' => 'pending', 'created_at' => $created])->save();

    return $access;
}

// One of each "needs attention" kind, and things that must not show up.
function dashAttentionData(Client $client): void
{
    dashTicket($client, 'Server down', 'critical', '2027-03-15 09:30:00');           // within its 1-hour target
    dashTicket($client, 'Reports slow', 'high', '2027-03-13 09:00:00', 'in_progress'); // 49 hours: past its 24-hour target
    dashTicket($client, 'New logo please', 'low', '2027-03-15 09:00:00');           // within target
    dashContract($client, 1000, '2027-03-01');
    dashContract($client, 500, '2027-03-01', 500);                                   // paid up
    ClientProductSubscription::factory()->for($client)->create(['term' => 'annual', 'end_date' => '2027-03-14', 'price' => 120]);
    ClientProductSubscription::factory()->for($client)->create(['term' => 'annual', 'end_date' => '2027-04-14']);
    ClientProductSubscription::factory()->for($client)->create(['term' => 'annual', 'end_date' => '2027-12-01']);  // active
    ClientProductSubscription::factory()->for($client)->create(['term' => 'monthly', 'end_date' => '2027-04-04']); // monthly: active until 7 days before
    ClientProductSubscription::factory()->for($client)->create(['term' => 'annual', 'end_date' => '2027-01-01', 'status' => 'cancelled']);
    dashBackup($client, 'Cloud copy', 'failed', null);
    dashBackup($client, 'Weekly NAS', 'successful', '2027-03-10 10:00:00');
    dashBackup($client, 'Nightly DB', 'successful', '2027-03-15 09:00:00');
    (new Lead(['company_name' => 'Pearl Dental', 'expected_value' => 2000, 'next_follow_up_on' => '2027-03-14']))->save();
    (new Lead(['company_name' => 'Later Dental', 'next_follow_up_on' => '2027-03-20']))->save();
    dashAccess($client, '2027-03-15 09:30:00');
}

test('payments are summed per calendar month for the last twelve months, zero months included', function () {
    Payment::create(['client_id' => $this->client->id, 'amount' => 100, 'paid_at' => '2026-03-31', 'currency' => 'USD']); // before the window
    Payment::create(['client_id' => $this->client->id, 'amount' => 10, 'paid_at' => '2026-04-01', 'currency' => 'USD']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 5, 'paid_at' => '2026-04-30', 'currency' => 'USD']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 7, 'paid_at' => '2026-05-01', 'currency' => 'USD']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 30, 'paid_at' => '2027-02-10']); // no currency: the Settings one
    Payment::create(['client_id' => $this->client->id, 'amount' => 20, 'paid_at' => '2027-03-31', 'currency' => 'USD']); // later this month
    Payment::create(['client_id' => $this->client->id, 'amount' => 1000, 'paid_at' => '2027-04-01', 'currency' => 'USD']); // after it
    Payment::create(['client_id' => $this->client->id, 'amount' => 50, 'paid_at' => '2027-03-02', 'currency' => 'EUR']);

    $payments = Overview::payments();
    $months = collect($payments['by_month']);

    expect($months)->toHaveCount(12)
        ->and($months->map(fn ($m) => $m['month']->format('Y-m'))->first())->toBe('2026-04')
        ->and($months->map(fn ($m) => $m['month']->format('Y-m'))->last())->toBe('2027-03')
        ->and($months->pluck('amount')->all())->toBe([15.0, 7.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 30.0, 20.0])
        ->and($payments['currency'])->toBe('USD')
        ->and($payments['other_currencies'])->toBe(['EUR'])
        ->and($payments['this_month'])->toBe(['EUR' => 50.0, 'USD' => 20.0])
        ->and($payments['last_month'])->toBe(['USD' => 30.0]);
});

test('the payments chart follows the Settings currency', function () {
    \App\Support\Settings::put(['currency' => 'JOD']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 40, 'paid_at' => '2027-03-01']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 9, 'paid_at' => '2027-03-01', 'currency' => 'USD']);

    $payments = Overview::payments();
    expect(end($payments['by_month'])['amount'])->toBe(40.0)
        ->and($payments['other_currencies'])->toBe(['USD']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertSee('Last 12 months, JOD · 40.00 in total')
        ->assertSee('Payments in USD are not in this chart');
});

test('renewal value is summed per month by current end date, from today to the end of the sixth month', function () {
    $make = fn (string $end, float $price, string $status = 'active') => ClientProductSubscription::factory()->for($this->client)
        ->create(['term' => 'annual', 'end_date' => $end, 'price' => $price, 'status' => $status]);
    $make('2027-03-14', 1);        // yesterday: expired, not due
    $make('2027-03-15', 10);       // today
    $make('2027-03-31', 5);
    $make('2027-05-10', 3, 'expired'); // a stale stored status: the date decides
    $make('2027-05-10', 500, 'suspended');
    $make('2027-05-10', 600, 'cancelled');
    $make('2027-05-10', 700, 'terminated');
    $make('2027-08-31', 20);       // last day of the sixth month
    $make('2027-09-01', 1000);     // outside

    $months = Overview::renewalMonths(ClientProductSubscription::query());

    expect(array_map(fn ($m) => $m['month']->format('M Y'), $months))->toBe(['Mar 2027', 'Apr 2027', 'May 2027', 'Jun 2027', 'Jul 2027', 'Aug 2027'])
        ->and(array_column($months, 'value'))->toBe([15.0, 0.0, 3.0, 0.0, 0.0, 20.0])
        ->and(array_column($months, 'subscriptions'))->toBe([2, 0, 1, 0, 0, 1]);

    $this->actingAs(User::factory()->create());
    $renewals = Overview::for(auth()->user())['subscriptions']['renewals'];
    expect($renewals->map(fn ($s) => $s->end_date->toDateString())->all())->toBe(['2027-03-15', '2027-03-31', '2027-05-10', '2027-08-31'])
        ->and($renewals->first()->relationLoaded('client'))->toBeTrue();
});

test('the product filter narrows the renewals and the subscription rows in needs attention', function () {
    $lab = Product::create(['name' => 'Lab Link', 'code' => 'LAB', 'is_active' => true]);
    ClientProductSubscription::factory()->for($this->client)->create(['term' => 'annual', 'end_date' => '2027-04-01', 'price' => 100]);
    ClientProductSubscription::factory()->for($this->client)->create(['term' => 'annual', 'end_date' => '2027-04-02', 'price' => 7, 'product_id' => $lab->id, 'subscription_plan_id' => null]);

    $user = User::factory()->create();
    $one = Overview::for($user, $lab->id);
    expect(array_sum(array_column($one['subscriptions']['renewal_months'], 'value')))->toBe(7.0)
        ->and(collect($one['attention']['items'])->pluck('title')->all())->toBe(['Lab Link annual license ends 2 Apr'])
        ->and($one['attention']['total'])->toBe(1)
        ->and(Overview::for($user)['attention']['total'])->toBe(2);
});

test('needs attention lists the most urgent first, at most eight, and counts the rest', function () {
    dashAttentionData($this->client);
    // A second expired subscription that ended earlier: the latest expiry comes first.
    ClientProductSubscription::factory()->for($this->client)->create(['term' => 'annual', 'end_date' => '2027-02-01']);

    $attention = Overview::for(User::factory()->create())['attention'];

    expect(array_column($attention['items'], 'kind'))->toBe([
        'ticket_critical', 'contract_overdue', 'subscription_expired', 'subscription_expired',
        'backup_failed', 'access_waiting', 'backup_outdated', 'ticket_past_target',
    ])
        ->and($attention['total'])->toBe(10) // the eight shown, the expiring subscription and the lead follow-up
        ->and($attention['items'][2]['title'])->toContain('ended 14 Mar')
        ->and($attention['items'][3]['title'])->toContain('ended 1 Feb')
        ->and(array_column($attention['items'], 'severity'))->each->toBeIn(['critical', 'serious', 'warning', 'info'])
        ->and($attention['items'][0])->toMatchArray([
            'label' => 'Critical', 'title' => 'Server down', 'action' => 'Open',
            'meta' => 'Ticket ' . Ticket::where('subject', 'Server down')->value('number') . ' · Bright Smile Clinic · new, unassigned',
        ])
        ->and($attention['items'][1])->toMatchArray(['label' => 'Overdue', 'title' => '1,000.00 USD not paid', 'action' => 'Record payment'])
        ->and($attention['items'][4])->toMatchArray(['label' => 'Backup failed', 'title' => 'Cloud copy', 'meta' => 'Bright Smile Clinic · no good copy recorded'])
        ->and($attention['items'][6])->toMatchArray(['label' => 'Out of date', 'meta' => 'Bright Smile Clinic · last good copy 10 Mar'])
        ->and($attention['items'][7])->toMatchArray(['label' => 'Past target', 'title' => 'Reports slow']);
});

test('needs attention shows each area only to roles that may see it', function () {
    dashAttentionData($this->client);
    $kinds = fn (string $role) => array_column(Overview::for(User::factory()->role($role)->create())['attention']['items'], 'kind');

    expect($kinds('viewer'))->toBe(['subscription_expired', 'subscription_expiring'])
        ->and($kinds('support'))->toBe(['ticket_critical', 'subscription_expired', 'backup_failed', 'access_waiting', 'backup_outdated', 'ticket_past_target', 'subscription_expiring'])
        ->and($kinds('technical'))->toBe($kinds('support'))
        ->and($kinds('staff'))->toBe(['ticket_critical', 'contract_overdue', 'subscription_expired', 'ticket_past_target', 'subscription_expiring', 'lead_follow_up']);

    // Actions follow what the user may do there.
    $support = collect(Overview::for(User::factory()->role('support')->create())['attention']['items'])->keyBy('kind');
    $staff = collect(Overview::for(User::factory()->role('staff')->create())['attention']['items'])->keyBy('kind');
    expect($support['subscription_expired']['action'])->toBe('Open')
        ->and($support['subscription_expired']['url'])->toContain('tab=product-licenses')
        ->and($support['access_waiting']['action'])->toBe('Open')
        ->and($staff['subscription_expired']['action'])->toBe('Renew')
        ->and($staff['contract_overdue']['action'])->toBe('Record payment')
        ->and(collect(Overview::for(User::factory()->create())['attention']['items'])->firstWhere('kind', 'access_waiting')['action'])->toBe('Review');

    $viewer = Overview::for(User::factory()->role('viewer')->create());
    expect($viewer)->not->toHaveKeys(['commercial', 'payments', 'tickets', 'backups', 'leads', 'access'])
        ->and($viewer['attention']['total'])->toBe(2);
});

test('the overview runs the same number of queries however many records there are', function () {
    $admin = User::factory()->create();
    $count = function () use ($admin) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Overview::for($admin);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $count(); // settings are loaded once per request
    dashAttentionData($this->client);
    dashSession($this->client, 'expired');
    $before = $count();

    $other = Client::factory()->create();
    $other->branches()->create(['name' => 'North']);
    foreach (range(1, 5) as $i) {
        dashAttentionData($other);
        dashSession($other, 'revoked');
    }

    expect($count())->toBe($before)->and($before)->toBeLessThan(45);
});

test('the chart axis uses clean steps', function () {
    $ticks = fn (float $max) => array_map(fn ($i) => Chart::compact(Chart::axis($max)[0] * $i), range(0, Chart::TICKS));

    expect($ticks(17988))->toBe(['0', '5K', '10K', '15K', '20K'])
        ->and($ticks(2499))->toBe(['0', '1K', '2K', '3K', '4K'])
        ->and($ticks(3))->toBe(['0', '1', '2', '3', '4'])
        ->and($ticks(9))->toBe(['0', '5', '10', '15', '20'])
        ->and($ticks(90))->toBe(['0', '25', '50', '75', '100'])
        ->and(Chart::axis(0))->toBe([0, 0])
        ->and(Chart::compact(2499))->toBe('2.5K')
        ->and(Chart::compact(999_960))->toBe('1M')
        ->and(Chart::percent(5, 20))->toBe(25.0);
});

test('the dashboard shows each section only to roles that may see it', function () {
    dashAttentionData($this->client);
    Payment::create(['client_id' => $this->client->id, 'amount' => 321.5, 'paid_at' => '2027-03-03', 'currency' => 'USD']);
    $headings = ['Payments received', 'Subscriptions by status', 'Needs attention', 'Renewals due', 'Support tickets', 'Sales pipeline', 'Backups and live access'];
    $see = fn ($response, array $shown) => collect($headings)->each(fn ($h) => in_array($h, $shown, true)
        ? $response->assertSee(">{$h}</h2>", false)
        : $response->assertDontSee(">{$h}</h2>", false));

    $admin = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertSee('Money owed')->assertSee('1,000.00')->assertSee('Received in March')->assertSee('321.50')
        ->assertSee('Open tickets')->assertSee('Server down')->assertSee('Cloud copy')
        ->assertSee('Add client');
    $see($admin, $headings);

    $viewer = $this->actingAs(User::factory()->role('viewer')->create())->get(route('dashboard'))->assertOk()
        ->assertSee('Active subscriptions')
        ->assertDontSee('Money owed')->assertDontSee('1,000.00')->assertDontSee('321.50')->assertDontSee('Received in')
        ->assertDontSee('Open tickets')->assertDontSee('Server down')->assertDontSee('Cloud copy')->assertDontSee('Pearl Dental')
        ->assertDontSee('Add client');
    $see($viewer, ['Subscriptions by status', 'Needs attention', 'Renewals due']);

    $support = $this->actingAs(User::factory()->role('support')->create())->get(route('dashboard'))->assertOk()
        ->assertSee('Open tickets')->assertSee('Server down')->assertSee('Cloud copy')->assertSee('1 waiting')
        ->assertDontSee('Money owed')->assertDontSee('1,000.00')->assertDontSee('321.50')->assertDontSee('Record payment')
        ->assertDontSee('Pearl Dental');
    $see($support, ['Subscriptions by status', 'Needs attention', 'Renewals due', 'Support tickets', 'Backups and live access']);

    $technical = $this->actingAs(User::factory()->role('technical')->create())->get(route('dashboard'))->assertOk()
        ->assertDontSee('Money owed')->assertDontSee('1,000.00')->assertDontSee('Pearl Dental');
    $see($technical, ['Subscriptions by status', 'Needs attention', 'Renewals due', 'Support tickets', 'Backups and live access']);

    $staff = $this->actingAs(User::factory()->role('staff')->create())->get(route('dashboard'))->assertOk()
        ->assertSee('Money owed')->assertSee('1,000.00')->assertSee('321.50')->assertSee('Record payment')->assertSee('Add client')
        ->assertSee('Follow up with Pearl Dental')
        ->assertDontSee('Cloud copy')->assertDontSee('Weekly NAS');
    $see($staff, ['Payments received', 'Subscriptions by status', 'Needs attention', 'Renewals due', 'Support tickets', 'Sales pipeline']);
});

test('the dashboard tiles, charts and tables show the figures', function () {
    dashAttentionData($this->client);
    Payment::create(['client_id' => $this->client->id, 'amount' => 17988, 'paid_at' => '2026-06-10', 'currency' => 'USD']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 250, 'paid_at' => '2027-02-10', 'currency' => 'USD']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertSee('Monday 15 March 2027')
        // tiles: 5 subscriptions (the cancelled one included), 2 of them active
        ->assertSee('of 5</span>', false)->assertSee('1 expiring')->assertSee('1 expired')
        ->assertSee('1,000.00 overdue')->assertSee('2 open contracts')
        ->assertSee('February: 250.00 USD')
        ->assertSee('1 critical')->assertSee('1 past target')
        // payments chart: clean ticks, labels on the highest and current month, a table with all twelve
        ->assertSee('Last 12 months, USD')->assertSee('>20K<', false)->assertSee('>18K<', false)
        ->assertSee('aria-label="Jun 2026: 17,988.00 USD"', false)
        ->assertSee('aria-label="Mar 2027 (to date): 0.00 USD"', false)
        ->assertSeeInOrder(['<table', 'Apr 2026', 'Mar 2027 (to date)', '</table>'], false)
        // renewals
        ->assertSee('Next 6 months, by current end date · USD at current price')
        ->assertSee('Apr 2027 · 2 subscriptions')
        // status, tickets, pipeline, backups
        ->assertSeeInOrder(['>Subscriptions by status</h2>', 'Active', 'Expiring', 'Expired', 'Suspended', 'Cancelled', 'Terminated', 'Total'], false)
        ->assertSee('3 open · 0 resolved this month')
        ->assertSee('0 won this month')->assertSee('2 open leads')
        ->assertSee('3 backups tracked · 2 need attention')->assertSee('0 sessions live')->assertSee('1 waiting');
});

test('names on the dashboard are escaped, in the list and in the tooltips', function () {
    dashTicket($this->client, '<script>alert(1)</script>', 'critical', '2027-03-15 08:00:00');
    Lead::forceCreate(['company_name' => 'Evil <b>Co</b>', 'stage' => 'new', 'currency' => 'USD', 'expected_value' => 5, 'next_follow_up_on' => '2027-03-15']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('Evil <b>Co</b>', false);
});

test('the dashboard no longer lists clients, searches them or offers to delete them', function () {
    Client::factory()->create(['name' => 'Hidden Harbour Clinic', 'db_host' => 'db-host-marker.internal']);

    $this->actingAs(User::factory()->create())->get(route('dashboard', ['q' => 'Hidden']))->assertOk()
        ->assertDontSee('Hidden Harbour Clinic')->assertDontSee('db-host-marker.internal')
        ->assertDontSee('placeholder="Search clients..."', false)->assertDontSee(route('clients.destroy', Client::where('name', 'Hidden Harbour Clinic')->value('id')));
});

function dashSession(Client $client, string $status, ?string $summary = null): AccessRequest
{
    $access = dashAccess($client, '2027-03-14 08:00:00');
    $access->forceFill([
        'status' => $status, 'started_at' => '2027-03-14 09:00:00', 'work_performed' => $summary,
        'ended_at' => $status === 'active' ? null : '2027-03-14 10:00:00',
    ])->save();

    return $access;
}

test('a session that ended without a work summary needs attention; one in progress does not', function () {
    $owed = dashSession($this->client, 'expired');
    dashSession($this->client, 'revoked', 'Restarted the print spooler');
    dashSession($this->client, 'active');
    $items = fn (User $user) => collect(Overview::for($user)['attention']['items'])->where('kind', 'access_summary')->values();

    expect($items($owed->technician))->toHaveCount(1)
        ->and($items($owed->technician)[0])->toMatchArray([
            'title' => 'Live access to Bright Smile Clinic ended without a work summary',
            'url' => route('access.show', $owed), 'action' => 'Write summary', 'severity' => 'warning',
        ])
        ->and($items($owed->technician)[0]['meta'])->toContain("Request {$owed->number}")->toContain('Expired 1 day ago')
        ->and($items(User::factory()->role('support')->create())[0]['action'])->toBe('Open')
        ->and(Overview::for($owed->technician)['access']['summaries_owed'])->toBe(1)
        ->and($items(User::factory()->role('staff')->create()))->toBeEmpty();

    $this->actingAs($owed->technician)->get(route('dashboard'))->assertOk()
        ->assertSee('Summary owed')->assertSee('Write summary');
});

test('the pipeline total names its currency when it is not the Settings one', function () {
    Lead::forceCreate(['company_name' => 'Euro Dental', 'stage' => 'new', 'currency' => 'EUR', 'expected_value' => 500, 'next_follow_up_on' => '2027-04-01']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertSee('Expected value by stage, USD')
        ->assertSee('tabular-nums">500.00 EUR</span>', false);
});

test('the backups card counts overdue follow-ups', function () {
    $target = dashBackup($this->client, 'Nightly NAS', 'failed', null);
    $target->followups()->create(['action' => 'Replace the disk', 'due_date' => '2027-03-10']);
    $target->followups()->create(['action' => 'Check the next run', 'due_date' => '2027-03-20']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSee('1 follow-up overdue');
});

test('chart bars are not tab stops; columns are read as images and bar rows as one line', function () {
    Payment::create(['client_id' => $this->client->id, 'amount' => 250, 'paid_at' => '2027-03-02', 'currency' => 'USD']);
    dashTicket($this->client, 'Printer offline', 'medium', '2027-03-15 08:00:00');
    Lead::forceCreate(['company_name' => 'North Dental', 'stage' => 'new', 'currency' => 'USD', 'expected_value' => 500, 'next_follow_up_on' => '2027-04-01']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
        ->assertDontSee('tabindex', false)
        ->assertSee('role="img" aria-label="Mar 2027 (to date): 250.00 USD"', false)
        // the lead count per stage is only in the hover tip and this line
        ->assertSee('<span class="sr-only">New · 1 lead · USD: ', false);
});
