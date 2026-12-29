<?php

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\Contract;
use App\Models\Feature;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\ReminderLog;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use App\Support\ClientPage;
use App\Support\ClientTimeline;
use App\Support\Overview;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Collection;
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
    $branch = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'North']);

    // Ends 9 January at 15:00: seven days from today, the last day of the monthly window.
    $this->put(route('branches.subscription.update', $branch), [
        'subscription_plan_id' => $plan->id, 'subscription_start_date' => '2026-12-09 15:00', 'term' => 'monthly', 'is_suspended' => 0,
    ])->assertSessionHasNoErrors();

    $license = $branch->subscriptions()->sole();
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

// A client with $n of each record the client page and its timeline read. Records come in threes
// with the same time, so the newest-first cut falls inside a tie.
function ooiBusyClient(int $n): Client
{
    $client = Client::factory()->create();
    $user = User::factory()->create();
    $tech = User::factory()->role('technical')->create();
    $product = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);
    $license = ClientProductSubscription::factory()->for($client)->create(['product_id' => $product->id, 'subscription_plan_id' => null, 'end_date' => '2027-03-20']);
    $backup = BackupTarget::create(['client_id' => $client->id, 'name' => 'Nightly NAS', 'type' => 'nas', 'expected_every_hours' => 24]);

    for ($i = 0; $i < $n; $i++) {
        $at = Carbon::parse('2027-03-01 09:00:00')->addHours(intdiv($i, 3));
        Carbon::setTestNow($at);

        $client->notes()->create(['note' => "Note {$i}", 'user_id' => $user->id]);
        ClientProductSubscriptionLog::create(['client_product_subscription_id' => $license->id, 'client_id' => $client->id, 'product_id' => $product->id, 'changed_by_user_id' => $user->id, 'action' => 'renew', 'note' => "Renewed {$i}"]);
        ReminderLog::create(['client_id' => $client->id, 'remindable_type' => $license->getMorphClass(), 'remindable_id' => $license->id, 'kind' => 'ends_in_14', 'end_date' => Carbon::parse('2027-03-20')->addDays($i), 'recipients' => ["billing{$i}@example.com"], 'sent_at' => $at]);

        $contract = new Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => 100, 'currency' => 'USD']);
        $contract->number = Contract::nextNumber();
        $contract->save();
        $contract->instalments()->create(['due_date' => '2027-02-01', 'amount' => 100]);
        Payment::create(['client_id' => $client->id, 'contract_id' => $contract->id, 'amount' => 10 + $i, 'paid_at' => $at->toDateString(), 'invoice_reference' => "INV-{$i}"]);

        $quotation = new Quotation(['client_id' => $client->id, 'status' => $i % 2 ? 'accepted' : 'sent', 'issue_date' => '2027-01-01', 'currency' => 'USD', 'tax_percent' => 0]);
        $quotation->number = Quotation::nextNumber();
        $quotation->forceFill(['created_by_user_id' => $user->id, 'decided_at' => $i % 2 ? $at->copy()->addMinutes(30) : null])->save();
        $quotation->items()->create(['product_id' => $product->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 100, 'discount_percent' => 0]);

        foreach (['open' => null, 'resolved' => $at->copy()->addMinutes(45)] as $status => $resolved) {
            $ticket = new Ticket(['client_id' => $client->id, 'source' => 'manual', 'subject' => "{$status} {$i}", 'priority' => 'critical', 'status' => $status, 'assigned_user_id' => $user->id]);
            $ticket->forceFill(['number' => Ticket::nextNumber(), 'resolved_at' => $resolved])->save();
        }

        $access = new AccessRequest(['client_id' => $client->id, 'environment' => 'production', 'reason' => "Check {$i}", 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id]);
        $access->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id, 'status' => $i % 2 ? 'pending' : 'closed', 'work_performed' => 'Done'])->save();

        $backup->record('failed', null, "Failed {$i}", 'manual', null);
    }

    Carbon::setTestNow('2027-03-15 10:00:00');

    return $client;
}

test('the recent activity reads the newest records only, and shows what the full timeline starts with', function () {
    $client = ooiBusyClient(11);
    $admin = User::factory()->role('admin')->create();
    $plain = fn (Collection $events) => $events->map(fn ($e) => ['at' => $e['at']->toDateTimeString()] + $e)->all();

    // Everything, as before: no source has anywhere near this many records.
    $all = ClientTimeline::for($client->fresh(), $admin, null, 100000);
    expect($all->count())->toBeGreaterThan(100);

    foreach ([1, 2, 6, 7, 20] as $limit) {
        expect($plain(ClientTimeline::for($client->fresh(), $admin, null, $limit)))->toBe($plain($all->take($limit)), "limit {$limit}");
    }
    foreach (array_keys(ClientTimeline::LABELS) as $kind) {
        expect($plain(ClientTimeline::for($client->fresh(), $admin, $kind, 4)))->toBe($plain($all->where('kind', $kind)->take(4)->values()), $kind);
    }

    // On the client page, from the records it already loaded for its tabs.
    $page = ClientPage::for($client->fresh(), $admin);
    expect($plain($page['activity']))->toBe($plain($all->take(ClientPage::ACTIVITY_SHOWN)));

    // Sources with a record per event read at most that many rows; tickets (opened, resolved) twice that.
    DB::flushQueryLog();
    DB::enableQueryLog();
    ClientTimeline::for($client->fresh(), $admin, null, 6);
    $reads = collect(DB::getQueryLog())->pluck('query')
        ->filter(fn ($sql) => preg_match('/^select \* from ["`](client_product_subscription_logs|notes|reminder_logs|tickets|access_requests)["`]/', $sql));
    expect($reads)->toHaveCount(6)
        ->and($reads->reject(fn ($sql) => str_ends_with($sql, 'limit 6'))->all())->toBe([]);
});

