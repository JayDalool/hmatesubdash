<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\SubscriptionPriceHistory;
use App\Models\User;
use Illuminate\Support\Str;

// The branch page and the client's price history page in the redesigned look: what each role sees,
// which tab opens, and none of the old gradient header.

function branchPagesWorld(): array
{
    $client = Client::factory()->create(['name' => 'Cedar Clinic']);
    $branch = Branch::create([
        'client_id' => $client->id, 'name' => 'North', 'location' => 'Selkirk',
        'db_host' => 'branch-host-marker.example.com', 'db_port' => '3306', 'db_name' => 'north_db', 'db_username' => 'north_user',
        'db_password' => 'branch-secret-marker', 'link' => 'https://north.example.com',
    ]);
    ClientProductSubscription::factory()->for($client)->create(['branch_id' => $branch->id, 'price' => 210]);
    $contact = $client->contacts()->create(['name' => "Dana O'Hara", 'email' => 'dana@example.com', 'branch_id' => $branch->id]);
    $payment = $client->payments()->create(['amount' => 4321.99, 'paid_at' => '2027-01-10', 'method' => 'cash', 'branch_id' => $branch->id]);
    $entry = SubscriptionPriceHistory::forceCreate([
        'client_id' => $client->id, 'branch_id' => $branch->id, 'old_price' => 200, 'new_price' => 210,
        'reason' => 'Second workstation', 'changed_at' => now(),
    ]);

    return compact('client', 'branch', 'contact', 'payment', 'entry');
}

function branchPagesOpenPanels(string $html): array
{
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $open = [];
    foreach ((new DOMXPath($dom))->query('//*[@role="tabpanel"][not(@hidden)]') as $panel) {
        $open[] = $panel->getAttribute('id');
    }

    return $open;
}

test('an admin sees every part of the branch page', function () {
    $w = branchPagesWorld();
    $this->actingAs(User::factory()->role('admin')->create());

    $this->get(route('branches.show', [$w['client'], $w['branch']]))->assertOk()
        ->assertSeeInOrder(['Clients', 'Cedar Clinic', 'Branches', 'North'])
        ->assertSeeText('Edit branch')->assertSee(route('branches.edit', [$w['client'], $w['branch']]))
        ->assertSeeInOrder(['Info', 'Contacts', 'Payments', 'Subscription', 'Subscription history', 'DB info'])
        ->assertSee('https://north.example.com')
        ->assertSee('Amount paid')->assertSee('4,321.99')
        ->assertSee('branch-host-marker.example.com')->assertDontSee('branch-secret-marker')
        ->assertSee(route('clients.contacts.store', $w['client']))->assertSee(route('contacts.update', $w['contact']))->assertSee(route('contacts.destroy', $w['contact']))
        ->assertSee(route('clients.payments.store', $w['client']))->assertSee(route('payments.update', $w['payment']))->assertSee(route('payments.destroy', $w['payment']))
        ->assertSee('action="' . route('branches.db.update', [$w['client'], $w['branch']]) . '"', false)
        ->assertSee(route('licenses.edit', $w['branch']->primarySubscription()));
});

test('the branch page hides what a role may not use', function () {
    $w = branchPagesWorld();
    $page = route('branches.show', [$w['client'], $w['branch']]);
    $dbForm = 'action="' . route('branches.db.update', [$w['client'], $w['branch']]) . '"';

    // Viewer: clients.view only.
    $this->actingAs(User::factory()->role('viewer')->create());
    $this->get($page)->assertOk()
        ->assertSee('North')->assertSee("Dana O&#039;Hara", false)
        ->assertDontSeeText('Edit branch')->assertDontSee(route('branches.edit', [$w['client'], $w['branch']]))
        ->assertDontSee('id="tab-payments"', false)->assertDontSee('Amount paid')->assertDontSee('4,321.99')
        ->assertDontSee('id="tab-db"', false)->assertDontSee($dbForm, false)->assertDontSee('branch-host-marker')
        ->assertDontSee(route('clients.contacts.store', $w['client']))->assertDontSee(route('contacts.destroy', $w['contact']))
        ->assertDontSee(route('branches.subscription.update', $w['branch']))
        ->assertSee('Your role can view this subscription but not change it.');

    // Technical: database details and their form, no payments, no editing the branch or its contacts.
    $this->actingAs(User::factory()->role('technical')->create());
    $this->get($page)->assertOk()
        ->assertSee('branch-host-marker.example.com')->assertSee($dbForm, false)->assertDontSee('branch-secret-marker')
        ->assertDontSee('id="tab-payments"', false)->assertDontSee('4,321.99')
        ->assertDontSeeText('Edit branch')->assertDontSee(route('contacts.destroy', $w['contact']));

    // Support: clients.view and tickets, so no database details at all.
    $this->actingAs(User::factory()->role('support')->create());
    $this->get($page)->assertOk()
        ->assertDontSee('branch-host-marker')->assertDontSee($dbForm, false)->assertDontSee('id="tab-db"', false)
        ->assertDontSee('id="tab-payments"', false);

    // Staff: payments and contacts, but no database details.
    $this->actingAs(User::factory()->role('staff')->create());
    $this->get($page)->assertOk()
        ->assertSee(route('payments.destroy', $w['payment']))->assertSee(route('contacts.destroy', $w['contact']))->assertSeeText('Edit branch')
        ->assertDontSee('branch-host-marker')->assertDontSee($dbForm, false);
});

