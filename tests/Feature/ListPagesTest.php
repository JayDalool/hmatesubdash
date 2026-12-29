<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Today is Monday 15 March 2027 in every test here.
beforeEach(function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
    \App\Support\Settings::put(['currency' => 'USD']);
    $this->hmate = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);
    $this->plus = SubscriptionPlan::create(['product_id' => $this->hmate->id, 'name' => 'PLUS', 'price' => 499]);
});

afterEach(fn () => Carbon::setTestNow());

function lpUser(string $role): User
{
    return User::factory()->role($role)->create();
}

function lpLicense(Client $client, array $attributes = []): ClientProductSubscription
{
    return ClientProductSubscription::factory()->for($client)->create($attributes + ['subscription_plan_id' => null]);
}

function lpTicket(Client $client, string $status = 'new'): Ticket
{
    $ticket = new Ticket(['client_id' => $client->id, 'source' => 'manual', 'subject' => 'Printer', 'priority' => 'medium', 'status' => $status]);
    $ticket->forceFill(['number' => Ticket::nextNumber()])->save();

    return $ticket;
}

// An open contract with one instalment due on $due, unpaid.
function lpContract(Client $client, float $value, string $due): Contract
{
    $contract = new Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => $value, 'currency' => 'USD']);
    $contract->number = Contract::nextNumber();
    $contract->save();
    $contract->instalments()->create(['due_date' => $due, 'amount' => $value]);

    return $contract;
}

// Names of the clients on the page, in order.
function lpClientNames($response): array
{
    return collect($response->viewData('clients')->items())->map(fn ($row) => $row['client']->name)->all();
}

test('the clients list is a table with licenses, next renewal, status, open tickets and overdue', function () {
    $northgate = Client::factory()->create(['name' => 'Northgate Dental', 'location' => 'Northgate']);
    Branch::create(['client_id' => $northgate->id, 'name' => 'Westside']);
    Branch::create(['client_id' => $northgate->id, 'name' => 'Airport Road']);
    lpLicense($northgate, ['subscription_plan_id' => $this->plus->id, 'term' => 'monthly', 'end_date' => '2027-04-09']);
    lpLicense($northgate, ['term' => 'annual', 'end_date' => '2027-12-01']);
    lpTicket($northgate);
    lpTicket($northgate, 'closed');
    lpContract($northgate, 3994, '2027-02-01');

    $lakeside = Client::factory()->create(['name' => 'Lakeside Lab', 'location' => 'Lakeside']);
    lpLicense($lakeside, ['subscription_plan_id' => $this->plus->id, 'term' => 'monthly', 'end_date' => '2027-02-04']);

    $harbor = Client::factory()->create(['name' => 'Harbor Physio']);
    lpLicense($harbor, ['end_date' => '2027-09-01', 'status' => 'suspended']);

    Client::factory()->create(['name' => 'Oakwood Health']);

    $this->actingAs(lpUser('admin'));
    $this->get(route('clients.index'))->assertOk()
        ->assertSeeText('4 clients · 1 with a running license')
        ->assertSeeInOrder(['Client', 'Licenses', 'Next renewal', 'Status', 'Open tickets', 'Overdue'])
        // Northgate: two running licenses, the monthly one renews next; one open ticket; overdue.
        ->assertSeeText('Northgate · 2 branches')
        ->assertSeeText('2 active')
        ->assertSeeText('9 Apr 2027')
        ->assertSeeText('PLUS · monthly · in 25 days')
        ->assertSeeText('3,994.00 USD')
        // Lakeside: its only license ended.
        ->assertSeeText('None running')
        ->assertSeeText('Ended 4 Feb 2027')
        ->assertSeeText('39 days ago')
        // Oakwood: never had one.
        ->assertSeeText('No license')
        ->assertSee(route('clients.show', $northgate))
        ->assertViewHas('clients', function ($clients) use ($northgate, $harbor) {
            $rows = collect($clients->items())->keyBy(fn ($row) => $row['client']->id);

            return $rows[$northgate->id]['open_tickets'] === 1 && $rows[$northgate->id]['status'] === 'active'
                && $rows[$harbor->id]['licenses'] === 1 && $rows[$harbor->id]['running'] === 0 && $rows[$harbor->id]['renewal'] === null;
        });
});

