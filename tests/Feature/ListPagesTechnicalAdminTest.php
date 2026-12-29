<?php

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Installation;
use App\Models\Product;
use App\Models\User;
use App\Models\VaultCredential;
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

// ---------------------------------------------------------------- Live access

// A request in $status, made by its technician; times as the controller's transitions set them.
function l3Access(Client $client, User $technician, string $status = 'pending', array $attributes = []): AccessRequest
{
    $access = new AccessRequest(['client_id' => $client->id, 'environment' => 'production', 'reason' => 'Check the print queue', 'scope' => 'Logs only', 'requested_minutes' => 60, 'technician_user_id' => $technician->id]);
    $access->forceFill($attributes + ['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $technician->id, 'status' => $status])->save();

    return $access;
}

test('the live access list shows the request, customer, technician, window and status, and a row opens its request', function () {
    $tech = l3User('technical', ['name' => 'Lee Navarro']);
    $northgate = Client::factory()->create(['name' => 'Northgate Dental']);
    $pending = l3Access($northgate, $tech, 'pending', ['reason' => 'Printer queue stuck since the update']);
    l3Access($northgate, $tech, 'active', ['decided_at' => '2027-03-15 08:30:00', 'started_at' => '2027-03-15 09:00:00', 'expires_at' => '2027-03-15 11:00:00']);
    l3Access($northgate, $tech, 'expired', ['decided_at' => '2027-03-14 08:00:00', 'started_at' => '2027-03-14 08:10:00', 'expires_at' => '2027-03-14 09:00:00', 'ended_at' => '2027-03-14 09:00:00']);
    $closed = l3Access($northgate, $tech, 'closed', ['work_performed' => 'Cleared the queue', 'started_at' => '2027-03-13 08:00:00', 'decided_at' => '2027-03-13 07:00:00', 'expires_at' => '2027-03-13 09:00:00', 'ended_at' => '2027-03-13 08:30:00']);

    $this->actingAs(l3User('support'));
    $this->get(route('access.index'))->assertOk()
        ->assertSeeText('3 open · 1 waiting for approval · 1 missing a work summary')
        ->assertSeeInOrder(['Request', 'Customer', 'Technician', 'Window', 'Status'])
        ->assertSeeText($pending->number)
        ->assertSeeText('Printer queue stuck since the update')
        ->assertSeeText('Northgate Dental')
        ->assertSeeText('(production)')
        ->assertSeeText('Lee Navarro')
        ->assertSeeText('60 min requested')
        ->assertSeeText('15 Mar 2027 09:00 → 11:00')
        ->assertSeeText('Waiting for approval')
        ->assertSeeText('In session')
        ->assertSeeText('Work summary missing')
        // Closed with its summary: only in All history.
        ->assertDontSeeText($closed->number)
        ->assertSee(route('access.show', $pending))
        // Approving and the rest stay on the request's page.
        ->assertDontSee(route('access.decide', $pending))
        ->assertDontSee('value="DELETE"', false);
});

test('access.view opens the live access list and access.request adds Request access', function () {
    l3Access(Client::factory()->create(), l3User('technical'));

    foreach (['admin', 'technical', 'support'] as $role) {
        $this->actingAs(l3User($role))->get(route('access.index'))->assertOk()->assertSee(route('access.create'));
    }
    foreach (['staff', 'viewer'] as $role) {
        $this->actingAs(l3User($role))->get(route('access.index'))->assertForbidden();
    }
    $this->actingAs(l3UserWith('viewer', granted: ['access.view']))->get(route('access.index'))->assertOk()->assertDontSee(route('access.create'));
    $this->actingAs(l3UserWith('support', revoked: ['access.request']))->get(route('access.index'))->assertOk()->assertDontSee(route('access.create'));
    $this->actingAs(l3UserWith('support', revoked: ['access.view']))->get(route('access.index'))->assertForbidden();
});

test('access views count for the search and filters, and Mine is the requests I asked for or work on', function () {
    $me = l3User('technical');
    $other = l3User('technical');
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $harbor = Client::factory()->create(['name' => 'Harbor Physio']);
    $a = l3Access($cedar, $me, 'pending');
    $b = l3Access($cedar, $other, 'approved', ['decided_at' => '2027-03-15 09:00:00', 'expires_at' => '2027-03-15 12:00:00']);
    $c = l3Access($harbor, $other, 'rejected', ['requested_by_user_id' => $me->id, 'reason' => 'Restore yesterday\'s backup']);
    $d = l3Access($harbor, $other, 'cancelled');

    $this->actingAs($me);
    $this->get(route('access.index'))
        ->assertViewHas('views', fn ($v) => $v['open'][1] === 2 && $v['pending'][1] === 1 && $v['mine'][1] === 2 && $v['all'][1] === 4);
    expect(l3Rows($this->get(route('access.index')), 'requests', 'number'))->toBe([$b->number, $a->number])
        ->and(l3Rows($this->get(route('access.index', ['view' => 'mine'])), 'requests', 'number'))->toBe([$c->number, $a->number])
        ->and(l3Rows($this->get(route('access.index', ['view' => 'pending'])), 'requests', 'number'))->toBe([$a->number])
        ->and(l3Rows($this->get(route('access.index', ['view' => 'all', 'q' => 'harbor'])), 'requests', 'number'))->toBe([$d->number, $c->number])
        ->and(l3Rows($this->get(route('access.index', ['view' => 'all', 'q' => 'yesterday'])), 'requests', 'number'))->toBe([$c->number])
        ->and(l3Rows($this->get(route('access.index', ['view' => 'all', 'q' => $b->number])), 'requests', 'number'))->toBe([$b->number])
        ->and(l3Rows($this->get(route('access.index', ['view' => 'all', 'status' => 'cancelled'])), 'requests', 'number'))->toBe([$d->number]);

    $this->get(route('access.index', ['q' => 'cedar']))
        ->assertViewHas('views', fn ($v) => $v['open'][1] === 2 && $v['mine'][1] === 1 && $v['all'][1] === 2);

    // The client page's link: the list for that client, with the filter shown and Request access for it.
    $this->get(route('access.index', ['view' => 'all', 'client_id' => $harbor->id]))->assertOk()
        ->assertSee('name="client_id"', false)->assertSee(route('access.create', ['client_id' => $harbor->id]))
        ->assertViewHas('requests', fn ($r) => collect($r->items())->pluck('client_id')->unique()->all() === [$harbor->id]);
    $this->get(route('access.index'))->assertDontSee('name="client_id"', false);

    // Old addresses keep their view.
    $this->get(route('access.index', ['show' => 'mine']))->assertRedirect(route('access.index', ['view' => 'mine']));
    $this->get(route('access.index', ['show' => 'open', 'client_id' => $cedar->id]))->assertRedirect(route('access.index', ['client_id' => $cedar->id]));

    $this->get(route('access.index', ['status' => 'closed']))->assertOk()
        ->assertSeeText('No requests match these filters in this view.')->assertSeeText('Clear filters');
});

test('access requests sort newest first, by customer and by window, and an unknown sort falls back to newest', function () {
    $tech = l3User('technical');
    $zeta = Client::factory()->create(['name' => 'Zeta Clinic']);
    $alpha = Client::factory()->create(['name' => 'Alpha Clinic']);
    $first = l3Access($zeta, $tech, 'approved', ['decided_at' => '2027-03-15 08:00:00', 'expires_at' => '2027-03-15 12:00:00']);
    $second = l3Access($alpha, $tech, 'active', ['decided_at' => '2027-03-14 08:00:00', 'started_at' => '2027-03-15 09:00:00', 'expires_at' => '2027-03-15 12:00:00']);
    $third = l3Access($alpha, $tech, 'pending');

    $this->actingAs($tech);
    expect(l3Rows($this->get(route('access.index')), 'requests', 'number'))->toBe([$third->number, $second->number, $first->number])
        ->and(l3Rows($this->get(route('access.index', ['sort' => 'number', 'dir' => 'asc'])), 'requests', 'number'))->toBe([$first->number, $second->number, $third->number])
        ->and(l3Rows($this->get(route('access.index', ['sort' => 'client'])), 'requests', 'number'))->toBe([$third->number, $second->number, $first->number])
        ->and(l3Rows($this->get(route('access.index', ['sort' => 'window'])), 'requests', 'number'))->toBe([$second->number, $first->number, $third->number])
        ->and(l3Rows($this->get(route('access.index', ['sort' => 'window', 'dir' => 'asc'])), 'requests', 'number'))->toBe([$first->number, $second->number, $third->number]);

    $this->get(route('access.index', ['sort' => 'scope', 'dir' => 'up']))->assertOk()
        ->assertViewHas('sorting', fn ($s) => $s['column'] === 'number' && $s['dir'] === 'desc');
});

test('the live access list shows 25 per page, keeps the query string, and runs the same queries for few and many', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $add = function (int $n) use ($client) {
        foreach (range(1, $n) as $i) {
            l3Access($client, l3User('technical'), 'pending', ['branch_id' => null]);
        }
    };

    $this->actingAs(l3User('technical'));
    $add(2);
    l3Queries($this, route('access.index'));
    $small = l3Queries($this, route('access.index'));
    $add(24);
    expect(l3Queries($this, route('access.index')))->toBe($small);

    $url = route('access.index', ['q' => 'Cedar', 'view' => 'pending', 'sort' => 'number', 'dir' => 'asc']);
    $first = $this->get($url)->assertOk()->assertSeeText('Showing 1–25 of 26')
        ->assertSee(e(route('access.index', ['q' => 'Cedar', 'view' => 'pending', 'sort' => 'number', 'dir' => 'asc', 'page' => 2])), false);
    expect(l3Rows($this->get($url . '&page=2'), 'requests', 'number'))->toBe([AccessRequest::orderByDesc('id')->value('number')]);
});

// ---------------------------------------------------------------- Credential vault

// A stored credential the way VaultController::store saves it. The secrets here are made up.
function l3Credential(Client $client, string $label, array $attributes = [], string $secret = 'Fake-Secret-9f3k'): VaultCredential
{
    $credential = new VaultCredential($attributes + ['client_id' => $client->id, 'label' => $label, 'kind' => 'server']);
    $credential->secret = $secret;
    $credential->secret_changed_at = $attributes['secret_changed_at'] ?? now();
    $credential->save();

    return $credential;
}

test('the vault list shows label, client, username and host, a masked secret and the change date, never the secret', function () {
    $northgate = Client::factory()->create(['name' => 'Northgate Dental']);
    $installation = l3Installation($northgate, 'Front desk');
    $admin = l3Credential($northgate, 'Server administrator', ['username' => 'administrator', 'host' => 'srv.example.com', 'installation_id' => $installation->id, 'secret_changed_at' => '2027-03-02 10:00:00'], 'Fake-Secret-Alpha-77');
    l3Credential($northgate, 'Database', ['kind' => 'database'], 'Fake-Secret-Bravo-88');

    $this->actingAs(l3User('technical'));
    $response = $this->get(route('vault.index'))->assertOk()
        ->assertSeeText('2 credentials')
        ->assertSeeInOrder(['Credential', 'Client', 'Username / host', 'Secret', 'Changed'])
        ->assertSeeText('Server administrator')
        ->assertSeeText('Server login · Front desk')
        ->assertSeeText('administrator @ srv.example.com')
        ->assertSee('••••••••')
        ->assertSeeText('2 Mar 2027')
        ->assertSee(route('vault.edit', $admin))
        ->assertSee(route('vault.reveal', $admin))
        ->assertSee(route('vault.create'))
        ->assertSeeText('never shown in lists')
        ->assertDontSee('value="DELETE"', false);
    expect($response->getContent())->not->toContain('Fake-Secret-Alpha-77')->not->toContain('Fake-Secret-Bravo-88')
        // The rows are loaded without the secret at all.
        ->and(collect($response->viewData('credentials')->items())->every(fn ($c) => ! array_key_exists('secret', $c->getAttributes())))->toBeTrue();

    // The search never looks at secrets.
    $this->get(route('vault.index', ['q' => 'Fake-Secret-Alpha']))->assertOk()
        ->assertSeeText('No credentials match')->assertDontSee(route('vault.reveal', $admin));
});

test('the vault list keeps its gates: credentials.view for the page, credentials.edit to add and open, vault.reveal to reveal', function () {
    $credential = l3Credential(Client::factory()->create(), 'Server administrator');

    foreach (['admin', 'technical'] as $role) {
        $this->actingAs(l3User($role))->get(route('vault.index'))->assertOk()
            ->assertSee(route('vault.create'))->assertSee(route('vault.edit', $credential))->assertSee(route('vault.reveal', $credential));
    }
    foreach (['staff', 'support', 'viewer'] as $role) {
        $this->actingAs(l3User($role))->get(route('vault.index'))->assertForbidden();
    }

    // The masked list only.
    $this->actingAs(l3UserWith('viewer', granted: ['credentials.view']));
    $this->get(route('vault.index'))->assertOk()->assertSeeText('Server administrator')
        ->assertDontSee(route('vault.create'))->assertDontSee(route('vault.edit', $credential))->assertDontSee(route('vault.reveal', $credential));
    $this->get(route('vault.edit', $credential))->assertForbidden();

    $this->actingAs(l3UserWith('technical', revoked: ['vault.reveal']))->get(route('vault.index'))->assertOk()
        ->assertSee(route('vault.edit', $credential))->assertDontSee(route('vault.reveal', $credential));
    $this->actingAs(l3UserWith('technical', revoked: ['credentials.edit']))->get(route('vault.index'))->assertOk()
        ->assertDontSee(route('vault.create'))->assertDontSee(route('vault.edit', $credential))->assertSee(route('vault.reveal', $credential));
    $this->actingAs(l3UserWith('technical', revoked: ['credentials.view']))->get(route('vault.index'))->assertForbidden();
});

test('Edit and Delete left the vault list: the label opens the edit page, which has the delete', function () {
    $client = Client::factory()->create();
    $credential = l3Credential($client, 'Server administrator');

    $this->actingAs(l3User('technical'));
    $this->get(route('vault.index'))->assertOk()->assertDontSeeText('Edit')->assertDontSee(route('vault.destroy', $credential) . '"', false);
    $this->get(route('vault.edit', $credential))->assertOk()
        ->assertSee('action="' . route('vault.destroy', $credential) . '"', false)->assertSee("confirm('Delete this credential?')", false);

    $this->delete(route('vault.destroy', $credential))->assertRedirect(route('vault.index', ['client_id' => $client->id]));
    expect(VaultCredential::find($credential->id))->toBeNull();
});

test('vault credentials are searched by label, host and client, filtered by kind and by the client a save comes back with', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $harbor = Client::factory()->create(['name' => 'Harbor Physio']);
    l3Credential($cedar, 'Server administrator', ['host' => 'cedar-srv.example.com']);
    l3Credential($cedar, 'Reporting API', ['kind' => 'api_key']);
    l3Credential($harbor, 'Database', ['kind' => 'database', 'host' => 'db.example.com']);

    $this->actingAs(l3User('technical'));
    expect(l3Rows($this->get(route('vault.index', ['q' => 'cedar'])), 'credentials', 'label'))->toBe(['Reporting API', 'Server administrator'])
        ->and(l3Rows($this->get(route('vault.index', ['q' => 'db.example'])), 'credentials', 'label'))->toBe(['Database'])
        ->and(l3Rows($this->get(route('vault.index', ['q' => 'report'])), 'credentials', 'label'))->toBe(['Reporting API'])
        ->and(l3Rows($this->get(route('vault.index', ['kind' => 'database'])), 'credentials', 'label'))->toBe(['Database'])
        ->and(l3Rows($this->get(route('vault.index', ['kind' => 'magic'])), 'credentials', 'label'))->toHaveCount(3);

    // A save comes back to the list for its client, with the filter shown.
    $this->post(route('vault.store'), ['client_id' => $harbor->id, 'label' => 'Admin portal', 'kind' => 'admin_account', 'secret' => 'Fake-Secret-Charlie-99'])
        ->assertRedirect(route('vault.index', ['client_id' => $harbor->id]));
    $this->get(route('vault.index', ['client_id' => $harbor->id]))->assertOk()
        ->assertSee('name="client_id"', false)->assertSee(route('vault.create', ['client_id' => $harbor->id]))->assertSeeText('Clear filters')
        ->assertDontSee('Fake-Secret-Charlie-99')
        ->assertViewHas('credentials', fn ($c) => collect($c->items())->pluck('label')->all() === ['Admin portal', 'Database']);
    $this->get(route('vault.index'))->assertDontSee('name="client_id"', false);
});

