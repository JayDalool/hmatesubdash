<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contract;
use App\Models\PaymentInstalment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPriceHistory;
use App\Models\User;
use Carbon\Carbon;

// Amounts the code works out and writes to a column of its own: a price change logs the license
// price in the price history, and accepting a quotation writes each line's price to a
// subscription and the total to the contract. MySQL in strict mode refuses a value its column
// cannot hold ("Out of range value", a 500) while SQLite stores it, so run this on MariaDB too.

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
    $branch = Branch::create(['client_id' => $this->client->id, 'name' => 'North']);

    $this->put(route('branches.subscription.update', $branch), [
        'subscription_plan_id' => $plan->id, 'subscription_start_date' => '2027-01-10', 'term' => 'annual', 'is_suspended' => 0,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $history = SubscriptionHistory::sole();
    expect(cents($branch->primarySubscription()->price))->toBe('11999999.88') // × 12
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

function limitsQuotation(Client $client, Product $product, array $lines, array $overrides = []): array
{
    return $overrides + [
        'client_id' => $client->id, 'issue_date' => '2027-01-10', 'valid_until' => '2027-02-10', 'tax_percent' => 0,
        'items' => array_map(fn (array $line) => $line + ['product_id' => $product->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1], $lines),
    ];
}

test('a quotation line that comes to more than a subscription price holds is refused on the line', function () {
    $form = route('quotations.create');
    $payload = limitsQuotation($this->client, $this->product, [
        ['unit_price' => '100'],
        ['unit_price' => '50000000', 'quantity' => 2], // 100,000,000.00 a term
    ]);

    $this->from($form)->post(route('quotations.store'), $payload)
        ->assertRedirect($form)->assertSessionHasErrors('items.1.unit_price')->assertSessionDoesntHaveErrors(['items.0.unit_price', 'total']);
    expect(session('errors')->first('items.1.unit_price'))
        ->toBe('Line 2: price per term × quantity comes to more than 99,999,999.99, the most a subscription can be priced at.')
        ->and(Quotation::count())->toBe(0);

    // Shown beside the line's price, and named in the summary.
    $this->get($form)->assertOk()
        ->assertSee('Line 2 price per term</a>', false)
        ->assertSee('id="items.1.unit_price-error"', false);

    // The same on edit.
    $this->post(route('quotations.store'), limitsQuotation($this->client, $this->product, [['unit_price' => '100']]));
    $quotation = Quotation::sole();
    $this->put(route('quotations.update', $quotation), $payload)->assertSessionHasErrors('items.1.unit_price');
    expect($quotation->items()->count())->toBe(1);
});

test('a quotation whose total is more than a contract value holds is refused with a message for the form', function (array $lines, array $overrides) {
    $form = route('quotations.create');

    $this->from($form)->post(route('quotations.store'), limitsQuotation($this->client, $this->product, $lines, $overrides))
        ->assertRedirect($form)->assertSessionHasErrors('total')->assertSessionDoesntHaveErrors('items.0.unit_price');
    expect(session('errors')->first('total'))
        ->toBe('The total comes to more than 9,999,999,999.99, the most a contract can be worth.')
        ->and(Quotation::count())->toBe(0);

    $this->get($form)->assertOk()->assertSee('The total comes to more than 9,999,999,999.99');
})->with([
    'terms' => [[['unit_price' => '99999999.99', 'periods' => 101]], []],
    'tax' => [[['unit_price' => '90000000', 'periods' => 100]], ['tax_percent' => 12]],
]);

test('a quotation exactly at the limits saves and accepts', function () {
    // 33,333,333.33 × 3 = 99,999,999.99 a term, for 100 terms, plus 0.99: 9,999,999,999.99.
    $this->post(route('quotations.store'), limitsQuotation($this->client, $this->product, [
        ['unit_price' => '33333333.33', 'quantity' => 3, 'periods' => 100],
        ['unit_price' => '0.99'],
    ]))->assertSessionHasNoErrors()->assertRedirect();
    $quotation = Quotation::sole();
    expect(cents($quotation->total()))->toBe('9999999999.99');

    $this->post(route('quotations.accept', $quotation), ['start_date' => '2027-01-10'])
        ->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect();

    $contract = Contract::with('instalments', 'subscriptions')->sole();
    expect($quotation->fresh()->status)->toBe('accepted')
        ->and(cents($contract->value))->toBe('9999999999.99')
        ->and(cents($contract->instalments->sole()->amount))->toBe('9999999999.99')
        ->and($contract->subscriptions->map(fn ($s) => [cents($s->list_price), cents($s->price)])->sort()->values()->all())
        ->toBe([['0.99', '0.99'], ['99999999.99', '99999999.99']]);
});

// Saved before the limits were checked (or straight into the database).
function overLimitQuotation(Client $client, Product $product, array $line): Quotation
{
    $quotation = new Quotation(['client_id' => $client->id, 'issue_date' => '2027-01-10', 'valid_until' => '2027-02-10', 'currency' => 'USD', 'tax_percent' => 0]);
    $quotation->forceFill(['status' => 'sent', 'number' => Quotation::nextNumber()])->save();
    $quotation->items()->create($line + ['product_id' => $product->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1, 'discount_percent' => 0]);

    return $quotation;
}

test('accepting a quotation saved over the limits is refused and writes nothing', function (array $line, array $post, string $message) {
    $quotation = overLimitQuotation($this->client, $this->product, $line);
    $page = route('quotations.show', $quotation);

    $this->from($page)->post(route('quotations.accept', $quotation), $post + ['start_date' => '2027-01-10'])
        ->assertRedirect($page)->assertSessionHas('error', "This quotation cannot be accepted as it is. {$message}");
    $this->get($page)->assertOk()->assertSee('This quotation cannot be accepted as it is.');

    expect($quotation->fresh()->status)->toBe('sent')
        ->and($quotation->fresh()->decided_at)->toBeNull()
        ->and(Contract::count())->toBe(0)
        ->and(PaymentInstalment::count())->toBe(0)
        ->and(ClientProductSubscription::count())->toBe(0)
        ->and(ClientProductSubscriptionLog::count())->toBe(0);
})->with([
    'a line' => [['unit_price' => '50000000', 'quantity' => 2], [],
        'Line 1: price per term × quantity comes to more than 99,999,999.99, the most a subscription can be priced at. Edit the quotation first, or accept it without creating subscriptions.'],
    'the total' => [['unit_price' => '99999999.99', 'periods' => 101], ['create_subscriptions' => 0],
        'The total comes to more than 9,999,999,999.99, the most a contract can be worth. Edit the quotation first.'],
]);

test('a quotation with a line over the subscription limit can still be accepted without subscriptions', function () {
    $quotation = overLimitQuotation($this->client, $this->product, ['unit_price' => '50000000', 'quantity' => 2]);

    $this->post(route('quotations.accept', $quotation), ['start_date' => '2027-01-10', 'create_subscriptions' => 0])
        ->assertSessionMissing('error')->assertRedirect();

    expect($quotation->fresh()->status)->toBe('accepted')
        ->and(cents(Contract::sole()->value))->toBe('100000000.00')
        ->and(ClientProductSubscription::count())->toBe(0);
});

// Lines are named by their place in the list sent, as the form's summary names them, whatever
// their keys; each error stays on the line's own key.
test('a line under a key that is not a number gets a validation error, not a 500', function (bool $planOfOtherProduct, string $field, string $message) {
    $other = Product::create(['name' => 'HR-Mate', 'code' => 'HRMATE', 'is_active' => true]);
    $form = route('quotations.create');
    $payload = limitsQuotation($this->client, $this->product, []);
    $payload['items'] = ['foo' => $planOfOtherProduct
        ? ['product_id' => $other->id, 'subscription_plan_id' => $this->plan->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1, 'unit_price' => '100']
        : ['product_id' => $this->product->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 2, 'unit_price' => '50000000']];

    $this->from($form)->post(route('quotations.store'), $payload)->assertRedirect($form)->assertSessionHasErrors("items.foo.{$field}");
    expect(session('errors')->first("items.foo.{$field}"))->toStartWith($message)
        ->and(Quotation::count())->toBe(0);
})->with([
    'over the limit' => [false, 'unit_price', 'Line 1: price per term × quantity'],
    'a plan of another product' => [true, 'subscription_plan_id', 'Line 1: the plan belongs to a different product.'],
]);

test('a line under a gapped key is named by its place in the list', function () {
    $other = Product::create(['name' => 'HR-Mate', 'code' => 'HRMATE', 'is_active' => true]);
    $line = ['product_id' => $this->product->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1, 'unit_price' => '100'];
    $payload = limitsQuotation($this->client, $this->product, []);
    $payload['items'] = [
        3 => $line,
        7 => ['quantity' => 2, 'unit_price' => '50000000'] + $line,
        9 => ['product_id' => $other->id, 'subscription_plan_id' => $this->plan->id] + $line,
    ];

    $this->post(route('quotations.store'), $payload)->assertSessionHasErrors(['items.7.unit_price', 'items.9.subscription_plan_id']);
    expect(session('errors')->first('items.7.unit_price'))->toStartWith('Line 2: price per term × quantity')
        ->and(session('errors')->first('items.9.subscription_plan_id'))->toBe('Line 3: the plan belongs to a different product.');
});

test('a line whose list price is over the limit is refused even when its discount brings it under', function () {
    // 60,000,000 × 2 = 120,000,000 before discount, the subscription's list price; 60,000,000 after.
    $line = ['unit_price' => '60000000', 'quantity' => 2, 'discount_percent' => 50];

    $this->post(route('quotations.store'), limitsQuotation($this->client, $this->product, [$line]))
        ->assertSessionHasErrors('items.0.unit_price');
    expect(Quotation::count())->toBe(0);

    $quotation = overLimitQuotation($this->client, $this->product, $line);
    $this->post(route('quotations.accept', $quotation), ['start_date' => '2027-01-10'])->assertSessionHas('error');
    expect($quotation->fresh()->status)->toBe('sent')
        ->and(Contract::count())->toBe(0)
        ->and(ClientProductSubscription::count())->toBe(0);
});

test('the total is checked only once every line and the tax are valid', function (array $extraLine, array $overrides, string $error) {
    $over = ['unit_price' => '99999999.99', 'periods' => 101]; // 10,099,999,998.99

    $this->post(route('quotations.store'), limitsQuotation($this->client, $this->product, array_filter([$over, $extraLine]), $overrides))
        ->assertSessionHasErrors($error)->assertSessionDoesntHaveErrors('total');
})->with([
    'a line with an invalid quantity' => [['unit_price' => '100', 'quantity' => 'x'], [], 'items.1.quantity'],
    'an invalid tax' => [[], ['tax_percent' => 'abc'], 'tax_percent'],
]);
