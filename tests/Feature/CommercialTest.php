<?php

use App\Models\Attachment;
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
use Illuminate\Support\Facades\DB;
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

test('document numbers keep counting past 9999', function () {
    foreach (['Q-2027-9998', 'Q-2027-9999', 'Q-2027-10000'] as $number) {
        $quotation = new Quotation(['client_id' => $this->client->id, 'issue_date' => '2027-01-10', 'currency' => 'USD']);
        $quotation->number = $number;
        $quotation->save();
    }

    expect(Quotation::nextNumber())->toBe('Q-2027-10001');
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

    // "Overdue only" is the Overdue view now; the old address leads to it.
    $this->get(route('contracts.index', ['overdue' => 1]))->assertRedirect(route('contracts.index', ['view' => 'overdue']));
    $page = $this->get(route('contracts.index', ['view' => 'overdue']))->assertOk();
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

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'change_plan', 'effective_date' => '2027-01-05', 'new_plan_id' => $this->pro->id])
        ->assertSessionHasNoErrors();
    $sub->refresh();
    expect($sub->subscription_plan_id)->toBe($this->pro->id)
        ->and((float) $sub->list_price)->toBe(3000.0)
        ->and((float) $sub->price)->toBe(2700.0);

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'change_plan', 'effective_date' => '2027-01-08', 'new_plan_id' => $this->basic->id, 'new_price' => 1000]);
    expect((float) $sub->fresh()->price)->toBe(1000.0);

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'suspend', 'effective_date' => '2027-01-09', 'reason' => 'Unpaid invoice']);
    expect($sub->fresh()->calculated_status)->toBe('suspended');
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'reactivate', 'effective_date' => '2027-01-10']);
    expect($sub->fresh()->status)->toBe('active');

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'terminate', 'effective_date' => '2027-01-10', 'reason' => 'Contract ended early']);
    $sub->refresh();
    expect($sub->status)->toBe('terminated')->and($sub->end_date->toDateString())->toBe('2027-01-10');

    $logs = ClientProductSubscriptionLog::where('client_product_subscription_id', $sub->id)->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe(['upgrade', 'downgrade', 'suspend', 'reactivate', 'terminate'])
        ->and($logs->last()->effective_date->toDateString())->toBe('2027-01-10')
        ->and($logs->last()->note)->toBe('Contract ended early')
        ->and($logs->last()->changed_by_user_id)->toBe($this->staff->id)
        ->and($logs->last()->old_values['status'])->toBe('active');

    // A plan from another product is refused.
    $hrPlan = SubscriptionPlan::create(['product_id' => Product::create(['name' => 'HR-Mate', 'code' => 'HR', 'is_active' => true])->id, 'name' => 'HR', 'price' => 1, 'duration_days' => 30]);
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'change_plan', 'effective_date' => '2027-01-10', 'new_plan_id' => $hrPlan->id])
        ->assertSessionHasErrors('new_plan_id');
});

test('a refused lifecycle change leaves the license edit form on the same page as it was, and the other way round', function () {
    $sub = ClientProductSubscription::factory()->for($this->client)->create([
        'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->basic->id, 'term' => 'annual',
        'list_price' => 1200, 'price' => 1080, 'end_date' => '2027-12-31', 'status' => 'active',
    ]);
    $edit = route('licenses.edit', $sub);
    $xpath = function (string $html) { $doc = new DOMDocument(); @$doc->loadHTML($html); return new DOMXPath($doc); };
    $editForm = "//form[@action='" . route('licenses.update', $sub) . "']";
    $lifecycleForm = "//form[@action='" . route('licenses.lifecycle', $sub) . "']";

    // Send what the browser sends: every field of the lifecycle form, as rendered, left empty.
    $fields = [];
    foreach ($xpath($this->get($edit)->getContent())->query($lifecycleForm . '//*[@name]') as $field) {
        $fields[$field->getAttribute('name')] = '';
    }
    unset($fields['_token']);
    $html = $this->from($edit)->followingRedirects()
        ->post(route('licenses.lifecycle', $sub), ['action' => 'terminate', 'effective_date' => '2027-01-10'] + $fields)
        ->assertSee('Give a reason for this change.')->getContent();

    $page = $xpath($html);
    expect($page->query($editForm . "//input[@name='price']")->item(0)->getAttribute('value'))->toBe('1080.00')
        ->and($page->query($editForm . "//select[@name='subscription_plan_id']/option[@selected]")->item(0)?->getAttribute('value'))->toBe((string) $this->basic->id);

    // A refused save of the edit form does not fill the lifecycle form's price.
    $html = $this->from($edit)->followingRedirects()
        ->put(route('licenses.update', $sub), ['client_id' => $this->client->id, 'product_id' => $this->hmate->id, 'price' => '-5'])
        ->getContent();
    expect($xpath($html)->query($lifecycleForm . "//input[@id='lifecycle-price']")->item(0)->getAttribute('value'))->toBe('');
    expect((float) $sub->fresh()->price)->toBe(1080.0);
});

