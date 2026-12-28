<?php

use App\Models\Attachment;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Payment;
use App\Models\User;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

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

test('signed-in pages are not stored by the browser, and file downloads still work', function () {
    Storage::fake('local');
    $client = Client::factory()->create();
    $this->actingAs(User::factory()->create());

    foreach ([route('dashboard'), route('clients.show', $client), route('profile.edit'), route('password.confirm')] as $url) {
        expect($this->get($url)->assertOk()->headers->get('Cache-Control'))->toContain('no-store');
    }

    $this->post(route('attachments.store', ['clients', $client->id]), ['file' => UploadedFile::fake()->createWithContent('po.pdf', 'scan')])
        ->assertSessionHasNoErrors();
    $download = $this->get(route('attachments.download', Attachment::sole()))->assertOk()->assertDownload('po.pdf');
    expect($download->streamedContent())->toBe('scan');

    $this->get(route('reports.show', ['payments', 'format' => 'csv']))->assertOk()->assertDownload();
});

test('the contract page shows next due, instalment and subscription amounts with a currency', function () {
    Carbon::setTestNow('2027-01-10 10:00:00');
    $client = Client::factory()->create();
    $this->actingAs(User::factory()->create());

    $contract = new Contract([
        'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01',
        'start_date' => '2027-01-01', 'value' => 1700.40, 'currency' => 'JOD',
    ]);
    $contract->number = Contract::nextNumber();
    $contract->save();
    $contract->instalments()->create(['due_date' => '2027-02-01', 'amount' => 1200.40]);
    $contract->instalments()->create(['due_date' => '2027-03-01', 'amount' => 500]);
    $client->payments()->create(['contract_id' => $contract->id, 'amount' => 50, 'currency' => 'JOD', 'paid_at' => '2027-01-05']);
    $client->payments()->create(['contract_id' => $contract->id, 'amount' => 25.5, 'currency' => 'JOD', 'paid_at' => '2027-01-06']);
    ClientProductSubscription::factory()->create(['client_id' => $client->id, 'contract_id' => $contract->id, 'price' => 99.5]);

    $this->get(route('contracts.show', $contract))->assertOk()
        ->assertSee('Next due: 2027-02-01 · 1,124.90 JOD')
        ->assertSee('1,200.40 JOD')
        ->assertSee('500.00 JOD')
        ->assertSee('25.50 JOD')
        // Subscription prices are in the Settings currency, as on the other pages.
        ->assertSee('99.50 ' . Settings::currency() . '/mo');

    Carbon::setTestNow();
});
