<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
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

// A contract with its instalments ([due date, amount]) and payments ([date, amount]).
function l2Contract(Client $client, float $value, array $instalments = [], array $payments = [], array $attributes = []): Contract
{
    $contract = new Contract($attributes + [
        'client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01',
        'start_date' => '2027-01-01', 'value' => $value, 'currency' => 'USD',
    ]);
    $contract->number = Contract::nextNumber();
    $contract->save();
    foreach ($instalments as [$due, $amount]) {
        $contract->instalments()->create(['due_date' => $due, 'amount' => $amount]);
    }
    foreach ($payments as [$paid, $amount]) {
        Payment::create(['client_id' => $client->id, 'contract_id' => $contract->id, 'amount' => $amount, 'currency' => $contract->currency, 'paid_at' => $paid]);
    }

    return $contract;
}

// A quotation with one line of $amount.
function l2Quotation(Client $client, float $amount, array $attributes = []): Quotation
{
    $quotation = new Quotation($attributes + ['client_id' => $client->id, 'status' => 'draft', 'issue_date' => '2027-03-01', 'valid_until' => '2027-03-31', 'currency' => 'USD', 'tax_percent' => 0]);
    $quotation->forceFill(['number' => Quotation::nextNumber()])->save();
    $product = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);
    $quotation->items()->create(['product_id' => $product->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => $amount, 'discount_percent' => 0]);

    return $quotation;
}

function l2QuotationNumbers($response): array
{
    return collect($response->viewData('quotations')->items())->pluck('number')->all();
}

function l2Lead(string $company, array $attributes = []): Lead
{
    $lead = new Lead(array_intersect_key($attributes, array_flip((new Lead)->getFillable())) + ['company_name' => $company]);
    $lead->forceFill(array_diff_key($attributes, array_flip($lead->getFillable())) + ['stage' => 'new'])->save();

    return $lead;
}

function l2LeadNames($response): array
{
    return collect($response->viewData('leads')->items())->pluck('company_name')->all();
}

