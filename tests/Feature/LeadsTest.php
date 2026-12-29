<?php

use App\Models\Client;
use App\Models\Lead;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2027-01-10 10:00:00');
    $this->sales = User::factory()->create(['role' => 'staff', 'name' => 'Sam Sales']);
    $this->actingAs($this->sales);
    $this->hmate = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $this->plan = SubscriptionPlan::create(['product_id' => $this->hmate->id, 'name' => 'Pro', 'price' => 250, 'duration_days' => 30]);
});

afterEach(fn () => Carbon::setTestNow());

function newLead($test, array $overrides = [])
{
    return $test->post(route('leads.store'), $overrides + [
        'company_name' => 'Smile Dental', 'contact_name' => 'Dr. Rana', 'email' => 'rana@smile.test', 'phone' => '0790000000',
        'location' => 'Amman', 'product_id' => $test->hmate->id, 'subscription_plan_id' => $test->plan->id,
        'expected_value' => 3000, 'owner_user_id' => $test->sales->id, 'next_follow_up_on' => '2027-01-12',
    ]);
}

test('a lead moves through the pipeline with a history of follow-ups', function () {
    newLead($this)->assertSessionHasNoErrors();
    $lead = Lead::sole();
    expect($lead->stage)->toBe('new');

    $this->post(route('leads.activities.store', $lead), ['type' => 'call', 'body' => 'Wants a demo next week', 'next_follow_up_on' => '2027-01-08'])
        ->assertSessionHasNoErrors();
    $this->post(route('leads.stage', $lead), ['stage' => 'negotiation'])->assertSessionHasNoErrors();
    $this->post(route('leads.stage', $lead), ['stage' => 'lost'])->assertSessionHasErrors('lost_reason');

    $lead->refresh();
    expect($lead->stage)->toBe('negotiation')
        ->and($lead->isFollowUpDue())->toBeTrue()
        ->and($lead->activities()->pluck('body')->all())->toContain('Wants a demo next week', 'Stage: New → Negotiation');

    $this->get(route('leads.index'))->assertOk()->assertSee('Smile Dental');
    $this->get(route('leads.index', ['view' => 'due']))->assertOk()->assertSee('Smile Dental');
    $this->get(route('leads.show', $lead))->assertOk()->assertSee('Wants a demo next week')->assertSee('Stage: New → Negotiation');

    $this->post(route('leads.stage', $lead), ['stage' => 'lost', 'lost_reason' => 'Chose a competitor']);
    $this->get(route('leads.index'))->assertDontSee('Smile Dental'); // open leads only
    $this->get(route('leads.index', ['view' => 'lost']))->assertSee('Smile Dental');
});

test('the plan must belong to the product and the owner must be sales staff', function () {
    $other = SubscriptionPlan::create(['product_id' => Product::create(['name' => 'HR-Mate', 'code' => 'HR', 'is_active' => true])->id, 'name' => 'X', 'price' => 1, 'duration_days' => 30]);
    newLead($this, ['subscription_plan_id' => $other->id])->assertSessionHasErrors('subscription_plan_id');
    newLead($this, ['owner_user_id' => User::factory()->create(['role' => 'viewer'])->id])->assertSessionHasErrors('owner_user_id');
});