// The test above compares the limited read with the unlimited one, which changes with it. This pins
// the order of records with the same time, as the full read gave it before the limit: logs, notes,
// reminders and live access oldest first, tickets newest first, and each source in its usual place.
test('records with the same time keep their order in the recent activity and the timeline', function () {
    $admin = User::factory()->role('admin')->create();
    $user = User::factory()->create(['name' => 'Avery Ops']);
    $tech = User::factory()->role('technical')->create();
    $client = Client::factory()->create();
    $product = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);
    $license = ClientProductSubscription::factory()->for($client)->create(['product_id' => $product->id, 'subscription_plan_id' => null, 'end_date' => '2027-03-20']);

    // Older: two reminders and two live-access requests at one time.
    Carbon::setTestNow('2027-03-01 08:00:00');
    foreach ([1, 2] as $i) {
        ReminderLog::create(['client_id' => $client->id, 'remindable_type' => $license->getMorphClass(), 'remindable_id' => $license->id, 'kind' => 'ends_in_14', 'end_date' => Carbon::parse('2027-03-20')->addDays($i), 'recipients' => ["billing{$i}@example.com"], 'sent_at' => now()]);
        $access = new AccessRequest(['client_id' => $client->id, 'environment' => 'production', 'reason' => "Check {$i}", 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id]);
        $access->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id, 'status' => 'pending'])->save();
    }
    // Newest: two subscription logs, two notes and eight tickets at one time. The recent activity
    // shows six events, so it cuts inside the tickets.
    Carbon::setTestNow('2027-03-01 09:00:00');
    foreach ([1, 2] as $i) {
        ClientProductSubscriptionLog::create(['client_product_subscription_id' => $license->id, 'client_id' => $client->id, 'product_id' => $product->id, 'changed_by_user_id' => $user->id, 'action' => 'renew', 'note' => "Renewed {$i}"]);
        $client->notes()->create(['note' => "Note {$i}", 'user_id' => $user->id]);
    }
    foreach (range(1, 8) as $i) {
        $ticket = new Ticket(['client_id' => $client->id, 'source' => 'manual', 'subject' => "Printer {$i}", 'priority' => 'high', 'status' => 'open']);
        $ticket->forceFill(['number' => Ticket::nextNumber()])->save();
    }
    Carbon::setTestNow('2027-03-15 10:00:00');

    $titles = fn (Collection $events) => $events->map(fn ($e) => $e['title'] . ($e['detail'] ? " | {$e['detail']}" : ''))->all();
    $newest = [
        'Renew · H-Mate | Renewed 1', 'Renew · H-Mate | Renewed 2', 'Note | Note 1', 'Note | Note 2',
        'Ticket T-2027-0008 opened · Printer 8 | High', 'Ticket T-2027-0007 opened · Printer 7 | High',
    ];

    expect($titles(ClientPage::for($client->fresh(), $admin)['activity']))->toBe($newest);
    expect($titles(ClientTimeline::for($client->fresh(), $admin)))->toBe([
        ...$newest,
        'Ticket T-2027-0006 opened · Printer 6 | High', 'Ticket T-2027-0005 opened · Printer 5 | High', 'Ticket T-2027-0004 opened · Printer 4 | High',
        'Ticket T-2027-0003 opened · Printer 3 | High', 'Ticket T-2027-0002 opened · Printer 2 | High', 'Ticket T-2027-0001 opened · Printer 1 | High',
        'Reminder sent (14 days before end) | billing1@example.com', 'Reminder sent (14 days before end) | billing2@example.com',
        'Live access A-2027-0001: Waiting for approval | Check 1', 'Live access A-2027-0002: Waiting for approval | Check 2',
    ]);
});

test('the client page runs a bounded number of queries for an admin, however many records', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    $few = ooiBusyClient(2);
    $many = ooiBusyClient(9);
    $count = function (Client $client) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('clients.show', $client))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $count($few); // warm up: settings and the like are cached after the first request
    $queries = $count($few);
    expect($count($many))->toBe($queries)
        // 75 before the timeline read only the newest records and the attention list stopped
        // reading the client again.
        ->and($queries)->toBeLessThanOrEqual(66);
});
