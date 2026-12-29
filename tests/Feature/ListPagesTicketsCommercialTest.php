<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// The tickets, contracts, quotations and leads lists. Today is Monday 15 March 2027, 10:00.
beforeEach(function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
    \App\Support\Settings::put(['currency' => 'USD']);
});

afterEach(fn () => Carbon::setTestNow());

function l2User(string $role, array $attributes = []): User
{
    return User::factory()->role($role)->create($attributes);
}

function l2Ticket(Client $client, array $attributes = []): Ticket
{
    $ticket = new Ticket(['client_id' => $client->id, 'source' => 'manual', 'subject' => 'Printer', 'priority' => 'medium', 'status' => 'new']);
    $ticket->forceFill($attributes + ['number' => Ticket::nextNumber(), 'created_at' => now()->subHour(), 'last_activity_at' => now()->subHour()])->save();

    return $ticket;
}

// Numbers of the tickets on the page, in order.
function l2Numbers($response): array
{
    return collect($response->viewData('tickets')->items())->pluck('number')->all();
}

// How many queries one request to $url runs.
function l2Queries($test, string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $test->get($url)->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

test('the tickets list shows subject and number, client, priority, status with its flags, assigned, received and last activity', function () {
    $lakeside = Client::factory()->create(['name' => 'Lakeside Lab']);
    $northgate = Client::factory()->create(['name' => 'Northgate Dental']);
    $westside = Branch::create(['client_id' => $northgate->id, 'name' => 'Westside']);
    $lee = l2User('support', ['name' => 'Lee Navarro']);

    // Critical, 9 hours old, never answered: past both targets.
    l2Ticket($lakeside, ['subject' => 'Cannot log in after a power cut', 'priority' => 'critical', 'created_at' => '2027-03-15 01:00:00', 'last_activity_at' => '2027-03-15 09:00:00']);
    // High, escalated, answered but past the 24-hour resolution target.
    l2Ticket($northgate, ['subject' => 'Reminder SMS not sent', 'priority' => 'high', 'status' => 'in_progress', 'branch_id' => $westside->id,
        'assigned_user_id' => $lee->id, 'department' => 'Technical', 'escalated_at' => '2027-03-14 12:00:00',
        'created_at' => '2027-03-13 09:20:00', 'first_response_at' => '2027-03-13 10:00:00', 'last_activity_at' => '2027-03-14 09:00:00']);
    // Low and recent: within its targets.
    l2Ticket($northgate, ['subject' => 'Add a user role', 'priority' => 'low', 'status' => 'pending_customer', 'assigned_user_id' => $lee->id,
        'created_at' => '2027-03-15 08:00:00', 'first_response_at' => '2027-03-15 08:30:00']);

    $this->actingAs(l2User('admin'));
    $this->get(route('tickets.index'))->assertOk()
        ->assertSeeText('3 open · 2 past target · 1 unassigned')
        ->assertSeeInOrder(['Ticket', 'Client', 'Priority', 'Status', 'Assigned', 'Received', 'Last activity'])
        // Most urgent first, then the longest waiting.
        ->assertSeeInOrder(['Cannot log in after a power cut', 'Reminder SMS not sent', 'Add a user role'])
        ->assertSeeText('Lakeside Lab')
        ->assertSeeText('Westside')
        ->assertSeeText('Critical')
        ->assertSeeText('Past target')
        ->assertSeeText('Escalated · past target')
        ->assertSeeText('In Progress')
        ->assertSeeText('Pending Customer')
        ->assertSeeText('Unassigned')
        ->assertSeeText('Lee Navarro')
        ->assertSeeText('Technical')
        ->assertSeeText('15 Mar 01:00')
        ->assertSeeText('1 hour ago')
        ->assertSee(route('tickets.show', Ticket::where('priority', 'critical')->sole()))
        // No Edit or Delete in the rows.
        ->assertDontSee('value="DELETE"', false);
});

test('tickets are for tickets.view roles, and Log a ticket only for tickets.edit', function () {
    l2Ticket(Client::factory()->create(), ['subject' => 'Visible ticket']);

    foreach (['admin', 'technical', 'support'] as $role) {
        $this->actingAs(l2User($role));
        $this->get(route('tickets.index'))->assertOk()->assertSeeText('Visible ticket')->assertSee(route('tickets.create'));
    }

    // Staff may read tickets but not log or work them.
    $this->actingAs(l2User('staff'));
    $this->get(route('tickets.index'))->assertOk()->assertSeeText('Visible ticket')->assertDontSee(route('tickets.create'));

    $this->actingAs(l2User('viewer'));
    $this->get(route('tickets.index'))->assertForbidden();
});

test('the ticket views keep their old meaning and addresses, with counts for the current filters', function () {
    $client = Client::factory()->create();
    $me = l2User('support');
    $mine = l2Ticket($client, ['subject' => 'Mine', 'assigned_user_id' => $me->id]);
    $escalated = l2Ticket($client, ['subject' => 'Hot', 'escalated_at' => now()]);
    $closed = l2Ticket($client, ['subject' => 'Done', 'status' => 'closed', 'escalated_at' => now(), 'assigned_user_id' => $me->id]);
    $low = l2Ticket($client, ['subject' => 'Later', 'priority' => 'low']);

    $this->actingAs($me);
    $page = $this->get(route('tickets.index'))->assertOk()
        ->assertViewHas('views', fn ($v) => $v['open'][1] === 3 && $v['mine'][1] === 1 && $v['escalated'][1] === 1 && $v['all'][1] === null)
        ->assertViewHas('view', 'open');
    expect(l2Numbers($page))->toEqualCanonicalizing([$mine->number, $escalated->number, $low->number]);

    expect(l2Numbers($this->get(route('tickets.index', ['view' => 'open']))))->toHaveCount(3)
        ->and(l2Numbers($this->get(route('tickets.index', ['view' => 'mine']))))->toBe([$mine->number])
        ->and(l2Numbers($this->get(route('tickets.index', ['view' => 'escalated']))))->toBe([$escalated->number])
        ->and(l2Numbers($this->get(route('tickets.index', ['view' => 'all']))))->toContain($closed->number)->toHaveCount(4)
        // An unknown view is the default one.
        ->and(l2Numbers($this->get(route('tickets.index', ['view' => 'nonsense']))))->toHaveCount(3);

    // The counts follow the filters.
    $this->get(route('tickets.index', ['priority' => 'low']))
        ->assertViewHas('views', fn ($v) => $v['open'][1] === 1 && $v['mine'][1] === 0 && $v['escalated'][1] === 0);

    // The view links keep the filters and drop the page.
    $this->get(route('tickets.index', ['priority' => 'low', 'page' => 2]))
        ->assertSee(e(route('tickets.index', ['priority' => 'low', 'view' => 'mine'])), false);
});

test('tickets are searched by number, subject, client and H-Mate reference', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $other = Client::factory()->create(['name' => 'Oakwood Health']);
    $a = l2Ticket($cedar, ['subject' => 'Label printer']);
    $b = l2Ticket($other, ['subject' => 'Backup failed', 'external_id' => 'HM-7788']);

    $this->actingAs(l2User('support'));
    expect(l2Numbers($this->get(route('tickets.index', ['q' => 'Cedar']))))->toBe([$a->number])
        ->and(l2Numbers($this->get(route('tickets.index', ['q' => 'backup']))))->toBe([$b->number])
        ->and(l2Numbers($this->get(route('tickets.index', ['q' => 'HM-7788']))))->toBe([$b->number])
        ->and(l2Numbers($this->get(route('tickets.index', ['q' => $a->number]))))->toBe([$a->number]);

    $this->get(route('tickets.index', ['q' => 'nothing like this']))->assertOk()
        ->assertSeeText('No tickets match “nothing like this” in this view.')
        ->assertSeeText('Clear filters');
});

