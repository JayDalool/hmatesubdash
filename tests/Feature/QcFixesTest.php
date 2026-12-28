<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('a disabled user who is still signed in cannot change their password, and can still log out', function () {
    $user = User::factory()->role('disabled')->create(['email' => 'disabled@example.test']);

    $this->actingAs($user)->put('/password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect(route('login'));

    $this->assertGuest();
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();

    $this->actingAs($user)->post('/logout')->assertRedirect();
    $this->assertGuest();
});