// No built-in role has payments.view without payments.edit, so single granted permissions pin the check.
test('branch payments can be changed only with payments.edit', function () {
    $w = branchPagesWorld();
    $page = route('branches.show', [$w['client'], $w['branch'], 'tab' => 'payments']);
    $panel = fn () => Str::betweenFirst($this->get($page)->assertOk()->getContent(), 'id="panel-payments"', 'id="panel-subscription"');
    $controls = [
        'id="show-payment-form"',
        'action="' . route('clients.payments.store', $w['client']) . '"',
        '<span class="sr-only">Actions</span>',
        'Edit<span class="sr-only">: payment of 10 Jan 2027</span>',
        'action="' . route('payments.update', $w['payment']) . '"',
        'action="' . route('payments.destroy', $w['payment']) . '"',
    ];

    $this->actingAs(User::factory()->role('viewer')->create(['granted_permissions' => ['payments.view']]));
    $html = $panel();
    expect($html)->toContain('4,321.99');
    foreach ($controls as $control) {
        expect($html)->not->toContain($control);
    }

    $this->actingAs(User::factory()->role('viewer')->create(['granted_permissions' => ['payments.view', 'payments.edit']]));
    expect($panel())->toContain(...$controls);
});

test('the branch page opens the tab the address or a redirect asks for', function () {
    $w = branchPagesWorld();
    $page = route('branches.show', [$w['client'], $w['branch']]);

    $this->actingAs(User::factory()->role('admin')->create());
    expect(branchPagesOpenPanels($this->get($page)->getContent()))->toBe(['panel-info'])
        // Where SubscriptionController sends a branch after a change.
        ->and(branchPagesOpenPanels($this->get($page . '?tab=subscription-history')->getContent()))->toBe(['panel-subscription-history']);

    $this->from($page)->followingRedirects()->put(route('branches.db.update', [$w['client'], $w['branch']]), [
        'db_host' => 'db.example.com', 'db_port' => '3306', 'db_name' => 'north_db', 'db_username' => 'north_user', 'link' => '',
    ])->assertSee('Database credentials updated.');
    expect(branchPagesOpenPanels($this->get($page)->getContent()))->toBe(['panel-info']);

    // A tab the role does not have opens Info.
    $this->actingAs(User::factory()->role('viewer')->create());
    expect(branchPagesOpenPanels($this->get($page . '?tab=db')->getContent()))->toBe(['panel-info'])
        ->and(branchPagesOpenPanels($this->get($page . '?tab=payments')->getContent()))->toBe(['panel-info']);
});

test('the DB info tab opens after saving the branch database details', function () {
    $w = branchPagesWorld();
    $this->actingAs(User::factory()->role('technical')->create());

    $html = $this->from(route('branches.show', [$w['client'], $w['branch']]))->followingRedirects()
        ->put(route('branches.db.update', [$w['client'], $w['branch']]), [
            'db_host' => 'db.example.com', 'db_port' => '3306', 'db_name' => 'north_db', 'db_username' => 'north_user', 'link' => '',
        ])->assertOk()->getContent();

    expect(branchPagesOpenPanels($html))->toBe(['panel-db']);
});

test('a payment added on the branch page lands on the Payments tab', function () {
    $w = branchPagesWorld();
    $page = route('branches.show', [$w['client'], $w['branch']]);
    $this->actingAs(User::factory()->role('admin')->create());

    $html = $this->from($page)->followingRedirects()
        ->post(route('clients.payments.store', $w['client']), ['branch_id' => $w['branch']->id, 'amount' => 25, 'paid_at' => '2027-01-02'])
        ->assertOk()->assertSee('Branch payment recorded.')->getContent();
    expect(branchPagesOpenPanels($html))->toBe(['panel-payments']);

    // A payment without a branch still goes to the client page.
    $this->from($page)->post(route('clients.payments.store', $w['client']), ['amount' => 25, 'paid_at' => '2027-01-02'])
        ->assertRedirect(route('clients.show', $w['client']));
});

