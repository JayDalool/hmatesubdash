<?php

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contract;
use App\Models\Installation;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use App\Support\ClientPage;
use App\Support\Overview;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Today is Monday 15 March 2027 in every test here.
beforeEach(function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
    \App\Support\Settings::put(['currency' => 'USD']);
    $this->client = Client::factory()->create(['name' => 'Harbor View Clinic', 'location' => 'Harbor', 'link' => 'https://harbor.example.com']);
});

afterEach(fn () => Carbon::setTestNow());

function cpUser(string $role, array $extra = []): User
{
    return User::factory()->role($role)->create($extra);
}

function cpTicket(Client $client, string $subject, string $priority, string $created, string $status = 'new', ?User $assignee = null): Ticket
{
    $ticket = new Ticket(['client_id' => $client->id, 'source' => 'manual', 'subject' => $subject, 'priority' => $priority, 'status' => $status, 'assigned_user_id' => $assignee?->id]);
    $ticket->forceFill(['number' => Ticket::nextNumber(), 'created_at' => $created])->save();

    return $ticket;
}

function cpContract(Client $client, float $value, string $due, float $paid = 0, string $currency = 'USD'): Contract
{
    $contract = new Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => $value, 'currency' => $currency]);
    $contract->number = Contract::nextNumber();
    $contract->save();
    $contract->instalments()->create(['due_date' => $due, 'amount' => $value]);
    if ($paid) {
        Payment::create(['client_id' => $client->id, 'contract_id' => $contract->id, 'amount' => $paid, 'currency' => $currency, 'paid_at' => '2027-01-02']);
    }

    return $contract;
}

function cpBackup(Client $client, string $name, string $status, ?string $lastSuccess): BackupTarget
{
    $target = BackupTarget::create(['client_id' => $client->id, 'name' => $name, 'type' => 'nas', 'expected_every_hours' => 24]);
    $target->record($status, $lastSuccess ? Carbon::parse($lastSuccess) : null, null, 'manual', null);

    return $target;
}

function cpAccess(Client $client, string $status, array $fill = []): AccessRequest
{
    $tech = User::factory()->role('technical')->create();
    $access = new AccessRequest(['client_id' => $client->id, 'environment' => 'production', 'reason' => 'Check printer', 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id]);
    $access->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id, 'status' => $status] + $fill)->save();

    return $access;
}

function cpLicense(Client $client, array $attributes = []): ClientProductSubscription
{
    return ClientProductSubscription::factory()->for($client)->create($attributes);
}

