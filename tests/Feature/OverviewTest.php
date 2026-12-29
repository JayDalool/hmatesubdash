<?php

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VaultCredential;
use Carbon\Carbon;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Carbon::setTestNow('2027-01-10 10:00:00');
    $this->client = Client::factory()->create(['name' => 'Bright Smile Clinic']);
    $this->contract = new Contract(['client_id' => $this->client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => 1000, 'currency' => 'USD']);
    $this->contract->number = Contract::nextNumber();
    $this->contract->created_at = '2027-01-01 09:00:00';
    $this->contract->save();
    $this->contract->instalments()->create(['due_date' => '2027-01-05', 'amount' => 1000]);
    Payment::create(['client_id' => $this->client->id, 'contract_id' => $this->contract->id, 'amount' => 300, 'paid_at' => '2027-01-06', 'invoice_reference' => 'INV-5501']);
    $ticket = new Ticket(['client_id' => $this->client->id, 'source' => 'manual', 'subject' => 'Printer offline', 'priority' => 'critical', 'status' => 'new']);
    $ticket->forceFill(['number' => Ticket::nextNumber(), 'client_id' => $this->client->id, 'created_at' => now()->subHours(3)])->save();
    $this->ticket = $ticket;
    $backup = BackupTarget::create(['client_id' => $this->client->id, 'name' => 'Nightly NAS', 'type' => 'nas', 'expected_every_hours' => 24]);
    $backup->record('failed', null, 'Disk full', 'manual', null);
    $lead = new Lead(['company_name' => 'Pearl Dental', 'expected_value' => 2000, 'next_follow_up_on' => '2027-01-09']);
    $lead->save();
    VaultCredential::forceCreate(['client_id' => $this->client->id, 'label' => 'Server admin', 'kind' => 'server', 'secret' => 'TopSecret-99']);
});

afterEach(fn () => Carbon::setTestNow());

test('the dashboard shows each area only to roles that may see it', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertSee('Money owed')->assertSee('700.00 overdue')
        ->assertSee('1 critical')->assertSee('1 past target')
        ->assertSee('1 backup tracked · 1 needs attention')
        ->assertSee('Follow up with Pearl Dental')
        ->assertSee('0 waiting');

    $support = User::factory()->create(['role' => 'support']);
    $this->actingAs($support)->get(route('dashboard'))->assertOk()
        ->assertSee('>Support tickets</h2>', false)->assertSee('needs attention')
        ->assertDontSee('Money owed')->assertDontSee('>Sales pipeline</h2>', false)->assertDontSee('>Payments received</h2>', false);

    $staff = User::factory()->create(['role' => 'staff']);
    $this->actingAs($staff)->get(route('dashboard'))->assertOk()
        ->assertSee('Money owed')->assertSee('>Sales pipeline</h2>', false)
        ->assertDontSee('Live access')->assertDontSee('Backups and live access');
});

test('the dashboard can be narrowed to one product', function () {
    $hmate = Product::create(['name' => 'H-Mate', 'code' => 'HM', 'is_active' => true]);
    $hr = Product::create(['name' => 'HR-Mate', 'code' => 'HR', 'is_active' => true]);
    ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $hmate->id, 'subscription_plan_id' => null, 'end_date' => '2027-01-20']);
    ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $hr->id, 'subscription_plan_id' => null, 'end_date' => '2027-06-20']);

    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $all = \App\Support\Overview::for(auth()->user());
    $one = \App\Support\Overview::for(auth()->user(), $hr->id);
    expect(array_sum($all['subscriptions']['by_status']))->toBe(2)
        ->and(array_sum($one['subscriptions']['by_status']))->toBe(1)
        ->and($all['subscriptions']['renewals'])->toHaveCount(2)
        ->and($one['subscriptions']['renewals'])->toHaveCount(1);
    $this->get(route('dashboard', ['product_id' => $hr->id]))->assertOk();
});

