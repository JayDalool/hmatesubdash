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
