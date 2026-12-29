<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\User;

test('a payment can be recorded without a payment method', function () {
    $client = Client::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('clients.payments.store', $client), ['amount' => 250, 'paid_at' => '2026-12-01'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('clients.show', $client));

    $payment = $client->payments()->sole();
    expect((float) $payment->amount)->toBe(250.0)
        ->and($payment->method)->toBeNull();
});

test('a branch payment keeps its method and returns to the branch page', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'Main']);

    $this->actingAs(User::factory()->create())
        ->post(route('clients.payments.store', $client), [
            'amount' => 99.5,
            'paid_at' => '2026-12-01',
            'method' => 'bank',
            'branch_id' => $branch->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('branches.show', [$client, $branch, 'tab' => 'payments']));

    expect($client->payments()->sole()->only(['method', 'branch_id']))
        ->toBe(['method' => 'bank', 'branch_id' => $branch->id]);
});