test('a renewal adds one term to the end date, keeps the agreed price, and keeps the start date\'s day of the month', function () {
    $sub = ClientProductSubscription::factory()->for($this->client)->create([
        'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->basic->id, 'term' => 'monthly',
        'start_date' => '2027-01-31', 'end_date' => '2027-02-28', 'list_price' => 100, 'price' => 80, 'status' => 'active',
    ]);
    $renew = fn ($license) => $this->post(route('licenses.lifecycle', $license), ['action' => 'renew', 'effective_date' => '2027-01-10']);
    $endOf = fn ($license) => $license->fresh()->end_date->toDateString();

    // The page says where it will end before anything is saved.
    $this->get(route('licenses.edit', $sub))->assertOk()->assertSee('it then ends on 2027-03-31');

    // No reason needed. Started on the 31st: back to the 31st where the month has one.
    $renew($sub)->assertSessionHasNoErrors()->assertSessionHas('success', 'Subscription renewed to 2027-03-31.');
    expect($endOf($sub))->toBe('2027-03-31');
    $renew($sub);
    expect($endOf($sub))->toBe('2027-04-30');
    $renew($sub);
    expect($endOf($sub))->toBe('2027-05-31');

    $sub->refresh();
    expect((float) $sub->price)->toBe(80.0)
        ->and((float) $sub->list_price)->toBe(100.0)
        ->and($sub->start_date->toDateString())->toBe('2027-01-31')
        ->and($sub->subscription_plan_id)->toBe($this->basic->id);
    $log = ClientProductSubscriptionLog::where('client_product_subscription_id', $sub->id)->latest('id')->first();
    expect($log->action)->toBe('renew')
        ->and($log->old_values['end_date'])->toBe('2027-04-30')
        ->and($log->new_values['end_date'])->toBe('2027-05-31')
        ->and($log->effective_date->toDateString())->toBe('2027-01-10');

    // An end date set by hand on another day keeps that day.
    $sub->update(['end_date' => '2027-06-20']);
    $renew($sub);
    expect($endOf($sub))->toBe('2027-07-20');

    // A month-end end date is only moved to a later day: started on the 15th, Apr 30 renews to
    // May 30, not back to May 15.
    $mid = ClientProductSubscription::factory()->for($this->client)->create([
        'product_id' => $this->hmate->id, 'term' => 'monthly', 'start_date' => '2027-01-15', 'end_date' => '2027-04-30', 'status' => 'active',
    ]);
    $renew($mid);
    expect($endOf($mid))->toBe('2027-05-30');

    // Annual, started on 29 February: the 28th, and the 29th again in a leap year.
    $leap = ClientProductSubscription::factory()->for($this->client)->create([
        'product_id' => $this->hmate->id, 'term' => 'annual', 'start_date' => '2028-02-29', 'end_date' => '2029-02-28', 'status' => 'active',
    ]);
    $renew($leap);
    expect($endOf($leap))->toBe('2030-02-28');
    $leap->update(['end_date' => '2031-02-28']);
    $renew($leap);
    expect($endOf($leap))->toBe('2032-02-29');
});

