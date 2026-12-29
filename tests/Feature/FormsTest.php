<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;

// Today is Monday 15 March 2027 in every test here.
beforeEach(function () {
    Carbon::setTestNow('2027-03-15 10:00:00');
    \App\Support\Settings::put(['currency' => 'USD']);
    $this->hmate = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);
    $this->plus = SubscriptionPlan::create(['product_id' => $this->hmate->id, 'name' => 'PLUS', 'price' => 499]);
});

afterEach(fn () => Carbon::setTestNow());

function formsUser(string $role): User
{
    return User::factory()->role($role)->create();
}

function formsXpath($response, string $query): DOMNodeList
{
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());

    return (new DOMXPath($dom))->query($query);
}

// Every link in the error summary goes to an element on the page.
function formsSummaryTargets($response): array
{
    $targets = collect(formsXpath($response, "//div[@role='alert']//a[starts-with(@href, '#')]"))
        ->map(fn ($a) => substr($a->getAttribute('href'), 1))->all();
    foreach ($targets as $id) {
        expect(formsXpath($response, "//*[@id='{$id}']")->length)->toBe(1, "#{$id} is not on the page");
    }

    return $targets;
}

test('Add license for a client: a client error links to the fixed client name', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $this->actingAs(formsUser('staff'));
    $from = route('clients.licenses.create', $client);

    $this->from($from)->post(route('licenses.store'), [
        'client_id' => $client->id + 100, 'product_id' => $this->hmate->id, 'term' => 'monthly',
    ])->assertRedirect($from)->assertSessionHasErrors('client_id');

    $page = $this->get($from)->assertOk()->assertSeeText('The license was not saved.');
    expect(formsSummaryTargets($page))->toBe(['client_id'])
        ->and(formsXpath($page, "//p[@id='client_id']")->item(0)->textContent)->toBe('Cedar Pharmacy')
        ->and(formsXpath($page, "//p[@id='client_id']")->item(0)->getAttribute('tabindex'))->toBe('-1')
        ->and(formsXpath($page, "//p[@id='client_id']")->item(0)->getAttribute('aria-describedby'))->toBe('client_id-error')
        ->and(formsXpath($page, "//*[@id='client_id-error']")->length)->toBe(1)
        // The hidden input still sends the client.
        ->and(formsXpath($page, "//input[@type='hidden'][@name='client_id']")->item(0)->getAttribute('value'))->toBe((string) $client->id);
});

test('license validation messages name the field as the form does', function () {
    $client = Client::factory()->create();
    $license = \App\Models\ClientProductSubscription::factory()->for($client)->create(['subscription_plan_id' => null]);
    $other = Product::create(['code' => 'HR', 'name' => 'HR', 'is_active' => true]);
    $otherBranch = Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'Elsewhere']);
    $this->actingAs(formsUser('staff'));

    $this->post(route('licenses.store'), ['term' => 'monthly'])->assertSessionHasErrors([
        'client_id' => 'The client field is required.',
        'product_id' => 'The product field is required.',
    ]);
    $this->post(route('licenses.store'), [
        'client_id' => $client->id, 'product_id' => $other->id, 'term' => 'monthly', 'branch_id' => $otherBranch->id,
        'subscription_plan_id' => $this->plus->id, 'start_date' => '2027-02-01', 'end_date' => '2027-01-01',
    ])->assertSessionHasErrors([
        'branch_id' => 'The selected branch is invalid.',
        'subscription_plan_id' => 'The selected plan is invalid.',
        'end_date' => 'The end date field must be a date after or equal to start date.',
    ]);
    $this->put(route('licenses.update', $license), ['client_id' => '', 'product_id' => $this->hmate->id])
        ->assertSessionHasErrors(['client_id' => 'The client field is required.']);
});