// Numbers of the records on the page, in order: tickets, or the contracts' rows.
function l2ContractNumbers($response): array
{
    return collect($response->viewData('contracts')->items())->map(fn ($row) => $row['contract']->number)->all();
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

    // The client select shows only for a client a link asked for, even one with no tickets.
    $this->get(route('tickets.index'))->assertDontSee('name="client_id"', false);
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

test('the contracts list shows number and period, client, value and paid, balance, overdue, next due and status', function () {
    $northgate = Client::factory()->create(['name' => 'Northgate Dental']);
    // 12,000 in four instalments; 3,000 paid, so the second one (1 Feb) is overdue and next.
    l2Contract($northgate, 12000, [['2027-01-01', 3000], ['2027-02-01', 3000], ['2027-04-01', 3000], ['2027-07-01', 3000]], [['2027-01-02', 3000]],
        ['start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
    l2Contract(Client::factory()->create(['name' => 'Cedar Pharmacy']), 500, [['2027-06-01', 500]], [], ['status' => 'draft', 'start_date' => '2027-03-01', 'currency' => 'JOD']);
    l2Contract(Client::factory()->create(['name' => 'Harbor Physio']), 900, [['2026-11-01', 900]], [], ['status' => 'cancelled', 'status_reason' => 'Closed', 'start_date' => '2026-10-01']);

    $this->actingAs(l2User('staff'));
    $this->get(route('contracts.index'))->assertOk()
        ->assertSeeText('3 contracts · 2 open')
        ->assertSeeInOrder(['Contract', 'Client', 'Value', 'Balance', 'Overdue', 'Next due', 'Status'])
        // Latest start first.
        ->assertSeeInOrder(['C-2027-0002', 'C-2027-0001', 'C-2027-0003'])
        ->assertSeeText('1 Jan 2027 – 31 Dec 2027')
        ->assertSeeText('1 Mar 2027 – no end date')
        ->assertSeeText('Northgate Dental')
        ->assertSeeText('12,000.00 USD')
        ->assertSeeText('3,000.00 paid')
        ->assertSeeText('9,000.00 USD')
        ->assertSeeText('1 Feb 2027')
        ->assertSeeText('500.00 JOD')
        ->assertSeeText('Draft')
        ->assertSeeText('Cancelled')
        // Totals cover the draft and active ones, per currency: not the cancelled 900.
        ->assertSeeText('Open contract value')
        ->assertSeeText('500.00 JOD · 12,000.00 USD')
        ->assertSeeText('0.00 JOD · 3,000.00 USD')
        ->assertSee(route('contracts.show', Contract::where('value', 12000)->sole()))
        ->assertDontSee('value="DELETE"', false);
});

test('contracts are for commercial.view roles, and New contract only for commercial.edit', function () {
    $contract = l2Contract(Client::factory()->create(), 100);

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs(l2User($role));
        $this->get(route('contracts.index'))->assertOk()->assertSeeText($contract->number)->assertSee(route('contracts.create'))
            ->assertDontSee(route('contracts.edit', $contract));
    }

    $this->actingAs(l2User('staff', ['revoked_permissions' => ['commercial.edit']]));
    $this->get(route('contracts.index'))->assertOk()->assertDontSee(route('contracts.create'));

    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(l2User($role));
        $this->get(route('contracts.index'))->assertForbidden();
    }

    // Edit and Delete are on the contract's own page, for commercial.edit only.
    $this->actingAs(l2User('admin'));
    $this->get(route('contracts.show', $contract))->assertSee(route('contracts.edit', $contract))->assertSeeText('Delete contract');
    $this->actingAs(l2User('staff', ['revoked_permissions' => ['commercial.edit']]));
    $this->get(route('contracts.show', $contract))->assertDontSee(route('contracts.edit', $contract))->assertDontSeeText('Delete contract');
});

test('the contract views are the statuses and Overdue, with counts, and the old status and overdue addresses lead to them', function () {
    $client = Client::factory()->create();
    $late = l2Contract($client, 1000, [['2027-02-01', 1000]]);
    $draft = l2Contract($client, 200, [['2027-06-01', 200]], [], ['status' => 'draft']);
    $done = l2Contract($client, 300, [['2027-01-01', 300]], [['2027-01-01', 300]], ['status' => 'completed']);

    $this->actingAs(l2User('staff'));
    $this->get(route('contracts.index'))->assertOk()
        ->assertViewHas('views', fn ($v) => $v['all'][1] === 3 && $v['overdue'][1] === 1 && $v['active'][1] === 1 && $v['draft'][1] === 1
            && $v['completed'][1] === 1 && $v['cancelled'][1] === 0 && $v['terminated'][1] === 0);

    expect(l2ContractNumbers($this->get(route('contracts.index', ['view' => 'overdue']))))->toBe([$late->number])
        ->and(l2ContractNumbers($this->get(route('contracts.index', ['view' => 'draft']))))->toBe([$draft->number])
        ->and(l2ContractNumbers($this->get(route('contracts.index', ['view' => 'completed']))))->toBe([$done->number]);

    // Totals follow the view: a completed contract is not open, so nothing is totalled.
    $this->get(route('contracts.index', ['view' => 'completed']))->assertViewHas('totals', fn ($t) => $t['value'] === []);

    $this->get(route('contracts.index', ['status' => 'draft', 'q' => 'C-']))->assertRedirect(route('contracts.index', ['q' => 'C-', 'view' => 'draft']));
    $this->get(route('contracts.index', ['overdue' => 1]))->assertRedirect(route('contracts.index', ['view' => 'overdue']));
});

test('contracts are searched by number and client and filtered by client', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $oak = Client::factory()->create(['name' => 'Oakwood Health']);
    $a = l2Contract($cedar, 100);
    $b = l2Contract($oak, 200);
    Client::factory()->create(['name' => 'No Contracts Clinic']);

    $this->actingAs(l2User('staff'));
    expect(l2ContractNumbers($this->get(route('contracts.index', ['q' => 'cedar']))))->toBe([$a->number])
        ->and(l2ContractNumbers($this->get(route('contracts.index', ['q' => $b->number]))))->toBe([$b->number])
        ->and(l2ContractNumbers($this->get(route('contracts.index', ['client_id' => $oak->id]))))->toBe([$b->number])
        // An id that is not one of the choices is ignored.
        ->and(l2ContractNumbers($this->get(route('contracts.index', ['client_id' => 'x']))))->toHaveCount(2);

    // Only clients with contracts are offered.
    $this->get(route('contracts.index'))->assertSeeText('Oakwood Health')->assertDontSeeText('No Contracts Clinic');
    $this->get(route('contracts.index', ['q' => 'nothing']))->assertSeeText('No contracts match “nothing”.')->assertSeeText('Clear filters');
});

