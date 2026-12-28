<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contract;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Carbon::setTestNow('2027-01-10 10:00:00');
    $this->staff = User::factory()->create(['role' => 'staff']);
    $this->actingAs($this->staff);
    $this->hmate = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $this->basic = SubscriptionPlan::create(['product_id' => $this->hmate->id, 'name' => 'Basic', 'price' => 100, 'duration_days' => 30]);
    $this->pro = SubscriptionPlan::create(['product_id' => $this->hmate->id, 'name' => 'Pro', 'price' => 250, 'duration_days' => 30]);
    $this->client = Client::factory()->create();
});

afterEach(fn () => Carbon::setTestNow());

function quotationPayload(Client $client, array $items, array $overrides = []): array
{
    return $overrides + [
        'client_id' => $client->id,
        'issue_date' => '2027-01-10',
        'valid_until' => '2027-02-10',
        'currency' => 'usd',
        'tax_percent' => 10,
        'items' => $items,
    ];
}

function contractWith(Client $client, float $value, array $instalments, array $attributes = []): Contract
{
    $contract = new Contract($attributes + [
        'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01',
        'start_date' => '2027-01-01', 'value' => $value, 'currency' => 'USD',
    ]);
    $contract->number = Contract::nextNumber();
    $contract->save();
    foreach ($instalments as [$due, $amount]) {
        $contract->instalments()->create(['due_date' => $due, 'amount' => $amount]);
    }

    return $contract;
}

test('a quotation is saved with its lines and totals, and numbers count up per year', function () {
    $branch = Branch::create(['client_id' => $this->client->id, 'name' => 'North']);

    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'subscription_plan_id' => $this->basic->id, 'term' => 'annual', 'periods' => 2, 'quantity' => 1, 'unit_price' => 1200, 'discount_percent' => 10],
        ['product_id' => $this->hmate->id, 'branch_id' => $branch->id, 'term' => 'monthly', 'periods' => 6, 'quantity' => 3, 'unit_price' => 33.33, 'discount_percent' => 0],
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $quotation = Quotation::with('items')->sole();
    expect($quotation->number)->toBe('Q-2027-0001')
        ->and($quotation->status)->toBe('draft')
        ->and($quotation->currency)->toBe('USD')
        ->and($quotation->items)->toHaveCount(2)
        // 1200 × 0.9 × 2 = 2160; 33.33 × 3 = 99.99 × 6 = 599.94
        ->and($quotation->subtotal())->toBe(2759.94)
        ->and($quotation->tax())->toBe(275.99)
        ->and($quotation->total())->toBe(3035.93);

    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 10],
    ]));
    expect(Quotation::latest('id')->first()->number)->toBe('Q-2027-0002');
});

test('a quotation line cannot use another product\'s plan or another client\'s branch', function () {
    $hr = Product::create(['name' => 'HR-Mate', 'code' => 'HRMATE', 'is_active' => true]);
    $otherBranch = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'Elsewhere']);

    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $hr->id, 'subscription_plan_id' => $this->basic->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 10],
        ['product_id' => $this->hmate->id, 'branch_id' => $otherBranch->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 10],
    ]))->assertSessionHasErrors(['items.0.subscription_plan_id', 'items.1.branch_id']);

    expect(Quotation::count())->toBe(0);
});

