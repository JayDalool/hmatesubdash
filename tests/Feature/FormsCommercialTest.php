<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;

// The contract, quotation and lead forms in the shared form pattern. Today is Monday 15 March 2027.
beforeEach(function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
    \App\Support\Settings::put(['currency' => 'USD']);
    $this->hmate = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $this->plus = SubscriptionPlan::create(['product_id' => $this->hmate->id, 'name' => 'PLUS', 'price' => 499, 'duration_days' => 30]);
    $this->client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
});

afterEach(fn () => Carbon::setTestNow());

function fcUser(string $role): User
{
    return User::factory()->role($role)->create();
}

function fcXpath($response, string $query): DOMNodeList
{
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());

    return (new DOMXPath($dom))->query($query);
}

// Every link in the error summary goes to one element on the page; returns the link targets.
function fcSummaryTargets($response): array
{
    $targets = collect(fcXpath($response, "//div[@role='alert']//a[starts-with(@href, '#')]"))
        ->map(fn ($a) => substr($a->getAttribute('href'), 1))->all();
    foreach ($targets as $id) {
        expect(fcXpath($response, "//*[@id='{$id}']")->length)->toBe(1, "#{$id} is not on the page");
    }

    return $targets;
}

function fcContract(Client $client, array $attributes = []): Contract
{
    $contract = new Contract($attributes + [
        'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-03-01', 'start_date' => '2027-03-01',
        'value' => 1200, 'currency' => 'USD',
    ]);
    $contract->number = Contract::nextNumber();
    $contract->save();

    return $contract;
}

// --- Contracts ---------------------------------------------------------------------------------

test('New contract and Edit contract use the form pattern and only commercial.edit opens them', function () {
    $contract = fcContract($this->client, ['terms' => 'Paid monthly', 'notes' => 'Signed by the owner']);

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs(fcUser($role));
        $page = $this->get(route('contracts.create', ['client_id' => $this->client->id]))->assertOk()
            ->assertSeeInOrder(['New contract', 'Client', 'Value and dates', 'Value', 'Issue date', 'Start date', 'End date', 'optional',
                'Status', 'Terms and notes', 'Terms', 'Internal notes', 'Cancel', 'Create contract']);
        $form = "//form[@action='" . route('contracts.store') . "']";
        foreach (['client_id', 'value', 'issue_date', 'start_date', 'end_date', 'status', 'status_reason', 'terms', 'notes'] as $id) {
            expect(fcXpath($page, "{$form}//*[@id='{$id}'][@name='{$id}']")->length)->toBe(1, $id);
        }
        expect(fcXpath($page, "//select[@id='client_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $this->client->id)
            ->and(fcXpath($page, "//select[@id='status']/option[@selected]")->item(0)->getAttribute('value'))->toBe('active')
            ->and(fcXpath($page, "//input[@id='start_date']")->item(0)->getAttribute('value'))->toBe('2027-03-15')
            ->and(fcXpath($page, "//input[@id='value']")->item(0)->getAttribute('aria-describedby'))->toBe('value-currency value-help');

        $page = $this->get(route('contracts.edit', $contract))->assertOk()
            ->assertSeeInOrder(['Edit contract ' . $contract->number, 'Client', 'Value and dates', 'Status', 'Terms and notes', 'Save contract'])
            ->assertSee('Changing the value does not change the payment schedule');
        expect(fcXpath($page, "//form[.//input[@name='_method'][@value='PUT']]")->item(0)->getAttribute('action'))->toBe(route('contracts.update', $contract))
            ->and(fcXpath($page, "//input[@id='value']")->item(0)->getAttribute('value'))->toBe('1200.00')
            ->and(fcXpath($page, "//textarea[@id='terms']")->item(0)->textContent)->toBe('Paid monthly')
            ->and(fcXpath($page, "//textarea[@id='notes']")->item(0)->textContent)->toBe('Signed by the owner')
            // A contract with no quotation, payments or subscriptions can still move to another client.
            ->and(fcXpath($page, "//*[@id='client_id-help']")->length)->toBe(0);
    }

    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(fcUser($role));
        $this->get(route('contracts.create'))->assertForbidden();
        $this->get(route('contracts.edit', $contract))->assertForbidden();
        $this->put(route('contracts.update', $contract), ['client_id' => $this->client->id])->assertForbidden();
    }
});

