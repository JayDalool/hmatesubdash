<?php

use App\Models\BackupTarget;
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

// ---------------------------------------------------------------- Backups

// A backup with one recorded result; $lastSuccess null for one that never succeeded.
function l3Backup(Client $client, string $name, string $status, ?string $lastSuccess, array $attributes = []): BackupTarget
{
    $target = BackupTarget::create($attributes + ['client_id' => $client->id, 'name' => $name, 'type' => 'nas', 'expected_every_hours' => 24]);
    $target->record($status, $lastSuccess ? Carbon::parse($lastSuccess) : null, null, 'manual', null);

    return $target;
}

test('the backups list shows client, type, last success, state and follow-ups, with the coverage line', function () {
    $northgate = Client::factory()->create(['name' => 'Northgate Dental']);
    $nightly = l3Backup($northgate, 'Nightly dump', 'successful', '2027-03-15 02:00:00', ['schedule' => 'Daily 02:00', 'type' => 'cloud']);
    $nas = l3Backup($northgate, 'NAS copy', 'failed', '2027-03-10 02:00:00');
    $nas->followups()->create(['action' => 'Replace disk', 'due_date' => '2027-03-14']);
    l3Backup(Client::factory()->create(['name' => 'Lakeside Lab']), 'Weekly', 'successful', '2027-03-01 02:00:00');
    l3Backup(Client::factory()->create(['name' => 'Cedar Pharmacy']), 'Offsite', 'pending', null);
    Client::factory()->create(['name' => 'Oakwood Health']);

    $this->actingAs(l3User('technical'));
    $this->get(route('backups.index'))->assertOk()
        ->assertSeeText('4 backups tracked · 3 need attention · 1 client with no backup recorded · 1 overdue follow-up')
        ->assertSeeInOrder(['Backup', 'Client', 'Type / schedule', 'Last success', 'State', 'Follow-ups'])
        ->assertSeeText('Cloud · Daily 02:00')
        ->assertSeeText('15 Mar 2027 02:00')
        ->assertSeeInOrder(['Offsite', 'No result yet', 'Weekly', 'Out of date', 'NAS copy', 'Failed', 'Nightly dump', 'OK'])
        ->assertSeeText('never')
        ->assertSee(route('backups.show', $nightly))
        ->assertSee(route('backups.create'))
        ->assertDontSee(route('backups.edit', $nightly))
        ->assertSeeText('older than its expected interval plus 12 hours')
        ->assertViewHas('targets', fn ($t) => collect($t->items())->firstWhere('id', $nas->id)->open_followups_count === 1);
});

test('backups.view opens the backups list and backups.edit adds the Add backup button', function () {
    l3Backup(Client::factory()->create(), 'Nightly', 'successful', '2027-03-15 02:00:00');

    foreach (['admin', 'technical'] as $role) {
        $this->actingAs(l3User($role))->get(route('backups.index'))->assertOk()->assertSee(route('backups.create'));
    }
    $this->actingAs(l3User('support'))->get(route('backups.index'))->assertOk()->assertDontSee(route('backups.create'));
    foreach (['staff', 'viewer'] as $role) {
        $this->actingAs(l3User($role))->get(route('backups.index'))->assertForbidden();
    }
    $this->actingAs(l3UserWith('viewer', granted: ['backups.view']))->get(route('backups.index'))->assertOk()->assertDontSee(route('backups.create'));
    $this->actingAs(l3UserWith('support', granted: ['backups.edit']))->get(route('backups.index'))->assertOk()->assertSee(route('backups.create'));
    $this->actingAs(l3UserWith('technical', revoked: ['backups.view']))->get(route('backups.index'))->assertForbidden();
});