test('accepting a quotation creates the contract, one instalment and a subscription per line', function () {
    $branch = Branch::create(['client_id' => $this->client->id, 'name' => 'North']);
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'subscription_plan_id' => $this->pro->id, 'term' => 'annual', 'periods' => 2, 'quantity' => 1, 'unit_price' => 3000, 'discount_percent' => 10],
        ['product_id' => $this->hmate->id, 'branch_id' => $branch->id, 'term' => 'monthly', 'periods' => 6, 'quantity' => 1, 'unit_price' => 100],
    ], ['tax_percent' => 0]));
    $quotation = Quotation::sole();

    $this->post(route('quotations.sent', $quotation))->assertSessionHasNoErrors();
    $this->post(route('quotations.accept', $quotation), ['start_date' => '2027-02-01'])->assertRedirect();

    $contract = Contract::with('instalments', 'subscriptions')->sole();
    expect($quotation->fresh()->status)->toBe('accepted')
        ->and($contract->number)->toBe('C-2027-0001')
        ->and((float) $contract->value)->toBe(6000.0) // 2700 × 2 + 100 × 6
        ->and($contract->end_date->toDateString())->toBe('2029-02-01')
        ->and($contract->instalments)->toHaveCount(1)
        ->and((float) $contract->instalments->first()->amount)->toBe(6000.0)
        ->and($contract->subscriptions)->toHaveCount(2);

    $annual = $contract->subscriptions->firstWhere('term', 'annual');
    expect($annual->subscription_plan_id)->toBe($this->pro->id)
        ->and((float) $annual->list_price)->toBe(3000.0)
        ->and((float) $annual->price)->toBe(2700.0)
        ->and($annual->end_date->toDateString())->toBe('2029-02-01')
        ->and($annual->branch_id)->toBeNull();

    $monthly = $contract->subscriptions->firstWhere('term', 'monthly');
    expect($monthly->branch_id)->toBe($branch->id)
        ->and($monthly->end_date->toDateString())->toBe('2027-08-01');

    // A decided quotation cannot be accepted again, edited or deleted.
    $this->post(route('quotations.accept', $quotation), ['start_date' => '2027-02-01'])->assertSessionHas('error');
    $this->get(route('quotations.edit', $quotation))->assertRedirect(route('quotations.show', $quotation));
    $this->delete(route('quotations.destroy', $quotation))->assertSessionHas('error');
    expect(Contract::count())->toBe(1);
});

test('a quotation past its valid-until date cannot be accepted', function () {
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 10],
    ], ['valid_until' => '2027-01-20']));
    $quotation = Quotation::sole();
    $this->post(route('quotations.sent', $quotation));

    Carbon::setTestNow('2027-01-21');
    expect($quotation->fresh()->statusLabel())->toBe('Expired');
    $this->post(route('quotations.accept', $quotation), ['start_date' => '2027-01-21'])->assertSessionHas('error');
    expect(Contract::count())->toBe(0);
});

test('payments fill the schedule oldest first, with partial, overdue and next due amounts', function () {
    $contract = contractWith($this->client, 1000, []);
    $this->post(route('contracts.instalments.split', $contract), ['count' => 3, 'first_due_date' => '2026-12-01', 'every' => 1])
        ->assertSessionHasNoErrors();

    $amounts = $contract->fresh()->instalments->map(fn ($i) => [(string) $i->due_date->toDateString(), (float) $i->amount])->all();
    expect($amounts)->toBe([['2026-12-01', 333.33], ['2027-01-01', 333.33], ['2027-02-01', 333.34]]);

    // 400 paid: December paid in full, January partly (66.67 of 333.33).
    $this->post(route('clients.payments.store', $this->client), [
        'amount' => 400, 'paid_at' => '2026-12-05', 'method' => 'bank transfer',
        'contract_id' => $contract->id, 'reference' => 'TRX-1', 'invoice_reference' => 'INV-10',
    ])->assertRedirect(route('contracts.show', $contract));

    $contract = Contract::with('instalments', 'payments')->find($contract->id);
    $schedule = $contract->schedule();
    expect($schedule->map->status()->all())->toBe(['paid', 'overdue', 'due'])
        ->and($schedule[1]->paid)->toBe(66.67)
        ->and($contract->paidTotal())->toBe(400.0)
        ->and($contract->balance())->toBe(600.0)
        ->and($contract->overdueAmount())->toBe(266.66)
        ->and($contract->nextDue()->due_date->toDateString())->toBe('2027-01-01');

    $payment = Payment::sole();
    expect($payment->reference)->toBe('TRX-1')->and($payment->invoice_reference)->toBe('INV-10');

    // Overpaying rolls into the next instalment.
    $this->post(route('clients.payments.store', $this->client), ['amount' => 600, 'paid_at' => '2027-01-09', 'method' => 'cash', 'contract_id' => $contract->id]);
    $contract = Contract::with('instalments', 'payments')->find($contract->id);
    expect($contract->schedule()->map->status()->all())->toBe(['paid', 'paid', 'paid'])
        ->and($contract->balance())->toBe(0.0)
        ->and($contract->nextDue())->toBeNull();
});

