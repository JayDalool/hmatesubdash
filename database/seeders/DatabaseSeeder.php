<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Client;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */


public function run()
{
    // Adds the account (or resets it) rather than emptying users first: on MySQL a table other
    // tables refer to cannot be truncated, and a second run should not delete anyone's account.
    // New accounts default to viewer; the seeded account has to be able to set up the rest.
    User::firstOrNew(['email' => 'test@example.com'])->forceFill([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'email_verified_at' => now(),
        'password' => bcrypt('password'), // Or use Hash::make()
        'remember_token' => Str::random(10),
        'role' => 'admin',
    ])->save();
        $this->call([
            SubscriptionPlanSeeder::class,
            //FeatureSeeder::class,
        ]);
        Client::factory()->count(10)->withSubscription()->create();
    }
}