// $n of everything the page lists, so a query per row would show up as a larger query count.
function cpRichClient(int $n): Client
{
    $client = Client::factory()->create();
    $user = User::factory()->create();
    $product = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);

    for ($i = 0; $i < $n; $i++) {
        $branch = Branch::create(['client_id' => $client->id, 'name' => "Branch {$i}", 'location' => 'North']);
        $branchLicense = cpLicense($client, ['branch_id' => $branch->id, 'end_date' => '2027-04-01']);
        SubscriptionHistory::create(['client_id' => $client->id, 'branch_id' => $branch->id, 'client_product_subscription_id' => $branchLicense->id, 'plan_name' => 'PLUS', 'new_price' => 10, 'changed_by_user_id' => $user->id, 'changed_at' => now()]);

        $license = cpLicense($client, ['end_date' => '2027-03-01']);
        ClientProductSubscriptionLog::create(['client_product_subscription_id' => $license->id, 'client_id' => $client->id, 'product_id' => $license->product_id, 'changed_by_user_id' => $user->id, 'action' => 'renew', 'note' => 'Renewed']);
        SubscriptionHistory::create(['client_id' => $client->id, 'client_product_subscription_id' => $license->id, 'plan_name' => 'PLUS', 'new_price' => 10, 'changed_by_user_id' => $user->id, 'changed_at' => now()]);
        \App\Models\ReminderLog::create(['client_id' => $client->id, 'remindable_type' => $license->getMorphClass(), 'remindable_id' => $license->id, 'kind' => 'ends_in_14', 'end_date' => '2027-03-29', 'recipients' => ['billing@example.com'], 'sent_at' => now()]);

        $client->contacts()->create(['name' => "Contact {$i}", 'email' => "contact{$i}@example.com", 'branch_id' => $branch->id]);
        $client->notes()->create(['note' => "Note {$i}", 'user_id' => $user->id]);

        $contract = cpContract($client, 100, '2027-03-01', 40);
        $payment = Payment::create(['client_id' => $client->id, 'branch_id' => $branch->id, 'client_product_subscription_id' => $branchLicense->id, 'amount' => 5, 'paid_at' => '2027-03-02']);
        $payment->attachments()->create(['original_name' => "inv-{$i}.pdf", 'path' => "x/{$i}.pdf", 'mime_type' => 'application/pdf', 'size' => 10, 'uploaded_by_user_id' => $user->id]);
        $client->attachments()->create(['original_name' => "po-{$i}.pdf", 'path' => "y/{$i}.pdf", 'mime_type' => 'application/pdf', 'size' => 10, 'uploaded_by_user_id' => $user->id]);
        $quotation = new Quotation(['client_id' => $client->id, 'status' => 'sent', 'issue_date' => '2027-01-01', 'currency' => 'USD', 'tax_percent' => 0]);
        $quotation->number = Quotation::nextNumber();
        $quotation->forceFill(['created_by_user_id' => $user->id])->save();
        $quotation->items()->create(['product_id' => $product->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0]);

        cpTicket($client, "Open {$i}", 'critical', '2027-03-15 09:00:00', 'open', $user);
        cpTicket($client, "Closed {$i}", 'low', '2027-03-01 09:00:00', 'closed', $user);
        cpBackup($client, "Backup {$i}", 'failed', null);
        cpAccess($client, 'pending');
        cpAccess($client, 'active', ['started_at' => now()->subMinutes(5), 'expires_at' => now()->addHour()]);
        cpAccess($client, 'expired', ['started_at' => now()->subDays(2), 'ended_at' => now()->subDay()]);
        cpAccess($client, 'closed', ['started_at' => now()->subDays(3), 'ended_at' => now()->subDays(3), 'work_performed' => 'Done']);
        Installation::create(['client_id' => $client->id, 'name' => "Server {$i}", 'instance_id' => Str::uuid()->toString(), 'status' => 'active']);
    }

    return $client;
}

test('each role gets the tabs and sections it may see', function () {
    cpTicket($this->client, 'Printer offline', 'medium', '2027-03-15 09:00:00');
    $page = fn () => $this->get(route('clients.show', $this->client))->assertOk();
    $tabs = fn (array $expected) => fn ($p) => array_keys($p['tabs']) === $expected;

    $this->actingAs(cpUser('admin'));
    $page()->assertViewHas('page', $tabs(['overview', 'licenses', 'money', 'support', 'people', 'notes']))
        ->assertSeeInOrder(['Payments', 'Contracts and quotations', 'Tickets', 'Live access', 'Installations', 'Backups', 'Database connection']);

    $this->actingAs(cpUser('staff'));
    $page()->assertViewHas('page', $tabs(['overview', 'licenses', 'money', 'support', 'people', 'notes']))
        ->assertSee('Contracts and quotations')->assertSee('Printer offline')
        ->assertDontSee('Live access')->assertDontSee('Installations')->assertDontSee('All backups')->assertDontSee('Database connection');

    $this->actingAs(cpUser('technical'));
    $page()->assertViewHas('page', $tabs(['overview', 'licenses', 'support', 'people', 'notes']))
        ->assertSee('Printer offline')->assertSee('Live access')->assertSee('Installations')->assertSee('All backups')->assertSee('Database connection')
        ->assertDontSee('id="tab-money"', false)->assertDontSee('Contracts and quotations')->assertDontSee('Record payment');

    $this->actingAs(cpUser('support'));
    $page()->assertViewHas('page', $tabs(['overview', 'licenses', 'support', 'people', 'notes']))
        ->assertSee('Printer offline')->assertSee('Live access')->assertSee('All backups')
        ->assertDontSee('Installations')->assertDontSee('Database connection')->assertDontSee('Record payment');

    $this->actingAs(cpUser('viewer'));
    $page()->assertViewHas('page', $tabs(['overview', 'licenses', 'people', 'notes']))
        ->assertDontSee('id="tab-support"', false)->assertDontSee('Printer offline')->assertDontSee('Paid in')
        ->assertDontSee('+ Ticket')->assertDontSee(route('clients.edit', $this->client))->assertDontSee('Record payment')
        ->assertSee(route('clients.timeline', $this->client));
});