test('vault credentials sort by client, label and change date, and an unknown sort falls back to client', function () {
    $zeta = Client::factory()->create(['name' => 'Zeta Clinic']);
    $alpha = Client::factory()->create(['name' => 'Alpha Clinic']);
    l3Credential($zeta, 'A login', ['secret_changed_at' => '2027-01-01 10:00:00']);
    l3Credential($alpha, 'Z login', ['secret_changed_at' => '2027-03-01 10:00:00']);
    l3Credential($alpha, 'M login', ['secret_changed_at' => '2027-02-01 10:00:00']);

    $this->actingAs(l3User('technical'));
    expect(l3Rows($this->get(route('vault.index')), 'credentials', 'label'))->toBe(['M login', 'Z login', 'A login'])
        ->and(l3Rows($this->get(route('vault.index', ['sort' => 'label'])), 'credentials', 'label'))->toBe(['A login', 'M login', 'Z login'])
        ->and(l3Rows($this->get(route('vault.index', ['sort' => 'changed'])), 'credentials', 'label'))->toBe(['Z login', 'M login', 'A login'])
        ->and(l3Rows($this->get(route('vault.index', ['sort' => 'changed', 'dir' => 'asc'])), 'credentials', 'label'))->toBe(['A login', 'M login', 'Z login']);

    $this->get(route('vault.index', ['sort' => 'secret']))->assertOk()
        ->assertViewHas('sorting', fn ($s) => $s['column'] === 'client' && $s['dir'] === 'asc');
});

