<?php

use App\Models\Client;
use App\Models\Installation;
use App\Models\User;
use App\Models\WebhookDelivery;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// The list pages of the second batch: installations, backups, live access, credential vault,
// products and users. Today is Monday 15 March 2027 in every test here.
beforeEach(function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
});

afterEach(fn () => Carbon::setTestNow());

function l3User(string $role, array $attributes = []): User
{
    return User::factory()->role($role)->create($attributes);
}

// A user of $role with single permissions granted or revoked on top of it.
function l3UserWith(string $role, array $granted = [], array $revoked = []): User
{
    $user = l3User($role);
    $user->granted_permissions = $granted ?: null;
    $user->revoked_permissions = $revoked ?: null;
    $user->save();

    return $user;
}

// The number of queries one GET of $url runs.
function l3Queries($test, string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $test->get($url)->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

// The value of $field for each row on the page, in order.
function l3Rows($response, string $key, string $field = 'name'): array
{
    return collect($response->viewData($key)->items())->map(fn ($row) => data_get($row, $field))->all();
}

// last_seen_at is set by the API, not the form, so it is not fillable.
function l3Installation(Client $client, string $name, array $attributes = []): Installation
{
    $installation = new Installation();
    $installation->forceFill($attributes + ['client_id' => $client->id, 'name' => $name, 'instance_id' => 'hm-' . str()->slug($name) . '-' . str()->random(4), 'status' => 'active'])->save();

    return $installation;
}

// ---------------------------------------------------------------- Installations

test('the installations list shows the client, webhook, last call and status, and a row opens its installation', function () {
    $northgate = Client::factory()->create(['name' => 'Northgate Dental']);
    $main = l3Installation($northgate, 'Front desk', ['instance_id' => 'hm-north-01', 'webhook_url' => 'https://hooks.example.com/hub', 'last_seen_at' => now()->subHours(2)]);
    WebhookDelivery::create(['installation_id' => $main->id, 'event' => 'ticket.replied', 'payload' => [], 'status' => 'failed']);
    WebhookDelivery::create(['installation_id' => $main->id, 'event' => 'ticket.replied', 'payload' => [], 'status' => 'delivered']);
    l3Installation(Client::factory()->create(['name' => 'Lakeside Lab']), 'Old server', ['status' => 'retired']);

    $this->actingAs(l3User('technical'));
    $this->get(route('installations.index'))->assertOk()
        ->assertSeeText('2 installations · 1 with failed webhook deliveries')
        ->assertSeeInOrder(['Installation', 'Client', 'Webhook', 'Last call', 'Status'])
        ->assertSeeText('hm-north-01')
        ->assertSeeText('hooks.example.com')
        ->assertDontSee('https://hooks.example.com/hub')
        ->assertSeeText('1 failed')
        ->assertSeeText('2 hours ago')
        ->assertSeeText('not set')
        ->assertSeeText('never')
        ->assertSeeText('Retired')
        ->assertSee(route('installations.show', $main))
        ->assertSee(route('installations.create'))
        ->assertDontSee(route('installations.edit', $main))
        ->assertSeeText('Tickets are accepted only from installations listed here');
});

test('only users with installations.manage open the installations list', function () {
    l3Installation(Client::factory()->create(), 'Front desk');

    foreach (['admin', 'technical'] as $role) {
        $this->actingAs(l3User($role))->get(route('installations.index'))->assertOk()->assertSee(route('installations.create'));
    }
    foreach (['staff', 'support', 'viewer'] as $role) {
        $this->actingAs(l3User($role))->get(route('installations.index'))->assertForbidden();
    }
    $this->actingAs(l3UserWith('viewer', granted: ['installations.manage']))->get(route('installations.index'))->assertOk();
    $this->actingAs(l3UserWith('technical', revoked: ['installations.manage']))->get(route('installations.index'))->assertForbidden();
});

test('installation views count for the current search, and the search matches name, instance ID and client', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    l3Installation($cedar, 'Counter', ['instance_id' => 'hm-cedar-01']);
    l3Installation($cedar, 'Back office', ['status' => 'retired']);
    l3Installation(Client::factory()->create(['name' => 'Harbor Physio']), 'Reception', ['instance_id' => 'hm-harbor-01']);

    $this->actingAs(l3User('technical'));
    $this->get(route('installations.index'))
        ->assertViewHas('views', fn ($v) => $v['all'][1] === 3 && $v['active'][1] === 2 && $v['retired'][1] === 1);

    $cedarOnly = $this->get(route('installations.index', ['q' => 'cedar']))
        ->assertViewHas('views', fn ($v) => $v['all'][1] === 2 && $v['active'][1] === 1 && $v['retired'][1] === 1);
    expect(l3Rows($cedarOnly, 'installations'))->toBe(['Back office', 'Counter']);
    expect(l3Rows($this->get(route('installations.index', ['q' => 'hm-harbor'])), 'installations'))->toBe(['Reception']);
    expect(l3Rows($this->get(route('installations.index', ['q' => 'cedar', 'view' => 'retired'])), 'installations'))->toBe(['Back office']);

    $this->get(route('installations.index', ['q' => 'nothing-like-this']))->assertOk()
        ->assertSeeText('No installations match “nothing-like-this”.')->assertSeeText('Clear filters');
});

