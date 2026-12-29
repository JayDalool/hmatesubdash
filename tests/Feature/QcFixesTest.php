<?php

use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contract;
use App\Models\Installation;
use App\Models\Payment;
use App\Models\User;
use App\Services\TicketWebhooks;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

afterEach(function () {
    Carbon::setTestNow();
    TicketWebhooks::$resolver = null;
});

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
    // Above 0 but saved and shown as 0.00.
    $this->post(route('clients.payments.store', $client), ['amount' => '0.004', 'paid_at' => '2027-01-10'])
        ->assertSessionHasErrors('amount');
    expect(Payment::count())->toBe(0);

    $payment = $client->payments()->create(['amount' => 50, 'currency' => 'USD', 'paid_at' => '2027-01-10']);
    $this->put(route('payments.update', $payment), ['amount' => '0.00', 'paid_at' => '2027-01-10'])
        ->assertSessionHasErrors('amount');
    $this->put(route('payments.update', $payment), ['amount' => '0.004', 'paid_at' => '2027-01-10'])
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

});

function qcCsv($response): array
{
    $lines = preg_split('/\R/', trim(substr($response->streamedContent(), 3)));

    return array_map(fn ($line) => str_getcsv($line, ',', '"', ''), $lines);
}

test('CSV exports write amounts with two decimals and no thousands separator', function () {
    Carbon::setTestNow('2027-01-10 10:00:00');
    $client = Client::factory()->create(['name' => 'North Clinic']);
    $this->actingAs(User::factory()->create());

    $client->payments()->create(['amount' => 1200.4, 'currency' => 'USD', 'paid_at' => '2027-01-02']);
    $client->payments()->create(['amount' => 12345, 'currency' => 'USD', 'paid_at' => '2027-01-03']);

    $payments = qcCsv($this->get(route('reports.show', ['payments', 'format' => 'csv']))->assertOk());
    expect(array_column(array_slice($payments, 1), 4))->toBe(['1200.40', '12345.00']);

    foreach ([['C-1', 1000, null], ['C-2', 100, 150]] as [$number, $value, $paid]) {
        $contract = new Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01',
            'start_date' => '2027-01-01', 'value' => $value, 'currency' => 'USD']);
        $contract->number = $number;
        $contract->save();
        if ($paid) {
            $client->payments()->create(['contract_id' => $contract->id, 'amount' => $paid, 'currency' => 'USD', 'paid_at' => '2026-12-01']);
        }
    }

    $balances = qcCsv($this->get(route('reports.show', ['balances', 'format' => 'csv']))->assertOk());
    // Value, Paid, Balance, Overdue
    expect(array_slice($balances[1], 3, 4))->toBe(['1000.00', '0.00', '1000.00', '0.00'])
        ->and(array_slice($balances[2], 3, 4))->toBe(['100.00', '150.00', '-50.00', '0.00']);

});

test('license change history saved in the same second lists the newest change first', function () {
    $license = ClientProductSubscription::factory()->create();
    $at = '2027-01-10 10:00:00';
    foreach (['created', 'edited'] as $action) {
        $log = new ClientProductSubscriptionLog(['client_product_subscription_id' => $license->id, 'client_id' => $license->client_id, 'action' => $action]);
        $log->created_at = $log->updated_at = $at;
        $log->save();
    }

    expect($license->logs()->pluck('action')->all())->toBe(['edited', 'created'])
        ->and($license->load('logs')->logs->pluck('action')->all())->toBe(['edited', 'created']);
});

test('an unchanged webhook URL whose host no longer resolves does not block saving other fields', function () {
    $client = Client::factory()->create();
    $installation = Installation::create(['client_id' => $client->id, 'name' => 'North', 'instance_id' => 'hm-north-01',
        'webhook_url' => 'https://north.example.test/api/hub/webhook', 'status' => 'active']);
    $this->actingAs(User::factory()->role('technical')->create());
    // The tunnel is down: no host resolves.
    TicketWebhooks::$resolver = fn (string $host) => [];
    $form = ['client_id' => $client->id, 'name' => 'North clinic', 'instance_id' => 'hm-north-01', 'status' => 'active'];

    $this->put(route('installations.update', $installation), $form + ['webhook_url' => 'https://north.example.test/api/hub/webhook'])
        ->assertSessionHasNoErrors();
    expect($installation->fresh()->name)->toBe('North clinic');

    $this->put(route('installations.update', $installation), ['name' => 'Moved'] + $form + ['webhook_url' => 'https://moved.example.test/api/hub/webhook'])
        ->assertSessionHasErrors('webhook_url');
    expect($installation->fresh()->only('name', 'webhook_url'))->toBe(['name' => 'North clinic', 'webhook_url' => 'https://north.example.test/api/hub/webhook']);

    $this->post(route('installations.store'), ['instance_id' => 'hm-new'] + $form + ['webhook_url' => 'https://north.example.test/api/hub/webhook'])
        ->assertSessionHasErrors('webhook_url');
});