test('search finds records across areas, limited by role, and never searches secrets', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin);
    $this->get(route('search', ['q' => 'Bright']))->assertOk()->assertSee('Clients')->assertSee('Bright Smile Clinic');
    $this->get(route('search', ['q' => 'INV-5501']))->assertOk()->assertSee('Payments')->assertSee('Inv. INV-5501');
    $this->get(route('search', ['q' => $this->ticket->number]))->assertOk()->assertSee('Printer offline');
    $this->get(route('search', ['q' => 'Pearl']))->assertOk()->assertSee('Leads');
    $this->get(route('search', ['q' => 'Nightly']))->assertOk()->assertSee('Backups');
    $this->get(route('search', ['q' => 'TopSecret']))->assertOk()->assertSee('Nothing found');
    $this->get(route('search', ['q' => 'x']))->assertOk()->assertSee('at least 2 characters');

    $this->actingAs(User::factory()->create(['role' => 'support']));
    $this->get(route('search', ['q' => 'INV-5501']))->assertOk()->assertSee('Nothing found');
    $this->get(route('search', ['q' => 'Pearl']))->assertOk()->assertDontSee('Leads');
    $this->get(route('search', ['q' => 'Printer']))->assertOk()->assertSee('Tickets');
});

test('the customer timeline brings the areas together, newest first, limited by role', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->client->notes()->create(['note' => 'Called about renewal', 'user_id' => $admin->id]);
    $sub = ClientProductSubscription::factory()->for($this->client)->create();
    \App\Models\ClientProductSubscriptionLog::create(['client_product_subscription_id' => $sub->id, 'client_id' => $this->client->id, 'product_id' => $sub->product_id,
        'changed_by_user_id' => $admin->id, 'action' => 'suspend', 'note' => 'Unpaid invoice']);
    $this->actingAs($admin)->get(route('clients.timeline', $this->client))->assertOk()
        ->assertSeeInOrder(['Called about renewal', 'Printer offline', 'Payment 300.00 USD', 'Contract ' . $this->contract->number])
        ->assertSee('Backup Nightly NAS: Failed')->assertSee('Unpaid invoice');
    $this->get(route('clients.timeline', [$this->client, 'type' => 'payment']))->assertOk()->assertSee('Payment 300.00')->assertDontSee('Printer offline');
    $this->get(route('clients.show', $this->client))->assertSee(route('clients.timeline', $this->client));

    $this->actingAs(User::factory()->create(['role' => 'support']))->get(route('clients.timeline', $this->client))->assertOk()
        ->assertSee('Printer offline')->assertDontSee('Payment 300.00')->assertDontSee('Contract ' . $this->contract->number);
});

