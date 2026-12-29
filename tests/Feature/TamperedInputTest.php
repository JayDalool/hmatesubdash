<?php

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Installation;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPriceHistory;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VaultCredential;

// A tampered request posts a list (field[]=x) where the form sends one value. It must be refused
// with a validation error, and the form shown again after the refused save must open: no 500 on
// the POST (a string function, a date compare or the insert meeting the list) or on the GET (the
// view printing the list old() gives back). A list of ids that all exist passes `exists` alone,
// so the id rules also need `integer`.

function tamperedWorld(): array
{
    $admin = User::factory()->role('admin')->create();
    $tech = User::factory()->role('technical')->create();
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $product = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $plan = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PLUS', 'price' => 499]);
    $plan2 = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PRO', 'price' => 799]);
    $installation = Installation::create(['client_id' => $client->id, 'name' => 'North H-Mate', 'instance_id' => 'hm-north-01', 'status' => 'active']);
    $ticket = new Ticket(['client_id' => $client->id, 'source' => 'manual', 'subject' => 'Printer', 'priority' => 'medium', 'status' => 'new']);
    $ticket->forceFill(['number' => Ticket::nextNumber()])->save();
    $contract = new Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => 1000, 'currency' => 'USD']);
    $contract->forceFill(['number' => Contract::nextNumber()])->save();
    $license = ClientProductSubscription::factory()->for($client)->create(['product_id' => $product->id, 'subscription_plan_id' => $plan->id, 'term' => 'monthly']);
    $access = function (string $status, array $fill = []) use ($client, $tech) {
        $request = new AccessRequest(['client_id' => $client->id, 'environment' => 'production', 'reason' => 'Check printer', 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id]);
        $request->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id, 'status' => $status] + $fill)->save();

        return $request;
    };
    $pending = $access('pending');
    $active = $access('active', ['approved_minutes' => 60, 'started_at' => now(), 'expires_at' => now()->addHour()]);

    return compact('admin', 'tech', 'client', 'branch', 'product', 'plan', 'plan2', 'installation', 'ticket', 'contract', 'license', 'pending', 'active');
}

