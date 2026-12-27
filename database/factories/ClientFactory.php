<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\ClientProductSubscription;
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
        ];
    }

    // A client-wide subscription to the first plan, running for the next six months.
    public function withSubscription(): static
    {
        return $this->afterCreating(function (Client $client) {
            ClientProductSubscription::factory()->for($client)->create();
        });
    }


}