test('Add client and Edit client use the form pattern and only clients.edit opens them', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy', 'location' => 'Winnipeg']);

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs(formsUser($role));
        $page = $this->get(route('clients.create'))->assertOk()->assertSeeInOrder(['Add client', 'Client details', 'Name', 'Location', 'Cancel', 'Save client']);
        expect(formsXpath($page, "//form[@action='" . route('clients.store') . "']//input[@id='name'][@name='name'][@required]")->length)->toBe(1)
            ->and(formsXpath($page, "//form[@action='" . route('clients.store') . "']//input[@id='location'][@name='location'][@required]")->length)->toBe(1)
            ->and(formsXpath($page, "//label[@for='location']/span[.='optional']")->length)->toBe(0);

        $page = $this->get(route('clients.edit', $client))->assertOk()->assertSeeInOrder(['Edit client', 'Client details', 'Name', 'Location', 'optional', 'Save changes']);
        expect(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('value'))->toBe('Cedar Pharmacy')
            ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Winnipeg')
            ->and(formsXpath($page, "//form[.//input[@name='_method'][@value='PUT']]")->item(0)->getAttribute('action'))->toBe(route('clients.update', $client));
    }

    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(formsUser($role));
        $this->get(route('clients.create'))->assertForbidden();
        $this->get(route('clients.edit', $client))->assertForbidden();
    }
});

test('a refused client save keeps what was typed, marks the field and links to it from the summary', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy', 'location' => 'Winnipeg']);
    $this->actingAs(formsUser('staff'));

    $this->from(route('clients.create'))->post(route('clients.store'), ['name' => '', 'location' => 'Brandon <b>'])
        ->assertRedirect(route('clients.create'))->assertSessionHasErrors(['name' => 'The name field is required.']);
    $page = $this->get(route('clients.create'))->assertOk()
        ->assertSeeText('The client was not saved.')->assertSee('id="name-error"', false)->assertDontSee('Brandon <b>', false);
    expect(formsSummaryTargets($page))->toBe(['name'])
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-describedby'))->toBe('name-error')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Brandon <b>')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->hasAttribute('aria-invalid'))->toBeFalse();

    $this->from(route('clients.edit', $client))->put(route('clients.update', $client), ['name' => str_repeat('x', 256), 'location' => 'Selkirk'])
        ->assertRedirect(route('clients.edit', $client))->assertSessionHasErrors('name');
    $page = $this->get(route('clients.edit', $client))->assertOk()->assertSeeText('The client was not saved.');
    expect(formsSummaryTargets($page))->toBe(['name'])
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Selkirk');
    expect($client->fresh()->location)->toBe('Winnipeg');

    // Database fields read as words in messages.
    $this->post(route('clients.store'), ['name' => 'Lakeside', 'location' => 'Gimli', 'db_port' => 'abc'])
        ->assertSessionHasErrors(['db_port' => 'The database port field must be a number.']);

    // A valid save still goes where it did.
    $this->post(route('clients.store'), ['name' => 'Lakeside', 'location' => 'Gimli'])->assertRedirect(route('clients.index'));
    $this->put(route('clients.update', $client), ['name' => 'Cedar Pharmacy West', 'location' => 'Selkirk'])->assertRedirect(route('clients.index'));
    expect($client->fresh()->only('name', 'location'))->toBe(['name' => 'Cedar Pharmacy West', 'location' => 'Selkirk']);
});