test('old tab names, in the address or from a redirect, open the tab that holds the section now', function () {
    $this->actingAs(cpUser('admin'));
    $old = [
        'info' => 'overview', 'product-licenses' => 'licenses', 'subscription' => 'licenses', 'subscription-history' => 'licenses',
        'payments' => 'money', 'commercial' => 'money', 'db' => 'support', 'branches' => 'people', 'contacts' => 'people', 'comments' => 'notes',
    ];
    foreach ($old + array_combine(array_keys(ClientPage::TABS), array_keys(ClientPage::TABS)) as $name => $tab) {
        $this->get(route('clients.show', [$this->client, 'tab' => $name]))->assertOk()->assertViewHas('tab', $tab)
            ->assertSee('aria-controls="panel-' . $tab . '"' . "\n" . '                        aria-selected="true"', false);
        $this->withSession(['tab' => $name])->get(route('clients.show', $this->client))->assertViewHas('tab', $tab);
    }

    // The address wins over the session; unknown names and arrays fall back to the overview.
    $this->withSession(['tab' => 'db'])->get(route('clients.show', [$this->client, 'tab' => 'notes']))->assertViewHas('tab', 'notes');
    $this->flushSession();
    $this->get(route('clients.show', $this->client) . '?tab=nope')->assertViewHas('tab', 'overview');
    $this->get(route('clients.show', $this->client) . '?tab[]=money')->assertOk()->assertViewHas('tab', 'overview');

    // A tab the user does not have is never opened.
    $this->actingAs(cpUser('viewer'));
    $this->get(route('clients.show', [$this->client, 'tab' => 'payments']))->assertViewHas('tab', 'overview');
    $this->withSession(['tab' => 'db'])->get(route('clients.show', $this->client))->assertViewHas('tab', 'overview');

    // DbCredentialController sends technical users back with the old name.
    $this->flushSession();
    $this->actingAs(cpUser('technical'));
    $this->put(route('clients.db.update', $this->client), ['db_host' => 'h', 'db_port' => '1', 'db_name' => 'd', 'db_username' => 'u'])
        ->assertSessionHas('tab', 'db');
    $this->get(route('clients.show', $this->client))->assertViewHas('tab', 'support');
});

test('the dashboard link to a client license lands on the licenses tab', function () {
    cpLicense($this->client, ['term' => 'annual', 'end_date' => '2027-03-10']);

    // Without subscriptions.edit the dashboard item opens the client page.
    $this->actingAs(cpUser('viewer'));
    $url = route('clients.show', $this->client) . '?tab=product-licenses';
    $this->get(route('dashboard'))->assertSee($url);
    $this->get($url)->assertOk()->assertViewHas('tab', 'licenses');
});

