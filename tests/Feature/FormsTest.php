<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;

// Today is Monday 15 March 2027 in every test here.
beforeEach(function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
    \App\Support\Settings::put(['currency' => 'USD']);
    $this->hmate = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);
    $this->plus = SubscriptionPlan::create(['product_id' => $this->hmate->id, 'name' => 'PLUS', 'price' => 499]);
});

afterEach(fn () => Carbon::setTestNow());

function formsUser(string $role): User
{
    return User::factory()->role($role)->create();
}

function formsXpath($response, string $query): DOMNodeList
{
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());

    return (new DOMXPath($dom))->query($query);
}

// Every link in the error summary goes to an element on the page.
function formsSummaryTargets($response): array
{
    $targets = collect(formsXpath($response, "//div[@role='alert']//a[starts-with(@href, '#')]"))
        ->map(fn ($a) => substr($a->getAttribute('href'), 1))->all();
    foreach ($targets as $id) {
        expect(formsXpath($response, "//*[@id='{$id}']")->length)->toBe(1, "#{$id} is not on the page");
    }

    return $targets;
}

test('Add license for a client: a client error links to the fixed client name', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $this->actingAs(formsUser('staff'));
    $from = route('clients.licenses.create', $client);

    $this->from($from)->post(route('licenses.store'), [
        'client_id' => $client->id + 100, 'product_id' => $this->hmate->id, 'term' => 'monthly',
    ])->assertRedirect($from)->assertSessionHasErrors('client_id');

    $page = $this->get($from)->assertOk()->assertSeeText('The license was not saved.');
    expect(formsSummaryTargets($page))->toBe(['client_id'])
        ->and(formsXpath($page, "//p[@id='client_id']")->item(0)->textContent)->toBe('Cedar Pharmacy')
        ->and(formsXpath($page, "//p[@id='client_id']")->item(0)->getAttribute('tabindex'))->toBe('-1')
        ->and(formsXpath($page, "//p[@id='client_id']")->item(0)->getAttribute('aria-describedby'))->toBe('client_id-error')
        ->and(formsXpath($page, "//*[@id='client_id-error']")->length)->toBe(1)
        // The hidden input still sends the client.
        ->and(formsXpath($page, "//input[@type='hidden'][@name='client_id']")->item(0)->getAttribute('value'))->toBe((string) $client->id);
});

test('license validation messages name the field as the form does', function () {
    $client = Client::factory()->create();
    $license = \App\Models\ClientProductSubscription::factory()->for($client)->create(['subscription_plan_id' => null]);
    $other = Product::create(['code' => 'HR', 'name' => 'HR', 'is_active' => true]);
    $otherBranch = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'Elsewhere']);
    $this->actingAs(formsUser('staff'));

    $this->post(route('licenses.store'), ['term' => 'monthly'])->assertSessionHasErrors([
        'client_id' => 'The client field is required.',
        'product_id' => 'The product field is required.',
    ]);
    $this->post(route('licenses.store'), [
        'client_id' => $client->id, 'product_id' => $other->id, 'term' => 'monthly', 'branch_id' => $otherBranch->id,
        'subscription_plan_id' => $this->plus->id, 'start_date' => '2027-02-01', 'end_date' => '2027-01-01',
    ])->assertSessionHasErrors([
        'branch_id' => 'The selected branch is invalid.',
        'subscription_plan_id' => 'The selected plan is invalid.',
        'end_date' => 'The end date field must be a date after or equal to start date.',
    ]);
    $this->put(route('licenses.update', $license), ['client_id' => '', 'product_id' => $this->hmate->id])
        ->assertSessionHasErrors(['client_id' => 'The client field is required.']);
});