test('each role sees only the columns and buttons it may use, and no row has Edit or Delete', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    lpContract($client, 120, '2027-02-01');

    $columns = fn () => $this->get(route('clients.index'))->assertOk();

    $this->actingAs(lpUser('admin'));
    $columns()->assertSee('Open tickets')->assertSee('Overdue')->assertSee(route('clients.create'))
        ->assertDontSee(route('clients.edit', $client))->assertDontSee('value="DELETE"', false);

    $this->actingAs(lpUser('staff'));
    $columns()->assertSee('Open tickets')->assertSee('Overdue')->assertSee(route('clients.create'));

    // Technical and support see tickets but not money.
    foreach (['technical', 'support'] as $role) {
        $this->actingAs(lpUser($role));
        $columns()->assertSee('Open tickets')->assertDontSee('Overdue')->assertDontSee('120.00 USD')->assertDontSee(route('clients.create'));
    }

    $this->actingAs(lpUser('viewer'));
    $columns()->assertDontSee('Open tickets')->assertDontSee('Overdue')->assertDontSee(route('clients.create'))
        ->assertDontSee(route('clients.edit', $client));

    // A column the user cannot see cannot order the rows either.
    $this->get(route('clients.index', ['sort' => 'overdue', 'dir' => 'desc']))
        ->assertViewHas('sorting', fn ($s) => $s['column'] === 'name' && $s['dir'] === 'desc');
});

test('the status views count clients for the current search and show only their own clients', function () {
    $make = function (string $name, ?array $license) {
        $client = Client::factory()->create(['name' => $name]);
        if ($license) {
            lpLicense($client, $license);
        }

        return $client;
    };
    $make('Active Clinic', ['end_date' => '2027-12-01']);
    $make('Expiring Clinic', ['term' => 'monthly', 'end_date' => '2027-03-18']);
    $make('Expired Clinic', ['end_date' => '2027-03-01']);
    $make('Suspended Clinic', ['end_date' => '2027-12-01', 'status' => 'suspended']);
    $make('Cancelled Clinic', ['end_date' => '2027-12-01', 'status' => 'cancelled']);
    $make('Terminated Lab', ['end_date' => '2027-01-01', 'status' => 'terminated']);
    $make('New Clinic', null);

    $this->actingAs(lpUser('viewer'));
    $this->get(route('clients.index'))->assertOk()->assertViewHas('views', fn ($views) => collect($views)->map(fn ($v) => $v[1])->all()
        === ['all' => 7, 'active' => 1, 'expiring' => 1, 'expired' => 1, 'suspended' => 3, 'none' => 1]);

    expect(lpClientNames($this->get(route('clients.index', ['view' => 'suspended']))))->toBe(['Cancelled Clinic', 'Suspended Clinic', 'Terminated Lab'])
        ->and(lpClientNames($this->get(route('clients.index', ['view' => 'none']))))->toBe(['New Clinic'])
        ->and(lpClientNames($this->get(route('clients.index', ['view' => 'expiring']))))->toBe(['Expiring Clinic']);

    // The counts follow the search; the view link keeps it.
    $this->get(route('clients.index', ['q' => 'Clinic', 'view' => 'expired']))->assertOk()
        ->assertSee('aria-current="true"', false)
        ->assertSee(e(route('clients.index', ['q' => 'Clinic', 'view' => 'suspended'])), false)
        ->assertViewHas('views', fn ($views) => $views['all'][1] === 6 && $views['suspended'][1] === 2);

    // An unknown view shows everything.
    expect(lpClientNames($this->get(route('clients.index', ['view' => 'nonsense']))))->toHaveCount(7);
});