test('reports respect permissions and export CSV safely', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin);
    $this->get(route('reports.index'))->assertOk()->assertSee('Contract balances')->assertSee('Live access log');
    $this->get(route('reports.show', 'balances'))->assertOk()->assertSee($this->contract->number)->assertSee('700.00');
    $this->get(route('reports.show', ['payments', 'from' => '2027-01-01', 'to' => '2027-01-31']))->assertOk()->assertSee('INV-5501');
    Payment::create(['client_id' => $this->client->id, 'amount' => 90, 'paid_at' => '2026-12-20', 'invoice_reference' => 'INV-4400']);
    $this->get(route('reports.show', ['payments', 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()
        ->assertSee('INV-4400')->assertDontSee('INV-5501');

    // A formula-looking value is neutralised in the CSV.
    Payment::create(['client_id' => $this->client->id, 'amount' => 1, 'paid_at' => '2027-01-07', 'reference' => '=HYPERLINK("x")']);
    $csv = $this->get(route('reports.show', ['payments', 'format' => 'csv']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF" . 'Date,Client')
        ->toContain('INV-5501')->toContain("'=HYPERLINK")
        ->not->toContain('TopSecret');
    expect(Activity::where('log_name', 'reports')->sole()->properties['report'])->toBe('payments');

    foreach (['tickets', 'backups', 'leads', 'access', 'subscriptions', 'renewals'] as $report) {
        $this->get(route('reports.show', $report))->assertOk();
        $this->get(route('reports.show', [$report, 'format' => 'csv']))->assertOk();
    }
    $this->get(route('reports.show', 'nope'))->assertNotFound();

    $support = User::factory()->create(['role' => 'support']);
    $this->actingAs($support)->get(route('reports.index'))->assertOk()->assertSee('Support tickets')->assertDontSee('Contract balances');
    $this->get(route('reports.show', ['balances', 'format' => 'csv']))->assertForbidden();
    $this->get(route('reports.show', 'leads'))->assertForbidden();
});

test('won this month counts leads won this month, not won leads edited this month', function () {
    $earlier = new Lead(['company_name' => 'Won in December']);
    $earlier->forceFill(['stage' => 'won', 'won_at' => '2026-12-20 10:00:00'])->save();
    $now = new Lead(['company_name' => 'Won in January']);
    $now->forceFill(['stage' => 'won', 'won_at' => '2027-01-03 10:00:00'])->save();

    $this->actingAs(User::factory()->create(['role' => 'admin']));
    expect(\App\Support\Overview::for(auth()->user())['leads']['won_this_month'])->toBe(1);
});

test('payments received are totalled per currency: the contract\'s, or the Settings currency without one', function () {
    \App\Support\Settings::put(['currency' => 'JOD']);
    $eur = new Contract(['client_id' => $this->client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => 500, 'currency' => 'EUR']);
    $eur->number = Contract::nextNumber();
    $eur->save();
    Payment::create(['client_id' => $this->client->id, 'contract_id' => $eur->id, 'amount' => 200, 'paid_at' => '2027-01-08']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 50, 'paid_at' => '2027-01-09']);
    Payment::create(['client_id' => $this->client->id, 'contract_id' => $eur->id, 'amount' => 80, 'paid_at' => '2026-12-15']);

    $this->actingAs(User::factory()->create(['role' => 'admin']));
    expect(\App\Support\Overview::for(auth()->user())['payments']['this_month'])->toBe(['EUR' => 200.0, 'JOD' => 50.0, 'USD' => 300.0]);
    $this->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['Received in January', '200.00', 'EUR', '50.00', 'JOD', '300.00', 'USD', 'December: 80.00 EUR']);
});

test('subscription figures keep their meaning without loading every subscription', function () {
    $hmate = Product::create(['name' => 'H-Mate', 'code' => 'HM', 'is_active' => true]);
    $basic = SubscriptionPlan::create(['product_id' => $hmate->id, 'name' => 'Basic', 'price' => 1, 'duration_days' => 30]);
    $branch = $this->client->branches()->create(['name' => 'Downtown']);
    // Annual: the 90-day expiring window (monthly has its own 7-day one, tested with the status rule).
    $make = fn (array $a) => ClientProductSubscription::factory()->for($this->client)->create($a + ['product_id' => $hmate->id, 'subscription_plan_id' => $basic->id, 'term' => 'annual']);
    // Today is 2027-01-10: either side of today, of 30 days (renewals) and of 90 days (expiring).
    foreach (['2027-01-09', '2027-01-10', '2027-02-09', '2027-02-10', '2027-04-10', '2027-04-11', null] as $end) {
        $make(['end_date' => $end]);
    }
    $make(['end_date' => '2027-01-15', 'status' => 'suspended']);
    $make(['end_date' => '2027-01-12', 'subscription_plan_id' => null]);
    foreach (range(20, 28) as $day) {
        $make(['end_date' => "2027-01-{$day}", 'branch_id' => $branch->id]);
    }

    $loaded = 0;
    ClientProductSubscription::retrieved(function () use (&$loaded) {
        $loaded++;
    });
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $subscriptions = \App\Support\Overview::for(auth()->user())['subscriptions'];

    // Only the rows shown: 5 renewals, and for needs attention at most 8 expired (there are 2) and 8 expiring.
    expect($loaded)->toBe(15)
        ->and($subscriptions['by_status'])->toEqualCanonicalizing(['expired' => 2, 'expiring' => 14, 'active' => 1, 'suspended' => 1])
        ->and($subscriptions['renewals']->map(fn ($s) => $s->end_date->toDateString())->all())
        ->toBe(['2027-01-10', '2027-01-12', '2027-01-20', '2027-01-21', '2027-01-22'])
        ->and($subscriptions['renewals'][2]->relationLoaded('branch'))->toBeTrue();

    $this->get(route('dashboard'))->assertOk()
        ->assertSee('of 18</span>', false)->assertSee('14 expiring')->assertSee('2 expired')
        ->assertSee('Bright Smile Clinic · Downtown');
});

test('counts of one read in the singular', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('dashboard'))->assertOk()
        ->assertSee('1 open contract</span>', false)->assertDontSee('1 open contracts')
        ->assertSee('1 open lead</span>', false)->assertSee('1 backup tracked · 1 needs attention')
        ->assertSee('0 sessions live')->assertSee('1 critical</span>', false);
    $this->get(route('reports.show', 'balances'))->assertOk()->assertSee('1 row')->assertDontSee('1 rows');
});