test('tickets filter by status, priority, assigned, client and department', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $oak = Client::factory()->create(['name' => 'Oakwood Health']);
    $lee = l2User('support', ['name' => 'Lee Navarro']);
    $new = l2Ticket($cedar, ['priority' => 'high']);
    $progress = l2Ticket($oak, ['status' => 'in_progress', 'assigned_user_id' => $lee->id, 'department' => 'Accounts']);
    $resolved = l2Ticket($oak, ['status' => 'resolved', 'assigned_user_id' => $lee->id]);

    $this->actingAs(l2User('support'));
    $list = fn (array $query) => l2Numbers($this->get(route('tickets.index', $query)));

    expect($list(['status' => 'in_progress']))->toBe([$progress->number])
        ->and($list(['view' => 'all', 'status' => 'resolved']))->toBe([$resolved->number])
        ->and($list(['priority' => 'high']))->toBe([$new->number])
        ->and($list(['assigned' => 'none']))->toBe([$new->number])
        ->and($list(['assigned' => $lee->id]))->toBe([$progress->number])
        ->and($list(['client_id' => $cedar->id]))->toBe([$new->number])
        ->and($list(['department' => 'Accounts']))->toBe([$progress->number])
        // A value that is not one of the choices is ignored.
        ->and($list(['status' => 'bogus', 'priority' => 'urgent']))->toHaveCount(2);

    // The selects show the filter, the open statuses their counts; the department survives a new search.
    $this->get(route('tickets.index', ['client_id' => $oak->id, 'assigned' => 'none', 'department' => 'Accounts']))
        ->assertSee('<option value="' . $oak->id . '" selected>Oakwood Health</option>', false)
        ->assertSee('<option value="none" selected>Unassigned</option>', false)
        ->assertSeeText('In Progress (1)')
        ->assertDontSeeText('Resolved (')
        ->assertSee('<input type="hidden" name="department" value="Accounts">', false);

    // The client page's "All tickets" link names a client; it shows in the filter even with no open tickets.
    $quiet = Client::factory()->create(['name' => 'Quiet Clinic']);
    $this->get(route('tickets.index', ['view' => 'all', 'client_id' => $quiet->id]))->assertOk()
        ->assertSee('<option value="' . $quiet->id . '" selected>Quiet Clinic</option>', false)
        ->assertViewHas('tickets', fn ($t) => $t->total() === 0);
});

