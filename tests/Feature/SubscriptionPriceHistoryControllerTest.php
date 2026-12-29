<?php

use App\Models\Client;
use App\Models\SubscriptionPriceHistory;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Spatie\Activitylog\Models\Activity;

function priceHistoryEntry(Client $client, array $attributes = []): SubscriptionPriceHistory
{
    return SubscriptionPriceHistory::forceCreate($attributes + [
        'client_id' => $client->id,
        'old_price' => 100,
        'new_price' => 120,
        'reason' => 'Annual increase',
        'changed_at' => now(),
    ]);
}

test('an admin can delete a price history entry, and the deleted values are logged', function () {
    $admin = User::factory()->create();
    $client = Client::factory()->create();
    $entry = priceHistoryEntry($client);

    $this->actingAs($admin)
        ->from(route('clients.show', $client))
        ->delete(route('subscription-history.destroy', [$client, $entry]))
        ->assertRedirect(route('clients.show', $client))
        ->assertSessionHas('success');

    expect(SubscriptionPriceHistory::find($entry->id))->toBeNull();

    $log = Activity::where('log_name', 'subscription-history')->latest('id')->firstOrFail();
    expect($log->causer_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe($client->id)
        ->and($log->properties['deleted']['id'])->toBe($entry->id)
        ->and((float) $log->properties['deleted']['new_price'])->toBe(120.0)
        ->and($log->properties['deleted']['reason'])->toBe('Annual increase');
});

test('an entry cannot be deleted through another client\'s URL', function () {
    $owner = Client::factory()->create();
    $other = Client::factory()->create();
    $entry = priceHistoryEntry($owner);

    $this->actingAs(User::factory()->create())
        ->delete(route('subscription-history.destroy', [$other, $entry]))
        ->assertNotFound();

    expect(SubscriptionPriceHistory::find($entry->id))->not->toBeNull();
    expect(Activity::where('log_name', 'subscription-history')->count())->toBe(0);
});

test('a missing entry returns not found', function () {
    $client = Client::factory()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('subscription-history.destroy', [$client, 999999]))
        ->assertNotFound();
});

test('the delete button on the price history page is shown only to users who can delete history', function () {
    $client = Client::factory()->create();
    $entry = priceHistoryEntry($client);
    $deleteUrl = route('subscription-history.destroy', [$client, $entry]);
    $page = route('subscription-history.index', $client);

    $this->actingAs(User::factory()->role('staff')->create())
        ->get($page)->assertOk()->assertSee('Annual increase')->assertDontSee($deleteUrl);

    $this->actingAs(User::factory()->role('admin')->create())
        ->get($page)->assertOk()->assertSee($deleteUrl);

    $this->from($page)->delete($deleteUrl)->assertRedirect($page);
    $this->get($page)->assertOk()
        ->assertSee('Price history entry deleted.')
        ->assertDontSee('Annual increase')
        ->assertSee('No changes recorded yet.');
});

test('the client page links to the price history page', function () {
    $client = Client::factory()->create();

    $this->actingAs(User::factory()->role('viewer')->create())
        ->get(route('clients.show', $client))
        ->assertOk()
        ->assertSee(route('subscription-history.index', $client));
});

// $dates did nothing in Laravel 12, so changed_at used to come back as the database string.
test('changed_at reads as a date, and a deleted entry logs it as it is stored', function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
    $client = Client::factory()->create();
    $entry = priceHistoryEntry($client);

    expect($entry->fresh()->changed_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($entry->fresh()->changed_at->toDateTimeString())->toBe('2027-03-15 10:00:00');

    $this->actingAs(User::factory()->create())->delete(route('subscription-history.destroy', [$client, $entry]))->assertRedirect();
    expect(Activity::where('log_name', 'subscription-history')->sole()->properties['deleted']['changed_at'])->toBe('2027-03-15 10:00:00');

    Carbon::setTestNow();
});