test('the vault list shows 25 per page, keeps the query string, and runs the same queries for few and many', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $installation = l3Installation($client, 'Front desk');
    $add = function (int $n, int $from) use ($client, $installation) {
        foreach (range($from, $from + $n - 1) as $i) {
            l3Credential($client, sprintf('Login %02d', $i), ['installation_id' => $installation->id]);
        }
    };

    $this->actingAs(l3User('technical'));
    $add(2, 1);
    l3Queries($this, route('vault.index'));
    $small = l3Queries($this, route('vault.index'));
    $add(24, 3);
    expect(l3Queries($this, route('vault.index')))->toBe($small);

    $url = route('vault.index', ['q' => 'Login', 'kind' => 'server', 'sort' => 'label', 'dir' => 'desc']);
    $this->get($url)->assertOk()->assertSeeText('Showing 1–25 of 26')
        ->assertSee(e(route('vault.index', ['q' => 'Login', 'kind' => 'server', 'sort' => 'label', 'dir' => 'desc', 'page' => 2])), false);
    expect(l3Rows($this->get($url . '&page=2'), 'credentials', 'label'))->toBe(['Login 01']);
});

// ---------------------------------------------------------------- Products

test('the products list is a table with name, code, description and status', function () {
    $hmate = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'description' => 'Clinic management', 'is_active' => true]);
    Product::create(['name' => 'Old Billing', 'code' => 'OLDBILL', 'is_active' => false]);

    $this->actingAs(l3User('admin'));
    $this->get(route('products.index'))->assertOk()
        ->assertSeeText('2 products · 1 active')
        ->assertSeeInOrder(['Product', 'Description', 'Status'])
        ->assertSeeInOrder(['H-Mate', 'HMATE', 'Clinic management', 'Active', 'Old Billing', 'OLDBILL', 'No description', 'Inactive'])
        ->assertSee(route('products.edit', $hmate))
        ->assertSee(route('products.create'))
        ->assertDontSee('value="DELETE"', false)
        ->assertDontSee(route('products.destroy', $hmate) . '"', false);
});