test('the branch forms use the form pattern; database fields only for credentials.edit', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North', 'location' => 'Selkirk', 'db_host' => 'branch-host-marker', 'db_name' => 'branch-db-marker', 'db_password' => 'branch-secret-marker']);

    // Admin: clients.edit and credentials.edit.
    $this->actingAs(formsUser('admin'));
    $page = $this->get(route('branches.create', $client))->assertOk()
        ->assertSeeInOrder(['Add branch', 'Subscription tab', 'Branch details', 'Name', 'Location', 'optional', 'Database', 'Database name', 'Database host', 'Save branch']);
    expect(formsXpath($page, "//input[@id='db_name'][@name='db_name'][@required]")->length)->toBe(1)
        ->and(formsXpath($page, "//input[@id='db_host'][@name='db_host'][@required]")->length)->toBe(1)
        ->and(formsXpath($page, "//input[@id='name'][@required]")->length)->toBe(1)
        ->and(formsXpath($page, "//input[@id='location'][@required]")->length)->toBe(0);
    $page = $this->get(route('branches.edit', [$client, $branch]))->assertOk()
        ->assertSeeInOrder(['Edit branch', 'Branch details', 'Database', 'Database host', 'Save changes'])
        ->assertDontSee('branch-secret-marker')->assertDontSee('branch-db-marker');
    expect(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('value'))->toBe('North')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Selkirk')
        ->and(formsXpath($page, "//input[@id='db_host']")->item(0)->getAttribute('value'))->toBe('branch-host-marker')
        ->and(formsXpath($page, "//input[@name='db_password' or @name='db_username' or @name='db_port' or @name='db_name']")->length)->toBe(0);

    // Staff edit branches but not database details.
    $this->actingAs(formsUser('staff'));
    foreach ([route('branches.create', $client), route('branches.edit', [$client, $branch])] as $url) {
        $page = $this->get($url)->assertOk()->assertSee('Branch details')->assertDontSee('Database host')->assertDontSee('branch-host-marker');
        expect(formsXpath($page, "//input[starts-with(@name, 'db_')]")->length)->toBe(0);
    }

    // Technical may change database details but not branches; support and viewers neither.
    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(formsUser($role));
        $this->get(route('branches.create', $client))->assertForbidden();
        $this->get(route('branches.edit', [$client, $branch]))->assertForbidden();
    }
});

test('a refused branch save keeps what was typed and links to the field; a valid one saves as before', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North', 'location' => 'Selkirk', 'db_host' => 'old-host']);
    $this->actingAs(formsUser('admin'));

    $create = route('branches.create', $client);
    $this->from($create)->post(route('branches.store', $client), ['name' => '', 'location' => 'Gimli', 'db_name' => 'gimli_db', 'db_host' => 'db.example.com'])
        ->assertRedirect($create)->assertSessionHasErrors(['name' => 'The name field is required.']);
    $page = $this->get($create)->assertOk()->assertSeeText('The branch was not saved.');
    expect(formsSummaryTargets($page))->toBe(['name'])
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Gimli')
        ->and(formsXpath($page, "//input[@id='db_name']")->item(0)->getAttribute('value'))->toBe('gimli_db')
        ->and(formsXpath($page, "//input[@id='db_host']")->item(0)->getAttribute('value'))->toBe('db.example.com');

    $edit = route('branches.edit', [$client, $branch]);
    $this->from($edit)->put(route('branches.update', [$client, $branch]), ['name' => '', 'location' => 'Teulon', 'db_host' => 'typed-host'])
        ->assertRedirect($edit)->assertSessionHasErrors('name');
    $page = $this->get($edit)->assertOk()->assertSeeText('The branch was not saved.');
    expect(formsSummaryTargets($page))->toBe(['name'])
        ->and(formsXpath($page, "//input[@id='name']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='location']")->item(0)->getAttribute('value'))->toBe('Teulon')
        ->and(formsXpath($page, "//input[@id='db_host']")->item(0)->getAttribute('value'))->toBe('typed-host');
    expect($branch->fresh()->db_host)->toBe('old-host');

    // Database fields read as words in messages.
    $this->put(route('branches.update', [$client, $branch]), ['name' => 'North', 'db_port' => ['x']])
        ->assertSessionHasErrors(['db_port' => 'The database port field must be a string.']);
    $this->post(route('branches.store', $client), ['name' => 'East', 'db_host' => ['x']])
        ->assertSessionHasErrors(['db_host' => 'The database host field must be a string.']);

    $this->post(route('branches.store', $client), ['name' => 'Gimli', 'location' => 'Gimli', 'db_name' => 'gimli_db', 'db_host' => 'db.example.com'])
        ->assertRedirect(route('clients.show', [$client, 'tab' => 'branches']));
    expect($client->branches()->where('name', 'Gimli')->sole()->only('location', 'db_name', 'db_host'))
        ->toBe(['location' => 'Gimli', 'db_name' => 'gimli_db', 'db_host' => 'db.example.com']);
    $this->put(route('branches.update', [$client, $branch]), ['name' => 'North Road', 'location' => '', 'db_host' => 'new-host'])
        ->assertRedirect(route('branches.index', $client));
    expect($branch->fresh()->only('name', 'location', 'db_host'))->toBe(['name' => 'North Road', 'location' => null, 'db_host' => 'new-host']);
});