test('contracts sort by start, client, value, balance, overdue and next due, and an unknown sort falls back to start', function () {
    $zeta = Client::factory()->create(['name' => 'Zeta Clinic']);
    $alpha = Client::factory()->create(['name' => 'Alpha Lab']);
    // Big: 5,000, 1,000 overdue, next due 1 Feb. Small: 800, nothing due before June. Paid: nothing left.
    $big = l2Contract($zeta, 5000, [['2027-02-01', 1000], ['2027-08-01', 4000]], [], ['start_date' => '2027-01-01']);
    $small = l2Contract($alpha, 800, [['2027-06-01', 800]], [], ['start_date' => '2027-02-01']);
    $paid = l2Contract($alpha, 2000, [['2027-01-01', 2000]], [['2027-01-01', 2000]], ['start_date' => '2026-06-01']);

    $this->actingAs(l2User('staff'));
    $list = fn (array $query = []) => l2ContractNumbers($this->get(route('contracts.index', $query)));

    expect($list())->toBe([$small->number, $big->number, $paid->number])
        ->and($list(['sort' => 'start', 'dir' => 'asc']))->toBe([$paid->number, $big->number, $small->number])
        ->and($list(['sort' => 'client']))->toBe([$small->number, $paid->number, $big->number]) // ties: latest start first
        ->and($list(['sort' => 'value']))->toBe([$big->number, $paid->number, $small->number])
        ->and($list(['sort' => 'balance']))->toBe([$big->number, $small->number, $paid->number])
        ->and($list(['sort' => 'overdue']))->toBe([$big->number, $small->number, $paid->number])
        // Nothing left to pay goes last both ways.
        ->and($list(['sort' => 'next']))->toBe([$big->number, $small->number, $paid->number])
        ->and($list(['sort' => 'next', 'dir' => 'desc']))->toBe([$small->number, $big->number, $paid->number])
        ->and($list(['sort' => 'number', 'dir' => 'up']))->toBe([$small->number, $big->number, $paid->number]);

    $this->get(route('contracts.index', ['sort' => 'overdue']))->assertSee('aria-sort="descending"', false)->assertSeeText('Most overdue first');
});

test('the contracts list shows 25 per page and its page links keep the view, search and sort', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    foreach (range(1, 26) as $i) {
        l2Contract($client, 100 + $i, [], [], ['start_date' => now()->subDays($i)->toDateString()]);
    }

    $this->actingAs(l2User('staff'));
    $query = ['view' => 'active', 'q' => 'Cedar', 'sort' => 'value', 'dir' => 'asc'];
    $first = $this->get(route('contracts.index', $query))->assertOk()->assertSeeText('Showing 1–25 of 26');
    $first->assertSee(e(route('contracts.index', $query + ['page' => 2])), false);
    expect(l2ContractNumbers($this->get(route('contracts.index', $query + ['page' => 2]))))->toBe([Contract::where('value', 126)->value('number')]);
});

test('the contracts list runs the same number of queries for few and for many contracts', function () {
    $add = function (int $n) {
        foreach (range(1, $n) as $i) {
            l2Contract(Client::factory()->create(), 1000, [['2027-02-01', 500], ['2027-06-01', 500]], [['2027-01-15', 200]]);
        }
    };

    $this->actingAs(l2User('admin'));
    $add(2);
    l2Queries($this, route('contracts.index'));
    $small = l2Queries($this, route('contracts.index'));
    $add(10);
    expect(l2Queries($this, route('contracts.index')))->toBe($small);
});