test('every role with clients.view sees the products list; only products.manage adds and opens products', function () {
    $product = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);

    $this->actingAs(l3User('admin'))->get(route('products.index'))->assertOk()
        ->assertSee(route('products.create'))->assertSee(route('products.edit', $product));
    foreach (['staff', 'technical', 'support', 'viewer'] as $role) {
        $this->actingAs(l3User($role))->get(route('products.index'))->assertOk()->assertSeeText('H-Mate')
            ->assertDontSee(route('products.create'))->assertDontSee(route('products.edit', $product));
    }
    $this->actingAs(l3UserWith('viewer', granted: ['products.manage']))->get(route('products.index'))->assertOk()
        ->assertSee(route('products.create'))->assertSee(route('products.edit', $product));
    $this->actingAs(l3UserWith('viewer', revoked: ['clients.view']))->get(route('products.index'))->assertForbidden();
});

test('a product is deleted from its edit page, behind its confirm, and a refused delete says why on the list', function () {
    $unused = Product::create(['name' => 'Spare', 'code' => 'SPARE', 'is_active' => false]);
    $used = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    ClientProductSubscription::factory()->for(Client::factory()->create())->create(['product_id' => $used->id, 'subscription_plan_id' => null]);
    $deleteForm = 'action="' . route('products.destroy', $unused) . '" class="mt-3"';

    // Only products.manage reaches the edit page, and with it the delete.
    $this->actingAs(l3User('staff'))->get(route('products.edit', $unused))->assertForbidden();
    $this->actingAs(l3UserWith('staff', granted: ['products.manage']))->get(route('products.edit', $unused))->assertOk()
        ->assertSeeText('Delete product')->assertSee($deleteForm, false);

    $this->actingAs(l3User('admin'));
    $this->get(route('products.edit', $unused))->assertOk()
        ->assertSeeText('Delete product')->assertSee($deleteForm, false)->assertSee('value="DELETE"', false)
        ->assertSee("confirm('Delete this product?')", false);

    $this->from(route('products.edit', $used))->delete(route('products.destroy', $used))->assertRedirect(route('products.index'));
    $this->get(route('products.index'))->assertSeeText('H-Mate is used by subscriptions or quotations, so it cannot be deleted.');

    $this->from(route('products.edit', $unused))->delete(route('products.destroy', $unused))->assertRedirect(route('products.index'));
    $this->get(route('products.index'))->assertSeeText('Product deleted successfully.');
    expect(Product::find($unused->id))->toBeNull()->and(Product::find($used->id))->not->toBeNull();
});

