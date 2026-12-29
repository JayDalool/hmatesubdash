<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contact;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SubscriptionPriceHistory;
use App\Models\User;
use Carbon\Carbon;

function createBranch(Client $client, array $overrides = []): Branch
{
    return Branch::create(array_merge([
        'client_id' => $client->id,
        'name' => 'Main Branch',
        'location' => 'Doha',
        'db_host' => '127.0.0.1',
        'db_name' => 'branch_db',
        'db_port' => '3306',
        'db_username' => 'root',
        'db_password' => 'branch-secret',
    ], $overrides));
}

function createProduct(array $overrides = []): Product
{
    static $counter = 1;

    $number = $counter++;

    return Product::create(array_merge([
        'name' => "Product {$number}",
        'code' => "PRODUCT_{$number}",
        'description' => 'Test product',
        'is_active' => true,
    ], $overrides));
}

test('guests are redirected from protected routes and users can log in and out', function () {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/clients')->assertRedirect('/login');

    $user = User::factory()->create();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect('/clients');
    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
});

test('client and branch workflows work and nested branch routes are scoped to the owning client', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->post('/clients', [
        'name' => 'Acme Corp',
        'location' => 'Winnipeg',
    ])->assertRedirect('/clients');

    $client = Client::where('name', 'Acme Corp')->firstOrFail();

    $this->get(route('clients.show', $client))->assertOk()->assertSee('Acme Corp');
    // Branch subscriptions are set on the branch's Subscription tab, not on the branch form.
    $this->get(route('branches.create', $client))->assertOk()
        ->assertDontSee('name="price_per_month"', false)
        ->assertSee('Subscription tab');

    $this->put(route('clients.update', $client), [
        'name' => 'Acme Corp Updated',
        'location' => 'Brandon',
    ])->assertRedirect('/clients');

    $client->refresh();
    expect($client->name)->toBe('Acme Corp Updated');
    expect($client->location)->toBe('Brandon');

    $this->post(route('branches.store', $client), [
        'name' => 'Downtown Branch',
        'location' => 'Downtown',
        'db_name' => 'downtown_db',
        'db_host' => '10.0.0.10',
    ])->assertSessionHasNoErrors();

    $branch = $client->branches()->where('name', 'Downtown Branch')->firstOrFail();
    expect($branch->subscriptions()->count())->toBe(0);

    $this->put(route('branches.update', [$client, $branch]), [
        'name' => 'Downtown Branch Updated',
        'location' => 'Exchange District',
        'db_host' => '10.0.0.20',
        'db_port' => '3306',
        'db_name' => 'downtown_db_v2',
        'db_username' => 'branch_user',
        'db_password' => 'branch-pass',
    ])->assertSessionHasNoErrors();

    $branch->refresh();
    expect($branch->name)->toBe('Downtown Branch Updated');
    expect($branch->db_host)->toBe('10.0.0.20');

    $otherClient = Client::factory()->create();
    $this->get(route('branches.show', [$otherClient, $branch]))->assertNotFound();
    $this->get(route('branches.edit', [$otherClient, $branch]))->assertNotFound();

    $this->delete(route('branches.destroy', [$client, $branch]))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('branches', ['id' => $branch->id]);

    $this->delete(route('clients.destroy', $client))->assertRedirect('/clients');
    $this->assertDatabaseMissing('clients', ['id' => $client->id]);
});