// Form => [method, action, page the form is on, a valid post, who posts, error bag].
function tamperedForms(array $w): array
{
    extract($w);
    $tab = fn (string $tab) => route('clients.show', [$client, 'tab' => $tab]);

    return [
        'access request' => ['post', route('access.store'), route('access.create'), [
            'client_id' => $client->id, 'branch_id' => $branch->id, 'installation_id' => $installation->id, 'ticket_id' => $ticket->id,
            'environment' => 'production', 'reason' => 'Check printer', 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id,
        ]],
        'access decision' => ['post', route('access.decide', $pending), route('access.show', $pending), ['decision' => 'approve', 'approved_minutes' => 30, 'password' => 'password']],
        'access close' => ['post', route('access.close', $active), route('access.show', $active), [
            'work_performed' => 'Cleared the queue', 'actions_taken' => 'Restarted spooler', 'outcome' => 'resolved', 'follow_up' => 'None',
        ], $tech],
        'access revoke' => ['post', route('access.revoke', $active), route('access.show', $active), ['end_reason' => 'Done early', 'password' => 'password']],
        'backup' => ['post', route('backups.store'), route('backups.create'), [
            'client_id' => $client->id, 'branch_id' => $branch->id, 'installation_id' => $installation->id, 'name' => 'Nightly', 'type' => 'nas',
            'expected_every_hours' => 24, 'status' => 'successful',
        ]],
        'vault' => ['post', route('vault.store'), route('vault.create'), [
            'client_id' => $client->id, 'branch_id' => $branch->id, 'installation_id' => $installation->id, 'label' => 'Server login', 'kind' => 'server', 'secret' => 'Fake-Secret-7x',
        ]],
        'installation' => ['post', route('installations.store'), route('installations.create'), [
            'client_id' => $client->id, 'branch_id' => $branch->id, 'product_id' => $product->id, 'name' => 'South H-Mate', 'instance_id' => 'hm-south-01', 'status' => 'active',
        ]],
        'lead' => ['post', route('leads.store'), route('leads.create'), ['company_name' => 'Lakeside Clinic', 'product_id' => $product->id, 'subscription_plan_id' => $plan->id]],
        'quotation' => ['post', route('quotations.store'), route('quotations.create'), [
            'client_id' => $client->id, 'issue_date' => '2027-03-01', 'valid_until' => '2027-04-01',
            'items' => [['product_id' => $product->id, 'subscription_plan_id' => $plan->id, 'branch_id' => $branch->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 5988]],
        ]],
        'contract' => ['post', route('contracts.store'), route('contracts.create'), [
            'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'value' => 1000,
        ]],
        'license' => ['post', route('licenses.store'), route('licenses.create'), [
            'client_id' => $client->id, 'product_id' => $product->id, 'branch_id' => $branch->id, 'subscription_plan_id' => $plan->id, 'term' => 'monthly',
            'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'price' => 499,
        ]],
        'license page' => ['put', route('licenses.update', $license), route('licenses.edit', $license), [
            'client_id' => $client->id, 'product_id' => $product->id, 'subscription_plan_id' => $plan->id, 'term' => 'monthly',
            'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'price' => 499, 'status' => 'active',
        ]],
        'license change' => ['post', route('licenses.lifecycle', $license), route('licenses.edit', $license), [
            'action' => 'change_plan', 'effective_date' => today()->toDateString(), 'new_plan_id' => $plan2->id, 'new_price' => 799, 'reason' => 'Upgrade',
        ]],
        'subscription' => ['put', route('branches.subscription.update', $branch), route('branches.show', [$client, $branch, 'tab' => 'subscription']), [
            'subscription_plan_id' => $plan->id, 'subscription_start_date' => '2027-01-01', 'term' => 'monthly', 'is_suspended' => 0,
        ]],
        'client database' => ['post', route('clients.db.store', $client), $tab('support'), [
            'db_host' => '10.0.0.5', 'db_port' => '3306', 'db_name' => 'cedar', 'db_username' => 'cedar', 'link' => 'https://example.com',
        ]],
        'branch database' => ['put', route('branches.db.update', [$client, $branch]), route('branches.show', [$client, $branch]), [
            'db_host' => '10.0.0.6', 'db_port' => '3306', 'db_name' => 'north', 'db_username' => 'north', 'link' => 'https://example.com',
        ]],
        'contact' => ['post', route('clients.contacts.store', $client), $tab('people'), ['_form' => 'contact', 'name' => 'Dana', 'email' => 'dana@example.com', 'branch_id' => $branch->id]],
        'branch' => ['post', route('branches.store', $client), $tab('people'), ['_form' => 'branch', 'name' => 'South', 'location' => 'Selkirk']],
        'note' => ['post', route('clients.notes.store', $client), $tab('notes'), ['_form' => 'note', 'note' => 'Call back Monday']],
        'payment' => ['post', route('clients.payments.store', $client), $tab('money'), [
            '_form' => 'payment', 'amount' => 100, 'paid_at' => '2027-02-01', 'method' => 'cash', 'reference' => 'R-1', 'contract_id' => $contract->id,
        ]],
        'branch price' => ['post', route('subscription-history.store', $client), route('subscription-history.index', $client), ['branch_id' => $branch->id, 'new_price' => 450]],
        'ticket reply' => ['post', route('tickets.reply', $ticket), route('tickets.show', $ticket), ['body' => 'On it', 'internal' => 1]],
        'settings' => ['put', route('settings.update'), route('settings.edit'), ['currency' => 'USD', 'reminder_days' => '30, 7']],
        'profile' => ['patch', route('profile.update'), route('profile.edit'), ['name' => 'Avery', 'email' => $admin->email]],
        'password' => ['put', route('password.update'), route('profile.edit'), ['current_password' => 'password', 'password' => 'N3w-passw0rd!', 'password_confirmation' => 'N3w-passw0rd!'], null, 'updatePassword'],
    ];
}

test('a list in place of one value is refused and the form opens again', function (string $form, string $field, string $value) {
    $w = tamperedWorld();
    [$method, $action, $page, $valid, $as, $bag] = tamperedForms($w)[$form] + [4 => null, 5 => 'default'];
    $this->actingAs($as ?? $w['admin']);

    // 'x' is no value at all; 'existing' is the valid value as a list (for an id, one that exists).
    $payload = $valid;
    data_set($payload, $field, [$value === 'existing' ? data_get($valid, $field) : 'x']);

    $this->from($page)->call(strtoupper($method), $action, $payload)
        ->assertRedirect($page)->assertSessionHasErrorsIn($bag, $field);
    $this->get($page)->assertOk();
})->with([
    // The view printed or cast the list old() gives back.
    'access request: customer' => ['access request', 'client_id', 'x'],
    'access decision: minutes' => ['access decision', 'approved_minutes', 'x'],
    'access close: follow-up' => ['access close', 'follow_up', 'x'],
    'backup: branch' => ['backup', 'branch_id', 'x'],
    'vault: installation' => ['vault', 'installation_id', 'x'],
    'license: price' => ['license', 'price', 'x'],
    'license: term' => ['license', 'term', 'x'],
    'license page: client' => ['license page', 'client_id', 'x'],
    'license change: reason' => ['license change', 'reason', 'x'],
    'license change: effective date' => ['license change', 'effective_date', 'x'],
    'client database: host' => ['client database', 'db_host', 'x'],
    'branch database: port' => ['branch database', 'db_port', 'x'],
    'contact: name' => ['contact', 'name', 'x'],
    'branch: location' => ['branch', 'location', 'x'],
    'note' => ['note', 'note', 'x'],
    'payment: amount' => ['payment', 'amount', 'x'],
    'payment: method' => ['payment', 'method', 'x'],
    'ticket reply: message' => ['ticket reply', 'body', 'x'],
    'profile: name (x-text-input)' => ['profile', 'name', 'x'],
    // The POST met the list before the rules refused it.
    'access decision: password' => ['access decision', 'password', 'existing'],
    'access revoke: password' => ['access revoke', 'password', 'existing'],
    'password: current password' => ['password', 'current_password', 'existing'],
    'profile: email (lowercase)' => ['profile', 'email', 'existing'],
    'profile: email (lowercase, not an address)' => ['profile', 'email', 'x'],
    'settings: currency' => ['settings', 'currency', 'existing'],
    'contract: start date (end date compare)' => ['contract', 'start_date', 'existing'],
    'quotation: issue date (valid-until compare)' => ['quotation', 'issue_date', 'existing'],
    'license: start date (end date compare)' => ['license', 'start_date', 'existing'],
]);