test('a contract from a quotation shows the quotation and says its client cannot change', function () {
    $quotation = new Quotation(['client_id' => $this->client->id, 'status' => 'accepted', 'issue_date' => '2027-03-01', 'currency' => 'USD', 'tax_percent' => 0]);
    $quotation->number = Quotation::nextNumber();
    $quotation->save();
    $contract = fcContract($this->client, ['quotation_id' => $quotation->id]);
    $this->actingAs(fcUser('staff'));

    $page = $this->get(route('contracts.edit', $contract))->assertOk()
        ->assertSeeInOrder(['Quotation', $quotation->number])
        ->assertSee(route('quotations.show', $quotation))
        ->assertSeeText('The contract has a quotation for this client, so the client cannot change.');
    expect(fcXpath($page, "//select[@id='client_id']")->item(0)->getAttribute('aria-describedby'))->toBe('client_id-help');
});

test('a refused contract save keeps what was typed, marks the fields and links to them from the summary', function () {
    $this->actingAs(fcUser('staff'));

    $this->from(route('contracts.create'))->post(route('contracts.store'), [
        'client_id' => $this->client->id, 'status' => 'cancelled', 'issue_date' => '2027-03-15', 'start_date' => '2027-04-01',
        'end_date' => '2027-03-01', 'value' => '-5', 'terms' => 'Net 30 <b>', 'notes' => 'Call first',
    ])->assertRedirect(route('contracts.create'))->assertSessionHasErrors(['value', 'end_date', 'status_reason']);
    expect(Contract::count())->toBe(0);

    $page = $this->get(route('contracts.create'))->assertOk()
        ->assertSeeText('The contract was not saved.')->assertDontSee('Net 30 <b>', false);
    expect(fcSummaryTargets($page))->toBe(['value', 'end_date', 'status_reason'])
        ->and(fcXpath($page, "//input[@id='value']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, "//input[@id='value']")->item(0)->getAttribute('aria-describedby'))->toBe('value-currency value-help value-error')
        ->and(fcXpath($page, "//input[@id='value']")->item(0)->getAttribute('value'))->toBe('-5')
        ->and(fcXpath($page, "//input[@id='end_date']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, "//input[@id='end_date']")->item(0)->getAttribute('aria-describedby'))->toBe('end_date-error')
        ->and(fcXpath($page, "//*[@id='end_date-error']")->item(0)->textContent)->toContain('The end date field must be a date after or equal to start date.')
        ->and(fcXpath($page, "//input[@id='status_reason']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, "//*[@id='status_reason-error']")->item(0)->textContent)->toContain('Give a reason when a contract is cancelled or terminated.')
        ->and(fcXpath($page, "//input[@id='start_date']")->item(0)->getAttribute('value'))->toBe('2027-04-01')
        ->and(fcXpath($page, "//input[@id='start_date']")->item(0)->hasAttribute('aria-invalid'))->toBeFalse()
        ->and(fcXpath($page, "//select[@id='client_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $this->client->id)
        ->and(fcXpath($page, "//select[@id='status']/option[@selected]")->item(0)->getAttribute('value'))->toBe('cancelled')
        ->and(fcXpath($page, "//textarea[@id='terms']")->item(0)->textContent)->toBe('Net 30 <b>')
        ->and(fcXpath($page, "//textarea[@id='notes']")->item(0)->textContent)->toBe('Call first');
});

test('contract validation messages name the field as the form does', function () {
    $contract = fcContract($this->client);
    $this->actingAs(fcUser('staff'));
    $valid = ['client_id' => $this->client->id, 'status' => 'active', 'issue_date' => '2027-03-15', 'start_date' => '2027-03-15', 'value' => 100];

    $this->post(route('contracts.store'), ['client_id' => ''] + $valid)
        ->assertSessionHasErrors(['client_id' => 'The client field is required.']);
    $this->put(route('contracts.update', $contract), ['status' => 'terminated', 'status_reason' => str_repeat('x', 1001), 'notes' => str_repeat('x', 5001)] + $valid)
        ->assertSessionHasErrors([
            'status_reason' => 'The reason field must not be greater than 1000 characters.',
            'notes' => 'The internal notes field must not be greater than 5000 characters.',
        ]);
});

test('a valid contract save still creates the contract with one instalment, and an edit saves', function () {
    $this->actingAs(fcUser('staff'));

    $response = $this->post(route('contracts.store'), [
        'client_id' => $this->client->id, 'status' => 'active', 'issue_date' => '2027-03-15', 'start_date' => '2027-04-01', 'value' => 2400,
    ])->assertSessionHasNoErrors();
    $contract = Contract::sole();
    $response->assertRedirect(route('contracts.show', $contract));
    expect($contract->instalments()->sole())->amount->toEqual('2400.00')->and($contract->currency)->toBe('USD');

    $this->put(route('contracts.update', $contract), [
        'client_id' => $this->client->id, 'status' => 'terminated', 'status_reason' => 'Clinic closed', 'issue_date' => '2027-03-15',
        'start_date' => '2027-04-01', 'value' => 2400, 'terms' => 'Paid yearly',
    ])->assertSessionHasNoErrors()->assertRedirect(route('contracts.show', $contract));
    expect($contract->fresh())->status->toBe('terminated')->status_reason->toBe('Clinic closed')->terms->toBe('Paid yearly');
});

// --- Quotations --------------------------------------------------------------------------------

// The lines on the page; the template for an added line is a line too.
const FC_LINES = "//div[@x-ref='lines']/div[@data-line]";

function fcLine(array $overrides = []): array
{
    return $overrides + ['product_id' => test()->hmate->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 100];
}

function fcQuotation(Client $client, array $lines, string $status = 'draft'): Quotation
{
    $quotation = new Quotation(['client_id' => $client->id, 'status' => $status, 'issue_date' => '2027-03-15', 'valid_until' => '2027-04-15', 'currency' => 'USD', 'tax_percent' => 5]);
    $quotation->number = Quotation::nextNumber();
    $quotation->save();
    $quotation->items()->createMany($lines);

    return $quotation;
}

test('New quotation and Edit quotation use the form pattern and only commercial.edit opens them', function () {
    $branch = Branch::create(['client_id' => $this->client->id, 'name' => 'Main Street']);
    $quotation = fcQuotation($this->client, [
        fcLine(['subscription_plan_id' => $this->plus->id, 'unit_price' => 5988, 'description' => 'Front desk']),
        fcLine(['branch_id' => $branch->id, 'term' => 'monthly', 'periods' => 6, 'quantity' => 2, 'unit_price' => 50, 'discount_percent' => 10]),
    ]);

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs(fcUser($role));
        $page = $this->get(route('quotations.create', ['client_id' => $this->client->id]))->assertOk()
            ->assertSeeTextInOrder(['New quotation', 'Client and dates', 'Client', 'Issue date', 'Valid until', 'optional', 'Lines', 'Line 1',
                'Product', 'Plan', 'Branch', 'Description', 'Term', 'Years', 'Price per term', 'Quantity', 'Discount %', 'Line total',
                '+ Add line', 'Tax / fees %', 'Subtotal', 'Tax / fees', 'Total', 'Notes', 'Notes and terms', 'Cancel', 'Create quotation']);
        $form = "//form[@action='" . route('quotations.store') . "']";
        foreach (['client_id', 'issue_date', 'valid_until', 'tax_percent', 'notes'] as $id) {
            expect(fcXpath($page, "{$form}//*[@id='{$id}'][@name='{$id}']")->length)->toBe(1, $id);
        }
        foreach (['product_id', 'subscription_plan_id', 'branch_id', 'description', 'term', 'periods', 'unit_price', 'quantity', 'discount_percent'] as $field) {
            expect(fcXpath($page, "{$form}//div[@data-line]//*[@id='items.0.{$field}'][@name='items[0][{$field}]']")->length)->toBe(1, $field)
                ->and(fcXpath($page, "//label[@for='items.0.{$field}']")->length)->toBe(1, $field);
        }
        // One blank line to start, and the template an added line is copied from.
        expect(fcXpath($page, FC_LINES)->length)->toBe(1)
            ->and(fcXpath($page, "//template[@x-ref='newLine']")->length)->toBe(1)
            ->and(fcXpath($page, "//select[@id='client_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $this->client->id);

        $page = $this->get(route('quotations.edit', $quotation))->assertOk()
            ->assertSeeTextInOrder(['Edit quotation ' . $quotation->number, 'Line 1', 'Line 2', 'Save quotation'])
            ->assertSeeText('6,528.00') // 5,988 + 2 × 50 less 10% × 6 months
            ->assertSeeText('6,854.40 USD'); // plus 5% tax
        expect(fcXpath($page, "//form[.//input[@name='_method'][@value='PUT']]")->item(0)->getAttribute('action'))->toBe(route('quotations.update', $quotation))
            ->and(fcXpath($page, FC_LINES)->length)->toBe(2)
            ->and(fcXpath($page, "//input[@id='items.0.description']")->item(0)->getAttribute('value'))->toBe('Front desk')
            ->and(fcXpath($page, "//select[@id='items.1.term']/option[@selected]")->item(0)->getAttribute('value'))->toBe('monthly')
            ->and(fcXpath($page, "//label[@for='items.1.periods']")->item(0)->textContent)->toBe('Months')
            ->and(fcXpath($page, "//input[@id='items.1.quantity']")->item(0)->getAttribute('value'))->toBe('2')
            ->and(fcXpath($page, "//input[@id='items.1.unit_price']")->item(0)->getAttribute('value'))->toBe('50.00')
            ->and(fcXpath($page, "//input[@id='tax_percent']")->item(0)->getAttribute('value'))->toBe('5.00')
            // The plan and branch options follow the line's product and the client, so they come from the line's data.
            ->and(fcXpath($page, FC_LINES . "[1]")->item(0)->getAttribute('x-data'))->toContain('subscription_plan_id\u0022:' . $this->plus->id)
            ->and(fcXpath($page, FC_LINES . "[2]")->item(0)->getAttribute('x-data'))->toContain('branch_id\u0022:' . $branch->id);
    }

    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(fcUser($role));
        $this->get(route('quotations.create'))->assertForbidden();
        $this->get(route('quotations.edit', $quotation))->assertForbidden();
    }
});

test('a refused quotation save keeps every line and shows each line\'s errors beside it, linked from the summary', function () {
    $hr = Product::create(['name' => 'HR-Mate', 'code' => 'HRMATE', 'is_active' => true]);
    $this->actingAs(fcUser('staff'));

    $this->from(route('quotations.create'))->post(route('quotations.store'), [
        'client_id' => '', 'issue_date' => '2027-03-15', 'valid_until' => '2027-04-15', 'tax_percent' => 7.5, 'notes' => 'Prices for 2027',
        'items' => [
            fcLine(['subscription_plan_id' => $this->plus->id, 'unit_price' => 5988, 'description' => 'Front desk <b>']),
            fcLine(['unit_price' => '', 'discount_percent' => 150, 'term' => 'monthly', 'periods' => 3]),
            fcLine(['product_id' => $hr->id, 'subscription_plan_id' => $this->plus->id, 'quantity' => 4]),
        ],
    ])->assertRedirect(route('quotations.create'))
        ->assertSessionHasErrors(['client_id', 'items.1.unit_price', 'items.1.discount_percent', 'items.2.subscription_plan_id']);
    expect(Quotation::count())->toBe(0);

    $page = $this->get(route('quotations.create'))->assertOk()
        ->assertSeeText('The quotation was not saved.')->assertDontSee('Front desk <b>', false)
        ->assertSeeInOrder(['Client', 'Line 2 price per term', 'Line 2 discount', 'Line 3 plan', 'need fixing']);
    expect(fcSummaryTargets($page))->toBe(['client_id', 'items.1.unit_price', 'items.1.discount_percent', 'items.2.subscription_plan_id'])
        ->and(fcXpath($page, FC_LINES)->length)->toBe(3)
        // Every line as it was sent.
        ->and(fcXpath($page, "//input[@id='items.0.description']")->item(0)->getAttribute('value'))->toBe('Front desk <b>')
        ->and(fcXpath($page, "//input[@id='items.0.unit_price']")->item(0)->getAttribute('value'))->toBe('5988')
        ->and(fcXpath($page, "//select[@id='items.1.term']/option[@selected]")->item(0)->getAttribute('value'))->toBe('monthly')
        ->and(fcXpath($page, "//input[@id='items.1.periods']")->item(0)->getAttribute('value'))->toBe('3')
        ->and(fcXpath($page, "//input[@id='items.1.discount_percent']")->item(0)->getAttribute('value'))->toBe('150')
        ->and(fcXpath($page, "//select[@id='items.2.product_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $hr->id)
        ->and(fcXpath($page, "//input[@id='items.2.quantity']")->item(0)->getAttribute('value'))->toBe('4')
        ->and(fcXpath($page, FC_LINES . "[3]")->item(0)->getAttribute('x-data'))->toContain('subscription_plan_id\u0022:' . $this->plus->id)
        ->and(fcXpath($page, "//input[@id='tax_percent']")->item(0)->getAttribute('value'))->toBe('7.5')
        ->and(fcXpath($page, "//textarea[@id='notes']")->item(0)->textContent)->toBe('Prices for 2027')
        // Each error beside its own line's field.
        ->and(fcXpath($page, FC_LINES . "[2]//*[@id='items.1.unit_price-error']")->item(0)->textContent)->toContain('The price per term field is required.')
        ->and(fcXpath($page, "//input[@id='items.1.unit_price']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, "//input[@id='items.1.unit_price']")->item(0)->getAttribute('aria-describedby'))->toBe('items.1.unit_price-currency items.1.unit_price-error')
        ->and(fcXpath($page, FC_LINES . "[2]//*[@id='items.1.discount_percent-error']")->item(0)->textContent)->toContain('The discount field must not be greater than 100.')
        ->and(fcXpath($page, "//input[@id='items.1.discount_percent']")->item(0)->getAttribute('aria-describedby'))->toBe('items.1.discount_percent-error')
        ->and(fcXpath($page, FC_LINES . "[3]//*[@id='items.2.subscription_plan_id-error']")->item(0)->textContent)->toContain('Line 3: the plan belongs to a different product.')
        ->and(fcXpath($page, "//select[@id='items.2.subscription_plan_id']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, FC_LINES . "[1]//*[@aria-invalid]")->length)->toBe(0)
        ->and(fcXpath($page, "//select[@id='client_id']")->item(0)->getAttribute('aria-invalid'))->toBe('true');
});

test('a refused quotation whose lines were sent with gaps in their numbers still links each error to its line', function () {
    $this->actingAs(fcUser('staff'));

    $this->from(route('quotations.create'))->post(route('quotations.store'), [
        'client_id' => $this->client->id, 'issue_date' => '2027-03-15',
        'items' => [0 => fcLine(), 4 => fcLine(['quantity' => 0])],
    ])->assertSessionHasErrors(['items.4.quantity' => 'The quantity field must be at least 1.']);

    $page = $this->get(route('quotations.create'))->assertOk()->assertSeeText('Line 2 quantity');
    expect(fcSummaryTargets($page))->toBe(['items.4.quantity'])
        ->and(fcXpath($page, FC_LINES . "[2]//input[@id='items.4.quantity'][@name='items[4][quantity]']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, FC_LINES . "[2]//h3")->item(0)->textContent)->toBe('Line 2');
});

test('quotation validation messages name the fields as the form does', function () {
    $this->actingAs(fcUser('staff'));
    $valid = ['client_id' => $this->client->id, 'issue_date' => '2027-03-15'];

    $this->post(route('quotations.store'), ['client_id' => '', 'tax_percent' => 101, 'notes' => str_repeat('x', 5001), 'items' => [fcLine()]] + $valid)
        ->assertSessionHasErrors([
            'client_id' => 'The client field is required.',
            'tax_percent' => 'The tax / fees % field must not be greater than 100.',
            'notes' => 'The notes and terms field must not be greater than 5000 characters.',
        ]);
    $this->post(route('quotations.store'), $valid + ['items' => [
        fcLine(['product_id' => '', 'subscription_plan_id' => 999999, 'description' => str_repeat('x', 256), 'term' => 'weekly', 'periods' => 0, 'quantity' => 0, 'unit_price' => '', 'discount_percent' => 101]),
    ]])->assertSessionHasErrors([
        'items.0.product_id' => 'The product field is required.',
        'items.0.subscription_plan_id' => 'The selected plan is invalid.',
        'items.0.description' => 'The line description field must not be greater than 255 characters.',
        'items.0.term' => 'The selected term is invalid.',
        'items.0.periods' => 'The number of terms field must be at least 1.',
        'items.0.quantity' => 'The quantity field must be at least 1.',
        'items.0.unit_price' => 'The price per term field is required.',
        'items.0.discount_percent' => 'The discount field must not be greater than 100.',
    ]);
    $this->post(route('quotations.store'), $valid + ['items' => []])
        ->assertSessionHasErrors(['items' => 'The quotation lines field is required.']);
});

test('a valid quotation save still creates a draft with its lines, and an edit replaces the lines', function () {
    $this->actingAs(fcUser('staff'));

    $response = $this->post(route('quotations.store'), [
        'client_id' => $this->client->id, 'issue_date' => '2027-03-15', 'valid_until' => '2027-04-15', 'tax_percent' => 5,
        'items' => [fcLine(['subscription_plan_id' => $this->plus->id, 'unit_price' => 5988])],
    ])->assertSessionHasNoErrors();
    $quotation = Quotation::sole();
    $response->assertRedirect(route('quotations.show', $quotation))->assertSessionHas('success', "Quotation {$quotation->number} created.");
    expect($quotation)->status->toBe('draft')->currency->toBe('USD')
        ->and($quotation->items()->sole())->unit_price->toEqual('5988.00');

    $this->put(route('quotations.update', $quotation), [
        'client_id' => $this->client->id, 'issue_date' => '2027-03-15', 'tax_percent' => 0,
        'items' => [0 => fcLine(['unit_price' => 10]), 3 => fcLine(['term' => 'monthly', 'periods' => 12, 'unit_price' => 20])],
    ])->assertSessionHasNoErrors()->assertRedirect(route('quotations.show', $quotation));
    expect($quotation->items()->pluck('unit_price')->all())->toEqual(['10.00', '20.00'])
        ->and($quotation->fresh()->total())->toBe(250.0);
});

// --- Leads -------------------------------------------------------------------------------------

function fcLead(array $attributes = []): \App\Models\Lead
{
    $lead = new \App\Models\Lead($attributes + ['company_name' => 'Pearl Dental', 'contact_name' => 'Dr. Example', 'email' => 'pearl@example.com']);
    $lead->stage = 'contacted';
    $lead->save();

    return $lead;
}

test('Add lead and Edit lead use the form pattern and only leads.edit opens them', function () {
    $owner = fcUser('staff');
    $lead = fcLead([
        'phone' => '0790000001', 'location' => 'Brandon', 'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->plus->id,
        'branches_count' => 3, 'expected_value' => 4500, 'owner_user_id' => $owner->id, 'source' => 'Website',
        'next_follow_up_on' => '2027-03-20', 'notes' => 'Wants a demo',
    ]);

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs($user = fcUser($role));
        $page = $this->get(route('leads.create'))->assertOk()
            ->assertSeeInOrder(['Add lead', 'Company and contact', 'Company / clinic', 'Contact person', 'optional', 'Email', 'Phone', 'Location',
                'Interest', 'Interested in', 'Plan', 'Branches', 'Expected value', 'Follow-up', 'Owner', 'Source', 'Next follow-up', 'Notes',
                'Cancel', 'Save lead']);
        $form = "//form[@action='" . route('leads.store') . "']";
        foreach (array_keys(['company_name' => 1, 'contact_name' => 1, 'email' => 1, 'phone' => 1, 'location' => 1, 'product_id' => 1, 'subscription_plan_id' => 1,
            'branches_count' => 1, 'expected_value' => 1, 'owner_user_id' => 1, 'source' => 1, 'next_follow_up_on' => 1, 'notes' => 1]) as $id) {
            expect(fcXpath($page, "{$form}//*[@id='{$id}'][@name='{$id}']")->length)->toBe(1, $id);
        }
        expect(fcXpath($page, "//input[@id='company_name'][@required]")->length)->toBe(1)
            // A new lead is owned by whoever adds it, and its value is in today's currency.
            ->and(fcXpath($page, "//select[@id='owner_user_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $user->id)
            ->and(fcXpath($page, "//*[@id='expected_value-currency']")->item(0)->textContent)->toBe('USD')
            ->and(fcXpath($page, "//select[@id='subscription_plan_id']")->item(0)->getAttribute('aria-describedby'))->toBe('subscription_plan_id-help');

        $page = $this->get(route('leads.edit', $lead))->assertOk()
            ->assertSeeInOrder(['Edit Pearl Dental', 'Company and contact', 'Interest', 'Follow-up', 'Save changes']);
        expect(fcXpath($page, "//form[.//input[@name='_method'][@value='PUT']]")->item(0)->getAttribute('action'))->toBe(route('leads.update', $lead))
            ->and(fcXpath($page, "//input[@id='company_name']")->item(0)->getAttribute('value'))->toBe('Pearl Dental')
            ->and(fcXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Brandon')
            ->and(fcXpath($page, "//select[@id='product_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $this->hmate->id)
            ->and(fcXpath($page, "//select[@id='subscription_plan_id']//option[@*[local-name()=':selected']]")->item(0)->getAttribute(':selected'))->toContain("'{$this->plus->id}'")
            ->and(fcXpath($page, "//input[@id='branches_count']")->item(0)->getAttribute('value'))->toBe('3')
            ->and(fcXpath($page, "//input[@id='expected_value']")->item(0)->getAttribute('value'))->toBe('4500.00')
            ->and(fcXpath($page, "//select[@id='owner_user_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $owner->id)
            ->and(fcXpath($page, "//select[@id='source']/option[@selected]")->item(0)->textContent)->toBe('Website')
            ->and(fcXpath($page, "//input[@id='next_follow_up_on']")->item(0)->getAttribute('value'))->toBe('2027-03-20')
            ->and(fcXpath($page, "//textarea[@id='notes']")->item(0)->textContent)->toBe('Wants a demo');
    }

    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(fcUser($role));
        $this->get(route('leads.create'))->assertForbidden();
        $this->get(route('leads.edit', $lead))->assertForbidden();
        $this->put(route('leads.update', $lead), ['company_name' => 'x'])->assertForbidden();
    }
});

test('a refused lead save keeps what was typed, marks the fields and links to them from the summary', function () {
    $other = SubscriptionPlan::create(['product_id' => Product::create(['name' => 'HR-Mate', 'code' => 'HR', 'is_active' => true])->id, 'name' => 'Basic', 'price' => 10]);
    $this->actingAs(fcUser('staff'));

    $this->from(route('leads.create'))->post(route('leads.store'), [
        'company_name' => '', 'contact_name' => 'Dr. Example <b>', 'email' => 'not-an-email', 'phone' => '0790000002', 'location' => 'Selkirk',
        'product_id' => $this->hmate->id, 'subscription_plan_id' => $other->id, 'branches_count' => 2, 'expected_value' => -1,
        'owner_user_id' => fcUser('viewer')->id, 'source' => 'Referral', 'next_follow_up_on' => '2027-03-22', 'notes' => 'Met at the fair',
    ])->assertRedirect(route('leads.create'))
        ->assertSessionHasErrors(['company_name', 'email', 'subscription_plan_id', 'expected_value', 'owner_user_id']);
    expect(\App\Models\Lead::count())->toBe(0);

    $page = $this->get(route('leads.create'))->assertOk()
        ->assertSeeText('The lead was not saved.')->assertDontSee('Dr. Example <b>', false)
        ->assertSeeText('The plan must belong to the chosen product.');
    expect(fcSummaryTargets($page))->toBe(['company_name', 'email', 'subscription_plan_id', 'expected_value', 'owner_user_id'])
        ->and(fcXpath($page, "//input[@id='company_name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, "//input[@id='company_name']")->item(0)->getAttribute('aria-describedby'))->toBe('company_name-error')
        ->and(fcXpath($page, "//input[@id='email']")->item(0)->getAttribute('value'))->toBe('not-an-email')
        ->and(fcXpath($page, "//select[@id='subscription_plan_id']")->item(0)->getAttribute('aria-describedby'))->toBe('subscription_plan_id-help subscription_plan_id-error')
        ->and(fcXpath($page, "//input[@id='expected_value']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, "//input[@id='expected_value']")->item(0)->getAttribute('aria-describedby'))->toBe('expected_value-currency expected_value-help expected_value-error')
        ->and(fcXpath($page, "//input[@id='expected_value']")->item(0)->getAttribute('value'))->toBe('-1')
        ->and(fcXpath($page, "//select[@id='owner_user_id']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(fcXpath($page, "//input[@id='contact_name']")->item(0)->getAttribute('value'))->toBe('Dr. Example <b>')
        ->and(fcXpath($page, "//input[@id='contact_name']")->item(0)->hasAttribute('aria-invalid'))->toBeFalse()
        ->and(fcXpath($page, "//input[@id='phone']")->item(0)->getAttribute('value'))->toBe('0790000002')
        ->and(fcXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Selkirk')
        ->and(fcXpath($page, "//select[@id='product_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $this->hmate->id)
        ->and(fcXpath($page, "//input[@id='branches_count']")->item(0)->getAttribute('value'))->toBe('2')
        ->and(fcXpath($page, "//select[@id='source']/option[@selected]")->item(0)->textContent)->toBe('Referral')
        ->and(fcXpath($page, "//input[@id='next_follow_up_on']")->item(0)->getAttribute('value'))->toBe('2027-03-22')
        ->and(fcXpath($page, "//textarea[@id='notes']")->item(0)->textContent)->toBe('Met at the fair');
});

test('lead validation messages name the field as the form does', function () {
    $lead = fcLead();
    $this->actingAs(fcUser('staff'));

    $this->post(route('leads.store'), [
        'company_name' => '', 'contact_name' => str_repeat('x', 256), 'product_id' => 999999, 'branches_count' => 10001,
        'owner_user_id' => fcUser('viewer')->id, 'next_follow_up_on' => 'soon',
    ])->assertSessionHasErrors([
        'company_name' => 'The company / clinic field is required.',
        'contact_name' => 'The contact person field must not be greater than 255 characters.',
        'product_id' => 'The selected product is invalid.',
        'branches_count' => 'The branches field must not be greater than 10000.',
        'owner_user_id' => 'The selected owner is invalid.',
        'next_follow_up_on' => 'The next follow-up field must be a valid date.',
    ]);
    $this->put(route('leads.update', $lead), ['company_name' => 'Pearl Dental', 'expected_value' => 'lots'])
        ->assertSessionHasErrors(['expected_value' => 'The expected value field must be a number.']);
});

test('an older lead keeps a source the form no longer offers', function () {
    $lead = fcLead(['source' => 'Trade magazine']);
    $this->actingAs(fcUser('staff'));

    $page = $this->get(route('leads.edit', $lead))->assertOk();
    expect(fcXpath($page, "//select[@id='source']/option[@selected]")->item(0)->textContent)->toBe('Trade magazine')
        ->and(fcXpath($page, "//select[@id='source']/option")->length)->toBe(count(config('leads.sources')) + 2);
    // A lead with a listed source gets the list only.
    expect(fcXpath($this->get(route('leads.edit', fcLead(['source' => 'Website']))), "//select[@id='source']/option")->length)->toBe(count(config('leads.sources')) + 1);

    $this->put(route('leads.update', $lead), ['company_name' => 'Pearl Dental', 'source' => 'Trade magazine'])->assertSessionHasNoErrors();
    expect($lead->fresh()->source)->toBe('Trade magazine');
});

test('a valid lead save still adds the lead at stage New, and an edit saves', function () {
    $this->actingAs($user = fcUser('staff'));

    $response = $this->post(route('leads.store'), [
        'company_name' => 'Pearl Dental', 'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->plus->id,
        'expected_value' => 4500, 'owner_user_id' => $user->id, 'source' => 'Referral',
    ])->assertSessionHasNoErrors();
    $lead = \App\Models\Lead::sole();
    $response->assertRedirect(route('leads.show', $lead))->assertSessionHas('success', 'Lead added.');
    expect($lead)->stage->toBe('new')->currency->toBe('USD')->owner_user_id->toBe($user->id);

    $this->put(route('leads.update', $lead), ['company_name' => 'Pearl Dental Group', 'next_follow_up_on' => '2027-03-20'])
        ->assertSessionHasNoErrors()->assertRedirect(route('leads.show', $lead));
    expect($lead->fresh())->company_name->toBe('Pearl Dental Group')->stage->toBe('new');
});

test('an array posted to a single field is refused and the form shows again instead of failing', function () {
    $this->actingAs(fcUser('staff'));

    // Each post fails validation on purpose (a list where one value belongs), then the form is shown again.
    $cases = [
        [route('contracts.create'), route('contracts.store'), ['client_id' => [$this->client->id]]],
        [route('quotations.create'), route('quotations.store'), ['client_id' => [$this->client->id], 'items' => [fcLine()]]],
        [route('quotations.create'), route('quotations.store'), ['client_id' => $this->client->id, 'tax_percent' => ['5'], 'items' => [fcLine()]]],
        [route('leads.create'), route('leads.store'), ['company_name' => 'Pearl Dental', 'source' => ['referral']]],
        [route('leads.create'), route('leads.store'), ['company_name' => 'Pearl Dental', 'owner_user_id' => ['1']]],
    ];

    foreach ($cases as [$form, $action, $data]) {
        $this->from($form)->post($action, $data)->assertRedirect($form)->assertSessionHasErrors();
        $this->get($form)->assertOk();
    }
});