test('needs attention lists this client\'s items, with the dashboard\'s rules and wording', function () {
    $seed = function (Client $client, string $name) {
        cpTicket($client, "{$name} server down", 'critical', '2027-03-15 09:30:00');
        cpTicket($client, "{$name} reports slow", 'high', '2027-03-13 09:00:00', 'in_progress');
        cpTicket($client, "{$name} new logo", 'low', '2027-03-15 09:00:00');
        cpContract($client, 1000, '2027-03-01');
        cpContract($client, 500, '2027-03-01', 500);
        cpLicense($client, ['term' => 'annual', 'end_date' => '2027-03-14']);
        cpLicense($client, ['term' => 'annual', 'end_date' => '2027-12-01']);
        cpBackup($client, "{$name} cloud copy", 'failed', null);
        cpBackup($client, "{$name} nightly", 'successful', '2027-03-15 09:00:00');
        cpAccess($client, 'pending');
        cpAccess($client, 'revoked', ['started_at' => now()->subHours(3), 'ended_at' => now()->subHours(2)]);
    };
    $admin = cpUser('admin');
    $seed($this->client, 'Mine');
    // While this client is the only one, the dashboard shows the same items, in the same order and words.
    $dashboard = Overview::for($admin)['attention']['items'];
    $seed(Client::factory()->create(['name' => 'Other Clinic']), 'Theirs');

    $mine = Overview::attentionFor($admin, $this->client);
    $kinds = collect($mine['items'])->pluck('kind')->all();
    expect($kinds)->toBe(['ticket_critical', 'contract_overdue', 'subscription_expired', 'backup_failed', 'access_waiting', 'access_summary', 'ticket_past_target'])
        ->and($mine['total'])->toBe(7)
        ->and(collect($mine['items'])->pluck('title')->implode(' '))->not->toContain('Theirs')
        // The page is about this client: its name is left out of the details.
        ->and(collect($mine['items'])->pluck('meta')->implode(' '))->not->toContain('Harbor View Clinic');

    $same = fn (array $items) => collect($items)->map(fn ($i) => [$i['kind'], $i['title'], $i['url'], $i['action']])->all();
    expect($same($mine['items']))->toBe($same($dashboard));

    $this->actingAs($admin)->get(route('clients.show', $this->client))->assertOk()
        ->assertSee('Mine server down')->assertSee('Mine cloud copy')->assertDontSee('Theirs server down')->assertDontSee('Theirs cloud copy');

    // Each kind behind the dashboard's permission: staff see no backups or live access, viewers
    // only subscriptions.
    $staff = collect(Overview::attentionFor(cpUser('staff'), $this->client)['items'])->pluck('kind')->unique()->values()->all();
    expect($staff)->toBe(['ticket_critical', 'contract_overdue', 'subscription_expired', 'ticket_past_target']);
    $viewer = Overview::attentionFor(cpUser('viewer'), $this->client);
    expect(collect($viewer['items'])->pluck('kind')->all())->toBe(['subscription_expired'])->and($viewer['total'])->toBe(1);

    $quiet = Client::factory()->create();
    $this->get(route('clients.show', $quiet))->assertSee('Nothing needs attention.');
});

test('the summary tiles show this client\'s figures', function () {
    $plan = SubscriptionPlan::create(['product_id' => Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true])->id, 'name' => 'PLUS', 'price' => 10]);
    $branch = Branch::create(['client_id' => $this->client->id, 'name' => 'Westside']);
    cpLicense($this->client, ['term' => 'annual', 'end_date' => '2027-12-01', 'subscription_plan_id' => $plan->id]);
    cpLicense($this->client, ['term' => 'monthly', 'end_date' => '2027-04-09', 'branch_id' => $branch->id, 'subscription_plan_id' => $plan->id]);
    cpLicense($this->client, ['term' => 'monthly', 'end_date' => '2027-03-20']);                         // expiring
    cpLicense($this->client, ['term' => 'monthly', 'end_date' => '2027-03-16', 'status' => 'suspended']); // not renewing
    cpLicense($this->client, ['term' => 'annual', 'end_date' => '2027-01-01']);                           // expired
    Payment::create(['client_id' => $this->client->id, 'amount' => 100, 'currency' => 'USD', 'paid_at' => '2027-02-01']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 50, 'currency' => 'USD', 'paid_at' => '2027-03-01']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 30, 'currency' => 'EUR', 'paid_at' => '2027-03-02']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 999, 'currency' => 'USD', 'paid_at' => '2026-12-31']); // last year
    cpTicket($this->client, 'Down', 'critical', '2027-03-15 09:30:00');
    cpTicket($this->client, 'Slow', 'high', '2027-03-13 09:00:00', 'in_progress');
    cpTicket($this->client, 'Done', 'low', '2027-03-01 09:00:00', 'closed');
    cpBackup($this->client, 'Nightly', 'successful', '2027-03-15 09:00:00');
    cpBackup($this->client, 'Weekly', 'successful', '2027-03-01 09:00:00'); // out of date
    cpAccess($this->client, 'pending');

    $this->actingAs(cpUser('admin'));
    $response = $this->get(route('clients.show', $this->client))->assertOk();
    $licenses = $response->viewData('page')['licenses'];
    expect($licenses['active'])->toBe(2)->and($licenses['expiring'])->toBe(1)->and($licenses['expired'])->toBe(1)
        ->and($licenses['next']->end_date->toDateString())->toBe('2027-03-20');
    expect($response->viewData('page')['payments']['year'])->toBe(['EUR' => 30.0, 'USD' => 150.0]);
    $response->assertSee('2 active')->assertSee('Next renewal 20 Mar · PLUS, whole client')
        ->assertSee('1 expiring')->assertSee('1 expired')
        ->assertSee('Paid in 2027')->assertSeeInOrder(['30.00', 'EUR', '150.00', 'USD'])->assertSee('Nothing owed')
        ->assertSee('1 critical')->assertSee('1 past target')
        ->assertSee('Backup out of date')->assertSee('1 waiting for approval');

    // Money owed shows for commercial users; overdue wins over the balance.
    cpContract($this->client, 400, '2027-06-01', 100);
    $this->get(route('clients.show', $this->client))->assertSee('300.00 USD owed')->assertDontSee('Nothing owed');
    cpContract($this->client, 200, '2027-03-01');
    $this->get(route('clients.show', $this->client))->assertSee('200.00 USD overdue')->assertDontSee('300.00 USD owed');

    // Payments without contracts: the paid figure only, no owed line.
    $this->actingAs(cpUser('technical', ['granted_permissions' => ['payments.view']]));
    $this->get(route('clients.show', $this->client))->assertSee('Paid in 2027')->assertDontSee('overdue')->assertDontSee('Nothing owed');

    // Only live access: the tile is about access.
    $this->actingAs(cpUser('viewer', ['granted_permissions' => ['access.view']]));
    $this->get(route('clients.show', $this->client))->assertSee('Live access')->assertSee('1 waiting')->assertDontSee('Backup and access')->assertDontSee('Backup out of date');
});