test('search matches the name and the location, and an empty result offers to clear it', function () {
    Client::factory()->create(['name' => 'Cedar Pharmacy', 'location' => 'Cedar Park']);
    Client::factory()->create(['name' => 'Midtown Pediatrics', 'location' => 'Midtown']);
    Client::factory()->create(['name' => 'Riverside Eye', 'location' => 'Cedar Park']);

    $this->actingAs(lpUser('viewer'));
    expect(lpClientNames($this->get(route('clients.index', ['q' => 'midtown']))))->toBe(['Midtown Pediatrics'])
        ->and(lpClientNames($this->get(route('clients.index', ['q' => 'Cedar Park']))))->toBe(['Cedar Pharmacy', 'Riverside Eye']);

    $this->get(route('clients.index', ['q' => 'nowhere', 'sort' => 'renewal']))->assertOk()
        ->assertSeeText('No clients match “nowhere”.')
        ->assertSee('Clear filters')
        ->assertSee(route('clients.index', ['sort' => 'renewal']), false);
});

test('a list with no clients at all says so without a clear link', function () {
    $this->actingAs(lpUser('viewer'));
    $this->get(route('clients.index'))->assertOk()->assertSeeText('No clients yet.')->assertDontSee('Clear filters');
});

test('clients sort by name and by next renewal, soonest first, with no renewal last', function () {
    $soon = Client::factory()->create(['name' => 'b Soon']);
    lpLicense($soon, ['end_date' => '2027-04-01']);
    $later = Client::factory()->create(['name' => 'A Later']);
    lpLicense($later, ['end_date' => '2027-10-01']);
    // Ended in February: the column shows that date, so it sorts by it.
    $ended = Client::factory()->create(['name' => 'C Ended']);
    lpLicense($ended, ['end_date' => '2027-02-01']);
    Client::factory()->create(['name' => 'D Nothing']);

    $this->actingAs(lpUser('viewer'));
    expect(lpClientNames($this->get(route('clients.index'))))->toBe(['A Later', 'b Soon', 'C Ended', 'D Nothing'])
        ->and(lpClientNames($this->get(route('clients.index', ['sort' => 'name', 'dir' => 'desc']))))->toBe(['D Nothing', 'C Ended', 'b Soon', 'A Later'])
        ->and(lpClientNames($this->get(route('clients.index', ['sort' => 'renewal']))))->toBe(['C Ended', 'b Soon', 'A Later', 'D Nothing'])
        ->and(lpClientNames($this->get(route('clients.index', ['sort' => 'renewal', 'dir' => 'desc']))))->toBe(['A Later', 'b Soon', 'C Ended', 'D Nothing']);

    // The sorted column says so; its link flips the direction and keeps the search.
    $this->get(route('clients.index', ['q' => 'e', 'sort' => 'renewal']))
        ->assertSee('aria-sort="ascending"', false)
        ->assertSee(e(route('clients.index', ['q' => 'e', 'sort' => 'renewal', 'dir' => 'desc'])), false);
});

test('clients sort by open tickets and by overdue for users who may see them', function () {
    $few = Client::factory()->create(['name' => 'Few']);
    lpTicket($few);
    $many = Client::factory()->create(['name' => 'Many']);
    lpTicket($many);
    lpTicket($many, 'in_progress');
    $owing = Client::factory()->create(['name' => 'Owing']);
    lpContract($owing, 500, '2027-03-01');
    // Due later: not overdue yet.
    lpContract($few, 900, '2027-05-01');

    $this->actingAs(lpUser('admin'));
    expect(lpClientNames($this->get(route('clients.index', ['sort' => 'tickets']))))->toBe(['Many', 'Few', 'Owing'])
        ->and(lpClientNames($this->get(route('clients.index', ['sort' => 'overdue']))))->toBe(['Owing', 'Few', 'Many']);
});