test('the quotations list shows number and issue date, client, valid until, total and status', function () {
    $northgate = Client::factory()->create(['name' => 'Northgate Dental']);
    l2Quotation($northgate, 1200, ['status' => 'sent', 'issue_date' => '2027-03-05', 'valid_until' => '2027-04-04', 'tax_percent' => 10]);
    l2Quotation(Client::factory()->create(['name' => 'Cedar Pharmacy']), 300, ['status' => 'sent', 'issue_date' => '2027-02-01', 'valid_until' => '2027-03-10', 'currency' => 'JOD']);
    l2Quotation($northgate, 900, ['status' => 'accepted', 'issue_date' => '2027-01-10', 'valid_until' => '2027-02-09']);

    $this->actingAs(l2User('staff'));
    $this->get(route('quotations.index'))->assertOk()
        ->assertSeeText('3 quotations · 1 sent · 1 expired')
        ->assertSeeInOrder(['Quotation', 'Client', 'Valid until', 'Total', 'Status'])
        // Latest issued first.
        ->assertSeeInOrder(['Q-2027-0001', 'Q-2027-0002', 'Q-2027-0003'])
        ->assertSeeText('Issued 5 Mar 2027')
        ->assertSeeText('Northgate Dental')
        ->assertSeeText('4 Apr 2027')
        ->assertSeeText('in 20 days')
        ->assertSeeText('5 days ago')
        ->assertSeeText('1,320.00 USD')
        ->assertSeeText('300.00 JOD')
        ->assertSeeText('Sent')
        ->assertSeeText('Expired')
        ->assertSeeText('Accepted')
        ->assertSee(route('quotations.show', Quotation::where('number', 'Q-2027-0001')->sole()))
        ->assertDontSee('value="DELETE"', false);
});

test('quotations are for commercial.view roles, and New quotation only for commercial.edit', function () {
    $quotation = l2Quotation(Client::factory()->create(), 100);

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs(l2User($role));
        $this->get(route('quotations.index'))->assertOk()->assertSeeText($quotation->number)->assertSee(route('quotations.create'))
            ->assertDontSee(route('quotations.edit', $quotation));
    }

    $this->actingAs(l2User('staff', ['revoked_permissions' => ['commercial.edit']]));
    $this->get(route('quotations.index'))->assertOk()->assertDontSee(route('quotations.create'));
    // Its own page has no Edit or Delete for them either.
    $this->get(route('quotations.show', $quotation))->assertOk()->assertDontSeeText('Delete quotation');

    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(l2User($role));
        $this->get(route('quotations.index'))->assertForbidden();
    }

    $this->actingAs(l2User('admin'));
    $this->get(route('quotations.show', $quotation))->assertSeeText('Delete quotation');
});

test('the quotation views follow the status each quotation reads as, with counts, and the old status address leads to them', function () {
    $client = Client::factory()->create();
    $draft = l2Quotation($client, 100, ['status' => 'draft', 'valid_until' => '2027-03-15']); // valid through today
    $sent = l2Quotation($client, 100, ['status' => 'sent', 'valid_until' => null]);
    $expiredDraft = l2Quotation($client, 100, ['status' => 'draft', 'valid_until' => '2027-03-14']);
    $expiredSent = l2Quotation($client, 100, ['status' => 'sent', 'valid_until' => '2027-01-01']);
    $accepted = l2Quotation($client, 100, ['status' => 'accepted', 'valid_until' => '2027-01-01']);
    $rejected = l2Quotation($client, 100, ['status' => 'rejected']);

    $this->actingAs(l2User('staff'));
    $this->get(route('quotations.index'))->assertOk()
        ->assertViewHas('views', fn ($v) => $v['all'][1] === 6 && $v['draft'][1] === 1 && $v['sent'][1] === 1 && $v['expired'][1] === 2
            && $v['accepted'][1] === 1 && $v['rejected'][1] === 1);

    $list = fn (string $view) => l2QuotationNumbers($this->get(route('quotations.index', ['view' => $view])));
    expect($list('draft'))->toBe([$draft->number])
        ->and($list('sent'))->toBe([$sent->number])
        ->and($list('expired'))->toEqualCanonicalizing([$expiredDraft->number, $expiredSent->number])
        ->and($list('accepted'))->toBe([$accepted->number])
        ->and($list('rejected'))->toBe([$rejected->number]);

    // Every row in a view reads as that view.
    foreach (['draft' => 'Draft', 'sent' => 'Sent', 'expired' => 'Expired', 'accepted' => 'Accepted', 'rejected' => 'Rejected'] as $view => $label) {
        $this->get(route('quotations.index', ['view' => $view]))
            ->assertViewHas('quotations', fn ($q) => collect($q->items())->every(fn ($quotation) => $quotation->statusLabel() === $label));
    }

    $this->get(route('quotations.index', ['status' => 'sent']))->assertRedirect(route('quotations.index', ['view' => 'sent']));
});