test('product views count for the search, the search matches name, code and description, and the list sorts by name', function () {
    Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'description' => 'Clinic management', 'is_active' => true]);
    Product::create(['name' => 'Lab Link', 'code' => 'LABLINK', 'description' => 'Sends results to the clinic', 'is_active' => true]);
    Product::create(['name' => 'Old Billing', 'code' => 'OLDBILL', 'is_active' => false]);

    $this->actingAs(l3User('viewer'));
    $this->get(route('products.index'))->assertViewHas('views', fn ($v) => $v['all'][1] === 3 && $v['active'][1] === 2 && $v['inactive'][1] === 1);
    $this->get(route('products.index', ['q' => 'clinic']))->assertViewHas('views', fn ($v) => $v['all'][1] === 2 && $v['active'][1] === 2 && $v['inactive'][1] === 0);
    expect(l3Rows($this->get(route('products.index', ['q' => 'oldbill'])), 'products'))->toBe(['Old Billing'])
        ->and(l3Rows($this->get(route('products.index', ['view' => 'inactive'])), 'products'))->toBe(['Old Billing'])
        ->and(l3Rows($this->get(route('products.index', ['view' => 'active', 'dir' => 'desc'])), 'products'))->toBe(['Lab Link', 'H-Mate'])
        ->and(l3Rows($this->get(route('products.index')), 'products'))->toBe(['H-Mate', 'Lab Link', 'Old Billing']);

    $this->get(route('products.index', ['sort' => 'created_at', 'dir' => 'desc']))->assertOk()
        ->assertViewHas('sorting', fn ($s) => $s['column'] === 'name' && $s['dir'] === 'desc');
    $this->get(route('products.index', ['q' => 'nothing', 'view' => 'active']))->assertOk()
        ->assertSeeText('No products match “nothing” in this view.')->assertSeeText('Clear filters');
});