// Branch names on the branches list, in order.
function formsBranchNames($response): array
{
    return collect($response->viewData('branches')->items())->map(fn ($row) => $row['branch']->name)->all();
}

test('the branches list is a table; Add branch for clients.edit, Database for credentials.view, no row actions', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $north = Branch::create(['client_id' => $client->id, 'name' => 'North', 'location' => 'Selkirk', 'db_host' => 'branch-host-marker', 'db_name' => 'branch-db-marker']);
    $south = Branch::create(['client_id' => $client->id, 'name' => 'South']);
    Branch::create(['client_id' => Client::factory()->create()->id, 'name' => 'Not this client']);
    \App\Models\ClientProductSubscription::factory()->for($client)->create([
        'branch_id' => $north->id, 'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->plus->id,
        'term' => 'annual', 'price' => 5988, 'status' => 'active', 'start_date' => '2026-04-01', 'end_date' => '2027-04-01',
    ]);

    $expect = [
        'admin' => ['add' => true, 'database' => true],
        'staff' => ['add' => true, 'database' => false],
        'technical' => ['add' => false, 'database' => true],
        'support' => ['add' => false, 'database' => false],
        'viewer' => ['add' => false, 'database' => false],
    ];
    foreach ($expect as $role => $can) {
        $this->actingAs(formsUser($role));
        $page = $this->get(route('branches.index', $client))->assertOk()
            ->assertSeeText('2 branches of Cedar Pharmacy')
            ->assertSeeInOrder(['Branch', 'License', 'Ends', 'Price per term', 'Status'])
            ->assertDontSee('Not this client')
            ->assertDontSee(route('branches.edit', [$client, $north]))
            ->assertDontSee('value="DELETE"', false);
        expect(formsBranchNames($page))->toBe(['North', 'South'])
            ->and(formsXpath($page, "//a[@href='" . route('branches.create', $client) . "']")->length)->toBe($can['add'] ? 1 : 0)
            ->and(formsXpath($page, "//th[.='Database']")->length)->toBe($can['database'] ? 1 : 0)
            ->and(formsXpath($page, "//a[@href='" . route('branches.show', [$client, $north]) . "']")->length)->toBe(1);
        $can['database'] ? $page->assertSee('branch-db-marker @ branch-host-marker') : $page->assertDontSee('branch-host-marker');
    }

    $page = $this->get(route('branches.index', $client));
    $north = collect(formsXpath($page, "//tbody/tr[1]/td"))->map(fn ($td) => preg_replace('/\s+/', ' ', trim($td->textContent)))->all();
    expect($north)->toBe(['North Selkirk', 'H-Mate · PLUS · annual', '1 Apr 2027 · in 17 days', '5,988.00 USD/yr', 'Expiring']);
    $south = collect(formsXpath($page, "//tbody/tr[2]/td"))->map(fn ($td) => preg_replace('/\s+/', ' ', trim($td->textContent)))->all();
    expect($south)->toBe(['South', 'None', '—', '—', 'No license']);
});