test('a renewal is refused when there is nothing to add to, ends a cancellation, and keeps a suspension', function () {
    $make = fn (array $attributes) => ClientProductSubscription::factory()->for($this->client)->create($attributes + [
        'product_id' => $this->hmate->id, 'term' => 'monthly', 'start_date' => '2026-12-15', 'end_date' => '2027-01-15', 'status' => 'active',
    ]);
    $renew = fn ($license, string $date = '2027-01-10') => $this->post(route('licenses.lifecycle', $license), ['action' => 'renew', 'effective_date' => $date]);

    $renew($make([]), '2027-01-11')->assertSessionHasErrors('effective_date');

    foreach ([
        [['status' => 'terminated'], 'This subscription is terminated. Reactivate it first if it continues.'],
        [['end_date' => null], 'This subscription has no end date to renew from. Set its end date instead.'],
        [['term' => null], 'This subscription has no term (monthly or annual), so a renewal cannot tell how long to add. Change its end date instead.'],
    ] as [$attributes, $message]) {
        $license = $make($attributes);
        $renew($license)->assertSessionHasErrors(['action' => $message]);
        expect(ClientProductSubscriptionLog::where('client_product_subscription_id', $license->id)->count())->toBe(0);
    }
    $this->get(route('licenses.edit', $license))->assertSee('no end date or term to renew from');
    $terminated = ClientProductSubscription::where('status', 'terminated')->sole();
    $this->get(route('licenses.edit', $terminated))->assertSee('Terminated: reactivate it first if it continues.')
        ->assertDontSee('it then ends on');

    // Cancelled means "not renewed": a renewal undoes that, and the date decides (a month out is
    // past a monthly subscription's 7-day window). A suspension stays until reactivated.
    $cancelled = $make(['status' => 'cancelled']);
    $renew($cancelled)->assertSessionHasNoErrors();
    expect($cancelled->fresh())->status->toBe('active')->end_date->toDateString()->toBe('2027-02-15');
    $suspended = $make(['status' => 'suspended']);
    $renew($suspended)->assertSessionHasNoErrors();
    expect($suspended->fresh())->status->toBe('suspended')->end_date->toDateString()->toBe('2027-02-15');

    // Long expired: one term on is still past, and the message says so.
    $old = $make(['start_date' => '2026-09-30', 'end_date' => '2026-10-31', 'status' => 'expired']);
    $renew($old)->assertSessionHas('success', 'Subscription renewed to 2026-11-30. That date has passed, so it still shows as Expired. Renew again to bring it up to date.');
});

test('a plan change, suspension or reactivation cannot be dated after today; a later termination runs until then', function () {
    $sub = ClientProductSubscription::factory()->for($this->client)->create([
        'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->basic->id, 'term' => 'annual',
        'list_price' => 1200, 'price' => 1200, 'end_date' => '2027-12-31', 'status' => 'active',
    ]);
    $this->client->contacts()->create(['name' => 'Billing', 'email' => 'billing@clinic.test']);

    foreach ([
        ['action' => 'change_plan', 'new_plan_id' => $this->pro->id],
        ['action' => 'suspend', 'reason' => 'Unpaid invoice'],
    ] as $change) {
        $this->post(route('licenses.lifecycle', $sub), $change + ['effective_date' => '2027-01-11'])->assertSessionHasErrors('effective_date');
    }
    expect($sub->fresh()->subscription_plan_id)->toBe($this->basic->id)->and($sub->fresh()->status)->toBe('active');

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'suspend', 'effective_date' => '2027-01-10', 'reason' => 'Unpaid invoice'])->assertSessionHasNoErrors();
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'reactivate', 'effective_date' => '2027-01-11'])->assertSessionHasErrors('effective_date');
    expect($sub->fresh()->status)->toBe('suspended');
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'reactivate', 'effective_date' => '2027-01-10'])->assertSessionHasNoErrors();

    // Terminating from 1 Feb: it keeps running until then, with no renewal reminders.
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'terminate', 'effective_date' => '2027-02-01', 'reason' => 'Closing the branch'])
        ->assertSessionHas('success', 'Subscription ends on 2027-02-01 and is not renewed. Until then it shows as Cancelled.');
    $sub->refresh();
    expect($sub->status)->toBe('cancelled')
        ->and($sub->end_date->toDateString())->toBe('2027-02-01')
        ->and(ClientProductSubscriptionLog::where('client_product_subscription_id', $sub->id)->latest('id')->first())
        ->action->toBe('terminate')
        ->effective_date->toDateString()->toBe('2027-02-01');

    // A recipient is set, so an active subscription ending then would be reminded about.
    config(['reminders.recipients' => 'ops@example.test', 'reminders.email_customers' => true]);
    \Illuminate\Support\Facades\Mail::fake();
    Carbon::setTestNow('2027-01-29'); // 3 days before the end: a reminder day
    $this->artisan('reminders:send');
    \Illuminate\Support\Facades\Mail::assertNothingSent();
});