test('a won lead becomes a client with its contact, then a quotation starts with its product and plan', function () {
    newLead($this);
    $lead = Lead::sole();

    $this->post(route('leads.convert', $lead))->assertSessionHas('error');
    expect(Client::count())->toBe(0);

    $this->post(route('leads.stage', $lead), ['stage' => 'won']);
    $response = $this->post(route('leads.convert', $lead));

    $client = Client::sole();
    expect($client->name)->toBe('Smile Dental')
        ->and($client->contacts()->sole()->email)->toBe('rana@smile.test')
        ->and($lead->fresh()->client_id)->toBe($client->id);
    $response->assertRedirect(route('quotations.create', ['client_id' => $client->id, 'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->plan->id, 'lead_id' => $lead->id]));

    $this->get(route('quotations.create', ['client_id' => $client->id, 'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->plan->id]))
        ->assertOk()->assertSee('unit_price\u0022:3000', false);

    // Converting twice does not make a second client, and a converted lead's stage is fixed.
    $this->post(route('leads.convert', $lead))->assertRedirect(route('clients.show', $client));
    $this->post(route('leads.stage', $lead), ['stage' => 'lost', 'lost_reason' => 'x'])->assertStatus(422);
    expect(Client::count())->toBe(1);
});

test('only sales roles see leads', function () {
    newLead($this);
    foreach (['support', 'technical', 'viewer'] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get(route('leads.index'))->assertForbidden();
    }
    $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('leads.show', Lead::sole()))->assertOk();
});

test('two converts of the same lead at once make one client', function () {
    newLead($this);
    $this->post(route('leads.stage', Lead::sole()), ['stage' => 'won']);

    // Both requests loaded the lead before either had converted it.
    $first = Lead::sole();
    $second = Lead::sole();
    $request = \Illuminate\Http\Request::create('/', 'POST');
    $request->setUserResolver(fn () => $this->sales);
    $controller = app(\App\Http\Controllers\LeadController::class);

    $controller->convert($request, $first);
    $response = $controller->convert($request, $second);

    $client = Client::sole();
    expect($response->getTargetUrl())->toBe(route('clients.show', $client))
        ->and(Lead::sole()->client_id)->toBe($client->id)
        ->and(Lead::sole()->activities()->where('body', 'like', 'Converted%')->count())->toBe(1);
});

test('numbers larger than the lead columns hold are refused', function () {
    newLead($this, ['expected_value' => 10000000000])->assertSessionHasErrors('expected_value');
    newLead($this, ['branches_count' => 10001])->assertSessionHasErrors('branches_count');
    expect(Lead::count())->toBe(0);

    newLead($this, ['expected_value' => 9999999999.99])->assertSessionHasNoErrors();
    expect((string) Lead::sole()->expected_value)->toBe('9999999999.99');
});

test('the won date is set on winning, kept through later edits and cleared on leaving won', function () {
    newLead($this);
    $lead = Lead::sole();
    $this->post(route('leads.stage', $lead), ['stage' => 'won']);
    expect($lead->fresh()->won_at->toDateTimeString())->toBe('2027-01-10 10:00:00');

    Carbon::setTestNow('2027-02-03 09:00:00');
    $this->put(route('leads.update', $lead), ['company_name' => 'Smile Dental Group'])->assertSessionHasNoErrors();
    $this->post(route('leads.stage', $lead), ['stage' => 'won']);
    expect($lead->fresh()->won_at->toDateTimeString())->toBe('2027-01-10 10:00:00');

    $this->post(route('leads.stage', $lead), ['stage' => 'negotiation']);
    expect($lead->fresh()->won_at)->toBeNull();
});

test('a lead keeps the currency it was entered in when the currency setting changes', function () {
    \App\Support\Settings::put(['currency' => 'USD']);
    newLead($this)->assertSessionHasNoErrors();
    $usd = Lead::sole();

    \App\Support\Settings::put(['currency' => 'EUR']);
    newLead($this, ['company_name' => 'Pearl Dental', 'expected_value' => 500])->assertSessionHasNoErrors();
    $this->put(route('leads.update', $usd), ['company_name' => 'Smile Dental', 'expected_value' => 3000])->assertSessionHasNoErrors();

    expect($usd->fresh()->currency)->toBe('USD')->and(Lead::latest('id')->first()->currency)->toBe('EUR');
    $this->get(route('leads.show', $usd))->assertOk()->assertSee('3,000.00 USD')->assertDontSee('3,000.00 EUR');
    $this->get(route('leads.index'))->assertOk()->assertSee('3,000.00 USD')->assertSee('500.00 EUR')
        ->assertSee('500.00 EUR · 3,000.00 USD'); // both are New: the stage total keeps currencies apart
    // The edit form shows the lead's own currency beside the expected value.
    expect($this->get(route('leads.edit', $usd))->assertOk()->getContent())->toMatch('~<span id="expected_value-currency"[^>]*>USD</span>~');
});

test('converting a lead starts the quotation with its branch count and shows its expected value', function () {
    newLead($this, ['branches_count' => 5]);
    $lead = Lead::sole();
    $this->post(route('leads.stage', $lead), ['stage' => 'won']);

    $response = $this->post(route('leads.convert', $lead));
    $client = Client::sole();
    $url = route('quotations.create', ['client_id' => $client->id, 'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->plan->id, 'quantity' => 5, 'lead_id' => $lead->id]);
    $response->assertRedirect($url);

    // The price stays the plan's; the lead's figure is a reference only.
    $this->get($url)->assertOk()
        ->assertSee('quantity\u0022:5', false)->assertSee('unit_price\u0022:3000', false)
        ->assertSee('Expected value on the lead: 3,000.00 USD');
});

test('a lead marked lost while a convert is starting is not converted, and a converted lead is not moved out of Won', function () {
    newLead($this);
    $this->post(route('leads.stage', Lead::sole()), ['stage' => 'won']);
    $request = \Illuminate\Http\Request::create('/', 'POST');
    $request->setUserResolver(fn () => $this->sales);
    $controller = app(\App\Http\Controllers\LeadController::class);

    // The convert loaded the lead as Won; someone marked it Lost before the convert ran.
    $convertCopy = Lead::sole();
    $this->post(route('leads.stage', Lead::sole()), ['stage' => 'lost', 'lost_reason' => 'Went elsewhere']);
    $controller->convert($request, $convertCopy);
    expect(Client::count())->toBe(0)->and(Lead::sole()->client_id)->toBeNull();

    // A stage change loaded the lead before a convert committed.
    $this->post(route('leads.stage', Lead::sole()), ['stage' => 'won']);
    $stageCopy = Lead::sole();
    $controller->convert($request, Lead::sole());
    $stageRequest = \Illuminate\Http\Request::create('/', 'POST', ['stage' => 'lost', 'lost_reason' => 'Changed mind']);
    $stageRequest->setUserResolver(fn () => $this->sales);
    expect(fn () => $controller->stage($stageRequest, $stageCopy))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(Lead::sole())->stage->toBe('won')->client_id->toBe(Client::sole()->id);
});

test('a converted lead without a product still starts the quotation with its branch count', function () {
    newLead($this, ['branches_count' => 4, 'product_id' => null, 'subscription_plan_id' => null]);
    $lead = Lead::sole();
    $this->post(route('leads.stage', $lead), ['stage' => 'won']);

    $url = $this->post(route('leads.convert', $lead))->headers->get('Location');
    expect($url)->toContain('quantity=4')->not->toContain('product_id');
    $this->get($url)->assertOk()->assertSee('quantity\u0022:4', false);
});