test('tickets sort by priority, received and last activity, and an unknown sort falls back to priority', function () {
    $client = Client::factory()->create();
    $oldLow = l2Ticket($client, ['priority' => 'low', 'created_at' => '2027-03-10 09:00:00', 'last_activity_at' => '2027-03-15 09:00:00']);
    $newCritical = l2Ticket($client, ['priority' => 'critical', 'created_at' => '2027-03-15 09:30:00', 'last_activity_at' => '2027-03-15 09:30:00']);
    $oldHigh = l2Ticket($client, ['priority' => 'high', 'created_at' => '2027-03-12 09:00:00', 'last_activity_at' => null]);
    $newHigh = l2Ticket($client, ['priority' => 'high', 'created_at' => '2027-03-14 09:00:00', 'last_activity_at' => '2027-03-14 09:00:00']);

    $this->actingAs(l2User('support'));
    $list = fn (array $query = []) => l2Numbers($this->get(route('tickets.index', $query)));

    $urgent = [$newCritical->number, $oldHigh->number, $newHigh->number, $oldLow->number];
    expect($list())->toBe($urgent)
        ->and($list(['sort' => 'priority', 'dir' => 'asc']))->toBe([$oldLow->number, $oldHigh->number, $newHigh->number, $newCritical->number])
        ->and($list(['sort' => 'received']))->toBe([$oldLow->number, $oldHigh->number, $newHigh->number, $newCritical->number])
        ->and($list(['sort' => 'received', 'dir' => 'desc']))->toBe([$newCritical->number, $newHigh->number, $oldHigh->number, $oldLow->number])
        // No activity goes last both ways.
        ->and($list(['sort' => 'activity']))->toBe([$newCritical->number, $oldLow->number, $newHigh->number, $oldHigh->number])
        ->and($list(['sort' => 'activity', 'dir' => 'asc']))->toBe([$newHigh->number, $oldLow->number, $newCritical->number, $oldHigh->number])
        ->and($list(['sort' => 'subject; drop table tickets', 'dir' => 'sideways']))->toBe($urgent);

    $this->get(route('tickets.index', ['sort' => 'activity']))
        ->assertSee('aria-sort="descending"', false)
        ->assertSeeText('Latest activity first');
});

test('the tickets list shows 25 per page and its page links keep the view, filters and sort', function () {
    $client = Client::factory()->create();
    foreach (range(1, 26) as $i) {
        l2Ticket($client, ['priority' => 'medium', 'created_at' => now()->subMinutes(100 - $i)]);
    }

    $this->actingAs(l2User('support'));
    $query = ['view' => 'all', 'priority' => 'medium', 'sort' => 'received', 'dir' => 'desc'];
    $first = $this->get(route('tickets.index', $query))->assertOk()->assertSeeText('Showing 1–25 of 26');
    expect(l2Numbers($first))->toHaveCount(25);
    $first->assertSee(e(route('tickets.index', $query + ['page' => 2])), false);

    $second = $this->get(route('tickets.index', $query + ['page' => 2]))->assertOk()->assertSeeText('Showing 26–26 of 26');
    expect(l2Numbers($second))->toBe([Ticket::orderBy('created_at')->first()->number]);
});

test('the tickets list runs the same number of queries for few and for many tickets', function () {
    $add = function (int $n) {
        foreach (range(1, $n) as $i) {
            $client = Client::factory()->create();
            $branch = Branch::create(['client_id' => $client->id, 'name' => 'Branch']);
            l2Ticket($client, ['branch_id' => $branch->id, 'assigned_user_id' => l2User('support')->id, 'created_at' => now()->subDays(2)]);
        }
    };

    $this->actingAs(l2User('admin'));
    $add(2);
    l2Queries($this, route('tickets.index'));
    $small = l2Queries($this, route('tickets.index'));
    $add(10);
    expect(l2Queries($this, route('tickets.index')))->toBe($small);
});