test('the clients list shows 25 per page and its page links keep the view, search and sort', function () {
    foreach (range(1, 26) as $i) {
        Client::factory()->create(['name' => sprintf('Clinic %02d', $i)]);
    }

    $this->actingAs(lpUser('viewer'));
    $first = $this->get(route('clients.index', ['q' => 'Clinic', 'sort' => 'name', 'dir' => 'desc']))->assertOk()
        ->assertSeeText('Showing 1–25 of 26');
    expect(lpClientNames($first))->toHaveCount(25)->and(lpClientNames($first)[0])->toBe('Clinic 26');
    $first->assertSee(e(route('clients.index', ['q' => 'Clinic', 'sort' => 'name', 'dir' => 'desc', 'page' => 2])), false);

    $second = $this->get(route('clients.index', ['q' => 'Clinic', 'sort' => 'name', 'dir' => 'desc', 'page' => 2]))->assertOk()
        ->assertSeeText('Showing 26–26 of 26');
    expect(lpClientNames($second))->toBe(['Clinic 01']);

    // Past the last page: the last page.
    expect(lpClientNames($this->get(route('clients.index', ['page' => 9]))))->toBe(['Clinic 26']);
});

test('the clients list runs the same number of queries for few and for many clients', function () {
    $add = function (int $n) {
        foreach (range(1, $n) as $i) {
            $client = Client::factory()->create();
            Branch::create(['client_id' => $client->id, 'name' => 'Branch']);
            lpLicense($client, ['subscription_plan_id' => $this->plus->id, 'end_date' => '2027-06-01']);
            lpLicense($client, ['end_date' => '2027-01-01']);
            lpTicket($client);
            $contract = lpContract($client, 100, '2027-02-01');
            Payment::create(['client_id' => $client->id, 'contract_id' => $contract->id, 'amount' => 40, 'currency' => 'USD', 'paid_at' => '2027-01-02']);
        }
    };
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('clients.index'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $this->actingAs(lpUser('admin'));
    $add(2);
    // The first request also loads what later ones find cached (settings).
    $count();
    $small = $count();
    $add(10);
    expect($count())->toBe($small);
});

test('a client is deleted from its edit page, only by users with clients.delete', function () {
    $client = Client::factory()->create(['name' => 'Delete Me Clinic']);
    // The update form posts to the same address; the delete form is the one with DELETE.
    $deleteForm = 'action="' . route('clients.destroy', $client) . '" class="mt-3"';

    // Staff edit clients but may not delete them.
    $this->actingAs(lpUser('staff'));
    $this->get(route('clients.edit', $client))->assertOk()->assertDontSee('Delete client')->assertDontSee('value="DELETE"', false);

    $this->actingAs(lpUser('admin'));
    $this->get(route('clients.edit', $client))->assertOk()
        ->assertSee('Delete client')->assertSee($deleteForm, false)->assertSee('value="DELETE"', false)
        ->assertSee('This cannot be undone.');

    // A refused delete comes back to the edit page and says why.
    lpTicket($client);
    $this->from(route('clients.edit', $client))->delete(route('clients.destroy', $client))->assertRedirect(route('clients.edit', $client));
    $this->get(route('clients.edit', $client))->assertSee('cannot be deleted while they exist');

    Ticket::query()->delete();
    $this->from(route('clients.edit', $client))->delete(route('clients.destroy', $client))->assertRedirect(route('clients.index'));
    $this->get(route('clients.index'))->assertSee('Client deleted.');
    expect(Client::find($client->id))->toBeNull();
});

// Client name, branch and product of each license on the page, in order.
function lpLicenseRows($response): array
{
    return collect($response->viewData('licenses')->items())
        ->map(fn ($l) => $l->client->name . ($l->branch ? ' / ' . $l->branch->name : '') . ' · ' . $l->product->name)->all();
}

test('the licenses list has status views, product and term filters, and counts for the current filters', function () {
    $hrmate = Product::create(['code' => 'HRMATE', 'name' => 'HR-Mate', 'is_active' => true]);
    Product::create(['code' => 'UNUSED', 'name' => 'Never Licensed', 'is_active' => true]);
    $a = Client::factory()->create(['name' => 'Alpha Clinic']);
    $b = Client::factory()->create(['name' => 'Beta Lab']);
    lpLicense($a, ['term' => 'annual', 'end_date' => '2027-12-01']);                                       // active
    lpLicense($a, ['term' => 'monthly', 'end_date' => '2027-03-18', 'product_id' => $hrmate->id]);        // expiring
    lpLicense($b, ['term' => 'annual', 'end_date' => '2027-02-01']);                                       // expired
    lpLicense($b, ['term' => 'annual', 'end_date' => '2027-12-01', 'status' => 'suspended']);
    lpLicense($b, ['term' => 'monthly', 'end_date' => '2027-12-01', 'status' => 'terminated', 'product_id' => $hrmate->id]);

    $this->actingAs(lpUser('viewer'));
    $this->get(route('licenses.index'))->assertOk()
        ->assertSeeText('5 licenses · 2 need renewal')
        ->assertViewHas('views', fn ($views) => collect($views)->map(fn ($v) => $v[1])->all() === ['all' => 5, 'active' => 1, 'renewal' => 2, 'suspended' => 2])
        // Only products with licenses are offered.
        ->assertViewHas('products', fn ($products) => $products->values()->all() === ['H-Mate', 'HR-Mate']);

    expect(lpLicenseRows($this->get(route('licenses.index', ['view' => 'renewal']))))->toBe(['Beta Lab · H-Mate', 'Alpha Clinic · HR-Mate'])
        ->and(lpLicenseRows($this->get(route('licenses.index', ['view' => 'active']))))->toBe(['Alpha Clinic · H-Mate'])
        ->and(lpLicenseRows($this->get(route('licenses.index', ['view' => 'suspended']))))->toHaveCount(2)
        ->and(lpLicenseRows($this->get(route('licenses.index', ['product' => $hrmate->id]))))->toBe(['Alpha Clinic · HR-Mate', 'Beta Lab · HR-Mate'])
        ->and(lpLicenseRows($this->get(route('licenses.index', ['term' => 'monthly', 'view' => 'renewal']))))->toBe(['Alpha Clinic · HR-Mate']);

    // The counts follow the filters; the filter form keeps the view and sort.
    $this->get(route('licenses.index', ['term' => 'annual', 'view' => 'renewal', 'sort' => 'price']))->assertOk()
        ->assertViewHas('views', fn ($views) => $views['all'][1] === 3 && $views['renewal'][1] === 1)
        ->assertSee('<input type="hidden" name="view" value="renewal">', false)
        ->assertSee('<input type="hidden" name="sort" value="price">', false)
        ->assertSee('<option value="annual" selected>Annual</option>', false)
        ->assertSee('Clear filters');

    // A product or term that is not offered is ignored.
    expect(lpLicenseRows($this->get(route('licenses.index', ['product' => 999999, 'term' => 'weekly']))))->toHaveCount(5);
});

test('licenses are searched by client, product and license key', function () {
    $hrmate = Product::create(['code' => 'HRMATE', 'name' => 'HR-Mate', 'is_active' => true]);
    lpLicense(Client::factory()->create(['name' => 'Alpha Clinic']), ['license_key' => 'KEY-ALPHA']);
    lpLicense(Client::factory()->create(['name' => 'Beta Lab']), ['product_id' => $hrmate->id]);

    $this->actingAs(lpUser('viewer'));
    expect(lpLicenseRows($this->get(route('licenses.index', ['q' => 'key-alp']))))->toBe(['Alpha Clinic · H-Mate'])
        ->and(lpLicenseRows($this->get(route('licenses.index', ['q' => 'Beta']))))->toBe(['Beta Lab · HR-Mate'])
        ->and(lpLicenseRows($this->get(route('licenses.index', ['q' => 'HR-Mate']))))->toBe(['Beta Lab · HR-Mate']);
    $this->get(route('licenses.index', ['q' => 'nothing-here']))->assertSeeText('No licenses match “nothing-here”.')->assertSee('Clear filters');
});

test('licenses sort by end date with no end date last, by client and by price', function () {
    $client = Client::factory()->create(['name' => 'Zeta Clinic']);
    $other = Client::factory()->create(['name' => 'Alpha Clinic']);
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'East']);
    lpLicense($client, ['end_date' => '2027-09-01', 'price' => 50]);
    lpLicense($client, ['end_date' => null, 'price' => null, 'branch_id' => $branch->id]);
    lpLicense($other, ['end_date' => '2027-04-01', 'price' => 900]);

    $this->actingAs(lpUser('viewer'));
    $ends = fn (array $query) => collect($this->get(route('licenses.index', $query))->viewData('licenses')->items())->map(fn ($l) => $l->end_date?->toDateString())->all();
    expect($ends([]))->toBe(['2027-04-01', '2027-09-01', null])
        ->and($ends(['sort' => 'ends', 'dir' => 'desc']))->toBe(['2027-09-01', '2027-04-01', null])
        ->and(lpLicenseRows($this->get(route('licenses.index', ['sort' => 'client']))))->toBe(['Alpha Clinic · H-Mate', 'Zeta Clinic · H-Mate', 'Zeta Clinic / East · H-Mate'])
        ->and($ends(['sort' => 'price']))->toBe(['2027-04-01', '2027-09-01', null]);
});