test('quotations are searched by number and client and filtered by client', function () {
    $cedar = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $oak = Client::factory()->create(['name' => 'Oakwood Health']);
    $a = l2Quotation($cedar, 100);
    $b = l2Quotation($oak, 200);

    $this->actingAs(l2User('staff'));
    expect(l2QuotationNumbers($this->get(route('quotations.index', ['q' => 'cedar']))))->toBe([$a->number])
        ->and(l2QuotationNumbers($this->get(route('quotations.index', ['q' => $b->number]))))->toBe([$b->number])
        ->and(l2QuotationNumbers($this->get(route('quotations.index', ['client_id' => $oak->id]))))->toBe([$b->number])
        ->and(l2QuotationNumbers($this->get(route('quotations.index', ['client_id' => ['x']]))))->toHaveCount(2);

    $this->get(route('quotations.index', ['client_id' => $oak->id]))
        ->assertSee('<option value="' . $oak->id . '" selected>Oakwood Health</option>', false)
        ->assertViewHas('views', fn ($v) => $v['all'][1] === 1);
    $this->get(route('quotations.index', ['q' => 'nothing']))->assertSeeText('No quotations match “nothing”.');
});

test('quotations sort by issue date, client and valid until, and an unknown sort falls back to issue date', function () {
    $zeta = Client::factory()->create(['name' => 'zeta Clinic']);
    $alpha = Client::factory()->create(['name' => 'Alpha Lab']);
    $old = l2Quotation($zeta, 100, ['issue_date' => '2027-01-01', 'valid_until' => '2027-05-01']);
    $mid = l2Quotation($alpha, 100, ['issue_date' => '2027-02-01', 'valid_until' => null]);
    $new = l2Quotation($zeta, 100, ['issue_date' => '2027-03-01', 'valid_until' => '2027-04-01']);

    $this->actingAs(l2User('staff'));
    $list = fn (array $query = []) => l2QuotationNumbers($this->get(route('quotations.index', $query)));

    expect($list())->toBe([$new->number, $mid->number, $old->number])
        ->and($list(['sort' => 'issued', 'dir' => 'asc']))->toBe([$old->number, $mid->number, $new->number])
        // Client names compare without case; ties latest issued first.
        ->and($list(['sort' => 'client']))->toBe([$mid->number, $new->number, $old->number])
        ->and($list(['sort' => 'client', 'dir' => 'desc']))->toBe([$new->number, $old->number, $mid->number])
        // No valid-until date goes last both ways.
        ->and($list(['sort' => 'valid']))->toBe([$new->number, $old->number, $mid->number])
        ->and($list(['sort' => 'valid', 'dir' => 'desc']))->toBe([$old->number, $new->number, $mid->number])
        ->and($list(['sort' => 'total', 'dir' => 'asc; drop']))->toBe([$new->number, $mid->number, $old->number]);
});

test('the quotations list shows 25 per page and its page links keep the view, search and sort', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    foreach (range(1, 26) as $i) {
        l2Quotation($client, 100, ['issue_date' => now()->subDays($i)->toDateString(), 'valid_until' => null]);
    }

    $this->actingAs(l2User('staff'));
    $query = ['view' => 'draft', 'q' => 'Cedar', 'sort' => 'issued', 'dir' => 'asc'];
    $first = $this->get(route('quotations.index', $query))->assertOk()->assertSeeText('Showing 1–25 of 26');
    $first->assertSee(e(route('quotations.index', $query + ['page' => 2])), false);
    expect(l2QuotationNumbers($this->get(route('quotations.index', $query + ['page' => 2]))))->toBe(['Q-2027-0001']);
});

test('the quotations list runs the same number of queries for few and for many quotations', function () {
    $add = function (int $n) {
        foreach (range(1, $n) as $i) {
            l2Quotation(Client::factory()->create(), 100 * $i);
        }
    };

    $this->actingAs(l2User('admin'));
    $add(2);
    l2Queries($this, route('quotations.index'));
    $small = l2Queries($this, route('quotations.index'));
    $add(10);
    expect(l2Queries($this, route('quotations.index')))->toBe($small);
});