test('database details are only on the page for users who may view them, and the password never', function () {
    $client = Client::factory()->create([
        'db_host' => 'host-marker.example.com', 'db_name' => 'name_marker_db', 'db_username' => 'user_marker',
        'db_password' => 'pw-marker-secret', 'db_port' => '4407',
    ]);

    foreach (['staff', 'support', 'viewer'] as $role) {
        $this->actingAs(cpUser($role));
        foreach (['overview', 'support', 'db'] as $tab) {
            $this->get(route('clients.show', [$client, 'tab' => $tab]))->assertOk()
                ->assertDontSee('host-marker.example.com')->assertDontSee('name_marker_db')->assertDontSee('user_marker')
                ->assertDontSee('pw-marker-secret')->assertDontSee('Database connection')->assertDontSee(route('clients.db.update', $client));
        }
    }

    $this->actingAs(cpUser('technical', ['revoked_permissions' => ['credentials.edit']]));
    $this->get(route('clients.show', $client))->assertOk()
        ->assertSee('host-marker.example.com')->assertSee('name_marker_db')->assertSee('user_marker')->assertSee('Saved (hidden)')
        ->assertDontSee('pw-marker-secret')->assertDontSee(route('clients.db.update', $client));

    $this->actingAs(cpUser('technical'));
    $this->get(route('clients.show', $client))->assertOk()->assertSee(route('clients.db.update', $client))->assertDontSee('pw-marker-secret');
});

test('the page runs the same number of queries however much the client has', function () {
    $small = cpRichClient(2);
    $large = cpRichClient(5);
    $count = function (Client $client) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('clients.show', $client))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    foreach (['admin', 'staff', 'technical', 'support', 'viewer'] as $role) {
        $this->actingAs(cpUser($role));
        $count($small); // warm up: settings and the like are cached after the first request
        expect($count($large))->toBe($count($small), "query count grows with the data for {$role}");
    }
});

test('client, contact, note and license text is escaped', function () {
    $client = Client::factory()->create(['name' => 'Clinic <script>alert(1)</script>', 'location' => '<b>Loc</b>', 'link' => 'javascript:alert(2)']);
    $client->contacts()->create(['name' => '"><img src=x onerror=alert(3)>', 'email' => 'desk@example.com', 'phone' => '<i>555</i>']);
    $client->notes()->create(['note' => "<svg onload=alert(4)>\nsecond line", 'user_id' => User::factory()->create()->id]);
    cpLicense($client, ['notes' => '<u>license note</u>']);
    Branch::create(['client_id' => $client->id, 'name' => '<em>Branch</em>']);

    $this->actingAs(cpUser('admin'));
    $this->get(route('clients.show', $client))->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)->assertSee('Clinic &lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<b>Loc</b>', false)
        ->assertDontSee('<img src=x onerror=alert(3)>', false)->assertSee('&quot;&gt;&lt;img src=x onerror=alert(3)&gt;', false)
        ->assertDontSee('<i>555</i>', false)
        ->assertDontSee('<svg onload=alert(4)>', false)->assertSee('&lt;svg onload=alert(4)&gt;', false)
        ->assertDontSee('<u>license note</u>', false)
        ->assertDontSee('<em>Branch</em>', false)
        // Only an http(s) website becomes a link.
        ->assertDontSee('href="javascript:alert(2)"', false)->assertSee('javascript:alert(2)');

    $this->get(route('clients.show', $this->client))->assertSee('href="https://harbor.example.com" target="_blank" rel="noopener noreferrer"', false);
});