test('a list of ids that all exist is refused, and nothing is saved', function (string $form, string $field, ?string $model) {
    $w = tamperedWorld();
    [$method, $action, $page, $valid, $as] = tamperedForms($w)[$form] + [4 => null];
    $this->actingAs($as ?? $w['admin']);
    $before = $model ? $model::count() : null;

    $payload = $valid;
    data_set($payload, $field, [data_get($valid, $field)]);
    $this->from($page)->call(strtoupper($method), $action, $payload)->assertRedirect($page)->assertSessionHasErrors($field);
    expect(session('errors')->first($field))->toEndWith('must be an integer.');
    $this->get($page)->assertOk();

    if ($model) {
        expect($model::count())->toBe($before);
    }
})->with([
    'access request: customer' => ['access request', 'client_id', AccessRequest::class],
    'access request: branch' => ['access request', 'branch_id', AccessRequest::class],
    'access request: installation' => ['access request', 'installation_id', AccessRequest::class],
    'access request: ticket' => ['access request', 'ticket_id', AccessRequest::class],
    'backup: client' => ['backup', 'client_id', BackupTarget::class],
    'backup: installation' => ['backup', 'installation_id', BackupTarget::class],
    'vault: branch' => ['vault', 'branch_id', VaultCredential::class],
    'installation: client' => ['installation', 'client_id', Installation::class],
    'installation: branch' => ['installation', 'branch_id', Installation::class],
    'installation: product' => ['installation', 'product_id', Installation::class],
    'lead: product' => ['lead', 'product_id', Lead::class],
    'lead: plan' => ['lead', 'subscription_plan_id', Lead::class],
    'quotation: client' => ['quotation', 'client_id', Quotation::class],
    'quotation: line plan' => ['quotation', 'items.0.subscription_plan_id', Quotation::class],
    'quotation: line branch' => ['quotation', 'items.0.branch_id', Quotation::class],
    'contract: client' => ['contract', 'client_id', Contract::class],
    'license: client' => ['license', 'client_id', ClientProductSubscription::class],
    'license: product' => ['license', 'product_id', ClientProductSubscription::class],
    'license: branch' => ['license', 'branch_id', ClientProductSubscription::class],
    'license: plan' => ['license', 'subscription_plan_id', ClientProductSubscription::class],
    'license page: plan' => ['license page', 'subscription_plan_id', null],
    'license change: new plan' => ['license change', 'new_plan_id', null],
    'subscription: plan' => ['subscription', 'subscription_plan_id', ClientProductSubscription::class],
    'contact: branch' => ['contact', 'branch_id', Contact::class],
    'payment: contract' => ['payment', 'contract_id', Payment::class],
    'branch price: branch' => ['branch price', 'branch_id', SubscriptionPriceHistory::class],
]);

test('a quotation line with a list for its product and no plan is refused, not saved', function () {
    $w = tamperedWorld();
    [, $action, $page, $valid] = tamperedForms($w)['quotation'];
    $this->actingAs($w['admin']);
    // Without a plan the plan-product check does not look at the line; the product's own rule must.
    $valid['items'][0] = ['product_id' => [$w['product']->id], 'subscription_plan_id' => null] + $valid['items'][0];

    $this->from($page)->post($action, $valid)->assertRedirect($page)->assertSessionHasErrors(['items.0.product_id' => 'The product field must be an integer.']);
    $this->get($page)->assertOk();
    expect(Quotation::count())->toBe(0);
});