test('the leads list shows company and contact, stage, product, expected value, owner and next follow-up', function () {
    $owner = l2User('staff', ['name' => 'Priya Raman']);
    $hmate = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);
    l2Lead('Smile Dental', ['contact_name' => 'Dr. Rana', 'source' => 'Referral', 'product_id' => $hmate->id, 'expected_value' => 3000,
        'owner_user_id' => $owner->id, 'next_follow_up_on' => '2027-03-12', 'stage' => 'negotiation']);
    l2Lead('Pearl Clinic', ['expected_value' => 500, 'currency' => 'EUR', 'next_follow_up_on' => '2027-03-20', 'stage' => 'contacted']);
    l2Lead('Lost Lab', ['expected_value' => 900, 'stage' => 'lost']);

    $this->actingAs(l2User('staff'));
    $this->get(route('leads.index'))->assertOk()
        ->assertSeeText('2 open leads · 1 follow-up due · 500.00 EUR · 3,000.00 USD expected')
        ->assertSeeInOrder(['Lead', 'Stage', 'Interested in', 'Expected value', 'Owner', 'Next follow-up'])
        // Soonest follow-up first; closed leads only in their own view.
        ->assertSeeInOrder(['Smile Dental', 'Pearl Clinic'])
        ->assertDontSeeText('Lost Lab')
        ->assertSeeText('Dr. Rana · Referral')
        ->assertSeeText('Negotiation')
        ->assertSeeText('H-Mate')
        ->assertSeeText('3,000.00 USD')
        ->assertSeeText('Priya Raman')
        ->assertSeeText('12 Mar 2027')
        ->assertSeeText('3 days ago')
        ->assertSeeText('in 5 days')
        ->assertSee(route('leads.show', Lead::where('company_name', 'Smile Dental')->sole()));

    // The expected value follows the view.
    $this->get(route('leads.index', ['view' => 'lost']))->assertSeeText('Lost: 900.00 USD expected')->assertSeeText('Lost Lab');
});

test('leads are for leads.view roles, and Add lead only for leads.edit', function () {
    l2Lead('Smile Dental');

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs(l2User($role));
        $this->get(route('leads.index'))->assertOk()->assertSeeText('Smile Dental')->assertSee(route('leads.create'));
    }

    $this->actingAs(l2User('staff', ['revoked_permissions' => ['leads.edit']]));
    $this->get(route('leads.index'))->assertOk()->assertDontSee(route('leads.create'));

    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(l2User($role));
        $this->get(route('leads.index'))->assertForbidden();
    }
});

test('the lead views are Open, Follow-up due and each stage, with counts, and the old stage address leads to them', function () {
    l2Lead('New One');
    l2Lead('Due One', ['stage' => 'contacted', 'next_follow_up_on' => '2027-03-15']);
    l2Lead('Later One', ['stage' => 'negotiation', 'next_follow_up_on' => '2027-04-01']);
    l2Lead('Won One', ['stage' => 'won', 'next_follow_up_on' => '2027-03-01']); // closed: never due
    l2Lead('Lost One', ['stage' => 'lost']);

    $this->actingAs(l2User('staff'));
    $this->get(route('leads.index'))->assertOk()
        ->assertViewHas('views', fn ($v) => $v['open'][1] === 3 && $v['due'][1] === 1 && $v['new'][1] === 1 && $v['contacted'][1] === 1
            && $v['negotiation'][1] === 1 && $v['follow_up'][1] === 0 && $v['won'][1] === 1 && $v['lost'][1] === 1);

    $list = fn (array $query) => l2LeadNames($this->get(route('leads.index', $query)));
    expect($list([]))->toEqualCanonicalizing(['New One', 'Due One', 'Later One'])
        ->and($list(['view' => 'due']))->toBe(['Due One'])
        ->and($list(['view' => 'won']))->toBe(['Won One'])
        ->and($list(['view' => 'follow_up']))->toBe([])
        ->and($list(['view' => 'nonsense']))->toHaveCount(3);

    $this->get(route('leads.index', ['view' => 'follow_up']))->assertSeeText('No leads at Follow-up.');
    $this->get(route('leads.index', ['stage' => 'due', 'q' => 'One']))->assertRedirect(route('leads.index', ['q' => 'One', 'view' => 'due']));
});

