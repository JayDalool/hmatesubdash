<?php

use App\Models\Feature;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\DB;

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
