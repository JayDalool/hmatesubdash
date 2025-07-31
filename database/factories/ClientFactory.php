<?php

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

class ClientFactory extends Factory
{
    protected $model = Client::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company,
            'location' => $this->faker->city, // ✅ Add this line
            'db_host' => '127.0.0.1',
            'db_port' => '3306',
            'db_name' => $this->faker->slug,
            'db_username' => 'root',
            'db_password' => 'password',
            'subscription_start_date' => now(),
            'subscription_end_date' => now()->addMonths(6),
            'renewal_date' => now()->addYear(),
            'price_per_month' => $this->faker->randomFloat(2, 10, 100),
        ];
    }


}