test('Add client and Edit client use the form pattern and only clients.edit opens them', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy', 'location' => 'Winnipeg']);

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs(formsUser($role));
        $page = $this->get(route('clients.create'))->assertOk()->assertSeeInOrder(['Add client', 'Client details', 'Name', 'Location', 'Cancel', 'Save client']);
        expect(formsXpath($page, "//form[@action='" . route('clients.store') . "']//input[@id='name'][@name='name'][@required]")->length)->toBe(1)
            ->and(formsXpath($page, "//form[@action='" . route('clients.store') . "']//input[@id='location'][@name='location'][@required]")->length)->toBe(1)
            ->and(formsXpath($page, "//label[@for='location']/span[.='optional']")->length)->toBe(0);

        $page = $this->get(route('clients.edit', $client))->assertOk()->assertSeeInOrder(['Edit client', 'Client details', 'Name', 'Location', 'optional', 'Save changes']);
        expect(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('value'))->toBe('Cedar Pharmacy')
            ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Winnipeg')
            ->and(formsXpath($page, "//form[.//input[@name='_method'][@value='PUT']]")->item(0)->getAttribute('action'))->toBe(route('clients.update', $client));
    }

    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(formsUser($role));
        $this->get(route('clients.create'))->assertForbidden();
        $this->get(route('clients.edit', $client))->assertForbidden();
    }
});

test('a refused client save keeps what was typed, marks the field and links to it from the summary', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy', 'location' => 'Winnipeg']);
    $this->actingAs(formsUser('staff'));

    $this->from(route('clients.create'))->post(route('clients.store'), ['name' => '', 'location' => 'Brandon <b>'])
        ->assertRedirect(route('clients.create'))->assertSessionHasErrors(['name' => 'The name field is required.']);
    $page = $this->get(route('clients.create'))->assertOk()
        ->assertSeeText('The client was not saved.')->assertSee('id="name-error"', false)->assertDontSee('Brandon <b>', false);
    expect(formsSummaryTargets($page))->toBe(['name'])
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-describedby'))->toBe('name-error')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Brandon <b>')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->hasAttribute('aria-invalid'))->toBeFalse();

    $this->from(route('clients.edit', $client))->put(route('clients.update', $client), ['name' => str_repeat('x', 256), 'location' => 'Selkirk'])
        ->assertRedirect(route('clients.edit', $client))->assertSessionHasErrors('name');
    $page = $this->get(route('clients.edit', $client))->assertOk()->assertSeeText('The client was not saved.');
    expect(formsSummaryTargets($page))->toBe(['name'])
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Selkirk');
    expect($client->fresh()->location)->toBe('Winnipeg');

    // Database fields read as words in messages.
    $this->post(route('clients.store'), ['name' => 'Lakeside', 'location' => 'Gimli', 'db_port' => 'abc'])
        ->assertSessionHasErrors(['db_port' => 'The database port field must be a number.']);

    // A valid save still goes where it did.
    $this->post(route('clients.store'), ['name' => 'Lakeside', 'location' => 'Gimli'])->assertRedirect(route('clients.index'));
    $this->put(route('clients.update', $client), ['name' => 'Cedar Pharmacy West', 'location' => 'Selkirk'])->assertRedirect(route('clients.index'));
    expect($client->fresh()->only('name', 'location'))->toBe(['name' => 'Cedar Pharmacy West', 'location' => 'Selkirk']);
});