test('licenses show the term, the end date in days and the price per term in the Settings currency', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    lpLicense($client, ['subscription_plan_id' => $this->plus->id, 'term' => 'annual', 'end_date' => '2027-05-19', 'price' => 17988]);
    lpLicense($client, ['term' => 'monthly', 'end_date' => '2027-03-10', 'price' => 999]);

    $this->actingAs(lpUser('viewer'));
    $this->get(route('licenses.index'))->assertOk()
        ->assertSeeInOrder(['Client', 'Product', 'Term', 'Ends', 'Price per term', 'Status'])
        ->assertSeeText('H-Mate · PLUS')
        ->assertSeeText('Whole client')
        ->assertSeeText('19 May 2027')
        ->assertSeeText('in 65 days')
        ->assertSeeText('17,988.00 USD/yr')
        ->assertSeeText('5 days ago')
        ->assertSeeText('999.00 USD/mo');
});

test('Renew shows only for expiring and expired licenses and only to users who change licenses', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $expiring = lpLicense($client, ['term' => 'annual', 'end_date' => '2027-04-01']);
    $expired = lpLicense($client, ['term' => 'annual', 'end_date' => '2027-01-01']);
    $active = lpLicense($client, ['term' => 'annual', 'end_date' => '2027-12-01']);
    $suspended = lpLicense($client, ['term' => 'annual', 'end_date' => '2027-01-01', 'status' => 'suspended']);
    $renew = fn ($license) => 'href="' . route('licenses.edit', $license) . '" class="rounded-sm text-blue-700';

    $this->actingAs(lpUser('staff'));
    $page = $this->get(route('licenses.index'))->assertOk()->assertSee(route('licenses.create'))
        ->assertSee($renew($expiring), false)->assertSee($renew($expired), false)
        ->assertDontSee($renew($active), false)->assertDontSee($renew($suspended), false)
        // The others open on their license page; rows have no Edit or Delete buttons.
        ->assertSee(route('licenses.edit', $active))->assertDontSee('value="DELETE"', false);
    expect(substr_count($page->getContent(), '>Renew<'))->toBe(2);

    // Without subscriptions.edit: no Renew, no license page, no Add license; Open goes to the client's Licenses tab.
    foreach (['viewer', 'technical'] as $role) {
        $this->actingAs(lpUser($role));
        $page = $this->get(route('licenses.index'))->assertOk()
            ->assertDontSee('>Renew<', false)->assertDontSee(route('licenses.create'))
            ->assertDontSee(route('licenses.edit', $expiring))
            ->assertSee(e(route('clients.show', [$client, 'tab' => 'licenses'])), false);
    }
});