test('a payment cannot be put on another client\'s contract', function () {
    $foreign = contractWith(Client::factory()->create(), 500, [['2027-01-01', 500]]);

    $this->post(route('clients.payments.store', $this->client), [
        'amount' => 100, 'paid_at' => '2027-01-05', 'method' => 'cash', 'contract_id' => $foreign->id,
    ])->assertSessionHasErrors('contract_id');

    expect(Payment::count())->toBe(0);
});

test('the contracts list totals each currency separately and can show overdue only', function () {
    contractWith($this->client, 1000, [['2026-12-01', 1000]]); // overdue
    contractWith($this->client, 500, [['2027-06-01', 500]], ['currency' => 'JOD']);
    contractWith($this->client, 999, [['2026-12-01', 999]], ['status' => 'cancelled', 'status_reason' => 'Client closed']);

    $this->get(route('contracts.index'))->assertOk()
        ->assertSee('1,000.00 USD')
        ->assertSee('500.00 JOD')
        ->assertSee('C-2027-0003') // listed, but cancelled contracts are left out of the totals
        ->assertDontSee('1,999.00 USD');

    $page = $this->get(route('contracts.index', ['overdue' => 1]))->assertOk();
    $page->assertSee('C-2027-0001')->assertDontSee('C-2027-0002');
});

test('cancelling or terminating a contract needs a reason, and a paid contract keeps its client and cannot be deleted', function () {
    $contract = contractWith($this->client, 1000, [['2027-01-01', 1000]]);
    $payload = $contract->only(['client_id', 'value', 'currency']) + [
        'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'status' => 'terminated',
    ];

    $this->put(route('contracts.update', $contract), $payload)->assertSessionHasErrors('status_reason');
    $this->put(route('contracts.update', $contract), $payload + ['status_reason' => 'Clinic closed'])->assertSessionHasNoErrors();
    expect($contract->fresh()->status)->toBe('terminated');

    Payment::create(['client_id' => $this->client->id, 'contract_id' => $contract->id, 'amount' => 100, 'paid_at' => '2027-01-02']);
    $other = Client::factory()->create();
    $this->put(route('contracts.update', $contract), ['client_id' => $other->id] + $payload + ['status_reason' => 'x'])->assertSessionHasErrors('client_id');
    $this->delete(route('contracts.destroy', $contract))->assertSessionHas('error');
    expect(Contract::count())->toBe(1);
});

test('subscription changes record the action, effective date, reason and person', function () {
    $sub = ClientProductSubscription::factory()->for($this->client)->create([
        'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->basic->id, 'term' => 'annual',
        'list_price' => 1200, 'discount_percent' => 10, 'price' => 1080, 'end_date' => '2027-12-31', 'status' => 'active',
    ]);

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'suspend', 'effective_date' => '2027-01-10'])->assertSessionHasErrors('reason');

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'change_plan', 'effective_date' => '2027-01-15', 'subscription_plan_id' => $this->pro->id])
        ->assertSessionHasNoErrors();
    $sub->refresh();
    expect($sub->subscription_plan_id)->toBe($this->pro->id)
        ->and((float) $sub->list_price)->toBe(3000.0)
        ->and((float) $sub->price)->toBe(2700.0);

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'change_plan', 'effective_date' => '2027-02-01', 'subscription_plan_id' => $this->basic->id, 'price' => 1000]);
    expect((float) $sub->fresh()->price)->toBe(1000.0);

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'suspend', 'effective_date' => '2027-02-10', 'reason' => 'Unpaid invoice']);
    expect($sub->fresh()->calculated_status)->toBe('suspended');
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'reactivate', 'effective_date' => '2027-02-20']);
    expect($sub->fresh()->status)->toBe('active');

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'terminate', 'effective_date' => '2027-03-01', 'reason' => 'Contract ended early']);
    $sub->refresh();
    expect($sub->status)->toBe('terminated')->and($sub->end_date->toDateString())->toBe('2027-03-01');

    $logs = ClientProductSubscriptionLog::where('client_product_subscription_id', $sub->id)->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe(['upgrade', 'downgrade', 'suspend', 'reactivate', 'terminate'])
        ->and($logs->last()->effective_date->toDateString())->toBe('2027-03-01')
        ->and($logs->last()->note)->toBe('Contract ended early')
        ->and($logs->last()->changed_by_user_id)->toBe($this->staff->id)
        ->and($logs->last()->old_values['status'])->toBe('active');

    // A plan from another product is refused.
    $hrPlan = SubscriptionPlan::create(['product_id' => Product::create(['name' => 'HR-Mate', 'code' => 'HR', 'is_active' => true])->id, 'name' => 'HR', 'price' => 1, 'duration_days' => 30]);
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'change_plan', 'effective_date' => '2027-03-02', 'subscription_plan_id' => $hrPlan->id])
        ->assertSessionHasErrors('subscription_plan_id');
});

