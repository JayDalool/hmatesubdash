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
