<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Client;
use Illuminate\Support\Str;

use Illuminate\Support\Facades\DB;
class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */


public function run()
{
    DB::table('users')->truncate(); // Clears all existing users

    User::create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'email_verified_at' => now(),
        'password' => bcrypt('password'), // Or use Hash::make()
        'remember_token' => Str::random(10),
    ]);
        $this->call([
            SubscriptionPlanSeeder::class,
            //FeatureSeeder::class,
        ]);
        Client::factory()->count(10)->withSubscription()->create();
    }
}
