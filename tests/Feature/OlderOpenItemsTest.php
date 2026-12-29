<?php

use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Feature;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Overview;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

afterEach(fn () => Carbon::setTestNow());

test('plans and features link through feature_subscription_plan, from either side', function () {
    $product = Product::create(['code' => 'HMATE', 'name' => 'H-Mate', 'is_active' => true]);
    $plan = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PLUS', 'price' => 499, 'duration_days' => 30, 'features' => ['Billing']]);
    $other = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PRO', 'price' => 999, 'duration_days' => 30]);
    $billing = Feature::create(['product_id' => $product->id, 'name' => 'Billing']);
    $pharmacy = Feature::create(['product_id' => $product->id, 'name' => 'Pharmacy']);

    $plan->features()->attach($billing);
    $pharmacy->plans()->attach($other);
    $pharmacy->subscriptionPlans()->attach($plan);

    expect($plan->features()->orderBy('name')->pluck('name')->all())->toBe(['Billing', 'Pharmacy'])
        ->and($other->features()->pluck('name')->all())->toBe(['Pharmacy'])
        ->and($billing->plans()->pluck('name')->all())->toBe(['PLUS'])
        ->and($pharmacy->subscriptionPlans()->orderBy('name')->pluck('name')->all())->toBe(['PLUS', 'PRO'])
        // The pivot rows carry their timestamps; the JSON column is untouched.
        ->and(DB::table('feature_subscription_plan')->whereNull('created_at')->count())->toBe(0)
        ->and($plan->fresh()->features)->toBe(['Billing']);
});

test('the plan seeder stores features as a JSON list, not a JSON string', function () {
    $this->seed(SubscriptionPlanSeeder::class);

    $plus = SubscriptionPlan::where('name', 'PLUS')->firstOrFail();
    expect($plus->features)->toBeArray()->toContain('Billing & Payments')
        ->and(json_decode(DB::table('subscription_plans')->where('name', 'PLUS')->value('features'), true))->toBe($plus->features)
        ->and(SubscriptionPlan::pluck('features')->every(fn ($features) => is_array($features) && count($features) > 5))->toBeTrue();
});

test('every fillable or cast client attribute is a clients column', function () {
    $columns = Schema::getColumnListing('clients');
    $client = new Client;

    expect(array_values(array_diff($client->getFillable(), $columns)))->toBe([])
        ->and(array_values(array_diff(array_keys($client->getCasts()), $columns)))->toBe([]);
});

test('a license end date with a time counts by calendar day, as the date alone does', function () {
    Carbon::setTestNow('2027-01-02 10:00:00');
    $status = fn (string $end, ?string $term) => ClientProductSubscription::dateStatus(Carbon::parse($end), $term);

    // Ends today, later than now or earlier: not expired yet.
    expect($status('2027-01-02 15:00:00', 'monthly'))->toBe('expiring')
        ->and($status('2027-01-02 08:00:00', 'annual'))->toBe('expiring')
        ->and($status('2027-01-01 23:59:00', 'monthly'))->toBe('expired');

    // The last day of each window, with and without a time, and the day after it.
    foreach ([['monthly', '2027-01-09', '2027-01-10'], ['annual', '2027-04-02', '2027-04-03'], [null, '2027-04-02', '2027-04-03']] as [$term, $last, $after]) {
        expect($status($last, $term))->toBe('expiring')
            ->and($status("{$last} 15:00:00", $term))->toBe('expiring', "{$term} {$last} 15:00")
            ->and($status("{$after} 00:30:00", $term))->toBe('active');
    }

    // The caller's date is left as it was.
    $end = Carbon::parse('2027-01-09 15:00:00');
    ClientProductSubscription::dateStatus($end, 'monthly');
    expect($end->format('H:i'))->toBe('15:00');

});

test('a subscription started with a time on its start date stores the status its end date shows', function () {
    Carbon::setTestNow('2027-01-02 10:00:00');
    $this->actingAs(User::factory()->create());
    $product = Product::create(['code' => 'HMATE', 'name' => 'H-Mate', 'is_active' => true]);
    $plan = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PLUS', 'price' => 100, 'duration_days' => 30]);
    $client = Client::factory()->create();

    // Ends 9 January at 15:00: seven days from today, the last day of the monthly window.
    $this->put(route('subscriptions.update', ['type' => 'client', 'id' => $client->id]), [
        'subscription_plan_id' => $plan->id, 'subscription_start_date' => '2026-12-09 15:00', 'term' => 'monthly', 'is_suspended' => 0,
    ])->assertSessionHasNoErrors();

    $license = $client->clientSubscriptions()->sole();
    expect($license->end_date->toDateString())->toBe('2027-01-09')
        ->and($license->status)->toBe('expiring')
        ->and($license->calculated_status)->toBe('expiring')
        ->and($license->days_until_expiry)->toBe(7);

});

test('a demo seed that fails part-way leaves the database empty', function () {
    Http::preventStrayRequests();
    Mail::fake();
    // Tickets are seeded after users, plans, clients, licenses, leads and contracts.
    Ticket::creating(fn () => throw new RuntimeException('Seeding stopped here.'));
    Carbon::setTestNow('2027-02-01 09:00:00');

    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class, 'Seeding stopped here.');

    expect(User::count())->toBe(0)
        ->and(Client::count())->toBe(0)
        ->and(SubscriptionPlan::count())->toBe(0)
        ->and(ClientProductSubscription::count())->toBe(0)
        ->and(DB::table('activity_log')->count())->toBe(0)
        ->and(now()->toDateTimeString())->toBe('2027-02-01 09:00:00');
});

test('a license without a term is titled without a double or trailing space', function () {
    Carbon::setTestNow('2027-01-02 10:00:00');
    $user = User::factory()->create();
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $hmate = Product::create(['code' => 'HMATE', 'name' => 'H-Mate', 'is_active' => true]);
    ClientProductSubscription::factory()->for($client)->create(['product_id' => $hmate->id, 'subscription_plan_id' => null, 'term' => null, 'end_date' => '2027-01-20']);
    ClientProductSubscription::factory()->for($client)->create(['product_id' => $hmate->id, 'subscription_plan_id' => null, 'term' => 'annual', 'end_date' => '2026-12-20']);

    $titles = fn (array $attention) => collect($attention['items'])->pluck('title')->sort()->values()->all();

    expect($titles(Overview::for($user)['attention']))->toBe(['H-Mate annual license ended 20 Dec 2026', 'H-Mate license ends 20 Jan'])
        ->and($titles(Overview::attentionFor($user, $client)))->toBe(['H-Mate annual license ended 20 Dec 2026', 'H-Mate license ends 20 Jan']);
});

test('the narrow-screen menu drawer is invisible in the markup, before Alpine runs', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    $html = $this->get(route('profile.edit'))->assertOk()->getContent();
    preg_match('/<aside id="app-menu"[^>]*>/', $html, $aside);

    // Static class: hidden below lg until Alpine opens it; lg and up it is never made invisible.
    preg_match('/\sclass="([^"]*)"/', $aside[0], $class);
    expect(explode(' ', $class[1]))->toContain('max-lg:invisible', '-translate-x-full', 'lg:translate-x-0')
        ->not->toContain('invisible', 'lg:invisible', 'hidden')
        ->and($aside[0])->toContain(":class=\"{ 'translate-x-0 max-lg:shadow-xl': menu, 'max-lg:invisible': ! menu }\"");
});
