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