test('the products list shows 25 per page, keeps the query string, and runs the same queries for few and many', function () {
    $add = fn (int $n, int $from) => collect(range($from, $from + $n - 1))
        ->each(fn ($i) => Product::create(['name' => sprintf('System %02d', $i), 'code' => sprintf('SYS%02d', $i), 'is_active' => true]));

    $this->actingAs(l3User('admin'));
    $add(2, 1);
    l3Queries($this, route('products.index'));
    $small = l3Queries($this, route('products.index'));
    $add(24, 3);
    expect(l3Queries($this, route('products.index')))->toBe($small);

    $url = route('products.index', ['q' => 'System', 'view' => 'active', 'sort' => 'name', 'dir' => 'desc']);
    $this->get($url)->assertOk()->assertSeeText('Showing 1–25 of 26')
        ->assertSee(e(route('products.index', ['q' => 'System', 'view' => 'active', 'sort' => 'name', 'dir' => 'desc', 'page' => 2])), false);
    expect(l3Rows($this->get($url . '&page=2'), 'products'))->toBe(['System 01']);
});

// ---------------------------------------------------------------- Users

test('the users list shows name, email, role, individual changes and status, and a row opens the user', function () {
    $me = l3User('admin', ['name' => 'Dana Admin', 'email' => 'dana@example.com']);
    $lee = l3UserWith('technical', granted: ['backups.view', 'access.approve'], revoked: ['vault.reveal']);
    $lee->forceFill(['name' => 'Lee Tech', 'email' => 'lee@example.com', 'remember_token' => 'remember-me-token-123'])->save();
    l3User('disabled', ['name' => 'Old Account', 'email' => 'old@example.com']);

    $this->actingAs($me);
    $response = $this->get(route('users.index'))->assertOk()
        ->assertSeeText('3 users · 1 disabled')
        ->assertSeeInOrder(['Name', 'Email', 'Role', 'Individual changes', 'Status'])
        ->assertSeeInOrder(['Dana Admin', 'dana@example.com', 'Admin', 'None', 'Active'])
        ->assertSeeInOrder(['Lee Tech', 'lee@example.com', 'Technical', '2 added · 1 removed', 'Active'])
        ->assertSeeInOrder(['Old Account', 'old@example.com', 'Disabled (cannot log in)', 'None', 'Disabled'])
        ->assertSee(route('users.edit', $lee))
        ->assertSee(route('users.create'))
        ->assertSeeText('Individual permissions can be added or removed on top of the role.');
    // No Edit buttons in the rows, and nothing the list does not need.
    expect($response->getContent())->not->toContain('btn-primary btn-sm')
        ->not->toContain($lee->fresh()->password)->not->toContain('remember-me-token-123');

    // The row's Edit button is now the name; the user's page is where access is changed.
    $this->get(route('users.edit', $lee))->assertOk()->assertSee('action="' . route('users.update', $lee) . '"', false);
});

