<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\PaymentInstalment;
use App\Models\Product;
use App\Models\QuotationItem;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPriceHistory;
use App\Models\User;

// Each money input takes no more than its decimal column holds. One cent over is refused with a
// validation error; without the limit MySQL in strict mode refuses the insert ("Out of range
// value", a 500) while SQLite stores it, so run this file on MariaDB as well. The largest value
// that fits still saves.

function moneyWorld(): array
{
    $admin = User::factory()->role('admin')->create();
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $product = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $plan = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PLUS', 'price' => 499]);
    $plan2 = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PRO', 'price' => 799]);
    $contract = new Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => 1000, 'currency' => 'USD']);
    $contract->forceFill(['number' => Contract::nextNumber()])->save();
    $instalment = $contract->instalments()->create(['due_date' => '2027-01-01', 'amount' => 1000]);
    $payment = $client->payments()->create(['amount' => 100, 'paid_at' => '2027-01-10', 'currency' => 'USD']);
    $license = ClientProductSubscription::factory()->for($client)->create(['product_id' => $product->id, 'subscription_plan_id' => $plan->id, 'term' => 'monthly', 'price' => 499]);

    return compact('admin', 'client', 'product', 'plan', 'plan2', 'contract', 'instalment', 'payment', 'license');
}

// Form => [method, action, a valid post, the money field, the column, its largest value, the saved value].
function moneyForms(array $w): array
{
    extract($w);
    $contractPost = ['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31'];
    $licensePost = ['client_id' => $client->id, 'product_id' => $product->id, 'subscription_plan_id' => $plan->id, 'term' => 'monthly', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31'];

    return [
        'payment' => ['post', route('clients.payments.store', $client), ['paid_at' => '2027-02-01'], 'amount', '99999999.99',
            fn () => Payment::latest('id')->value('amount')],
        'payment edit' => ['put', route('payments.update', $payment), ['paid_at' => '2027-01-10'], 'amount', '99999999.99',
            fn () => $payment->fresh()->amount],
        'instalment' => ['post', route('contracts.instalments.store', $contract), ['due_date' => '2027-02-01'], 'amount', '9999999999.99',
            fn () => PaymentInstalment::latest('id')->value('amount')],
        'instalment edit' => ['put', route('instalments.update', $instalment), ['due_date' => '2027-01-01'], 'amount', '9999999999.99',
            fn () => $instalment->fresh()->amount],
        'contract' => ['post', route('contracts.store'), $contractPost, 'value', '9999999999.99',
            fn () => Contract::latest('id')->value('value')],
        'contract edit' => ['put', route('contracts.update', $contract), $contractPost, 'value', '9999999999.99',
            fn () => $contract->fresh()->value],
        'quotation line' => ['post', route('quotations.store'), [
            'client_id' => $client->id, 'issue_date' => '2027-03-01', 'valid_until' => '2027-04-01',
            'items' => [['product_id' => $product->id, 'subscription_plan_id' => $plan->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1]],
        ], 'items.0.unit_price', '9999999999.99', fn () => QuotationItem::latest('id')->value('unit_price')],
        'license' => ['post', route('licenses.store'), $licensePost, 'price', '99999999.99',
            fn () => ClientProductSubscription::latest('id')->value('price')],
        'license edit' => ['put', route('licenses.update', $license), $licensePost + ['status' => 'active'], 'price', '99999999.99',
            fn () => $license->fresh()->price],
        'plan change' => ['post', route('licenses.lifecycle', $license), ['action' => 'change_plan', 'effective_date' => today()->toDateString(), 'new_plan_id' => $plan2->id], 'new_price', '99999999.99',
            fn () => $license->fresh()->price],
        'price history' => ['post', route('subscription-history.store', $client), ['reason' => 'Review'], 'new_price', '99999999.99',
            fn () => SubscriptionPriceHistory::latest('id')->value('new_price')],
        'lead' => ['post', route('leads.store'), ['company_name' => 'Lakeside Clinic', 'product_id' => $product->id, 'subscription_plan_id' => $plan->id], 'expected_value', '9999999999.99',
            fn () => Lead::latest('id')->value('expected_value')],
    ];
}

test('a money input refuses one cent over what its column holds and saves the largest value that fits', function (string $form) {
    $w = moneyWorld();
    [$method, $action, $valid, $field, $max, $saved] = moneyForms($w)[$form];
    $over = number_format((float) $max + 0.01, 2, '.', '');
    $this->actingAs($w['admin']);

    $payload = $valid;
    data_set($payload, $field, $over);
    $this->from('/dashboard')->{$method}($action, $payload)->assertRedirect('/dashboard')->assertSessionHasErrors($field);
    expect(session('errors')->first($field))->toEndWith("must not be greater than {$max}.");

    data_set($payload, $field, $max);
    $this->from('/dashboard')->{$method}($action, $payload)->assertSessionHasNoErrors()->assertRedirect();
    expect(number_format((float) $saved(), 2, '.', ''))->toBe($max);
})->with([
    'payment', 'payment edit', 'instalment', 'instalment edit', 'contract', 'contract edit',
    'quotation line', 'license', 'license edit', 'plan change', 'price history', 'lead',
]);

// The number inputs carry the same limit, so the browser stops the value before it is sent.
test('the money number inputs carry the column limit', function () {
    $w = moneyWorld();
    $this->actingAs($w['admin']);
    $branch = Branch::create(['client_id' => $w['client']->id, 'name' => 'North']);
    $w['client']->payments()->create(['amount' => 50, 'paid_at' => '2027-01-11', 'currency' => 'USD', 'branch_id' => $branch->id]);

    $pages = [
        route('clients.show', [$w['client'], 'tab' => 'money']) => ['name="amount"' => ['99999999.99', 3]],
        route('branches.show', [$w['client'], $branch, 'tab' => 'payments']) => ['name="amount"' => ['99999999.99', 2]],
        route('contracts.show', $w['contract']) => ['name="amount"' => ['9999999999.99', 2, '99999999.99', 1]],
        route('contracts.edit', $w['contract']) => ['name="value"' => ['9999999999.99', 1]],
        route('quotations.create') => ['[unit_price]"' => ['9999999999.99', 2]], // the first line and the template for new ones
        route('licenses.edit', $w['license']) => ['name="price"' => ['99999999.99', 1], 'name="new_price"' => ['99999999.99', 1]],
        route('subscription-history.index', $w['client']) => ['name="new_price"' => ['99999999.99', 1]],
        route('leads.create') => ['name="expected_value"' => ['9999999999.99', 1]],
    ];
    foreach ($pages as $page => $inputs) {
        $html = $this->get($page)->assertOk()->getContent();
        foreach ($inputs as $name => $limits) {
            preg_match_all('/<input[^>]*' . preg_quote($name, '/') . '[^>]*>/', $html, $m);
            $found = collect($m[0])->map(fn ($tag) => preg_match('/\smax="([^"]+)"/', $tag, $max) ? $max[1] : null)->countBy()->all();
            $expected = collect(array_chunk($limits, 2))->mapWithKeys(fn ($pair) => [$pair[0] => $pair[1]])->all();
            expect($found)->toBe($expected, "{$name} on {$page}");
        }
    }
});