test('installations sort by client, name and last call, and an unknown sort falls back to client', function () {
    $zeta = Client::factory()->create(['name' => 'Zeta Clinic']);
    $alpha = Client::factory()->create(['name' => 'Alpha Clinic']);
    l3Installation($zeta, 'A desk', ['last_seen_at' => now()->subDays(3)]);
    l3Installation($alpha, 'Z desk', ['last_seen_at' => now()->subHour()]);
    l3Installation($alpha, 'M desk');

    $this->actingAs(l3User('technical'));
    expect(l3Rows($this->get(route('installations.index')), 'installations'))->toBe(['M desk', 'Z desk', 'A desk'])
        ->and(l3Rows($this->get(route('installations.index', ['sort' => 'name'])), 'installations'))->toBe(['A desk', 'M desk', 'Z desk'])
        ->and(l3Rows($this->get(route('installations.index', ['sort' => 'seen'])), 'installations'))->toBe(['Z desk', 'A desk', 'M desk'])
        ->and(l3Rows($this->get(route('installations.index', ['sort' => 'seen', 'dir' => 'asc'])), 'installations'))->toBe(['A desk', 'Z desk', 'M desk']);

    $this->get(route('installations.index', ['sort' => 'api_key_hash', 'dir' => 'sideways']))->assertOk()
        ->assertViewHas('sorting', fn ($s) => $s['column'] === 'client' && $s['dir'] === 'asc');
});

test('the installations list shows 25 per page, keeps the query string, and runs the same queries for few and many', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $add = function (int $n, int $from) use ($client) {
        foreach (range($from, $from + $n - 1) as $i) {
            $installation = l3Installation($client, sprintf('Desk %02d', $i), ['branch_id' => null]);
            WebhookDelivery::create(['installation_id' => $installation->id, 'event' => 'ticket.replied', 'payload' => [], 'status' => 'failed']);
        }
    };

    $this->actingAs(l3User('technical'));
    $add(2, 1);
    l3Queries($this, route('installations.index'));
    $small = l3Queries($this, route('installations.index'));
    $add(24, 3);
    expect(l3Queries($this, route('installations.index')))->toBe($small);

    $url = route('installations.index', ['q' => 'Desk', 'view' => 'active', 'sort' => 'name', 'dir' => 'desc']);
    $this->get($url)->assertOk()->assertSeeText('Showing 1–25 of 26')
        ->assertSee(e(route('installations.index', ['q' => 'Desk', 'view' => 'active', 'sort' => 'name', 'dir' => 'desc', 'page' => 2])), false);
    expect(l3Rows($this->get($url . '&page=2'), 'installations'))->toBe(['Desk 01']);
});