test('a cancelled subscription stays cancelled when its license is edited and gets no reminders', function () {
    $sub = ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $this->hmate->id, 'end_date' => '2027-01-20', 'status' => 'active']);
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'cancel', 'effective_date' => '2027-01-10', 'reason' => 'Not renewing']);

    $this->put(route('licenses.update', $sub), [
        'client_id' => $sub->client_id, 'product_id' => $sub->product_id,
        'end_date' => '2027-01-20', 'status' => 'cancelled', 'notes' => 'edited',
    ])->assertSessionHasNoErrors();
    expect($sub->fresh()->calculated_status)->toBe('cancelled');

    $this->client->contacts()->create(['name' => 'Billing', 'email' => 'billing@clinic.test']);
    \Illuminate\Support\Facades\Mail::fake();
    $this->artisan('reminders:send');
    \Illuminate\Support\Facades\Mail::assertNothingSent();
});

test('attachments are stored privately, typed, and served only with permission', function () {
    Storage::fake('local');
    $contract = contractWith($this->client, 100, [['2027-01-01', 100]]);

    $this->post(route('attachments.store', ['contracts', $contract->id]), ['file' => UploadedFile::fake()->create('tool.exe', 10)])
        ->assertSessionHasErrors('file');

    $this->post(route('attachments.store', ['contracts', $contract->id]), ['file' => UploadedFile::fake()->create('signed contract.pdf', 50, 'application/pdf')])
        ->assertSessionHasNoErrors();
    $attachment = $contract->attachments()->sole();
    Storage::disk('local')->assertExists($attachment->path);
    expect($attachment->original_name)->toBe('signed contract.pdf');

    $this->get(route('attachments.download', $attachment))->assertOk()->assertDownload('signed contract.pdf');

    $this->actingAs(User::factory()->create(['role' => 'viewer']));
    $this->get(route('attachments.download', $attachment))->assertForbidden();
    $this->delete(route('attachments.destroy', $attachment))->assertForbidden();
    $this->get(route('contracts.index'))->assertForbidden();
    $this->get(route('quotations.index'))->assertForbidden();
});

test('the commercial screens render', function () {
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'subscription_plan_id' => $this->basic->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 1200],
    ]));
    $quotation = Quotation::sole();
    $contract = contractWith($this->client, 1000, [['2026-12-01', 500], ['2027-03-01', 500]]);
    $sub = ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $this->hmate->id, 'contract_id' => $contract->id]);

    $this->get(route('quotations.index'))->assertOk()->assertSee($quotation->number);
    $this->get(route('quotations.create', ['client_id' => $this->client->id]))->assertOk();
    $this->get(route('quotations.show', $quotation))->assertOk()->assertSee('Accept and create contract');
    $this->get(route('quotations.edit', $quotation))->assertOk();
    $this->get(route('contracts.create'))->assertOk();
    $this->get(route('contracts.show', $contract))->assertOk()->assertSee('Payment schedule')->assertSee('Overdue');
    $this->get(route('contracts.edit', $contract))->assertOk();
    $this->get(route('clients.show', $this->client))->assertOk()->assertSee($contract->number)->assertSee($quotation->number);
    $this->get(route('licenses.edit', $sub))->assertOk()->assertSee('Change subscription');
});