// The old button printed the values into a quoted JavaScript string, which an apostrophe in a name broke.
test('the share button passes the contact as JSON', function () {
    $w = branchPagesWorld();
    $this->actingAs(User::factory()->role('viewer')->create());

    $this->get(route('branches.show', [$w['client'], $w['branch']]))->assertOk()
        ->assertSee('onclick="shareContact(JSON.parse(', false)
        ->assertDontSee("shareContact('", false);
});

test('a contact without an email has no Email link on the branch page or the client page', function () {
    $w = branchPagesWorld();
    $w['client']->contacts()->create(['name' => 'Sam Phone', 'phone' => '204-555-0100', 'branch_id' => $w['branch']->id]);
    $this->actingAs(User::factory()->role('admin')->create());

    $this->get(route('branches.show', [$w['client'], $w['branch'], 'tab' => 'contacts']))->assertOk()
        ->assertSee('<a href="mailto:dana@example.com" class="', false)->assertSee('>Email<span class="sr-only">: Dana O&#039;Hara</span></a>', false)
        ->assertDontSee('href="mailto:"', false)->assertDontSee('Email<span class="sr-only">: Sam Phone</span>', false);

    $this->get(route('clients.show', [$w['client'], 'tab' => 'people']))->assertOk()
        ->assertSee('<a href="mailto:dana@example.com"', false)->assertSee('Sam Phone')
        ->assertDontSee('href="mailto:"', false);
});

test('the price history page shows the form and the delete button by permission', function () {
    $w = branchPagesWorld();
    $page = route('subscription-history.index', $w['client']);
    $form = 'action="' . route('subscription-history.store', $w['client']) . '"';
    $delete = route('subscription-history.destroy', [$w['client'], $w['entry']]);

    $this->actingAs(User::factory()->role('admin')->create());
    $this->get($page)->assertOk()
        ->assertSeeInOrder(['Clients', 'Cedar Clinic', 'Price history'])
        ->assertSee('Subscription price history')->assertSee('1 price change for Cedar Clinic')
        ->assertSee($form, false)->assertSee('Add a price change')->assertSee($delete)
        ->assertSeeInOrder(['North', '200.00', '210.00', 'Second workstation']);

    // Staff may change prices but not delete history.
    $this->actingAs(User::factory()->role('staff')->create());
    $this->get($page)->assertOk()->assertSee($form, false)->assertDontSee($delete);

    foreach (['viewer', 'technical', 'support'] as $role) {
        $this->actingAs(User::factory()->role($role)->create());
        $this->get($page)->assertOk()->assertSee('Second workstation')
            ->assertDontSee($form, false)->assertDontSee('Add a price change')->assertDontSee($delete);
    }
});

test('a refused price change says why on the price history page', function () {
    $client = Client::factory()->create();
    $page = route('subscription-history.index', $client);
    $this->actingAs(User::factory()->role('admin')->create());

    // No subscription to change: the controller refuses with an error on new_price. The page used to show
    // no errors at all.
    $html = $this->from($page)->followingRedirects()->post(route('subscription-history.store', $client), ['new_price' => 99])->assertOk()
        ->assertSee('The price change was not saved.')
        ->getContent();
    expect(substr_count($html, 'There is no subscription to change the price of. Set one on the Subscription tab first.'))->toBe(1);

    // A refused value is sent back into its field.
    $this->from($page)->followingRedirects()->post(route('subscription-history.store', $client), ['new_price' => 'abc', 'reason' => 'Review'])->assertOk()
        ->assertSee('The new price field must be a number.')
        ->assertSee('value="abc"', false)->assertSee('>Review</textarea>', false);
});

test('a price change refused for want of a subscription keeps what was typed', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'South', 'location' => 'Selkirk']);
    $page = route('subscription-history.index', $client);
    $this->actingAs(User::factory()->role('admin')->create());

    $this->from($page)->followingRedirects()
        ->post(route('subscription-history.store', $client), ['branch_id' => $branch->id, 'new_price' => '149.50', 'reason' => 'Second workstation'])->assertOk()
        ->assertSee('There is no subscription to change the price of.')
        ->assertSee('<option value="' . $branch->id . '" selected>South</option>', false)
        ->assertSee('value="149.50"', false)->assertSee('>Second workstation</textarea>', false);
    expect(SubscriptionPriceHistory::count())->toBe(0);
});

test('neither page carries the old gradient header', function () {
    $w = branchPagesWorld();
    $this->actingAs(User::factory()->role('admin')->create());

    foreach ([route('branches.show', [$w['client'], $w['branch']]), route('subscription-history.index', $w['client'])] as $page) {
        $html = $this->get($page)->assertOk()->getContent();
        expect($html)->not->toMatch('/bg-gradient|from-blue-500|via-purple|to-pink|purple-\d/');
    }
});