test('login sends a user who may not open the dashboard to the first page they may open', function () {
    $user = User::factory()->role('staff')->create(['email' => 'no-dashboard@example.test', 'revoked_permissions' => ['clients.view']]);
    $login = fn () => $this->post('/login', ['email' => 'no-dashboard@example.test', 'password' => 'password']);

    // Leads is the first page in their menu after the dashboard; Reports, open to everyone, comes last.
    $login()->assertRedirect(route('leads.index', absolute: false));
    // The logo on every page leads to the same first page, never to the dashboard they may not open.
    $this->get(route('leads.index'))->assertOk()->assertDontSee('href="'.route('dashboard').'"', false);
    $this->post('/logout');

    // The bare address leads to the dashboard, which this user may not open.
    $this->get('/')->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect(route('login'));
    $login()->assertRedirect(route('leads.index', absolute: false));
    $this->post('/logout');

    // A page they asked for and may open is kept.
    $this->get(route('tickets.index'))->assertRedirect(route('login'));
    $login()->assertRedirect(route('tickets.index'));
    $this->post('/logout');

    // With nothing else allowed, the pages open to everyone signed in.
    $user->forceFill(['role' => 'viewer'])->save();
    $login()->assertRedirect(route('reports.index', absolute: false));
    $this->get(route('reports.index'))->assertOk();
});

test('login still sends a user who may open the dashboard there', function () {
    User::factory()->role('viewer')->create(['email' => 'viewer@example.test']);

    $this->post('/login', ['email' => 'viewer@example.test', 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
});

test('the client timeline lists only the types the user may see', function () {
    $client = Client::factory()->create();
    $link = fn (string $type) => route('clients.timeline', [$client, 'type' => $type]);

    $this->actingAs(User::factory()->role('viewer')->create());
    $page = $this->get(route('clients.timeline', $client))->assertOk();
    foreach (['subscription', 'note', 'reminder'] as $type) {
        $page->assertSee($link($type));
    }
    foreach (['quotation', 'contract', 'payment', 'ticket', 'backup', 'access', 'lead'] as $type) {
        $page->assertDontSee($link($type));
    }
    $this->get($link('payment'))->assertOk();
    // A type sent as a list is ignored, not a server error.
    $this->get(route('clients.timeline', [$client, 'type' => ['note']]))->assertOk()->assertSee($link('note'));

    $this->actingAs(User::factory()->role('staff')->create());
    $page = $this->get(route('clients.timeline', $client))->assertOk();
    foreach (['subscription', 'quotation', 'contract', 'payment', 'ticket', 'lead'] as $type) {
        $page->assertSee($link($type));
    }
    $page->assertDontSee($link('backup'))->assertDontSee($link('access'));
});

test('a refused form on the client or branch page says why, once', function () {
    $this->actingAs(User::factory()->create());
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $refused = fn (string $from, string $method, string $url, array $data) => $this->from($from)->followingRedirects()
        ->call($method, $url, $data)->assertOk()->getContent();

    foreach ([route('clients.show', $client), route('branches.show', [$client, $branch])] as $from) {
        $page = $refused($from, 'POST', route('clients.payments.store', $client), ['amount' => '0', 'paid_at' => '2027-01-10']);
        expect(substr_count($page, 'The amount field must be at least 0.01.'))->toBe(1);
    }

    // The start-a-subscription form on the branch's Subscription tab.
    $page = $refused(route('branches.show', [$client, $branch, 'tab' => 'subscription']), 'PUT',
        route('branches.subscription.update', $branch), ['is_suspended' => 0]);
    expect(substr_count($page, 'The subscription plan id field is required.'))->toBe(1);
});