test('contacts payments and subscription history enforce same-client branches and complete their CRUD workflows', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $client = Client::factory()->create();
    ClientProductSubscription::factory()->for($client)->create(['price' => 100]);
    $otherClient = Client::factory()->create();
    $ownBranch = createBranch($client);
    $branchSubscription = ClientProductSubscription::factory()->for($client)->create([
        'branch_id' => $ownBranch->id,
        'price' => 40.00,
    ]);
    $foreignBranch = createBranch($otherClient, ['name' => 'Foreign Branch']);

    $this->post(route('clients.contacts.store', $client), [
        'name' => 'Primary Contact',
        'email' => 'contact@example.com',
        'phone' => '555-0001',
        'location' => 'Front Desk',
        'branch_id' => $ownBranch->id,
    ])->assertSessionHasNoErrors();

    $contact = Contact::where('name', 'Primary Contact')->firstOrFail();
    expect($contact->branch_id)->toBe($ownBranch->id);

    $this->put(route('contacts.update', $contact), [
        'name' => 'Primary Contact Updated',
        'email' => 'updated@example.com',
        'phone' => '555-9999',
        'location' => 'Support',
    ])->assertSessionHasNoErrors();

    $contact->refresh();
    expect($contact->name)->toBe('Primary Contact Updated');

    $this->post(route('clients.contacts.store', $client), [
        'name' => 'Invalid Contact',
        'branch_id' => $foreignBranch->id,
    ])->assertSessionHasErrors('branch_id');

    $this->delete(route('contacts.destroy', $contact))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('contacts', ['id' => $contact->id]);

    $this->post(route('clients.payments.store', $client), [
        'amount' => 75.25,
        'paid_at' => '2026-04-15',
        'method' => 'bank',
        'branch_id' => $ownBranch->id,
    ])->assertSessionHasNoErrors();

    $payment = Payment::where('client_id', $client->id)->firstOrFail();
    expect($payment->branch_id)->toBe($ownBranch->id);

    $this->put(route('payments.update', $payment), [
        'amount' => 88.50,
        'paid_at' => '2026-04-20',
        'method' => 'online',
    ])->assertSessionHasNoErrors();

    $payment->refresh();
    expect((float) $payment->amount)->toBe(88.50);
    expect($payment->method)->toBe('online');

    $this->post(route('clients.payments.store', $client), [
        'amount' => 10,
        'paid_at' => '2026-04-21',
        'method' => 'cash',
        'branch_id' => $foreignBranch->id,
    ])->assertSessionHasErrors('branch_id');

    $this->delete(route('payments.destroy', $payment))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('payments', ['id' => $payment->id]);

    $this->post(route('subscription-history.store', $client), [
        'branch_id' => $ownBranch->id,
        'new_price' => 60.00,
        'reason' => 'Quarterly adjustment',
    ])->assertSessionHasNoErrors();

    $priceHistory = SubscriptionPriceHistory::where('client_id', $client->id)->latest('id')->firstOrFail();
    expect((float) $priceHistory->old_price)->toBe(40.00);
    expect((float) $priceHistory->new_price)->toBe(60.00);

    expect($priceHistory->client_product_subscription_id)->toBe($branchSubscription->id);
    expect((float) $branchSubscription->fresh()->price)->toBe(60.00);

    $this->post(route('subscription-history.store', $client), [
        'branch_id' => $foreignBranch->id,
        'new_price' => 70.00,
    ])->assertSessionHasErrors('branch_id');
});