test('a later termination keeps a suspension, and reports the end date it saved', function () {
    $sub = ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $this->hmate->id, 'end_date' => '2027-06-30', 'status' => 'active']);
    $this->post(route('licenses.lifecycle', $sub), ['action' => 'suspend', 'effective_date' => '2027-01-10', 'reason' => 'Unpaid invoice']);

    $this->post(route('licenses.lifecycle', $sub), ['action' => 'terminate', 'effective_date' => '2027-02-01', 'reason' => 'Closing'])
        ->assertSessionHas('success', 'Subscription ends on 2027-02-01 and is not renewed. Until then it shows as Suspended.');
    expect($sub->fresh())->status->toBe('suspended')->end_date->toDateString()->toBe('2027-02-01');

    // Dated after the end date: the end date stays, and the message gives it.
    $other = ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $this->hmate->id, 'end_date' => '2027-02-01', 'status' => 'active']);
    $this->post(route('licenses.lifecycle', $other), ['action' => 'terminate', 'effective_date' => '2027-03-01', 'reason' => 'Closing'])
        ->assertSessionHas('success', 'Subscription ends on 2027-02-01 and is not renewed. Until then it shows as Cancelled.');
    expect($other->fresh())->status->toBe('cancelled')->end_date->toDateString()->toBe('2027-02-01');

    // Already ended: terminated now, though a later date was typed. The end date stays.
    $ended = ClientProductSubscription::factory()->for($this->client)->create(['product_id' => $this->hmate->id, 'end_date' => '2026-12-01', 'status' => 'active']);
    $this->post(route('licenses.lifecycle', $ended), ['action' => 'terminate', 'effective_date' => '2027-02-01', 'reason' => 'Closing'])
        ->assertSessionHas('success', 'Subscription terminated.');
    expect($ended->fresh())->status->toBe('terminated')->end_date->toDateString()->toBe('2026-12-01');

    // The form opens with the hint for the action being retried (a terminate without a reason).
    $this->post(route('licenses.lifecycle', $other), ['action' => 'terminate', 'effective_date' => '2027-01-20'])->assertSessionHasErrors('reason');
    $doc = new DOMDocument();
    @$doc->loadHTML($this->get(route('licenses.edit', $other))->getContent());
    $hint = fn (string $starts) => (new DOMXPath($doc))->query("//p[@id='lifecycle-date-help']/span[starts-with(normalize-space(.), '{$starts}')]")->item(0)->getAttribute('style');
    expect($hint('A later date'))->not->toContain('display: none')
        ->and($hint('Takes effect'))->toContain('display: none')
        ->and($hint('Runs to its end date'))->toContain('display: none');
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
    config(['reminders.recipients' => 'ops@example.test', 'reminders.email_customers' => true]);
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

test('a quotation is decided once, even when a second accept arrives before the first is saved', function () {
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1, 'unit_price' => 100],
    ]));
    $quotation = Quotation::sole();
    // The first accept's contract exists, but this request read the quotation before it was marked accepted.
    contractWith($this->client, 110, [], ['quotation_id' => $quotation->id]);

    $this->post(route('quotations.accept', $quotation), ['start_date' => '2027-01-31'])->assertSessionHas('error');
    expect(Contract::count())->toBe(1)
        ->and(ClientProductSubscription::where('client_id', $this->client->id)->count())->toBe(0);

});

test('contract and subscription end dates do not overflow into the next month', function () {
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1, 'unit_price' => 100],
    ]));
    $this->post(route('quotations.accept', Quotation::sole()), ['start_date' => '2027-01-31'])->assertRedirect();

    $contract = Contract::with('subscriptions')->sole();
    expect($contract->end_date->toDateString())->toBe('2027-02-28')
        ->and($contract->subscriptions->sole()->end_date->toDateString())->toBe('2027-02-28');
});

