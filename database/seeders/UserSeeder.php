<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::truncate(); // Optional: clears the table

        User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'), // Default password
        ]);

        User::create([
            'name' => 'Client Manager',
            'email' => 'manager@example.com',
            'password' => Hash::make('password'),
        ]);

        User::factory()->count(3)->create(); // Optional: adds extra test users
    }
}