test('products licenses activity logs and expiry alerts behave correctly', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $client = Client::factory()->create();

    $this->post(route('products.store'), [
        'name' => 'HMATE',
        'description' => 'Main system',
        'is_active' => 1,
    ])->assertRedirect('/products');

    $product = Product::where('name', 'HMATE')->firstOrFail();
    expect($product->code)->toBe('HMATE');

    $this->post(route('products.store'), [
        'name' => 'HMATE',
        'description' => 'Duplicate product',
    ])->assertSessionHasErrors('name');

    $this->put(route('products.update', $product), [
        'name' => 'HMATE',
        'code' => 'HMATE',
        'description' => 'Deactivated for test',
    ])->assertRedirect('/products');

    $product->refresh();
    expect($product->is_active)->toBeFalse();

    $expiringProduct = createProduct(['name' => 'HRMATE', 'code' => 'HRMATE']);
    $expiredProduct = createProduct(['name' => 'PHARMACY', 'code' => 'PHARMACY']);

    $today = Carbon::today();

    $this->post(route('licenses.store'), [
        'client_id' => $client->id,
        'term' => 'annual',
        'product_id' => $expiringProduct->id,
        'license_key' => 'LIC-EXPIRING',
        'start_date' => $today->toDateString(),
        'end_date' => $today->copy()->addDays(30)->toDateString(),
        'price' => 100,
        'notes' => 'Initial expiring license',
    ])->assertSessionHasNoErrors();

    $expiringLicense = ClientProductSubscription::where('product_id', $expiringProduct->id)->firstOrFail();
    expect($expiringLicense->status)->toBe('expiring');
    expect($expiringLicense->days_until_expiry)->toBe(30);

    $this->post(route('licenses.store'), [
        'client_id' => $client->id,
        'term' => 'annual',
        'product_id' => $expiredProduct->id,
        'license_key' => 'LIC-EXPIRED',
        'start_date' => $today->copy()->subDays(90)->toDateString(),
        'end_date' => $today->copy()->subDay()->toDateString(),
        'price' => 50,
    ])->assertSessionHasNoErrors();

    // Expiry Alerts is now the Licenses list's Needs renewal view: the old address redirects there.
    $this->get('/expiry-alerts?status=expiring')->assertRedirect(route('licenses.index', ['view' => 'renewal']));
    $this->get('/expiry-alerts?status=expired')->assertRedirect(route('licenses.index', ['view' => 'renewal']));

    $listed = collect($this->followingRedirects()->get('/expiry-alerts?status=expiring')
        ->assertOk()
        ->assertSee($client->name)
        ->viewData('licenses')->items());
    expect($listed->pluck('product_id'))->toContain($expiringProduct->id, $expiredProduct->id)
        ->and($listed->pluck('calculated_status')->unique()->sort()->values()->all())->toBe(['expired', 'expiring']);

    $this->put(route('licenses.update', $expiringLicense), [
        'client_id' => $client->id,
        'product_id' => $expiringProduct->id,
        'license_key' => 'LIC-EXPIRING-UPDATED',
        'start_date' => $today->toDateString(),
        'end_date' => $today->copy()->addDays(180)->toDateString(),
        'price' => 250,
        'notes' => 'Extended and repriced',
        'status' => 'active',
    ])->assertSessionHasNoErrors();

    $expiringLicense->refresh();
    expect($expiringLicense->status)->toBe('active');
    expect((float) $expiringLicense->price)->toBe(250.00);

    $editLog = ClientProductSubscriptionLog::where('client_product_subscription_id', $expiringLicense->id)
        ->where('action', 'edited')
        ->firstOrFail();

    expect($editLog->note)->toContain('Price changed from $100.00 to $250.00');

    $this->delete(route('licenses.destroy', $expiringLicense))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('client_product_subscriptions', ['id' => $expiringLicense->id]);

    expect(ClientProductSubscriptionLog::where('product_id', $expiringProduct->id)->count())->toBe(3);
    $this->assertDatabaseHas('client_product_subscription_logs', [
        'product_id' => $expiringProduct->id,
        'action' => 'deleted',
    ]);
});

test('database credentials preserve existing passwords and never render plaintext secrets', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $client = Client::factory()->create([
        'db_host' => 'db.example.test',
        'db_port' => '3306',
        'db_name' => 'client_db',
        'db_username' => 'client_user',
        'db_password' => 'super-secret-client',
    ]);

    $branch = createBranch($client, [
        'db_password' => 'super-secret-branch',
    ]);

    $this->get(route('clients.show', $client) . '?tab=db')
        ->assertOk()
        ->assertDontSee('super-secret-client');

    $this->get(route('branches.show', [$client, $branch]))
        ->assertOk()
        ->assertDontSee('super-secret-branch');

    $this->put(route('clients.db.update', $client), [
        'db_host' => 'db-updated.example.test',
        'db_port' => '3306',
        'db_name' => 'client_db',
        'db_username' => 'client_user',
        'db_password' => '',
        'link' => '',
        'subscription_start_date' => '',
        'subscription_end_date' => '',
    ])->assertSessionHasNoErrors();

    $client->refresh();
    expect($client->db_host)->toBe('db-updated.example.test');
    expect($client->db_password)->toBe('super-secret-client');

    $this->put(route('branches.db.update', ['client' => $client->id, 'branch' => $branch->id]), [
        'db_host' => 'branch-updated.example.test',
        'db_port' => '3306',
        'db_name' => 'branch_db',
        'db_username' => 'root',
        'db_password' => '',
        'link' => '',
        'subscription_start_date' => '',
        'subscription_end_date' => '',
    ])->assertSessionHasNoErrors();

    $branch->refresh();
    expect($branch->db_host)->toBe('branch-updated.example.test');
    expect($branch->db_password)->toBe('super-secret-branch');
});
