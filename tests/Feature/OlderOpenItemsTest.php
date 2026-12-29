<?php

use App\Models\Client;
use App\Models\Feature;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('plans and features link through feature_subscription_plan, from either side', function () {
    $product = Product::create(['code' => 'HMATE', 'name' => 'H-Mate', 'is_active' => true]);
    $plan = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PLUS', 'price' => 499, 'duration_days' => 30, 'features' => ['Billing']]);
    $other = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PRO', 'price' => 999, 'duration_days' => 30]);
    $billing = Feature::create(['product_id' => $product->id, 'name' => 'Billing']);
    $pharmacy = Feature::create(['product_id' => $product->id, 'name' => 'Pharmacy']);

    $plan->features()->attach($billing);
    $pharmacy->plans()->attach($other);
    $pharmacy->subscriptionPlans()->attach($plan);

    expect($plan->features()->orderBy('name')->pluck('name')->all())->toBe(['Billing', 'Pharmacy'])
        ->and($other->features()->pluck('name')->all())->toBe(['Pharmacy'])
        ->and($billing->plans()->pluck('name')->all())->toBe(['PLUS'])
        ->and($pharmacy->subscriptionPlans()->orderBy('name')->pluck('name')->all())->toBe(['PLUS', 'PRO'])
        // The pivot rows carry their timestamps; the JSON column is untouched.
        ->and(DB::table('feature_subscription_plan')->whereNull('created_at')->count())->toBe(0)
        ->and($plan->fresh()->features)->toBe(['Billing']);
});

test('the plan seeder stores features as a JSON list, not a JSON string', function () {
    $this->seed(SubscriptionPlanSeeder::class);

    $plus = SubscriptionPlan::where('name', 'PLUS')->firstOrFail();
    expect($plus->features)->toBeArray()->toContain('Billing & Payments')
        ->and(json_decode(DB::table('subscription_plans')->where('name', 'PLUS')->value('features'), true))->toBe($plus->features)
        ->and(SubscriptionPlan::pluck('features')->every(fn ($features) => is_array($features) && count($features) > 5))->toBeTrue();
});

test('every fillable or cast client attribute is a clients column', function () {
    $columns = Schema::getColumnListing('clients');
    $client = new Client;

    expect(array_values(array_diff($client->getFillable(), $columns)))->toBe([])
        ->and(array_values(array_diff(array_keys($client->getCasts()), $columns)))->toBe([]);
});