test('Expiry Alerts redirects to the Needs renewal view, keeps the search, and is gone from the menu', function () {
    $this->actingAs(lpUser('viewer'));
    $renewal = route('licenses.index', ['view' => 'renewal']);

    $this->get('/expiry-alerts')->assertRedirect($renewal);
    $this->get('/expiry-alerts?status=expiring')->assertRedirect($renewal);
    $this->get('/expiry-alerts?status=expired&q=Cedar')->assertRedirect(route('licenses.index', ['view' => 'renewal', 'q' => 'Cedar']));
    $this->get('/expiry-alerts?q=')->assertRedirect($renewal);

    expect(collect(\App\Support\Navigation::items())->pluck('label'))->not->toContain('Expiry Alerts')
        ->and(collect(\App\Support\Navigation::items())->pluck('route'))->not->toContain('expiry-alerts.index');

    // The dashboard's Needs attention card links to the view instead.
    $this->get(route('dashboard'))->assertOk()
        ->assertSee(e($renewal), false)->assertSee('Licenses needing renewal')->assertDontSee('Expiry alerts');

    // Still behind clients.view.
    $this->actingAs(User::factory()->role('viewer')->create(['revoked_permissions' => ['clients.view']]));
    $this->get('/expiry-alerts')->assertForbidden();
});