test('the pipeline value on the dashboard is totalled per lead currency', function () {
    \App\Support\Settings::put(['currency' => 'EUR']);
    (new Lead(['company_name' => 'Euro Dental', 'expected_value' => 500]))->save();

    $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('dashboard'))->assertOk()
        ->assertSee('500.00 EUR · 2,000.00 USD')->assertSee('Leads in USD are only in the total.');
    $csv = $this->get(route('reports.show', ['leads', 'format' => 'csv']))->streamedContent();
    expect($csv)->toContain('"Pearl Dental",,New,,2000.00,USD,')->toContain('"Euro Dental",,New,,500.00,EUR,');
});

test('ticket and access reports use the labels the screens show', function () {
    $this->ticket->forceFill(['status' => 'in_progress'])->save();
    $hmate = new Ticket(['client_id' => $this->client->id, 'source' => 'hmate', 'subject' => 'Sync stopped', 'priority' => 'high', 'status' => 'pending_customer']);
    $hmate->forceFill(['number' => Ticket::nextNumber(), 'client_id' => $this->client->id])->save();
    $tech = User::factory()->create(['role' => 'technical']);
    $access = new AccessRequest(['client_id' => $this->client->id, 'environment' => 'training', 'reason' => 'Check printer', 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id]);
    $access->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id])->save();

    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $tickets = $this->get(route('reports.show', ['tickets', 'format' => 'csv']))->streamedContent();
    expect($tickets)->toContain('"Printer offline",Staff,Critical,"In Progress",')
        ->toContain('"Sync stopped",H-Mate,High,"Pending Customer",');
    $this->get(route('reports.show', 'tickets'))->assertSee('H-Mate')->assertDontSee('>hmate<', false);

    $log = $this->get(route('reports.show', ['access', 'format' => 'csv']))->streamedContent();
    expect($log)->toContain('Training')->not->toContain(',training,');

    ClientProductSubscription::factory()->for($this->client)->create(['term' => 'annual']);
    expect($this->get(route('reports.show', ['subscriptions', 'format' => 'csv']))->streamedContent())->toContain(',Annual,');
});

test('the menu lists pages by permission, in groups, with profile and logout in the user menu', function () {
    $viewer = User::factory()->role('viewer')->create();
    $labels = fn () => array_column(\App\Support\Navigation::items(), 'label');

    $this->actingAs($viewer);
    expect($labels())->toContain('Clients', 'Reports')->not->toContain('Users', 'Settings', 'Credential Vault', 'Profile');
    // A group the viewer has nothing in is left out.
    expect(array_keys(\App\Support\Navigation::groups()))->not->toContain('Technical');

    $this->actingAs(User::factory()->create());
    expect($labels())->toContain('Users', 'Settings', 'Credential Vault');
    expect(array_keys(\App\Support\Navigation::groups()))->toBe(['Overview', 'Customers', 'Sales', 'Support', 'Technical', 'Admin']);

    // One menu: the sidebar, opened as a drawer from the top bar on narrow screens. Profile and
    // logout are in the user menu.
    $this->actingAs($viewer)->get(route('clients.index'))->assertOk()
        ->assertSee('id="app-menu"', false)->assertSee('aria-controls="app-menu"', false)
        ->assertSee(route('profile.edit'), false)->assertSee(route('logout'), false)
        ->assertSee('aria-current="page"', false)
        ->assertDontSee(route('users.index'), false);
});

test('prices and payments show the Settings currency, not a dollar sign', function () {
    \App\Support\Settings::put(['currency' => 'JOD']);
    $client = Client::factory()->create(['name' => 'Currency Clinic']);
    ClientProductSubscription::factory()->for($client)->create(['price' => 25, 'end_date' => today()->addYear()]);
    Payment::create(['client_id' => $client->id, 'amount' => 40, 'paid_at' => today()]);

    $this->actingAs(User::factory()->create());
    // License prices are on the licenses list (the clients list no longer shows one license's price).
    $this->get(route('licenses.index'))->assertSeeText('25.00 JOD')->assertDontSee('$25');
    $this->get(route('clients.show', $client))->assertSee('40.00 JOD')->assertDontSee('$40');
});