test('a contract number taken by a save at the same moment moves to the next one', function () {
    // Another user saves C-2027-0001 right after this request read the last number.
    $raced = false;
    DB::listen(function ($query) use (&$raced) {
        if (! $raced && preg_match('/from [`"]contracts[`"]/', $query->sql) && str_contains($query->sql, 'like')) {
            $raced = true;
            DB::table('contracts')->insert([
                'client_id' => $this->client->id, 'number' => 'C-2027-0001', 'status' => 'active',
                'issue_date' => '2027-01-10', 'start_date' => '2027-01-10', 'value' => 1, 'currency' => 'USD',
            ]);
        }
    });

    $this->post(route('contracts.store'), [
        'client_id' => $this->client->id, 'status' => 'active', 'issue_date' => '2027-01-10',
        'start_date' => '2027-01-10', 'value' => 500, 'currency' => 'USD',
    ])->assertSessionHasNoErrors();

    expect(Contract::orderBy('id')->pluck('number')->all())->toBe(['C-2027-0001', 'C-2027-0002'])
        ->and((float) Contract::where('number', 'C-2027-0002')->value('value'))->toBe(500.0);
});

test('a draft past its valid-until date is expired too', function () {
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1, 'unit_price' => 10],
    ], ['valid_until' => '2027-01-20']));
    Carbon::setTestNow('2027-01-21');

    expect(Quotation::sole()->statusLabel())->toBe('Expired');
    $this->post(route('quotations.accept', Quotation::sole()), ['start_date' => '2027-01-21'])->assertSessionHas('error');
    expect(Contract::count())->toBe(0);
});

test('a product in use, and a contract from a quotation or with subscriptions, cannot be deleted', function () {
    $this->actingAs(User::factory()->create());
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1, 'unit_price' => 10],
    ]));
    $this->delete(route('products.destroy', $this->hmate))->assertSessionHas('error');
    expect($this->hmate->fresh())->not->toBeNull();

    $unused = Product::create(['name' => 'Unused', 'code' => 'UNUSED', 'is_active' => true]);
    $this->delete(route('products.destroy', $unused))->assertSessionHas('success');

    $this->post(route('quotations.accept', Quotation::sole()), ['start_date' => '2027-01-10']);
    $contract = Contract::sole();
    $other = Client::factory()->create();
    $this->delete(route('contracts.destroy', $contract))->assertSessionHas('error');
    $this->put(route('contracts.update', $contract), ['client_id' => $other->id, 'status' => 'active', 'issue_date' => '2027-01-10',
        'start_date' => '2027-01-10', 'value' => 11, 'currency' => 'USD'])->assertSessionHasErrors('client_id');
    expect(Contract::count())->toBe(1);
});

test('deleting a quotation or a client removes their attachment files', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'term' => 'monthly', 'periods' => 1, 'quantity' => 1, 'unit_price' => 10],
    ]));
    $quotation = Quotation::sole();
    $contract = contractWith($this->client, 100, [['2027-01-01', 100]]);
    foreach ([['quotations', $quotation->id], ['contracts', $contract->id], ['clients', $this->client->id]] as [$type, $id]) {
        $this->post(route('attachments.store', [$type, $id]), ['file' => UploadedFile::fake()->create("{$type}.pdf", 10, 'application/pdf')])->assertSessionHasNoErrors();
    }
    $paths = Attachment::pluck('path', 'attachable_type');

    $this->delete(route('quotations.destroy', $quotation));
    Storage::disk('local')->assertMissing($paths[$quotation->getMorphClass()]);
    Storage::disk('local')->assertExists($paths[$contract->getMorphClass()]);

    // A client with a contract is not deleted; once the contract is gone, it is, with its files.
    $this->delete(route('clients.destroy', $this->client))->assertSessionHas('error');
    $this->delete(route('contracts.destroy', $contract))->assertSessionHas('success');
    $this->delete(route('clients.destroy', $this->client))->assertSessionHas('success');
    expect(Attachment::count())->toBe(0)->and(Client::find($this->client->id))->toBeNull();
    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }
});

