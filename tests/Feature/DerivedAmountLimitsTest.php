<?php

use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Product;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPriceHistory;
use App\Models\User;
use Carbon\Carbon;

// Amounts the code works out and writes to a column of its own: a price change logs the license
// price in the price history. MySQL in strict mode refuses a value its column cannot hold ("Out of
// range value", a 500) while SQLite stores it, so run this on MariaDB too.

beforeEach(function () {
    Carbon::setTestNow('2027-01-10 10:00:00');
    $this->actingAs(User::factory()->role('admin')->create());
    $this->client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $this->product = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $this->plan = SubscriptionPlan::create(['product_id' => $this->product->id, 'name' => 'PLUS', 'price' => 499]);
});

afterEach(fn () => Carbon::setTestNow());

function cents($value): string
{
    return number_format((float) $value, 2, '.', '');
}

test('a price change on a license priced up to its limit saves and logs the old and new price', function (string $price) {
    $license = ClientProductSubscription::factory()->for($this->client)->create([
        'product_id' => $this->product->id, 'subscription_plan_id' => $this->plan->id, 'price' => $price,
    ]);
    $page = route('subscription-history.index', $this->client);

    $this->from($page)->post(route('subscription-history.store', $this->client), ['new_price' => '99999999.99', 'reason' => 'Review'])
        ->assertSessionHasNoErrors()->assertRedirect($page);

    $entry = SubscriptionPriceHistory::sole();
    expect(cents($entry->old_price))->toBe($price)
        ->and(cents($entry->new_price))->toBe('99999999.99')
        ->and(cents($license->fresh()->price))->toBe('99999999.99');

    // And back down again: the old price logged is the largest a license holds.
    $this->from($page)->post(route('subscription-history.store', $this->client), ['new_price' => '5000000'])
        ->assertSessionHasNoErrors();
    expect(cents(SubscriptionPriceHistory::latest('id')->value('old_price')))->toBe('99999999.99');
})->with(['5000000.00', '99999999.99']);

test('a plan started for a year at the largest plan price is logged in the subscription history', function () {
    $plan = SubscriptionPlan::create(['product_id' => $this->product->id, 'name' => 'ENTERPRISE', 'price' => 999999.99]); // decimal(8,2)

    $this->put(route('subscriptions.update', ['type' => 'client', 'id' => $this->client->id]), [
        'subscription_plan_id' => $plan->id, 'subscription_start_date' => '2027-01-10', 'term' => 'annual', 'is_suspended' => 0,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $history = SubscriptionHistory::sole();
    expect(cents($this->client->primarySubscription()->price))->toBe('11999999.88') // × 12
        ->and(cents($history->old_price))->toBe('0.00')
        ->and(cents($history->new_price))->toBe('11999999.88');
});

test('suspending the features of a license at the largest price is logged in the subscription history', function () {
    ClientProductSubscription::factory()->for($this->client)->create([
        'product_id' => $this->product->id, 'subscription_plan_id' => $this->plan->id, 'price' => '99999999.99',
    ]);

    $this->put(route('subscriptions.suspend.features', $this->client), ['suspended_features' => [3]])
        ->assertSessionHasNoErrors()->assertRedirect();

    $history = SubscriptionHistory::sole();
    expect(cents($history->old_price))->toBe('99999999.99')
        ->and(cents($history->new_price))->toBe('99999999.99');
});