test('a refused form reopens its tab and, for a new payment, the form with what was typed', function () {
    $this->actingAs(cpUser('admin'));
    $from = route('clients.show', [$this->client, 'tab' => 'money']);

    $response = $this->from($from)->followingRedirects()
        ->post(route('clients.payments.store', $this->client), ['_form' => 'payment', 'amount' => '0', 'paid_at' => '2027-03-10', 'invoice_reference' => 'INV-55'])
        ->assertOk()->assertViewHas('tab', 'money')
        ->assertSee('The amount field must be at least 0.01.')
        ->assertSee('value="INV-55"', false);
    expect($response->getContent())->toMatch('/<form id="payment-form"[^>]*x-show="paying"\s*class=/');

    // Another form's errors leave the payment form closed and empty.
    $this->from(route('clients.show', [$this->client, 'tab' => 'people']))->followingRedirects()
        ->post(route('clients.contacts.store', $this->client), ['_form' => 'contact', 'name' => '', 'email' => 'desk@example.com'])
        ->assertViewHas('tab', 'people')->assertSee('The name field is required.')->assertSee('value="desk@example.com"', false)
        ->assertSee('style="display: none"', false);

    // Without JavaScript, the header button opens the form.
    expect($this->get(route('clients.show', [$this->client, 'tab' => 'money', 'record' => 'payment']))->getContent())
        ->toMatch('/<form id="payment-form"[^>]*x-show="paying"\s*class=/');
});

test('a refused contact edit opens that contact again with what was typed', function () {
    $this->actingAs(cpUser('admin'));
    $dana = $this->client->contacts()->create(['name' => 'Dana Desk', 'phone' => '204-555-0100']);
    $lee = $this->client->contacts()->create(['name' => 'Lee Front', 'phone' => '204-555-0199']);
    $rows = function (string $html): array {
        preg_match_all('/<tbody x-data="\{ editing: (true|false) \}">(.*?)<\/tbody>/s', $html, $m, PREG_SET_ORDER);

        return collect($m)->mapWithKeys(fn ($row) => [(int) Str::betweenFirst($row[2], 'id="contact-', '"') => ['open' => $row[1] === 'true', 'html' => $row[2]]])->all();
    };

    // The phone field takes 20 characters; the form has no limit of its own.
    $html = $this->from(route('clients.show', [$this->client, 'tab' => 'people']))->followingRedirects()
        ->put(route('contacts.update', $dana), ['_form' => "contact-{$dana->id}", 'name' => 'Dana Reyes', 'email' => 'dana@example.com', 'phone' => '+1 204 555 0100 ext. 4321', 'location' => 'Front desk'])
        ->assertOk()->assertViewHas('tab', 'people')->assertSee('The phone field must not be greater than 20 characters.')
        ->getContent();
    expect($dana->fresh()->name)->toBe('Dana Desk');

    $refused = $rows($html)[$dana->id];
    expect($refused['open'])->toBeTrue()
        ->and($refused['html'])->toContain('value="Dana Reyes"', 'value="dana@example.com"', 'value="+1 204 555 0100 ext. 4321"', 'value="Front desk"')
        ->not->toContain('x-cloak');
    // The other contact and the add form keep their stored values and stay closed.
    expect($rows($html)[$lee->id]['open'])->toBeFalse()
        ->and($rows($html)[$lee->id]['html'])->toContain('value="Lee Front"', 'value="204-555-0199"', 'x-cloak')
        ->and($html)->toMatch('/<form id="contact-form"[^>]*style="display: none"/')
        ->and(Str::betweenFirst($html, 'id="contact-name"', '>'))->toContain('value=""');

    // A tampered list (name[]=x) opens the row with no value for it.
    $html = $this->from(route('clients.show', [$this->client, 'tab' => 'people']))->followingRedirects()
        ->put(route('contacts.update', $dana), ['_form' => "contact-{$dana->id}", 'name' => ['x'], 'phone' => '204-555-0111'])->assertOk()->getContent();
    expect($rows($html)[$dana->id]['open'])->toBeTrue()->and($rows($html)[$dana->id]['html'])->toContain('name="name" maxlength="255" value=""', 'value="204-555-0111"');

    // Without a refused edit every contact is shown closed, with its stored values.
    $html = $this->get(route('clients.show', [$this->client, 'tab' => 'people']))->getContent();
    expect(collect($rows($html))->pluck('open')->all())->toBe([false, false])
        ->and($rows($html)[$dana->id]['html'])->toContain('value="Dana Desk"', 'value="204-555-0100"');
});