test('client attachments need the commercial permissions, and a file without its record is not served', function () {
    Storage::fake('local');
    $this->post(route('attachments.store', ['clients', $this->client->id]), ['file' => UploadedFile::fake()->create('po.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
    $attachment = Attachment::sole();

    $this->actingAs(User::factory()->create(['role' => 'viewer'])); // clients.view, no commercial.view
    $this->get(route('attachments.download', $attachment))->assertForbidden();

    $this->actingAs($this->staff);
    $attachment->forceFill(['attachable_id' => 999999])->save();
    $this->get(route('attachments.download', $attachment))->assertNotFound();
});

test('a schedule split is in whole cents and adds up to the contract value', function () {
    $contract = contractWith($this->client, 1024.08, [['2027-01-01', 1024.08]]);

    $this->post(route('contracts.instalments.split', $contract), ['count' => 3, 'first_due_date' => '2027-01-31', 'every' => 1])->assertSessionHasNoErrors();

    $instalments = $contract->instalments()->orderBy('due_date')->get();
    expect($instalments->map(fn ($i) => (float) $i->amount)->all())->toBe([341.36, 341.36, 341.36])
        ->and($instalments->pluck('due_date')->map->toDateString()->all())->toBe(['2027-01-31', '2027-02-28', '2027-03-31']);
});

test('a client with quotations, contracts or payments cannot be deleted', function () {
    $this->actingAs(User::factory()->create());
    contractWith($this->client, 100, [['2027-01-01', 100]]);
    Payment::create(['client_id' => $this->client->id, 'amount' => 50, 'paid_at' => '2027-01-02']);

    $this->delete(route('clients.destroy', $this->client))
        ->assertSessionHas('error', fn ($message) => str_contains($message, '1 contract and 1 payment'));
    expect(Client::find($this->client->id))->not->toBeNull();

    // Delete is on the client's edit page; the refusal shows there.
    $this->from(route('clients.edit', $this->client))->delete(route('clients.destroy', $this->client))->assertRedirect(route('clients.edit', $this->client));
    $this->get(route('clients.edit', $this->client))->assertSee('cannot be deleted while they exist');
});

test('payments on the client and contract pages can be edited and deleted by payment editors only', function () {
    $contract = contractWith($this->client, 100, [['2027-01-01', 100]]);
    $payment = Payment::create(['client_id' => $this->client->id, 'contract_id' => $contract->id, 'amount' => 50, 'paid_at' => '2027-01-02']);

    $this->get(route('clients.show', $this->client))->assertOk()->assertSee(route('payments.update', $payment));
    $this->get(route('contracts.show', $contract))->assertOk()->assertSee(route('payments.destroy', $payment));

    $this->put(route('payments.update', $payment), ['amount' => 60, 'paid_at' => '2027-01-03', 'invoice_reference' => 'INV-9'])->assertSessionHasNoErrors();
    expect((float) $payment->fresh()->amount)->toBe(60.0)
        ->and($payment->fresh()->invoice_reference)->toBe('INV-9')
        ->and($payment->fresh()->contract_id)->toBe($contract->id);

    $this->actingAs(User::factory()->create(['role' => 'technical']));
    $this->get(route('clients.show', $this->client))->assertOk()->assertDontSee(route('payments.update', $payment));
});

test('a subscription created by accepting a quotation is in the subscription log', function () {
    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'subscription_plan_id' => $this->basic->id, 'term' => 'monthly', 'periods' => 3, 'quantity' => 1, 'unit_price' => 100],
    ]));
    $this->post(route('quotations.accept', Quotation::sole()), ['start_date' => '2027-02-01'])->assertRedirect();

    $log = ClientProductSubscriptionLog::sole();
    expect($log->action)->toBe('created')
        ->and($log->client_product_subscription_id)->toBe(ClientProductSubscription::sole()->id)
        ->and($log->changed_by_user_id)->toBe($this->staff->id)
        ->and($log->note)->toContain('C-2027-0001');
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

    // The new contract's value is in the Settings currency, shown beside the amount.
    expect($this->get(route('contracts.create'))->assertOk()->getContent())->toMatch('~<span id="value-currency"[^>]*>USD</span>~');
    expect($this->get(route('contracts.edit', $contract))->assertOk()->getContent())->toMatch('~<span id="value-currency"[^>]*>JOD</span>~');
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

test('editing a payment keeps its method, including methods recorded on another form', function () {
    $contract = contractWith($this->client, 100, [['2027-01-01', 100]]);
    $cheque = Payment::create(['client_id' => $this->client->id, 'contract_id' => $contract->id, 'amount' => 50, 'paid_at' => '2027-01-02', 'method' => 'cheque']);
    $older = Payment::create(['client_id' => $this->client->id, 'contract_id' => $contract->id, 'amount' => 20, 'paid_at' => '2027-01-03', 'method' => 'bank']);
    $this->actingAs(User::factory()->create());

    // What a browser would send for each payment's Edit form, read from the page.
    $sent = function (Payment $payment, string $page) {
        $dom = new DOMDocument;
        @$dom->loadHTML($page);
        foreach ((new DOMXPath($dom))->query('//form[@action="' . route('payments.update', $payment) . '"]//select[@name="method"]/option') as $option) {
            if ($option->hasAttribute('selected')) {
                return $option->getAttribute('value');
            }
        }

        return (new DOMXPath($dom))->query('//form[@action="' . route('payments.update', $payment) . '"]//select[@name="method"]/option')->item(0)?->getAttribute('value');
    };

    foreach ([route('contracts.show', $contract), route('clients.show', $this->client)] as $url) {
        $page = $this->get($url)->assertOk()->getContent();
        expect($sent($cheque, $page))->toBe('cheque')->and($sent($older, $page))->toBe('bank');
    }

    $this->put(route('payments.update', $cheque), ['amount' => 55, 'paid_at' => '2027-01-02', 'method' => 'cheque'])->assertSessionHas('success');
    expect($cheque->fresh()->method)->toBe('cheque');
});

test('a number another request has taken but not yet saved is not handed out again', function () {
    // Another request took Q-2027-0001 from the counter; its quotation is not committed yet, so
    // the quotations table does not show it.
    expect(Quotation::nextNumber())->toBe('Q-2027-0001')->and(Quotation::count())->toBe(0);

    $this->post(route('quotations.store'), quotationPayload($this->client, [
        ['product_id' => $this->hmate->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 10],
    ]))->assertSessionHasNoErrors();
    expect(Quotation::sole()->number)->toBe('Q-2027-0002');
    expect(DB::table('document_counters')->where(['prefix' => 'Q', 'year' => 2027])->value('last'))->toBe(2);
});

test('a payment keeps the currency it was recorded in when the Settings currency changes', function () {
    \App\Support\Settings::put(['currency' => 'USD']);
    $contract = contractWith($this->client, 100, [['2027-01-01', 100]], ['currency' => 'EUR']);
    $this->actingAs(User::factory()->create());

    $this->post(route('clients.payments.store', $this->client), ['amount' => 30, 'paid_at' => '2027-01-02'])->assertSessionHasNoErrors();
    $this->post(route('clients.payments.store', $this->client), ['amount' => 40, 'paid_at' => '2027-01-02', 'contract_id' => $contract->id]);
    [$loose, $onContract] = Payment::orderBy('id')->get()->all();
    expect($loose->currency)->toBe('USD')->and($onContract->currency)->toBe('EUR');

    \App\Support\Settings::put(['currency' => 'JOD']);
    $this->get(route('clients.show', $this->client))->assertSee('30.00 USD')->assertSee('40.00 EUR')->assertDontSee('30.00 JOD');

    // Moved onto the contract later: it is in the contract's currency.
    $this->put(route('payments.update', $loose), ['amount' => 30, 'paid_at' => '2027-01-02', 'contract_id' => $contract->id]);
    expect($loose->fresh()->currency)->toBe('EUR');
});

test('existing payments get their contract currency, or the Settings currency, when the column is added', function () {
    $migration = require base_path('database/migrations/2027_01_06_000000_add_currency_to_payments_table.php');
    $contract = contractWith($this->client, 100, [['2027-01-01', 100]], ['currency' => 'EUR']);
    \App\Support\Settings::put(['currency' => 'jod']);
    $migration->down();
    DB::table('payments')->insert([
        ['client_id' => $this->client->id, 'contract_id' => $contract->id, 'amount' => 10, 'paid_at' => '2027-01-02'],
        ['client_id' => $this->client->id, 'contract_id' => null, 'amount' => 20, 'paid_at' => '2027-01-02'],
    ]);

    $migration->up();
    expect(DB::table('payments')->orderBy('id')->pluck('currency')->all())->toBe(['EUR', 'JOD']);
});