test('the branch forms use the form pattern; database fields only for credentials.edit', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North', 'location' => 'Selkirk', 'db_host' => 'branch-host-marker', 'db_name' => 'branch-db-marker', 'db_password' => 'branch-secret-marker']);

    // Admin: clients.edit and credentials.edit.
    $this->actingAs(formsUser('admin'));
    $page = $this->get(route('branches.create', $client))->assertOk()
        ->assertSeeInOrder(['Add branch', 'Subscription tab', 'Branch details', 'Name', 'Location', 'optional', 'Database', 'Database name', 'Database host', 'Save branch']);
    expect(formsXpath($page, "//input[@id='db_name'][@name='db_name'][@required]")->length)->toBe(1)
        ->and(formsXpath($page, "//input[@id='db_host'][@name='db_host'][@required]")->length)->toBe(1)
        ->and(formsXpath($page, "//input[@id='name'][@required]")->length)->toBe(1)
        ->and(formsXpath($page, "//input[@id='location'][@required]")->length)->toBe(0);
    $page = $this->get(route('branches.edit', [$client, $branch]))->assertOk()
        ->assertSeeInOrder(['Edit branch', 'Branch details', 'Database', 'Database host', 'Save changes'])
        ->assertDontSee('branch-secret-marker')->assertDontSee('branch-db-marker');
    expect(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('value'))->toBe('North')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Selkirk')
        ->and(formsXpath($page, "//input[@id='db_host']")->item(0)->getAttribute('value'))->toBe('branch-host-marker')
        ->and(formsXpath($page, "//input[@name='db_password' or @name='db_username' or @name='db_port' or @name='db_name']")->length)->toBe(0);

    // Staff edit branches but not database details.
    $this->actingAs(formsUser('staff'));
    foreach ([route('branches.create', $client), route('branches.edit', [$client, $branch])] as $url) {
        $page = $this->get($url)->assertOk()->assertSee('Branch details')->assertDontSee('Database host')->assertDontSee('branch-host-marker');
        expect(formsXpath($page, "//input[starts-with(@name, 'db_')]")->length)->toBe(0);
    }

    // Technical may change database details but not branches; support and viewers neither.
    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(formsUser($role));
        $this->get(route('branches.create', $client))->assertForbidden();
        $this->get(route('branches.edit', [$client, $branch]))->assertForbidden();
    }
});

test('a refused branch save keeps what was typed and links to the field; a valid one saves as before', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North', 'location' => 'Selkirk', 'db_host' => 'old-host']);
    $this->actingAs(formsUser('admin'));

    $create = route('branches.create', $client);
    $this->from($create)->post(route('branches.store', $client), ['name' => '', 'location' => 'Gimli', 'db_name' => 'gimli_db', 'db_host' => 'db.example.com'])
        ->assertRedirect($create)->assertSessionHasErrors(['name' => 'The name field is required.']);
    $page = $this->get($create)->assertOk()->assertSeeText('The branch was not saved.');
    expect(formsSummaryTargets($page))->toBe(['name'])
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Gimli')
        ->and(formsXpath($page, "//input[@id='db_name']")->item(0)->getAttribute('value'))->toBe('gimli_db')
        ->and(formsXpath($page, "//input[@id='db_host']")->item(0)->getAttribute('value'))->toBe('db.example.com');

    $edit = route('branches.edit', [$client, $branch]);
    $this->from($edit)->put(route('branches.update', [$client, $branch]), ['name' => '', 'location' => 'Teulon', 'db_host' => 'typed-host'])
        ->assertRedirect($edit)->assertSessionHasErrors('name');
    $page = $this->get($edit)->assertOk()->assertSeeText('The branch was not saved.');
    expect(formsSummaryTargets($page))->toBe(['name'])
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Teulon')
        ->and(formsXpath($page, "//input[@id='db_host']")->item(0)->getAttribute('value'))->toBe('typed-host');
    expect($branch->fresh()->db_host)->toBe('old-host');

    // Database fields read as words in messages.
    $this->put(route('branches.update', [$client, $branch]), ['name' => 'North', 'db_port' => ['x']])
        ->assertSessionHasErrors(['db_port' => 'The database port field must be a string.']);
    $this->post(route('branches.store', $client), ['name' => 'East', 'db_host' => ['x']])
        ->assertSessionHasErrors(['db_host' => 'The database host field must be a string.']);

    $this->post(route('branches.store', $client), ['name' => 'Gimli', 'location' => 'Gimli', 'db_name' => 'gimli_db', 'db_host' => 'db.example.com'])
        ->assertRedirect(route('clients.show', [$client, 'tab' => 'branches']));
    expect($client->branches()->where('name', 'Gimli')->sole()->only('location', 'db_name', 'db_host'))
        ->toBe(['location' => 'Gimli', 'db_name' => 'gimli_db', 'db_host' => 'db.example.com']);
    $this->put(route('branches.update', [$client, $branch]), ['name' => 'North Road', 'location' => '', 'db_host' => 'new-host'])
        ->assertRedirect(route('branches.index', $client));
    expect($branch->fresh()->only('name', 'location', 'db_host'))->toBe(['name' => 'North Road', 'location' => null, 'db_host' => 'new-host']);
});