test('the branches list searches, sorts and pages like the other lists', function () {
    $client = Client::factory()->create();
    $make = fn (string $name, array $extra = []) => Branch::create(['client_id' => $client->id, 'name' => $name] + $extra);
    $alpha = $make('Alpha', ['location' => 'Gimli', 'db_host' => 'host-findme.example.com']);
    $bravo = $make('Bravo');
    $charlie = $make('Charlie', ['location' => 'Selkirk']);
    $license = fn (Branch $branch, string $end) => \App\Models\ClientProductSubscription::factory()->for($client)
        ->create(['branch_id' => $branch->id, 'subscription_plan_id' => null, 'end_date' => $end]);
    $license($bravo, '2027-05-01');
    $license($charlie, '2027-04-01');

    $this->actingAs(formsUser('staff'));
    $index = fn (array $query = []) => $this->get(route('branches.index', [$client] + $query))->assertOk();

    expect(formsBranchNames($index()))->toBe(['Alpha', 'Bravo', 'Charlie'])
        ->and(formsBranchNames($index(['sort' => 'name', 'dir' => 'desc'])))->toBe(['Charlie', 'Bravo', 'Alpha'])
        // No end date goes last either way.
        ->and(formsBranchNames($index(['sort' => 'ends'])))->toBe(['Charlie', 'Bravo', 'Alpha'])
        ->and(formsBranchNames($index(['sort' => 'ends', 'dir' => 'desc'])))->toBe(['Bravo', 'Charlie', 'Alpha'])
        ->and(formsBranchNames($index(['sort' => 'db_host', 'dir' => 'sideways'])))->toBe(['Alpha', 'Bravo', 'Charlie'])
        ->and(formsBranchNames($index(['q' => 'selk'])))->toBe(['Charlie'])
        ->and(formsBranchNames($index(['q' => 'brav'])))->toBe(['Bravo'])
        // Staff cannot see database details, so cannot search by them either.
        ->and(formsBranchNames($index(['q' => 'host-findme'])))->toBe([]);
    $index(['sort' => 'ends'])->assertSee('aria-sort="ascending"', false)->assertSeeText('Soonest end date first');
    $index(['q' => 'nothing-like-this'])->assertSeeText('No branches match “nothing-like-this”.')->assertSeeText('Clear filters');

    $this->actingAs(formsUser('technical'));
    expect(formsBranchNames($index(['q' => 'host-findme'])))->toBe(['Alpha']);

    // 25 a page; the page links keep the search and sort.
    foreach (range(1, 25) as $i) {
        $make(sprintf('Zone %02d', $i));
    }
    $first = $index(['q' => 'zone', 'sort' => 'name', 'dir' => 'desc'])->assertSeeText('Showing 25 of 25');
    expect(formsBranchNames($first))->toHaveCount(25);
    $page = $index(['sort' => 'name'])->assertSeeText('Showing 1–25 of 28');
    $next = formsXpath($page, "//a[@rel='next']")->item(0)->getAttribute('href');
    expect($next)->toContain('sort=name')->toContain('page=2');
    $second = $this->get($next)->assertOk()->assertSeeText('Showing 26–28 of 28');
    expect(formsBranchNames($second))->toBe(['Zone 23', 'Zone 24', 'Zone 25']);
});

test('the branches list runs the same number of queries for few and for many branches', function () {
    $client = Client::factory()->create();
    $add = function (int $n) use ($client) {
        foreach (range(1, $n) as $i) {
            $branch = Branch::create(['client_id' => $client->id, 'name' => "Branch {$i}"]);
            \App\Models\ClientProductSubscription::factory()->for($client)->create(['branch_id' => $branch->id, 'product_id' => $this->hmate->id, 'subscription_plan_id' => $this->plus->id]);
        }
    };
    $count = function () use ($client) {
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->get(route('branches.index', $client))->assertOk();
        \Illuminate\Support\Facades\DB::disableQueryLog();

        return count(\Illuminate\Support\Facades\DB::getQueryLog());
    };

    $this->actingAs(formsUser('admin'));
    $add(2);
    $count();
    $small = $count();
    $add(10);
    expect($count())->toBe($small);
});

