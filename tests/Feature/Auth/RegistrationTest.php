<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('public sign-up is closed', function () {
    $this->get('/register')->assertNotFound();

    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

test('public pages still load without a sign-up link', function () {
    $this->get('/')->assertOk()->assertDontSee('/register');
    $this->get('/login')->assertOk()->assertDontSee('/register');
});

test('staff accounts can be created from the server and can sign in', function () {
    $this->artisan('user:create', ['name' => 'Staff Member', 'email' => 'Staff@Example.com'])
        ->expectsQuestion('Password', 'a-long-password')
        ->expectsQuestion('Confirm password', 'a-long-password')
        ->assertSuccessful();

    $user = User::where('email', 'staff@example.com')->firstOrFail();
    expect(Hash::check('a-long-password', $user->password))->toBeTrue();

    $this->post('/login', ['email' => 'staff@example.com', 'password' => 'a-long-password']);
    $this->assertAuthenticatedAs($user);
});

test('account creation rejects mismatched passwords and duplicate emails', function () {
    $this->artisan('user:create', ['name' => 'Staff', 'email' => 'staff@example.com'])
        ->expectsQuestion('Password', 'a-long-password')
        ->expectsQuestion('Confirm password', 'something-else')
        ->assertFailed();
    expect(User::count())->toBe(0);

    User::factory()->create(['email' => 'staff@example.com']);

    $this->artisan('user:create', ['name' => 'Staff', 'email' => 'staff@example.com'])
        ->expectsQuestion('Password', 'a-long-password')
        ->expectsQuestion('Confirm password', 'a-long-password')
        ->assertFailed();
    expect(User::count())->toBe(1);
});