test('only users.manage opens the users list', function () {
    $this->actingAs(l3User('admin'))->get(route('users.index'))->assertOk()->assertSee(route('users.create'));
    foreach (['staff', 'technical', 'support', 'viewer'] as $role) {
        $this->actingAs(l3User($role))->get(route('users.index'))->assertForbidden();
    }
    $this->actingAs(l3UserWith('viewer', granted: ['users.manage']))->get(route('users.index'))->assertOk()->assertSee(route('users.create'));
    $this->actingAs(l3UserWith('admin', revoked: ['users.manage']))->get(route('users.index'))->assertForbidden();
});

test('user views count for the search and role, and users are searched by name and email', function () {
    $me = l3User('admin', ['name' => 'Dana Admin', 'email' => 'dana@example.com']);
    l3User('technical', ['name' => 'Lee Tech', 'email' => 'lee@example.com']);
    l3User('technical', ['name' => 'Sam Field', 'email' => 'sam@example.com']);
    l3User('disabled', ['name' => 'Old Tech', 'email' => 'old@example.com']);

    $this->actingAs($me);
    $this->get(route('users.index'))->assertViewHas('views', fn ($v) => $v['all'][1] === 4 && $v['active'][1] === 3 && $v['disabled'][1] === 1);
    $this->get(route('users.index', ['q' => 'tech']))->assertViewHas('views', fn ($v) => $v['all'][1] === 2 && $v['active'][1] === 1 && $v['disabled'][1] === 1);
    expect(l3Rows($this->get(route('users.index', ['q' => 'sam@'])), 'users'))->toBe(['Sam Field'])
        ->and(l3Rows($this->get(route('users.index', ['role' => 'technical'])), 'users'))->toBe(['Lee Tech', 'Sam Field'])
        ->and(l3Rows($this->get(route('users.index', ['view' => 'disabled'])), 'users'))->toBe(['Old Tech'])
        ->and(l3Rows($this->get(route('users.index', ['view' => 'active'])), 'users'))->toBe(['Dana Admin', 'Lee Tech', 'Sam Field'])
        // Disabled is a view, not a role to filter by; an unknown role is ignored.
        ->and(l3Rows($this->get(route('users.index', ['role' => 'disabled'])), 'users'))->toHaveCount(4)
        ->and(l3Rows($this->get(route('users.index', ['role' => 'root'])), 'users'))->toHaveCount(4);

    $this->get(route('users.index'))->assertDontSee('<option value="disabled"', false);
    $this->get(route('users.index', ['q' => 'nobody', 'role' => 'support']))->assertOk()
        ->assertSeeText('No users match “nobody” with these filters.')->assertSeeText('Clear filters');
});