test('backup views count for the search and type, and the old ?show=at_risk address lands on Need attention', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    l3Backup($cedar, 'Nightly', 'successful', '2027-03-15 02:00:00');
    l3Backup($cedar, 'Cloud copy', 'failed', null, ['type' => 'cloud']);
    l3Backup(Client::factory()->create(['name' => 'Harbor Physio']), 'Server image', 'not_configured', null);

    $this->actingAs(l3User('technical'));
    $this->get(route('backups.index'))
        ->assertViewHas('views', fn ($v) => $v['all'][1] === 3 && $v['ok'][1] === 1 && $v['at_risk'][1] === 2);
    $cedarOnly = $this->get(route('backups.index', ['q' => 'cedar']))
        ->assertViewHas('views', fn ($v) => $v['all'][1] === 2 && $v['ok'][1] === 1 && $v['at_risk'][1] === 1);
    expect(l3Rows($cedarOnly, 'targets'))->toBe(['Cloud copy', 'Nightly'])
        ->and(l3Rows($this->get(route('backups.index', ['q' => 'IMAGE'])), 'targets'))->toBe(['Server image'])
        ->and(l3Rows($this->get(route('backups.index', ['type' => 'cloud'])), 'targets'))->toBe(['Cloud copy'])
        ->and(l3Rows($this->get(route('backups.index', ['view' => 'at_risk'])), 'targets'))->toBe(['Cloud copy', 'Server image'])
        ->and(l3Rows($this->get(route('backups.index', ['view' => 'ok'])), 'targets'))->toBe(['Nightly']);

    // An unknown type is ignored rather than emptying the list.
    expect(l3Rows($this->get(route('backups.index', ['type' => 'tape'])), 'targets'))->toHaveCount(3);

    $this->get(route('backups.index', ['show' => 'at_risk', 'q' => 'cedar']))->assertRedirect(route('backups.index', ['view' => 'at_risk', 'q' => 'cedar']));
    $this->get(route('backups.index', ['show' => 'all']))->assertRedirect(route('backups.index'));

    $this->get(route('backups.index', ['q' => 'cedar', 'type' => 'local', 'view' => 'at_risk']))->assertOk()
        ->assertSeeText('No backups match “cedar” with these filters.')->assertSeeText('Clear filters');
});

test('backups sort by client, name, last success and follow-ups, and an unknown sort falls back to client', function () {
    $zeta = Client::factory()->create(['name' => 'Zeta Clinic']);
    $alpha = Client::factory()->create(['name' => 'Alpha Clinic']);
    l3Backup($zeta, 'A copy', 'successful', '2027-03-14 02:00:00');
    $z = l3Backup($alpha, 'Z copy', 'successful', '2027-03-15 02:00:00');
    $z->followups()->create(['action' => 'Check size', 'due_date' => '2027-03-20']);
    l3Backup($alpha, 'M copy', 'pending', null);

    $this->actingAs(l3User('technical'));
    expect(l3Rows($this->get(route('backups.index')), 'targets'))->toBe(['M copy', 'Z copy', 'A copy'])
        ->and(l3Rows($this->get(route('backups.index', ['sort' => 'name', 'dir' => 'desc'])), 'targets'))->toBe(['Z copy', 'M copy', 'A copy'])
        ->and(l3Rows($this->get(route('backups.index', ['sort' => 'success'])), 'targets'))->toBe(['A copy', 'Z copy', 'M copy'])
        ->and(l3Rows($this->get(route('backups.index', ['sort' => 'success', 'dir' => 'desc'])), 'targets'))->toBe(['Z copy', 'A copy', 'M copy'])
        ->and(l3Rows($this->get(route('backups.index', ['sort' => 'followups'])), 'targets'))->toBe(['Z copy', 'M copy', 'A copy']);

    $this->get(route('backups.index', ['sort' => 'configuration']))->assertOk()
        ->assertViewHas('sorting', fn ($s) => $s['column'] === 'client' && $s['dir'] === 'asc');
});

test('the backups list shows 25 per page, keeps the query string, and runs the same queries for few and many', function () {
    $add = function (int $n, int $from) {
        foreach (range($from, $from + $n - 1) as $i) {
            $client = Client::factory()->create(['name' => sprintf('Clinic %02d', $i)]);
            $target = l3Backup($client, sprintf('Copy %02d', $i), 'failed', null, ['branch_id' => null]);
            $target->followups()->create(['action' => 'Look', 'due_date' => '2027-03-01']);
        }
    };

    $this->actingAs(l3User('technical'));
    $add(2, 1);
    l3Queries($this, route('backups.index'));
    $small = l3Queries($this, route('backups.index'));
    $add(24, 3);
    expect(l3Queries($this, route('backups.index')))->toBe($small);

    $url = route('backups.index', ['q' => 'Copy', 'view' => 'at_risk', 'sort' => 'name', 'dir' => 'desc']);
    $this->get($url)->assertOk()->assertSeeText('Showing 1–25 of 26')
        ->assertSee(e(route('backups.index', ['q' => 'Copy', 'view' => 'at_risk', 'sort' => 'name', 'dir' => 'desc', 'page' => 2])), false);
    expect(l3Rows($this->get($url . '&page=2'), 'targets'))->toBe(['Copy 01']);
});