test('one currency: new quotations and contracts take the Settings currency, existing ones keep theirs', function () {
    \App\Support\Settings::put(['currency' => 'JOD']);
    $client = Client::factory()->create();
    $plan = SubscriptionPlan::first();

    $this->post(route('quotations.store'), quotationPayload($client, [[
        'product_id' => $plan->product_id, 'subscription_plan_id' => $plan->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 100,
    ]], ['currency' => 'EUR']))->assertSessionHasNoErrors();
    expect(Quotation::sole()->currency)->toBe('JOD');

    $this->post(route('contracts.store'), [
        'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => 500, 'currency' => 'EUR',
    ])->assertSessionHasNoErrors();
    $contract = Contract::sole();
    expect($contract->currency)->toBe('JOD');

    \App\Support\Settings::put(['currency' => 'USD']);
    $this->put(route('contracts.update', $contract), [
        'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => 600,
    ])->assertSessionHasNoErrors();
    expect($contract->fresh()->currency)->toBe('JOD')->and((float) $contract->fresh()->value)->toBe(600.0);

    $this->get(route('contracts.create'))->assertOk()->assertSee('value="USD"', false);
});

test('a payment can carry an invoice number and a scan, added now or later', function () {
    $client = Client::factory()->create();
    $contract = contractWith($client, 1000, [['2027-01-10', 1000]]);

    $this->post(route('clients.payments.store', $client), [
        'amount' => 400, 'paid_at' => '2027-01-05', 'contract_id' => $contract->id, 'invoice_reference' => 'INV-77',
        'invoice_scan' => UploadedFile::fake()->create('inv-77.pdf', 50, 'application/pdf'),
    ])->assertSessionHasNoErrors()->assertRedirect();
    $payment = Payment::sole();
    $scan = $payment->attachments()->sole();
    expect($payment->invoice_reference)->toBe('INV-77')->and($scan->original_name)->toBe('inv-77.pdf');
    Storage::disk('local')->assertExists($scan->path);

    $this->post(route('clients.payments.store', $client), [
        'amount' => 1, 'paid_at' => '2027-01-05', 'invoice_scan' => UploadedFile::fake()->create('virus.exe', 5),
    ])->assertSessionHasErrors('invoice_scan');

    $this->get(route('contracts.show', $contract))->assertOk()->assertSee('INV-77')->assertSee(route('attachments.download', $scan));
    $this->get(route('clients.show', $client))->assertOk()->assertSee(route('attachments.download', $scan));
    $this->get(route('attachments.download', $scan))->assertOk()->assertDownload('inv-77.pdf');

    // A scan that arrives later is attached from the contract page.
    $this->post(route('clients.payments.store', $client), ['amount' => 100, 'paid_at' => '2027-01-06', 'contract_id' => $contract->id]);
    $later = Payment::latest('id')->first();
    $this->post(route('attachments.store', ['type' => 'payments', 'id' => $later->id]), ['file' => UploadedFile::fake()->create('inv-78.jpg', 20, 'image/jpeg')])
        ->assertSessionHasNoErrors();
    expect($later->attachments()->count())->toBe(1);

    // Read-only users can see payments but cannot add scans.
    $this->actingAs(User::factory()->create(['role' => 'viewer']))
        ->post(route('attachments.store', ['type' => 'payments', 'id' => $later->id]), ['file' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')])
        ->assertForbidden();
});

test('deleting a payment removes its invoice scan rows and files', function () {
    Storage::fake('local');
    $client = Client::factory()->create();

    $this->post(route('clients.payments.store', $client), [
        'amount' => 400, 'paid_at' => '2027-01-05',
        'invoice_scan' => UploadedFile::fake()->create('inv-90.pdf', 50, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $payment = Payment::sole();
    $this->post(route('attachments.store', ['type' => 'payments', 'id' => $payment->id]), ['file' => UploadedFile::fake()->create('inv-90b.jpg', 20, 'image/jpeg')])
        ->assertSessionHasNoErrors();
    $paths = $payment->attachments()->pluck('path');
    expect($paths)->toHaveCount(2);

    $this->delete(route('payments.destroy', $payment))->assertRedirect();

    expect(Payment::count())->toBe(0)->and(\App\Models\Attachment::count())->toBe(0);
    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }
});