test('users sort by name and email, and an unknown sort falls back to name', function () {
    $me = l3User('admin', ['name' => 'Bea', 'email' => 'zed@example.com']);
    l3User('staff', ['name' => 'Ann', 'email' => 'mid@example.com']);
    l3User('staff', ['name' => 'Cal', 'email' => 'abe@example.com']);

    $this->actingAs($me);
    expect(l3Rows($this->get(route('users.index')), 'users'))->toBe(['Ann', 'Bea', 'Cal'])
        ->and(l3Rows($this->get(route('users.index', ['dir' => 'desc'])), 'users'))->toBe(['Cal', 'Bea', 'Ann'])
        ->and(l3Rows($this->get(route('users.index', ['sort' => 'email'])), 'users'))->toBe(['Cal', 'Ann', 'Bea']);

    $this->get(route('users.index', ['sort' => 'password', 'dir' => 'desc']))->assertOk()
        ->assertViewHas('sorting', fn ($s) => $s['column'] === 'name' && $s['dir'] === 'desc');
});

test('the users list shows 25 per page, keeps the query string, and runs the same queries for few and many', function () {
    $me = l3User('admin', ['name' => 'Admin', 'email' => 'admin@example.com']);
    $add = fn (int $n, int $from) => collect(range($from, $from + $n - 1))
        ->each(fn ($i) => l3UserWith('staff', granted: ['backups.view'])->forceFill(['name' => sprintf('Staff %02d', $i)])->save());

    $this->actingAs($me);
    $add(2, 1);
    l3Queries($this, route('users.index'));
    $small = l3Queries($this, route('users.index'));
    $add(24, 3);
    expect(l3Queries($this, route('users.index')))->toBe($small);

    $url = route('users.index', ['q' => 'Staff', 'view' => 'active', 'role' => 'staff', 'sort' => 'name', 'dir' => 'desc']);
    $this->get($url)->assertOk()->assertSeeText('Showing 1–25 of 26')
        ->assertSee(e(route('users.index', ['q' => 'Staff', 'view' => 'active', 'role' => 'staff', 'sort' => 'name', 'dir' => 'desc', 'page' => 2])), false);
    expect(l3Rows($this->get($url . '&page=2'), 'users'))->toBe(['Staff 01']);
});