// maxlength on the People tab inputs stops in the browser what the server would refuse.
test('the contact and branch inputs on the client page limit text as the server does', function () {
    $this->actingAs(cpUser('admin'));
    $contact = $this->client->contacts()->create(['name' => 'Dana Desk']);
    $page = route('clients.show', [$this->client, 'tab' => 'people']);
    $html = $this->get($page)->assertOk()->getContent();
    $limits = function (string $formTag, array $names) use ($html) {
        preg_match_all('/<input[^>]*\sname="(' . implode('|', $names) . ')"[^>]*>/', Str::betweenFirst($html, $formTag, '</form>'), $m);

        return collect($m[1])->combine(collect($m[0])->map(fn ($tag) => (int) Str::betweenFirst($tag, 'maxlength="', '"')))->all();
    };
    $contactFields = ['name', 'email', 'phone', 'location'];
    $add = $limits('<form id="contact-form"', $contactFields);
    expect($add)->toBe(['name' => 255, 'email' => 255, 'phone' => 20, 'location' => 255])
        ->and($limits('<form id="contact-' . $contact->id . '"', $contactFields))->toBe($add);
    $branch = $limits('<form id="branch-form"', ['name', 'location']);
    expect($branch)->toBe(['name' => 255, 'location' => 255]);

    // One character more is refused, with the same limit.
    $over = fn (string $field, int $max) => "The {$field} field must not be greater than {$max} characters.";
    foreach ($add as $field => $max) {
        $input = [$field => str_repeat('a', $max + 1)] + ['name' => 'Dana Desk'];
        $this->from($page)->post(route('clients.contacts.store', $this->client), ['_form' => 'contact'] + $input)->assertSessionHasErrors([$field => $over($field, $max)]);
        $this->from($page)->put(route('contacts.update', $contact), $input)->assertSessionHasErrors([$field => $over($field, $max)]);
    }
    foreach ($branch as $field => $max) {
        $this->from($page)->post(route('branches.store', $this->client), ['_form' => 'branch', $field => str_repeat('a', $max + 1)] + ['name' => 'South', 'location' => 'Selkirk'])
            ->assertSessionHasErrors([$field => $over($field, $max)]);
    }
});

test('the licenses tab lists every license with its history and actions for editors only', function () {
    $license = cpLicense($this->client, ['term' => 'annual', 'end_date' => '2027-12-01', 'license_key' => 'KEY-123']);
    $cancelled = cpLicense($this->client, ['term' => 'annual', 'end_date' => '2027-12-01', 'status' => 'cancelled']);
    ClientProductSubscriptionLog::create(['client_product_subscription_id' => $license->id, 'client_id' => $this->client->id, 'product_id' => $license->product_id,
        'changed_by_user_id' => User::factory()->create(['name' => 'Sam Carter'])->id, 'action' => 'change_plan', 'note' => 'Added the pharmacy module']);

    $this->actingAs(cpUser('staff'));
    $this->get(route('clients.show', [$this->client, 'tab' => 'licenses']))->assertOk()
        ->assertSee('History (1)')->assertSee('Change plan · Added the pharmacy module · Sam Carter')->assertSee('KEY-123')
        ->assertSee(route('licenses.edit', $cancelled))->assertSee(route('licenses.destroy', $license))
        ->assertSee(route('clients.licenses.create', $this->client))->assertSee(route('subscription-history.index', $this->client));

    $this->actingAs(cpUser('viewer'));
    $this->get(route('clients.show', [$this->client, 'tab' => 'licenses']))->assertOk()
        ->assertSee('History (1)')->assertDontSee(route('licenses.edit', $license))->assertDontSee(route('licenses.destroy', $license))
        ->assertSee('can view these licenses but not change them');
});

