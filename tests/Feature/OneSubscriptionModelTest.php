<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

function product(string $name, string $code): Product
{
    return Product::create(['name' => $name, 'code' => $code, 'is_active' => true]);
}

function plan(Product $product, string $name, float $price): SubscriptionPlan
{
    return SubscriptionPlan::create(['product_id' => $product->id, 'name' => $name, 'price' => $price, 'duration_days' => 30]);
}

function subscriptionMigration(): object
{
    return require database_path('migrations/2026_12_28_000000_make_client_product_subscriptions_the_subscription_model.php');
}

test('the migration copies client and branch subscriptions and links payments and history', function () {
    $migration = subscriptionMigration();
    $migration->down();

    $planId = DB::table('subscription_plans')->insertGetId(['name' => 'PLUS', 'price' => 100, 'duration_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
    $clientId = DB::table('clients')->insertGetId([
        'name' => 'Old Clinic', 'location' => 'Doha', 'subscription_plan_id' => $planId,
        'subscription_start_date' => '2026-12-01', 'subscription_end_date' => '2027-12-01',
        'price_per_month' => 1080, 'discount_percent' => 10, 'term' => 'annual', 'is_suspended' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $suspendedId = DB::table('clients')->insertGetId([
        'name' => 'Paused Clinic', 'location' => 'Doha', 'subscription_end_date' => '2027-12-01',
        'price_per_month' => 50, 'discount_percent' => 20, 'is_suspended' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $priceOnlyId = DB::table('clients')->insertGetId(['name' => 'Price Only', 'location' => 'Doha', 'price_per_month' => 75, 'created_at' => now(), 'updated_at' => now()]);
    $orphanBranchId = DB::table('branches')->insertGetId([
        'client_id' => $priceOnlyId, 'name' => 'Old Plan', 'subscription_plan_id' => 999999,
        'subscription_end_date' => '2027-03-01', 'price_per_month' => 30, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $noSubscriptionId = DB::table('clients')->insertGetId(['name' => 'Lead Only', 'location' => 'Doha', 'created_at' => now(), 'updated_at' => now()]);
    $branchId = DB::table('branches')->insertGetId([
        'client_id' => $clientId, 'name' => 'North', 'subscription_plan_id' => $planId,
        'subscription_start_date' => '2026-12-01', 'subscription_end_date' => '2027-01-01',
        'price_per_month' => 40, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $clientPayment = DB::table('payments')->insertGetId(['client_id' => $clientId, 'amount' => 500, 'paid_at' => '2026-12-02', 'created_at' => now(), 'updated_at' => now()]);
    $branchPayment = DB::table('payments')->insertGetId(['client_id' => $clientId, 'branch_id' => $branchId, 'amount' => 40, 'paid_at' => '2026-12-02', 'created_at' => now(), 'updated_at' => now()]);
    $history = DB::table('subscription_histories')->insertGetId(['client_id' => $clientId, 'branch_id' => $branchId, 'new_price' => 40, 'changed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

    // A client-wide H-Mate license added through the newer screens before this change.
    $hmate = DB::table('products')->insertGetId(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $existing = DB::table('client_product_subscriptions')->insertGetId([
        'client_id' => $suspendedId, 'product_id' => $hmate, 'license_key' => 'KEY-1',
        'start_date' => '2026-01-01', 'end_date' => '2027-06-01', 'status' => 'active', 'price' => null,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $migration->up();

    expect(DB::table('subscription_plans')->where('id', $planId)->value('product_id'))->toBe($hmate);

    $clientSub = ClientProductSubscription::where('client_id', $clientId)->whereNull('branch_id')->sole();
    expect($clientSub->product_id)->toBe($hmate)
        ->and($clientSub->subscription_plan_id)->toBe($planId)
        ->and((float) $clientSub->price)->toBe(1080.0)
        ->and((float) $clientSub->discount_percent)->toBe(10.0)
        ->and($clientSub->term)->toBe('annual')
        ->and($clientSub->end_date->toDateString())->toBe('2027-12-01');

    $branchSub = ClientProductSubscription::where('branch_id', $branchId)->sole();
    expect((float) $branchSub->price)->toBe(40.0)
        ->and($branchSub->client_id)->toBe($clientId);

    // The existing license keeps its own dates, gains the price it lacked, and the suspension.
    $merged = ClientProductSubscription::findOrFail($existing);
    expect(ClientProductSubscription::where('client_id', $suspendedId)->count())->toBe(1)
        ->and($merged->end_date->toDateString())->toBe('2027-06-01')
        ->and((float) $merged->price)->toBe(50.0)
        ->and((float) $merged->discount_percent)->toBe(20.0)
        ->and($merged->status)->toBe('suspended');

    // A price set with no plan or dates is still a subscription; a deleted plan is dropped, not fatal.
    expect((float) ClientProductSubscription::where('client_id', $priceOnlyId)->whereNull('branch_id')->sole()->price)->toBe(75.0)
        ->and(ClientProductSubscription::where('branch_id', $orphanBranchId)->sole()->subscription_plan_id)->toBeNull();

    expect(ClientProductSubscription::where('client_id', $noSubscriptionId)->count())->toBe(0);

    expect(Payment::find($clientPayment)->client_product_subscription_id)->toBe($clientSub->id)
        ->and(Payment::find($branchPayment)->client_product_subscription_id)->toBe($branchSub->id)
        ->and(SubscriptionHistory::find($history)->client_product_subscription_id)->toBe($branchSub->id);

    $migration->down();

    expect(DB::table('client_product_subscriptions')->pluck('id')->all())->toBe([$existing]);
});

test('client and branch status come from their primary subscription', function () {
    Carbon::setTestNow('2026-12-28');
    $this->actingAs(User::factory()->create());

    $active = Client::factory()->create();
    ClientProductSubscription::factory()->for($active)->create(['end_date' => '2026-12-30']);
    // A renewal entered as a new row takes over from the row it renews.
    ClientProductSubscription::factory()->for($active)->create(['end_date' => '2027-12-28']);

    $expiring = Client::factory()->create();
    ClientProductSubscription::factory()->for($expiring)->create(['end_date' => '2027-02-01', 'term' => 'annual']);

    $expired = Client::factory()->create();
    ClientProductSubscription::factory()->for($expired)->create(['end_date' => '2026-12-01']);

    $suspended = Client::factory()->create();
    ClientProductSubscription::factory()->for($suspended)->create(['end_date' => '2027-12-28', 'status' => 'suspended']);

    $none = Client::factory()->create();
    // A branch subscription does not count as the client's own.
    $branch = Branch::create(['client_id' => $none->id, 'name' => 'Branch']);
    ClientProductSubscription::factory()->for($none)->create(['branch_id' => $branch->id, 'end_date' => '2027-12-28']);

    expect($active->subscriptionStatus())->toBe('active')
        ->and($expiring->subscriptionStatus())->toBe('expiring')
        ->and($expired->subscriptionStatus())->toBe('expired')
        ->and($suspended->subscriptionStatus())->toBe('suspended')
        ->and($none->subscriptionStatus())->toBe('none')
        ->and($branch->subscriptionStatus())->toBe('active');

    // The clients list's status views count the same statuses.
    $this->get(route('clients.index'))->assertOk()
        ->assertViewHas('views', fn ($views) => $views['active'][1] === 1
            && $views['expiring'][1] === 1
            && $views['expired'][1] === 1 // the client with no subscription is not expired
            && $views['suspended'][1] === 1
            && $views['none'][1] === 1);

    $this->get(route('dashboard'))->assertOk();

    Carbon::setTestNow();
});

test('a client without a subscription is not counted or shown as expired', function () {
    $this->actingAs(User::factory()->create());
    $new = Client::factory()->create(['name' => 'Brand New Clinic']);

    $this->get(route('clients.index'))->assertOk()->assertViewHas('views', fn ($views) => $views['expired'][1] === 0 && $views['none'][1] === 1);
    $this->get(route('clients.show', $new))->assertOk()->assertSee('No subscription')->assertDontSee('Expired');
});

test('the subscription form starts a subscription with the agreed price and records history', function () {
    Carbon::setTestNow('2026-12-28');
    $this->actingAs(User::factory()->create());

    $hmate = product('H-Mate', 'HMATE');
    $hrmate = product('HR-Mate', 'HRMATE');
    $plus = plan($hmate, 'PLUS', 100);
    $pro = plan($hmate, 'PRO', 200);
    $hrPlan = plan($hrmate, 'HR Basic', 30);
    $branch = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'North']);
    $updateUrl = route('branches.subscription.update', $branch);

    $this->put($updateUrl, [
        'subscription_plan_id' => $plus->id,
        'subscription_start_date' => '2027-01-01',
        'discount_percent' => 10,
        'term' => 'annual',
        'is_suspended' => 0,
    ])->assertSessionHasNoErrors()
        ->assertRedirect(route('branches.show', [$branch->client_id, $branch->id]) . '?tab=subscription-history')
        ->assertSessionHas('success', 'Subscription started.');

    $subscription = $branch->subscriptions()->sole();
    expect($subscription->product_id)->toBe($hmate->id)
        ->and((float) $subscription->list_price)->toBe(1200.0)
        ->and((float) $subscription->price)->toBe(1080.0)
        ->and($subscription->end_date->toDateString())->toBe('2028-01-01')
        ->and($subscription->status)->toBe('active');

    // A later plan price change does not touch what was agreed.
    $plus->update(['price' => 999]);
    expect((float) $subscription->fresh()->price)->toBe(1080.0);

    $history = SubscriptionHistory::where('branch_id', $branch->id)->sole();
    expect($history->client_product_subscription_id)->toBe($subscription->id)
        ->and((float) $history->old_price)->toBe(0.0)
        ->and((float) $history->new_price)->toBe(1080.0);

    // It does not change an existing subscription of the same product: that is done on its
    // license page, with the change logged. Nothing about the subscription moves.
    $this->put($updateUrl, [
        'subscription_plan_id' => $pro->id,
        'subscription_start_date' => '2027-01-01',
        'term' => 'monthly',
        'is_suspended' => 0,
    ])->assertSessionHas('error', 'This branch already has a subscription for H-Mate. Change it on its license page.');

    $subscription->refresh();
    expect($branch->subscriptions()->count())->toBe(1)
        ->and($subscription->subscription_plan_id)->toBe($plus->id)
        ->and((float) $subscription->price)->toBe(1080.0)
        ->and($subscription->end_date->toDateString())->toBe('2028-01-01')
        ->and(SubscriptionHistory::where('branch_id', $branch->id)->count())->toBe(1);

    // A plan of another product starts a second subscription.
    $this->put($updateUrl, [
        'subscription_plan_id' => $hrPlan->id,
        'subscription_start_date' => '2027-01-01',
        'is_suspended' => 0,
    ])->assertSessionHasNoErrors();

    expect($branch->subscriptions()->pluck('product_id')->sort()->values()->all())
        ->toBe([$hmate->id, $hrmate->id]);

    Carbon::setTestNow();
});

test('branch subscriptions are saved on the branch and stay separate from the client', function () {
    $this->actingAs(User::factory()->create());
    $plus = plan(product('H-Mate', 'HMATE'), 'PLUS', 100);
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);

    $this->put(route('branches.subscription.update', $branch), [
        'subscription_plan_id' => $plus->id,
        'subscription_start_date' => '2027-01-01',
        'is_suspended' => 1,
    ])->assertSessionHasNoErrors();

    $subscription = $branch->subscriptions()->sole();
    expect($subscription->client_id)->toBe($client->id)
        ->and($subscription->status)->toBe('suspended')
        ->and($client->clientSubscriptions()->count())->toBe(0);
});

test('with a plain license of another product, the plan subscription stays the one the screens change', function () {
    Carbon::setTestNow('2026-12-28');
    $this->actingAs(User::factory()->create());
    $plus = plan(product('H-Mate', 'HMATE'), 'PLUS', 100);
    $client = Client::factory()->create();
    $hmate = ClientProductSubscription::factory()->for($client)->create([
        'subscription_plan_id' => $plus->id, 'product_id' => $plus->product_id, 'term' => 'monthly', 'price' => 100, 'end_date' => '2027-03-01',
    ]);
    // Runs longer, but has no plan: a license from the licenses screen.
    $license = ClientProductSubscription::factory()->for($client)->create([
        'subscription_plan_id' => null, 'product_id' => product('Lab Link', 'LAB')->id, 'price' => 10, 'end_date' => '2028-01-01',
    ]);

    expect($client->fresh()->primarySubscription()->id)->toBe($hmate->id);
    $this->get(route('clients.show', $client))->assertOk()->assertSee('PLUS');

    $this->post(route('subscription-history.store', $client), ['new_price' => 999])->assertSessionHasNoErrors();
    $this->put(route('subscriptions.suspend.features', $client), ['suspended_features' => [3]])->assertSessionHasNoErrors();

    expect($hmate->fresh()->status)->toBe('suspended')
        ->and((float) $license->fresh()->price)->toBe(10.0)
        ->and($license->fresh()->end_date->toDateString())->toBe('2028-01-01')
        ->and($license->fresh()->status)->not->toBe('suspended');

    Carbon::setTestNow();
});

test('an existing subscription is shown with a link to its license page, not a form that rewrites it', function () {
    $this->actingAs(User::factory()->create());
    $plus = plan(product('H-Mate', 'HMATE'), 'PLUS', 100);
    $hrBasic = plan(product('HR-Mate', 'HRMATE'), 'HR Basic', 30);
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $updateUrl = route('branches.subscription.update', $branch);
    $page = route('branches.show', [$client, $branch, 'tab' => 'subscription']);
    // The form's plan list is JSON in the page: which plans it offers.
    $offers = fn ($plan) => '"id":' . $plan->id . ',"label"';

    // Nothing yet: the form starts one, with every plan. The client page starts one through Add license.
    $this->get(route('clients.show', $client))->assertOk()->assertSee(route('clients.licenses.create', $client));
    $this->get($page)->assertOk()->assertSee($updateUrl)->assertSee('Start subscription');
    $this->get($page)->assertSee($offers($plus), false)->assertSee($offers($hrBasic), false);

    // A 12-month subscription from a contract, terminated early with an agreed price.
    $sub = ClientProductSubscription::factory()->for($client)->create([
        'branch_id' => $branch->id,
        'product_id' => $plus->product_id, 'subscription_plan_id' => $plus->id, 'term' => 'monthly',
        'start_date' => '2027-01-01', 'end_date' => '2028-01-01', 'price' => 10, 'status' => 'terminated',
    ]);
    // The tab's summary (the page header shows the status as well).
    $this->get($page)->assertOk()
        ->assertSee(route('licenses.edit', $sub))
        ->assertSeeInOrder(['Current status', 'Terminated', '2027-01-01 to 2028-01-01'])
        // The form stays for the other product only.
        ->assertSee('Start a subscription for another product')
        ->assertDontSee($offers($plus), false)
        ->assertSee($offers($hrBasic), false)
        // ...and starts on it, so a save without touching the select sends that plan.
        ->assertSee('start(' . $hrBasic->id . ', 30', false);

    // A save sent anyway (an old open tab) changes nothing, and says why on the page it came from.
    $this->from($page)->followingRedirects()
        ->put($updateUrl, ['subscription_plan_id' => $plus->id, 'subscription_start_date' => '2027-01-01', 'is_suspended' => 0])
        ->assertSee('This branch already has a subscription for H-Mate. Change it on its license page.');
    $sub->refresh();
    expect($sub->status)->toBe('terminated')
        ->and($sub->end_date->toDateString())->toBe('2028-01-01')
        ->and((float) $sub->price)->toBe(10.0);

    // The other product can still be started here; then there is nothing left to start.
    $this->put($updateUrl, ['subscription_plan_id' => $hrBasic->id, 'subscription_start_date' => '2027-01-01', 'is_suspended' => 0])
        ->assertSessionHasNoErrors()->assertSessionMissing('error');
    expect($branch->subscriptions()->where('product_id', $hrBasic->product_id)->count())->toBe(1);
    $this->get($page)->assertOk()->assertDontSee($updateUrl);
    $this->from($page)->followingRedirects()
        ->put($updateUrl, ['subscription_plan_id' => $hrBasic->id, 'subscription_start_date' => '2027-01-01', 'is_suspended' => 0])
        ->assertSee('This branch already has a subscription for HR-Mate. Change it on its license page.');

    // Another branch without its own subscription still gets the form, with every plan.
    $south = Branch::create(['client_id' => $client->id, 'name' => 'South']);
    $this->get(route('branches.show', [$client, $south]))->assertOk()->assertSee(route('branches.subscription.update', $south))
        ->assertSee($offers($plus), false)->assertSee($offers($hrBasic), false);
});

test('viewers see subscriptions without the controls they are not allowed to use', function () {
    $client = Client::factory()->create();
    $license = ClientProductSubscription::factory()->for($client)->create();

    $this->actingAs(User::factory()->role('viewer')->create());
    $this->get(route('clients.show', $client))->assertOk()
        ->assertDontSee(route('licenses.destroy', $license))
        ->assertDontSee(route('clients.licenses.create', $client))
        ->assertDontSee(route('licenses.edit', $license))
        ->assertSee('can view these licenses but not change them');
    $this->get(route('licenses.index'))->assertOk()->assertDontSee(route('licenses.destroy', $license));
    $this->get(route('subscription-history.index', $client))->assertOk()->assertDontSee('Add a price change')
        ->assertDontSee('action="' . route('subscription-history.store', $client) . '"', false);

    $this->actingAs(User::factory()->create());
    $this->get(route('clients.show', $client))->assertOk()->assertSee(route('licenses.destroy', $license));
});

// The separate subscription page (/subscriptions/{type}/{id}) was linked from nowhere. A branch's
// subscription is started on its Subscription tab, a client's with Add license.
test('the old subscription page and its save address are gone', function () {
    $this->actingAs(User::factory()->create());
    $plus = plan(product('H-Mate', 'HMATE'), 'PLUS', 100);
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $save = ['subscription_plan_id' => $plus->id, 'subscription_start_date' => '2027-01-01', 'is_suspended' => 0];

    foreach (["/subscriptions/client/{$client->id}", "/subscriptions/branch/{$branch->id}"] as $url) {
        $this->get($url)->assertNotFound();
        $this->put($url, $save)->assertNotFound();
    }

    expect(ClientProductSubscription::count())->toBe(0)
        ->and(\Illuminate\Support\Facades\Route::has('subscriptions.show'))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Route::has('subscriptions.update'))->toBeFalse();
});

test('suspending features marks the subscription', function () {
    Carbon::setTestNow('2026-12-28');
    $this->actingAs(User::factory()->create());
    $plus = plan(product('H-Mate', 'HMATE'), 'PLUS', 100);
    $client = Client::factory()->create();
    $subscription = ClientProductSubscription::factory()->for($client)->create([
        'subscription_plan_id' => $plus->id,
        'term' => 'monthly',
        'discount_percent' => 50,
        'end_date' => '2027-01-15',
    ]);

    $this->put(route('subscriptions.suspend.features', $client), ['suspended_features' => [3]])->assertSessionHasNoErrors();

    expect($subscription->fresh()->status)->toBe('suspended')
        ->and($subscription->fresh()->suspended_features)->toBe([3]);

    // Renewing is a lifecycle action on the license page now (see CommercialTest).
    expect(\Illuminate\Support\Facades\Route::has('subscriptions.renew'))->toBeFalse();

    Carbon::setTestNow();
});

test('a monthly subscription shows as expiring in its last 7 days; annual and plain licenses in their last 90', function () {
    Carbon::setTestNow('2027-01-10');
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $statusOf = fn (?string $term, string $end) => ClientProductSubscription::factory()->create(['term' => $term, 'end_date' => $end])->calculated_status;

    expect([
        $statusOf('monthly', '2027-01-09'), $statusOf('monthly', '2027-01-10'), $statusOf('monthly', '2027-01-17'), $statusOf('monthly', '2027-01-18'),
        $statusOf('annual', '2027-04-10'), $statusOf('annual', '2027-04-11'),
        $statusOf(null, '2027-04-10'), $statusOf(null, '2027-04-11'),
    ])->toBe(['expired', 'expiring', 'expiring', 'active', 'expiring', 'active', 'expiring', 'active']);

    // The dashboard counts rebuild the status from grouped rows: the term has to be in the group.
    ClientProductSubscription::query()->delete();
    $monthly = ClientProductSubscription::factory()->create(['term' => 'monthly', 'end_date' => '2027-02-09']);
    $annual = ClientProductSubscription::factory()->create(['term' => 'annual', 'end_date' => '2027-02-09']);
    expect(\App\Support\Overview::countByStatus(ClientProductSubscription::query()))->toEqualCanonicalizing(['active' => 1, 'expiring' => 1])
        ->and($monthly->calculated_status)->toBe('active')
        ->and($annual->calculated_status)->toBe('expiring');

    // The stored status column follows the same rule when a subscription is started or a license edited.
    $plus = plan(product('Lab Link', 'LABLINK'), 'PLUS', 100);
    $branch = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'North']);
    $this->put(route('branches.subscription.update', $branch), [
        'subscription_plan_id' => $plus->id, 'subscription_start_date' => '2027-01-10', 'term' => 'monthly', 'is_suspended' => 0,
    ])->assertSessionHasNoErrors();
    expect($branch->subscriptions()->sole()->status)->toBe('active');

    $this->put(route('licenses.update', $monthly), ['client_id' => $monthly->client_id, 'product_id' => $monthly->product_id, 'end_date' => '2027-01-15'])
        ->assertSessionHasNoErrors();
    $this->put(route('licenses.update', $annual), ['client_id' => $annual->client_id, 'product_id' => $annual->product_id, 'end_date' => '2027-01-25'])
        ->assertSessionHasNoErrors();
    expect($monthly->fresh()->status)->toBe('expiring')
        ->and($annual->fresh()->status)->toBe('expiring');
    $this->put(route('licenses.update', $monthly), ['client_id' => $monthly->client_id, 'product_id' => $monthly->product_id, 'end_date' => '2027-01-25'])
        ->assertSessionHasNoErrors();
    expect($monthly->fresh()->status)->toBe('active');

    Carbon::setTestNow();
});

test('a client can hold several subscriptions to one product, with checked branch and plan', function () {
    $this->actingAs(User::factory()->create());
    $hmate = product('H-Mate', 'HMATE');
    $hrPlan = plan(product('HR-Mate', 'HRMATE'), 'HR Basic', 30);
    $plus = plan($hmate, 'PLUS', 100);
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $otherBranch = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'Elsewhere']);

    $base = ['client_id' => $client->id, 'product_id' => $hmate->id, 'term' => 'annual', 'start_date' => '2027-01-01', 'end_date' => '2028-01-01'];

    $this->post(route('licenses.store'), $base + ['subscription_plan_id' => $plus->id])->assertSessionHasNoErrors();
    $this->post(route('licenses.store'), $base + ['branch_id' => $branch->id])->assertSessionHasNoErrors();

    expect(ClientProductSubscription::where('client_id', $client->id)->where('product_id', $hmate->id)->count())->toBe(2);

    $this->post(route('licenses.store'), $base + ['branch_id' => $otherBranch->id])->assertSessionHasErrors('branch_id');
    $this->post(route('licenses.store'), $base + ['subscription_plan_id' => $hrPlan->id])->assertSessionHasErrors('subscription_plan_id');
});

test('a payment is linked to a subscription only when there is exactly one it can be for', function () {
    $this->actingAs(User::factory()->create());
    $client = Client::factory()->create();
    $subscription = ClientProductSubscription::factory()->for($client)->create();

    $this->post(route('clients.payments.store', $client), ['amount' => 10, 'paid_at' => '2026-12-28', 'method' => 'cash']);
    expect(Payment::latest('id')->first()->client_product_subscription_id)->toBe($subscription->id);

    ClientProductSubscription::factory()->for($client)->create();
    $this->post(route('clients.payments.store', $client), ['amount' => 20, 'paid_at' => '2026-12-28', 'method' => 'cash']);
    expect(Payment::latest('id')->first()->client_product_subscription_id)->toBeNull();
});

test('a plan that belongs to no product cannot be assigned', function () {
    $this->actingAs(User::factory()->create());
    $orphan = SubscriptionPlan::create(['name' => 'Old', 'price' => 10, 'duration_days' => 30]);
    $branch = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'North']);

    $this->put(route('branches.subscription.update', $branch), [
        'subscription_plan_id' => $orphan->id,
        'subscription_start_date' => '2027-01-01',
        'is_suspended' => 0,
    ])->assertSessionHas('error', 'This plan is not linked to a product. Link it to a product first.');

    expect(ClientProductSubscription::count())->toBe(0);
});

test('a license added with Add license has a term, so its own expiring window applies and it can be renewed', function () {
    Carbon::setTestNow('2027-01-01 09:00:00');
    $this->actingAs(User::factory()->create());
    $client = Client::factory()->create();
    $base = ['client_id' => $client->id, 'product_id' => product('H-Mate', 'HMATE')->id, 'start_date' => '2026-12-11', 'end_date' => '2027-01-11'];

    $this->post(route('licenses.store'), $base)->assertSessionHasErrors('term');
    $this->post(route('licenses.store'), $base + ['term' => 'weekly'])->assertSessionHasErrors('term');
    $this->post(route('licenses.store'), $base + ['term' => 'monthly'])->assertSessionHasNoErrors();

    // Ten days left: a monthly license is still active (without a term it was "expiring").
    $license = ClientProductSubscription::sole();
    expect($license->term)->toBe('monthly')->and($license->status)->toBe('active')
        ->and($license->logs()->first()->note)->toContain('Term set to monthly');

    $this->post(route('licenses.lifecycle', $license), ['action' => 'renew', 'effective_date' => '2027-01-01'])->assertSessionHasNoErrors();
    expect($license->fresh()->end_date->toDateString())->toBe('2027-02-11');
    Carbon::setTestNow();
});

test('the license page corrects the term, and gives one to a license that has none', function () {
    $this->actingAs(User::factory()->create());
    $client = Client::factory()->create();
    // 30 days left: expiring in the default window, active for a monthly license.
    $none = ClientProductSubscription::factory()->for($client)->create(['term' => null, 'end_date' => now()->addDays(30), 'status' => 'expiring']);
    $annual = ClientProductSubscription::factory()->for($client)->create(['term' => 'annual', 'end_date' => now()->addMonths(3)]);
    $fields = fn (ClientProductSubscription $l) => ['client_id' => $l->client_id, 'product_id' => $l->product_id, 'end_date' => $l->end_date->toDateString(), 'price' => $l->price];

    // The term is a pair of radios, Annual checked.
    $page = $this->get(route('licenses.edit', $annual))->assertOk()->assertSee('Changing the term does not convert the price');
    expect($page->getContent())->toMatch('/<input type="radio" name="term" value="annual"[^>]*\bchecked\b/')
        ->not->toMatch('/<input type="radio" name="term" value="monthly"[^>]*\bchecked\b/');

    $this->put(route('licenses.update', $none), $fields($none) + ['term' => 'monthly'])->assertSessionHasNoErrors();
    expect($none->fresh())->term->toBe('monthly')->status->toBe('active')
        ->and($none->logs()->latest('id')->first()->note)->toContain('Term set to monthly')->toContain('Status changed from expiring to active');

    // Left out, or left on "Select term" as the form sends it: unchanged.
    $this->put(route('licenses.update', $annual), $fields($annual))->assertSessionHasNoErrors();
    $this->put(route('licenses.update', $annual), $fields($annual) + ['term' => ''])->assertSessionHasNoErrors();
    expect($annual->fresh()->term)->toBe('annual');
    $this->put(route('licenses.update', $annual), $fields($annual) + ['term' => 'monthly'])->assertSessionHasNoErrors();
    expect($annual->fresh()->term)->toBe('monthly')
        ->and($annual->logs()->latest('id')->first()->note)->toContain('Term changed from annual to monthly');
});