// The nodes in a page that match an XPath query.
function lpXpath($response, string $query): DOMNodeList
{
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());

    return (new DOMXPath($dom))->query($query);
}

test('the license forms have the term as two radios and the price with its currency and term', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $license = lpLicense($client, ['term' => 'annual', 'price' => 17988]);
    $this->actingAs(lpUser('staff'));

    foreach ([route('licenses.create'), route('clients.licenses.create', $client)] as $url) {
        $page = $this->get($url)->assertOk()->assertSeeInOrder(['Client', 'Covers', 'Product and term', 'Dates and price', 'Details']);
        expect(lpXpath($page, "//input[@type='radio'][@name='term'][@required]")->length)->toBe(2)
            ->and(lpXpath($page, "//input[@type='radio'][@name='term'][@checked]")->length)->toBe(0)
            ->and(lpXpath($page, "//span[@id='price-currency']")->item(0)->textContent)->toBe('USD')
            ->and(trim(lpXpath($page, "//span[@id='price-unit']")->item(0)->textContent))->toBe('/ term')
            ->and(lpXpath($page, "//form//button[contains(., 'Delete license')]")->length)->toBe(0);
    }
    // Add license for a client: the client is fixed, its branches only.
    $page = $this->get(route('clients.licenses.create', $client));
    expect(lpXpath($page, "//input[@type='hidden'][@name='client_id']")->item(0)->getAttribute('value'))->toBe((string) $client->id)
        ->and(lpXpath($page, "//select[@name='client_id']")->length)->toBe(0);

    $page = $this->get(route('licenses.edit', $license))->assertOk()
        ->assertSee('Changing the term does not convert the price: update it too.');
    expect(lpXpath($page, "//input[@name='term'][@value='annual']")->item(0)->hasAttribute('checked'))->toBeTrue()
        ->and(trim(lpXpath($page, "//span[@id='price-unit']")->item(0)->textContent))->toBe('/ year')
        ->and(lpXpath($page, "//input[@name='price']")->item(0)->getAttribute('value'))->toBe('17988.00');
});