test('leads are searched by company, contact, email and phone and filtered by owner and source', function () {
    $priya = l2User('staff', ['name' => 'Priya Raman']);
    l2Lead('Smile Dental', ['contact_name' => 'Dr. Rana', 'email' => 'rana@example.com', 'phone' => '0790000001', 'owner_user_id' => $priya->id, 'source' => 'Referral']);
    l2Lead('Pearl Clinic', ['source' => 'Website']);
    l2Lead('Oak Lab');

    $this->actingAs(l2User('staff'));
    $list = fn (array $query) => l2LeadNames($this->get(route('leads.index', $query)));
    expect($list(['q' => 'smile']))->toBe(['Smile Dental'])
        ->and($list(['q' => 'Rana']))->toBe(['Smile Dental'])
        ->and($list(['q' => 'rana@example']))->toBe(['Smile Dental'])
        ->and($list(['q' => '0790000001']))->toBe(['Smile Dental'])
        ->and($list(['owner' => $priya->id]))->toBe(['Smile Dental'])
        ->and($list(['source' => 'Website']))->toBe(['Pearl Clinic'])
        ->and($list(['source' => 'Nowhere']))->toHaveCount(3);

    $this->get(route('leads.index', ['owner' => $priya->id, 'source' => 'Referral']))
        ->assertSee('<option value="' . $priya->id . '" selected>Priya Raman</option>', false)
        ->assertSee('<option value="Referral" selected>Referral</option>', false)
        ->assertViewHas('views', fn ($v) => $v['open'][1] === 1);
    $this->get(route('leads.index', ['q' => 'nothing']))->assertSeeText('No leads match “nothing” in this view.')->assertSeeText('Clear filters');
});

test('leads sort by next follow-up, company and expected value, and an unknown sort falls back to next follow-up', function () {
    l2Lead('beta Clinic', ['next_follow_up_on' => '2027-03-20', 'expected_value' => 100]);
    l2Lead('Alpha Lab', ['next_follow_up_on' => null, 'expected_value' => 900]);
    l2Lead('Gamma Dental', ['next_follow_up_on' => '2027-03-16', 'expected_value' => null]);

    $this->actingAs(l2User('staff'));
    $list = fn (array $query = []) => l2LeadNames($this->get(route('leads.index', $query)));

    expect($list())->toBe(['Gamma Dental', 'beta Clinic', 'Alpha Lab'])
        ->and($list(['sort' => 'followup', 'dir' => 'desc']))->toBe(['beta Clinic', 'Gamma Dental', 'Alpha Lab'])
        ->and($list(['sort' => 'company']))->toBe(['Alpha Lab', 'beta Clinic', 'Gamma Dental'])
        ->and($list(['sort' => 'value']))->toBe(['Alpha Lab', 'beta Clinic', 'Gamma Dental'])
        ->and($list(['sort' => 'value', 'dir' => 'asc']))->toBe(['beta Clinic', 'Alpha Lab', 'Gamma Dental'])
        ->and($list(['sort' => 'id desc, (select 1)', 'dir' => 'asc']))->toBe(['Gamma Dental', 'beta Clinic', 'Alpha Lab']);
});

test('the leads list shows 25 per page and its page links keep the view, search and sort', function () {
    foreach (range(1, 26) as $i) {
        l2Lead(sprintf('Clinic %02d', $i), ['next_follow_up_on' => now()->addDays($i)->toDateString()]);
    }

    $this->actingAs(l2User('staff'));
    $query = ['view' => 'new', 'q' => 'Clinic', 'sort' => 'company', 'dir' => 'desc'];
    $first = $this->get(route('leads.index', $query))->assertOk()->assertSeeText('Showing 1–25 of 26');
    $first->assertSee(e(route('leads.index', $query + ['page' => 2])), false);
    expect(l2LeadNames($this->get(route('leads.index', $query + ['page' => 2]))))->toBe(['Clinic 01']);
});

test('the leads list runs the same number of queries for few and for many leads', function () {
    $hmate = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);
    $add = function (int $n) use ($hmate) {
        foreach (range(1, $n) as $i) {
            l2Lead('Lead ' . uniqid(), ['product_id' => $hmate->id, 'owner_user_id' => l2User('staff')->id, 'expected_value' => 100, 'source' => 'Referral', 'next_follow_up_on' => '2027-03-20']);
        }
    };

    $this->actingAs(l2User('admin'));
    $add(2);
    l2Queries($this, route('leads.index'));
    $small = l2Queries($this, route('leads.index'));
    $add(10);
    expect(l2Queries($this, route('leads.index')))->toBe($small);
});