// The form starts subscriptions only for a branch with none; it then looked the list up as a plan.
test('the start-a-subscription form opens again after a list for its plan', function () {
    $w = tamperedWorld();
    $fresh = Branch::create(['client_id' => $w['client']->id, 'name' => 'Birch']);
    $page = route('branches.show', [$w['client'], $fresh, 'tab' => 'subscription']);
    $this->actingAs($w['admin']);

    $this->from($page)->put(route('branches.subscription.update', $fresh), ['subscription_plan_id' => ['x']])
        ->assertRedirect($page)->assertSessionHasErrors('subscription_plan_id');
    $this->get($page)->assertOk()->assertSee('x-init="start(' . $w['plan']->id . ',', false);
});

// (int) on a list is 1: the request form preselected user 1 as the technician.
test('a list for the technician preselects nobody on the access request form', function () {
    $one = User::factory()->role('technical')->create(['id' => 1, 'name' => 'Una One']);
    $tech = User::factory()->role('technical')->create(['name' => 'Tariq Tech']);
    $client = Client::factory()->create();
    $page = route('access.create');
    $valid = ['client_id' => $client->id, 'environment' => 'production', 'reason' => 'Check printer', 'scope' => 'Logs', 'requested_minutes' => 60];
    $this->actingAs($tech);

    $this->from($page)->post(route('access.store'), ['technician_user_id' => ['x']] + $valid)->assertSessionHasErrors('technician_user_id');
    $this->get($page)->assertOk()->assertDontSee('selected>Una One', false)->assertDontSee('selected>Tariq Tech', false);

    // A technician who was chosen is refilled as before.
    $this->from($page)->post(route('access.store'), ['technician_user_id' => (string) $one->id, 'reason' => ''] + $valid)->assertSessionHasErrors('reason');
    $this->get($page)->assertOk()->assertSee('value="1" selected>Una One', false)->assertDontSee('selected>Tariq Tech', false);
});

test('the sign-in and confirm-password forms refuse a list', function () {
    $user = User::factory()->create(['email' => 'avery@example.com']);

    // Login refills the email through x-text-input.
    $this->from(route('login'))->post(route('login'), ['email' => ['avery@example.com'], 'password' => 'password'])
        ->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->get(route('login'))->assertOk();
    $this->assertGuest();

    $this->actingAs($user)->from(route('password.confirm'))->post(route('password.confirm'), ['password' => ['password']])
        ->assertRedirect(route('password.confirm'))->assertSessionHasErrors('password');
    expect(session('auth.password_confirmed_at'))->toBeNull();
});

// The profile email guard skips lowercase for a list only; a refused string shows every rule it fails.
test('a refused profile email string shows every message it fails', function (string $email, array $messages) {
    $user = User::factory()->create(['email' => 'avery@example.com']);

    $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => 'Avery', 'email' => $email])
        ->assertRedirect(route('profile.edit'));
    expect(session('errors')->get('email'))->toBe($messages);
    expect($user->fresh()->email)->toBe('avery@example.com');
})->with([
    'upper case, not an address' => ['NOT-AN-EMAIL', ['The email field must be lowercase.', 'The email field must be a valid email address.']],
    'too long, not an address' => [str_repeat('a', 260), ['The email field must be a valid email address.', 'The email field must not be greater than 255 characters.']],
]);

test('a report with a list for its start date is refused', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $from = route('reports.index');

    $this->from($from)->get(route('reports.show', ['payments', 'from' => ['2027-01-01'], 'to' => '2027-12-31']))
        ->assertRedirect($from)->assertSessionHasErrors('from');
});

// The guards change nothing for real values: they are refilled as before.
test('valid values next to a refused list are refilled as before', function () {
    $w = tamperedWorld();
    $forms = tamperedForms($w);
    $this->actingAs($w['admin']);
    $refill = function (string $form, string $list, array $expect) use ($forms) {
        [$method, $action, $page, $valid] = $forms[$form];
        $this->from($page)->call(strtoupper($method), $action, [$list => ['x']] + $valid)->assertSessionHasErrors($list);
        $html = $this->get($page)->assertOk();
        foreach ($expect as $text) {
            $html->assertSee($text, false);
        }
    };

    $refill('client database', 'db_port', ['value="10.0.0.5"', 'value="cedar"', 'value="https://example.com"']);
    $refill('branch database', 'db_port', ['value="10.0.0.6"', 'value="north"']);
    $refill('payment', 'amount', ['value="2027-02-01"', 'value="R-1"', 'value="' . $w['contract']->id . '" selected']);
    $refill('contact', 'name', ['value="dana@example.com"']);
    $refill('license change', 'reason', ['value="' . today()->toDateString() . '"', 'value="799"']);
    $refill('license', 'term', ['value="499"', 'selected>Cedar Pharmacy · North</option>']);
    $refill('backup', 'name', ["String(b.id) === '" . $w['branch']->id . "'"]);
});
