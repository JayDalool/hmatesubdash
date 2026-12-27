<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ClientProductSubscription>
 */
class ClientProductSubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'branch_id' => null,
            // Resolved in order, so the plan comes before the product it decides.
            'subscription_plan_id' => fn () => SubscriptionPlan::whereNotNull('product_id')->value('id'),
            'product_id' => fn (array $attributes) => $attributes['subscription_plan_id']
                ? SubscriptionPlan::find($attributes['subscription_plan_id'])->product_id
                : Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true])->id,
            'term' => 'monthly',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonths(6)->toDateString(),
            'status' => 'active',
            'price' => $this->faker->randomFloat(2, 10, 100),
            'discount_percent' => 0,
        ];
    }
}