test('a refused license save keeps what was typed and marks the fields to fix', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $this->actingAs(lpUser('staff'));

    $this->from(route('licenses.create'))->post(route('licenses.store'), [
        'client_id' => $client->id, 'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->plus->id, 'term' => 'annual',
        'start_date' => '2027-01-01', 'end_date' => '2026-12-01', 'price' => '5988.00', 'license_key' => 'KEY-<b>"1"', 'notes' => 'Agreed by phone',
    ])->assertRedirect(route('licenses.create'))->assertSessionHasErrors('end_date');

    $page = $this->get(route('licenses.create'))->assertOk()
        ->assertSee('role="alert"', false)
        ->assertSeeText('The license was not saved.')
        ->assertSee('href="#end_date"', false)
        ->assertSee('id="end_date-error"', false)
        ->assertSee('KEY-&lt;b&gt;&quot;1&quot;', false)
        ->assertDontSee('KEY-<b>', false);
    expect(lpXpath($page, "//input[@name='end_date']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(lpXpath($page, "//input[@name='end_date']")->item(0)->getAttribute('aria-describedby'))->toBe('end_date-help end_date-error')
        ->and(lpXpath($page, "//input[@name='start_date']")->item(0)->getAttribute('value'))->toBe('2027-01-01')
        ->and(lpXpath($page, "//input[@name='price']")->item(0)->getAttribute('value'))->toBe('5988.00')
        ->and(lpXpath($page, "//input[@name='term'][@value='annual']")->item(0)->hasAttribute('checked'))->toBeTrue()
        ->and(lpXpath($page, "//select[@name='client_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $client->id)
        ->and(lpXpath($page, "//select[@name='subscription_plan_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $this->plus->id)
        ->and(lpXpath($page, "//textarea[@name='notes']")->item(0)->textContent)->toBe('Agreed by phone');
});

test('the plan prices for the price suggestion are on the plan options, escaped', function () {
    SubscriptionPlan::create(['product_id' => $this->hmate->id, 'name' => 'PRO <script>"x"</script>', 'price' => 999.5]);
    $this->actingAs(lpUser('staff'));

    $page = $this->get(route('licenses.create'))->assertOk()
        ->assertDontSee('<script>"x"', false)
        ->assertSee('PRO &lt;script&gt;&quot;x&quot;&lt;/script&gt;', false)
        ->assertSee('x-data="licenseForm(', false)
        ->assertSee('Suggested from the plan:');
    $prices = collect(lpXpath($page, "//select[@name='subscription_plan_id']/option[@data-price]"))
        ->mapWithKeys(fn ($o) => [trim($o->textContent) => $o->getAttribute('data-price')]);
    expect($prices->all())->toBe([
        'H-Mate · PLUS · 499.00 USD a month' => '499.00',
        'H-Mate · PRO <script>"x"</script> · 999.50 USD a month' => '999.50',
    ]);
});

test('the license page has a Delete license section that deletes the license', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $license = lpLicense($client);
    $this->actingAs(lpUser('staff'));

    $page = $this->get(route('licenses.edit', $license))->assertOk()->assertSeeText('Delete license')
        ->assertSee("return confirm('Delete this license?')", false);
    $form = lpXpath($page, "//form[@action='" . route('licenses.destroy', $license) . "'][.//input[@name='_method'][@value='DELETE']]");
    expect($form->length)->toBe(1);

    $this->delete(route('licenses.destroy', $license))->assertRedirect(route('clients.show', $client) . '?tab=product-licenses');
    expect(ClientProductSubscription::find($license->id))->toBeNull();

    // Without subscriptions.edit there is no license page at all.
    $this->actingAs(lpUser('viewer'));
    $this->get(route('licenses.edit', lpLicense($client)))->assertForbidden();
});