test('Log a ticket uses the form pattern and only tickets.edit opens it', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    Branch::create(['client_id' => $client->id, 'name' => 'North']);

    foreach (['admin', 'technical', 'support'] as $role) {
        $this->actingAs(formsUser($role));
        $page = $this->get(route('tickets.create'))->assertOk()
            ->assertSeeInOrder(['Log a ticket', 'Client', 'Branch', 'optional', 'The issue', 'Subject', 'Priority', 'Category', 'What they reported', 'Reported by', 'Name', 'Email', 'The ticket is logged with your name.', 'Cancel', 'Create ticket']);
        expect(formsXpath($page, "//form[@action='" . route('tickets.store') . "']//select[@id='client_id'][@required]")->length)->toBe(1)
            ->and(formsXpath($page, "//select[@id='branch_id']")->item(0)->getAttribute('aria-describedby'))->toBe('branch_id-help')
            ->and(formsXpath($page, "//select[@id='priority']/option[@selected]")->item(0)->getAttribute('value'))->toBe('medium')
            ->and(formsXpath($page, "//input[@id='subject'][@required][@maxlength='255']")->length)->toBe(1)
            ->and(formsXpath($page, "//textarea[@id='body'][@required]")->length)->toBe(1)
            ->and(formsXpath($page, "//input[@id='reporter_email'][@type='email']")->length)->toBe(1);
    }

    // A link from a client page picks the client.
    $page = $this->get(route('tickets.create', ['client_id' => $client->id]));
    expect(formsXpath($page, "//select[@id='client_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $client->id);

    foreach (['staff', 'viewer'] as $role) {
        $this->actingAs(formsUser($role));
        $this->get(route('tickets.create'))->assertForbidden();
    }
});

test('a refused ticket keeps what was typed, links to the fields and names them in the messages', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $north = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $this->actingAs(formsUser('support'));
    $create = route('tickets.create');

    $this->from($create)->post(route('tickets.store'), ['priority' => 'medium'])->assertRedirect($create)->assertSessionHasErrors([
        'client_id' => 'The client field is required.',
        'subject' => 'The subject field is required.',
        'body' => 'The report field is required.',
    ]);

    $this->from($create)->post(route('tickets.store'), [
        'client_id' => $client->id, 'branch_id' => $north->id, 'priority' => 'high', 'subject' => 'Printer offline',
        'category' => 'Printing', 'reporter_name' => 'Front desk', 'reporter_email' => 'not-an-email', 'body' => 'Since this morning <b>',
    ])->assertRedirect($create)->assertSessionHasErrors(['reporter_email' => "The reporter's email field must be a valid email address."]);

    $page = $this->get($create)->assertOk()->assertSeeText('The ticket was not saved.')->assertDontSee('Since this morning <b>', false);
    expect(formsSummaryTargets($page))->toBe(['reporter_email'])
        ->and(formsXpath($page, "//input[@id='reporter_email']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='reporter_email']")->item(0)->getAttribute('aria-describedby'))->toBe('reporter_email-error')
        ->and(formsXpath($page, "//input[@id='reporter_email']")->item(0)->getAttribute('value'))->toBe('not-an-email')
        ->and(formsXpath($page, "//select[@id='client_id']/option[@selected]")->item(0)->getAttribute('value'))->toBe((string) $client->id)
        ->and(formsXpath($page, "//select[@id='priority']/option[@selected]")->item(0)->getAttribute('value'))->toBe('high')
        ->and(formsXpath($page, "//input[@id='subject']")->item(0)->getAttribute('value'))->toBe('Printer offline')
        ->and(formsXpath($page, "//input[@id='category']")->item(0)->getAttribute('value'))->toBe('Printing')
        ->and(formsXpath($page, "//input[@id='reporter_name']")->item(0)->getAttribute('value'))->toBe('Front desk')
        ->and(formsXpath($page, "//textarea[@id='body']")->item(0)->textContent)->toBe('Since this morning <b>');
    // The branch list is built in the browser; the chosen branch rides along for it.
    $page->assertSee('branchId: \'' . $north->id . '\'', false);

    // A valid ticket still opens its page.
    $this->post(route('tickets.store'), ['client_id' => $client->id, 'branch_id' => $north->id, 'priority' => 'high', 'subject' => 'Printer offline', 'body' => 'Since this morning'])
        ->assertRedirect(route('tickets.show', \App\Models\Ticket::sole()));
    expect(\App\Models\Ticket::sole()->only('branch_id', 'priority', 'source'))->toBe(['branch_id' => $north->id, 'priority' => 'high', 'source' => 'manual']);
});

