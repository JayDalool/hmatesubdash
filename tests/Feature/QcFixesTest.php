<?php

use App\Models\Client;
use App\Models\Payment;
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

test('a payment of 0 is refused when it is added and when it is changed', function () {
    $client = Client::factory()->create();
    $this->actingAs(User::factory()->role('staff')->create());

    $this->post(route('clients.payments.store', $client), ['amount' => '0', 'paid_at' => '2027-01-10'])
        ->assertSessionHasErrors('amount');
    expect(Payment::count())->toBe(0);

    $payment = $client->payments()->create(['amount' => 50, 'currency' => 'USD', 'paid_at' => '2027-01-10']);
    $this->put(route('payments.update', $payment), ['amount' => '0.00', 'paid_at' => '2027-01-10'])
        ->assertSessionHasErrors('amount');
    expect((float) $payment->fresh()->amount)->toBe(50.0);

    $this->put(route('payments.update', $payment), ['amount' => '0.01', 'paid_at' => '2027-01-10'])
        ->assertSessionHasNoErrors();
    expect((float) $payment->fresh()->amount)->toBe(0.01);
});