test('the support tab lists open tickets first, then the latest closed ones', function () {
    $other = Client::factory()->create();
    cpTicket($other, 'Not this client', 'high', '2027-03-15 08:00:00');
    foreach (range(1, 12) as $i) {
        cpTicket($this->client, "Closed ticket {$i}", 'low', '2027-02-01 09:00:00', 'closed');
    }
    cpTicket($this->client, 'Open ticket A', 'medium', '2027-03-14 09:00:00', 'open');

    $this->actingAs(cpUser('support'));
    $response = $this->get(route('clients.show', [$this->client, 'tab' => 'support']))->assertOk()
        ->assertSeeInOrder(['Open ticket A', 'Closed ticket 12', 'Closed ticket 4'])
        ->assertDontSee('Closed ticket 3<', false)->assertDontSee('Not this client')
        ->assertSee(route('tickets.index', ['client_id' => $this->client->id]))->assertSee('All tickets (13)')
        ->assertSee(route('access.create', ['client_id' => $this->client->id]));
    expect($response->viewData('page')['tickets']['rows'])->toHaveCount(ClientPage::TICKETS_SHOWN);
});

test('the page keeps its 404 and 403', function () {
    $this->actingAs(cpUser('admin'));
    $this->get('/clients/999999')->assertNotFound();

    $this->actingAs(cpUser('viewer', ['revoked_permissions' => ['clients.view']]));
    $this->get(route('clients.show', $this->client))->assertForbidden();
});

test('a branch with the client\'s own name stays in the details; only the client part is left out', function () {
    $admin = cpUser('admin');
    $branch = Branch::create(['client_id' => $this->client->id, 'name' => 'Harbor View Clinic']);
    cpLicense($this->client, ['branch_id' => $branch->id, 'term' => 'annual', 'end_date' => '2027-03-01', 'price' => 1200]);
    cpTicket($this->client, 'Printer offline', 'critical', '2027-03-15 09:00:00');

    $page = collect(Overview::attentionFor($admin, $this->client)['items'])->keyBy('kind');
    $dashboard = collect(Overview::for($admin)['attention']['items'])->keyBy('kind');

    expect($page['subscription_expired']['meta'])->toStartWith('Harbor View Clinic · 1,200.00')
        ->and($dashboard['subscription_expired']['meta'])->toStartWith('Harbor View Clinic · Harbor View Clinic · 1,200.00')
        ->and($page['ticket_critical']['meta'])->not->toContain('Harbor View Clinic')
        ->and($dashboard['ticket_critical']['meta'])->toContain(' · Harbor View Clinic · ');
});

test('each tab count only counts records the role may see', function () {
    cpContract($this->client, 1000, '2027-06-01');
    $quotation = new Quotation(['client_id' => $this->client->id, 'status' => 'draft', 'issue_date' => '2027-03-01', 'currency' => 'USD']);
    $quotation->number = Quotation::nextNumber();
    $quotation->save();
    Payment::create(['client_id' => $this->client->id, 'amount' => 100, 'currency' => 'USD', 'paid_at' => '2027-02-01']);
    Payment::create(['client_id' => $this->client->id, 'amount' => 100, 'currency' => 'USD', 'paid_at' => '2027-03-01']);
    cpTicket($this->client, 'Printer offline', 'medium', '2027-03-15 09:00:00');
    cpTicket($this->client, 'Old question', 'low', '2027-03-01 09:00:00', 'closed');
    $tabs = fn (User $user) => ClientPage::for($this->client->fresh(), $user)['tabs'];

    // Two payments, one contract, one quotation.
    expect($tabs(cpUser('admin')))->toMatchArray(['money' => '4', 'support' => '1 open'])
        ->and($tabs(cpUser('staff'))['money'])->toBe('4')
        ->and($tabs(cpUser('technical', ['granted_permissions' => ['payments.view']]))['money'])->toBe('2')
        ->and($tabs(cpUser('viewer', ['granted_permissions' => ['commercial.view']]))['money'])->toBe('2')
        ->and($tabs(cpUser('support')))->not->toHaveKey('money')
        // Support without tickets.view: the tab, but no ticket count.
        ->and($tabs(cpUser('technical', ['revoked_permissions' => ['tickets.view']])))->toHaveKey('support', null);
});