test('Settings uses the form pattern and only settings.manage opens it', function () {
    \App\Support\Settings::put(['reminders.recipients' => 'manager@example.com', 'reminders.days' => '30, 7', 'reminders.email_customers' => '1', 'tickets.notify' => 'desk@example.com', 'backups.notify' => '']);
    $this->actingAs(formsUser('admin'));

    $page = $this->get(route('settings.edit'))->assertOk()->assertSeeInOrder([
        'Settings', 'Subscription reminders', 'Send reminders to', 'optional', 'Days before the end date', "Also email the customer&#039;s contacts",
        'Other notifications', 'New support tickets', 'Daily list of backups needing attention', 'Money', 'Currency', 'Changes are logged with your name.', 'Save settings',
    ], false);
    expect(formsXpath($page, "//form[@action='" . route('settings.update') . "']//input[@name='_method'][@value='PUT']")->length)->toBe(1)
        ->and(formsXpath($page, "//input[@id='reminder_recipients']")->item(0)->getAttribute('value'))->toBe('manager@example.com')
        ->and(formsXpath($page, "//input[@id='reminder_recipients']")->item(0)->getAttribute('aria-describedby'))->toBe('reminder_recipients-help')
        ->and(formsXpath($page, "//input[@id='reminder_days'][@required]")->item(0)->getAttribute('value'))->toBe('30, 7')
        ->and(formsXpath($page, "//input[@id='remind_customers'][@type='checkbox']")->item(0)->hasAttribute('checked'))->toBeTrue()
        ->and(formsXpath($page, "//input[@type='hidden'][@name='remind_customers'][@value='0']")->length)->toBe(1)
        ->and(formsXpath($page, "//input[@id='ticket_notify']")->item(0)->getAttribute('value'))->toBe('desk@example.com')
        ->and(formsXpath($page, "//input[@id='currency'][@required][@maxlength='3']")->item(0)->getAttribute('value'))->toBe('USD');

    foreach (['staff', 'technical', 'support', 'viewer'] as $role) {
        $this->actingAs(formsUser($role));
        $this->get(route('settings.edit'))->assertForbidden();
        $this->put(route('settings.update'), ['currency' => 'EUR', 'reminder_days' => '7'])->assertForbidden();
    }
});

test('a refused settings save keeps what was typed, links to the fields and names them in the messages', function () {
    $this->actingAs(formsUser('admin'));
    $edit = route('settings.edit');

    $this->from($edit)->put(route('settings.update'), [
        'currency' => '', 'reminder_recipients' => 'manager@example.com', 'reminder_days' => 'soon', 'remind_customers' => '0',
        'ticket_notify' => str_repeat('a', 1001), 'backup_notify' => 'ops@example.com',
    ])->assertRedirect($edit)->assertSessionHasErrors([
        'currency' => 'The currency field is required.',
        'reminder_days' => 'Enter whole numbers of days separated by commas, e.g. 30, 7.',
        'ticket_notify' => 'The new ticket addresses field must not be greater than 1000 characters.',
    ]);
    $page = $this->get($edit)->assertOk()->assertSeeText('The settings change was not saved.');
    expect(formsSummaryTargets($page))->toBe(['reminder_days', 'ticket_notify', 'currency'])
        ->and(formsXpath($page, "//input[@id='reminder_days']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='reminder_days']")->item(0)->getAttribute('aria-describedby'))->toBe('reminder_days-help reminder_days-error')
        ->and(formsXpath($page, "//input[@id='reminder_days']")->item(0)->getAttribute('value'))->toBe('soon')
        ->and(formsXpath($page, "//input[@id='currency']")->item(0)->getAttribute('aria-invalid'))->toBe('true')
        ->and(formsXpath($page, "//input[@id='reminder_recipients']")->item(0)->hasAttribute('aria-invalid'))->toBeFalse()
        ->and(formsXpath($page, "//input[@id='backup_notify']")->item(0)->getAttribute('value'))->toBe('ops@example.com')
        ->and(formsXpath($page, "//input[@id='remind_customers']")->item(0)->hasAttribute('checked'))->toBeFalse();

    // Each address is checked once the rules pass; the error goes to its field.
    $this->from($edit)->put(route('settings.update'), ['currency' => 'usd', 'reminder_days' => '30', 'backup_notify' => 'ops@example.com, nope'])
        ->assertRedirect($edit)->assertSessionHasErrors(['backup_notify' => '"nope" is not a valid email address.']);
    expect(formsSummaryTargets($this->get($edit)))->toBe(['backup_notify']);

    $this->put(route('settings.update'), ['currency' => 'eur', 'reminder_days' => '14, 7', 'remind_customers' => '1'])->assertRedirect($edit);
    expect(\App\Support\Settings::currency())->toBe('EUR')->and(\App\Support\Settings::reminderDays())->toBe([14, 7]);
});
