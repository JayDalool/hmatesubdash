<?php

use App\Mail\BackupsAtRisk;
use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Installation;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VaultCredential;
use Illuminate\Support\Facades\Mail;

function followupsUser(string $role): User
{
    return User::factory()->role($role)->create();
}

// A tampered request posts lists (name[]=x) where the form sends text. The refused form must still
// open with the errors, not fail on the list old() gives back.
test('Log a ticket refuses lists in place of text or ids and the form shows the errors', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $this->actingAs(followupsUser('support'));
    $from = route('tickets.create');

    $this->from($from)->post(route('tickets.store'), [
        'client_id' => [$client->id], 'branch_id' => [$branch->id], 'subject' => ['Printer'], 'body' => ['Down'],
        'priority' => ['high'], 'category' => ['Hardware'], 'reporter_name' => ['Reception'],
    ])->assertRedirect($from)->assertSessionHasErrors(['client_id', 'branch_id', 'subject', 'body', 'priority', 'category', 'reporter_name']);

    $this->get($from)->assertOk()
        ->assertSeeText('The ticket was not saved.')
        ->assertSeeText('The client field must be an integer.')
        ->assertSeeText('The branch field must be an integer.')
        ->assertSeeText('The subject field must be a string.')
        ->assertSeeText('The report field must be a string.');
    expect(Ticket::count())->toBe(0);
});

test('Log a ticket refuses a list of branch ids that all exist instead of failing to save it', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $this->actingAs(followupsUser('support'));
    $from = route('tickets.create');

    $this->from($from)->post(route('tickets.store'), [
        'client_id' => $client->id, 'branch_id' => [$branch->id], 'subject' => 'Printer', 'body' => 'Down', 'priority' => 'high',
    ])->assertRedirect($from)->assertSessionHasErrors('branch_id');

    $this->get($from)->assertOk()->assertSeeText('The branch field must be an integer.');
    expect(Ticket::count())->toBe(0);
});

test('Add client refuses lists in place of text and the form shows the errors', function () {
    $this->actingAs(followupsUser('staff'));
    $from = route('clients.create');

    $this->from($from)->post(route('clients.store'), ['name' => ['Cedar Pharmacy'], 'location' => ['Brandon']])
        ->assertRedirect($from)->assertSessionHasErrors(['name', 'location']);

    $this->get($from)->assertOk()
        ->assertSeeText('The client was not saved.')
        ->assertSeeText('The name field must be a string.')
        ->assertSeeText('The location field must be a string.');
    expect(Client::count())->toBe(0);
});

// The text columns here are varchar(255): longer text must be refused with a message, as MySQL
// (strict) would fail the save. SQLite does not check the length, so these test the rules.
test('branch name, location and database details longer than 255 characters are refused, not saved', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North', 'location' => 'Selkirk']);
    $this->actingAs(followupsUser('admin'));
    $long = str_repeat('x', 256);
    $tooLong = fn (string $field) => "The {$field} field must not be greater than 255 characters.";

    $create = route('branches.create', $client);
    $this->from($create)->post(route('branches.store', $client), ['name' => $long, 'location' => $long, 'db_name' => $long, 'db_host' => $long])
        ->assertRedirect($create)->assertSessionHasErrors([
            'name' => $tooLong('name'), 'location' => $tooLong('location'),
            'db_name' => $tooLong('database name'), 'db_host' => $tooLong('database host'),
        ]);
    $this->get($create)->assertOk()->assertSeeText('The branch was not saved.')->assertSeeText($tooLong('location'));

    $edit = route('branches.edit', [$client, $branch]);
    $this->from($edit)->put(route('branches.update', [$client, $branch]), [
        'name' => 'North', 'location' => $long, 'db_host' => $long, 'db_port' => $long, 'db_name' => $long, 'db_username' => $long,
    ])->assertRedirect($edit)->assertSessionHasErrors([
        'location' => $tooLong('location'), 'db_host' => $tooLong('database host'), 'db_port' => $tooLong('database port'),
        'db_name' => $tooLong('database name'), 'db_username' => $tooLong('database username'),
    ]);
    $this->get($edit)->assertOk()->assertSeeText($tooLong('location'));

    // The database details form on the branch page.
    $this->put(route('branches.db.update', [$client, $branch]), [
        'db_host' => $long, 'db_port' => '3306', 'db_name' => 'north_db', 'db_username' => 'north', 'link' => 'https://example.com/' . $long,
    ])->assertSessionHasErrors(['db_host', 'link']);

    expect($client->branches()->count())->toBe(1)
        ->and($branch->fresh()->only('location', 'db_host'))->toBe(['location' => 'Selkirk', 'db_host' => null]);
});

test('Edit client refuses an empty name instead of failing to save it', function () {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy', 'location' => 'Winnipeg']);
    $this->actingAs(followupsUser('staff'));
    $edit = route('clients.edit', $client);

    $this->from($edit)->put(route('clients.update', $client), ['name' => '', 'location' => 'Selkirk'])
        ->assertRedirect($edit)->assertSessionHasErrors(['name' => 'The name field is required.']);
    $this->get($edit)->assertOk()->assertSeeText('The client was not saved.');

    $this->from($edit)->put(route('clients.update', $client), ['location' => 'Selkirk'])
        ->assertRedirect($edit)->assertSessionHasErrors(['name' => 'The name field is required.']);
    expect($client->fresh()->only('name', 'location'))->toBe(['name' => 'Cedar Pharmacy', 'location' => 'Winnipeg']);
});

// A page number past the end (an old bookmark, or rows closed since) shows the last page, as on
// the lists paged in PHP, with the links keeping the rest of the query.
test('the tickets list shows the last page for a page past the end', function () {
    $client = Client::factory()->create();
    foreach (range(1, 27) as $i) {
        $ticket = new Ticket(['client_id' => $client->id, 'source' => 'manual', 'subject' => "Printer {$i}", 'priority' => 'medium', 'status' => 'new']);
        $ticket->forceFill(['number' => sprintf('T-2027-%04d', $i), 'created_at' => now()->addMinutes($i)])->save();
    }
    $this->actingAs(followupsUser('support'));

    $page = $this->get(route('tickets.index', ['view' => 'all', 'sort' => 'received', 'page' => 999]))->assertOk()
        ->assertSeeText('Showing 26–27 of 27')->assertDontSeeText('No tickets');
    expect($page->viewData('tickets')->currentPage())->toBe(2)
        ->and(collect($page->viewData('tickets')->items())->pluck('number')->all())->toBe(['T-2027-0026', 'T-2027-0027'])
        ->and($page->viewData('tickets')->previousPageUrl())->toContain('view=all')->toContain('sort=received')->toContain('page=1')
        ->not->toContain('page=999');

    // In range, as before; with no rows, the empty list.
    expect($this->get(route('tickets.index', ['view' => 'all', 'page' => 1]))->viewData('tickets')->count())->toBe(25)
        ->and($this->get(route('tickets.index', ['view' => 'escalated', 'page' => 5]))->assertOk()->viewData('tickets')->total())->toBe(0);
});

test('the branches list shows the last page for a page past the end', function () {
    $client = Client::factory()->create();
    foreach (range(1, 27) as $i) {
        Branch::create(['client_id' => $client->id, 'name' => sprintf('Zone %02d', $i)]);
    }
    $this->actingAs(followupsUser('staff'));

    $page = $this->get(route('branches.index', [$client, 'sort' => 'name', 'page' => 999]))->assertOk()
        ->assertSeeText('Showing 26–27 of 27');
    expect(collect($page->viewData('branches')->items())->map(fn ($row) => $row['branch']->name)->all())->toBe(['Zone 26', 'Zone 27']);
});

test('the branch page links to Edit branch for clients.edit only', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $link = 'href="' . e(route('branches.edit', [$client, $branch])) . '"';

    foreach (['admin', 'staff'] as $role) {
        $this->actingAs(followupsUser($role))->get(route('branches.show', [$client, $branch]))->assertOk()
            ->assertSee($link, false)->assertSeeText('Edit branch');
    }
    foreach (['technical', 'support', 'viewer'] as $role) {
        $this->actingAs(followupsUser($role))->get(route('branches.show', [$client, $branch]))->assertOk()
            ->assertDontSee($link, false)->assertDontSeeText('Edit branch');
    }
});

test('the dashboard links the waiting live-access requests to the Waiting for approval view', function () {
    $client = Client::factory()->create();
    $tech = followupsUser('technical');
    $access = new AccessRequest(['client_id' => $client->id, 'environment' => 'production', 'reason' => 'Check printer', 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id]);
    $access->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id, 'status' => 'pending'])->save();

    $page = $this->actingAs($tech)->get(route('dashboard'))->assertOk();
    $dom = new DOMDocument;
    @$dom->loadHTML($page->getContent());
    $href = fn (string $text) => (new DOMXPath($dom))->query("//a[normalize-space(.)='{$text}']")->item(0)?->getAttribute('href');

    expect($href('1 waiting'))->toBe(route('access.index', ['view' => 'pending']))
        ->and($href('0 sessions live'))->toBe(route('access.index'));
    expect($this->get($href('1 waiting'))->assertOk()->viewData('view'))->toBe('pending');
});

test('the backups at-risk email links to the Need attention view', function () {
    config(['backups.notify' => ['it@example.com']]);
    Mail::fake();
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $target = BackupTarget::create(['client_id' => $client->id, 'name' => 'Nightly', 'type' => 'nas', 'expected_every_hours' => 24]);
    $target->record('failed', null, null, 'manual', null);

    $this->artisan('backups:report')->assertSuccessful();

    Mail::assertSent(BackupsAtRisk::class, function (BackupsAtRisk $mail) {
        $mail->assertSeeInHtml('href="' . route('backups.index', ['view' => 'at_risk']) . '"', false)
            ->assertSeeInText('Cedar Pharmacy')->assertSeeInText('Nightly');

        return true;
    });
    $this->actingAs(followupsUser('technical'))->get(route('backups.index', ['view' => 'at_risk']))->assertOk()
        ->assertViewHas('view', 'at_risk');
});

// bootstrap/app.php keeps secrets out of the old input a refused form flashes to the session.
test('a refused vault save does not keep the secret in the session', function () {
    $client = Client::factory()->create();
    $this->actingAs(followupsUser('technical'));
    $from = route('vault.create');

    $this->from($from)->post(route('vault.store'), [
        'client_id' => $client->id, 'kind' => 'server', 'username' => 'admin', 'secret' => 'pw-marker-vault', 'label' => '',
    ])->assertRedirect($from)->assertSessionHasErrors('label');

    expect(session()->getOldInput())->toHaveKey('username')->not->toHaveKey('secret');
    $this->get($from)->assertOk()->assertDontSee('pw-marker-vault');

    // The customer database password, the other key kept out.
    $this->post(route('clients.db.store', $client), ['db_host' => '', 'db_password' => 'pw-marker-db'])->assertSessionHasErrors('db_host');
    expect(session()->getOldInput())->toHaveKey('db_host')->not->toHaveKey('db_password');
});

// The other lists paged in SQL: one row each is enough to show a page past the end lands on the
// last page (the tickets test above covers a second page).
test('the lists paged in SQL show the last page for a page past the end', function (string $route, string $rows, Closure $make) {
    $client = Client::factory()->create(['name' => 'Cedar Pharmacy']);
    $make($client);
    $this->actingAs(followupsUser('admin'));

    $page = $this->get(route($route, ['sort' => 'nonsense', 'page' => 7]))->assertOk()->viewData($rows);
    expect($page->total())->toBeGreaterThan(0)
        ->and($page->currentPage())->toBe(1)
        ->and($page->count())->toBe($page->total());
})->with([
    'products' => ['products.index', 'products', fn () => Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true])],
    'users' => ['users.index', 'users', fn () => null],
    'installations' => ['installations.index', 'installations', fn (Client $client) => (new Installation)->forceFill([
        'client_id' => $client->id, 'name' => 'North H-Mate', 'instance_id' => 'hm-north-01', 'status' => 'active',
    ])->save()],
    'live access' => ['access.index', 'requests', function (Client $client) {
        $tech = followupsUser('technical');
        (new AccessRequest(['client_id' => $client->id, 'environment' => 'production', 'reason' => 'Check printer', 'scope' => 'Logs', 'requested_minutes' => 60, 'technician_user_id' => $tech->id]))
            ->forceFill(['number' => AccessRequest::nextNumber(), 'requested_by_user_id' => $tech->id, 'status' => 'pending'])->save();
    }],
    'vault' => ['vault.index', 'credentials', function (Client $client) {
        $credential = new VaultCredential(['client_id' => $client->id, 'label' => 'Server login', 'kind' => 'server']);
        $credential->secret = 'Fake-Secret-9f3k';
        $credential->save();
    }],
    'quotations' => ['quotations.index', 'quotations', fn (Client $client) => (new Quotation([
        'client_id' => $client->id, 'status' => 'draft', 'issue_date' => '2027-03-01', 'currency' => 'USD', 'tax_percent' => 0,
    ]))->forceFill(['number' => Quotation::nextNumber()])->save()],
    'leads' => ['leads.index', 'leads', fn () => (new Lead(['company_name' => 'Lakeside Clinic']))->forceFill(['stage' => 'new'])->save()],
]);

test('Add product with Active unticked creates an inactive product; ticked, an active one', function () {
    $this->actingAs(followupsUser('admin'));
    // Ticked by default.
    $this->get(route('products.create'))->assertOk()->assertSee('name="is_active" value="1" checked', false);

    // The form sends no is_active when the box is unticked.
    $this->post(route('products.store'), ['name' => 'Lab Link', 'code' => 'LABLINK'])->assertRedirect(route('products.index'));
    $this->post(route('products.store'), ['name' => 'HR Mate', 'code' => 'HRMATE', 'is_active' => '1'])->assertRedirect(route('products.index'));

    expect(Product::pluck('is_active', 'code')->all())->toBe(['LABLINK' => false, 'HRMATE' => true]);
});

test('Add installation refuses lists for the client, branch and product and the form shows the errors', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'North']);
    $product = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $this->actingAs(followupsUser('technical'));
    $from = route('installations.create');

    $this->from($from)->post(route('installations.store'), [
        'client_id' => ['x'], 'branch_id' => [$branch->id], 'product_id' => ['x'], 'name' => ['North'], 'instance_id' => 'hm-north-01', 'notes' => ['x'],
    ])->assertRedirect($from)->assertSessionHasErrors(['client_id', 'product_id', 'name', 'notes']);

    $this->get($from)->assertOk()->assertSeeText('The installation was not saved.')->assertSeeText('The name field must be a string.');
    expect(Installation::count())->toBe(0);
});

test('a quotation line with a list for its product is refused, and a lead link with one is ignored', function () {
    $client = Client::factory()->create();
    $product = Product::create(['name' => 'H-Mate', 'code' => 'HMATE', 'is_active' => true]);
    $plan = SubscriptionPlan::create(['product_id' => $product->id, 'name' => 'PLUS', 'price' => 499]);
    $this->actingAs(followupsUser('staff'));
    $from = route('quotations.create');

    // The plan check compares the plan's product with the line's.
    $this->from($from)->post(route('quotations.store'), ['client_id' => $client->id, 'issue_date' => '2027-03-01', 'items' => [[
        'product_id' => ['x'], 'subscription_plan_id' => $plan->id, 'term' => 'annual', 'periods' => 1, 'quantity' => 1, 'unit_price' => 499,
    ]]])->assertRedirect($from)->assertSessionHasErrors(['items.0.product_id', 'items.0.subscription_plan_id']);
    $this->get($from)->assertOk()->assertSeeText('The quotation was not saved.');
    expect(Quotation::count())->toBe(0);

    // A converted lead opens New quotation with ?product_id=.
    $this->get(route('quotations.create', ['product_id' => ['x'], 'subscription_plan_id' => $plan->id]))->assertOk();
    $this->get(route('quotations.create', ['product_id' => $product->id, 'subscription_plan_id' => $plan->id]))->assertOk()
        ->assertSee('value="5988"', false);
});

// x-form.input and x-form.textarea ignore a list (fix above); the money fields are plain inputs.
test('the contract, quotation and lead forms refuse lists in their text fields and show the errors', function () {
    Client::factory()->create();
    $this->actingAs(followupsUser('staff'));
    $lists = fn (array $fields) => array_fill_keys($fields, ['x']);

    foreach ([
        'contract' => ['contracts', ['value', 'issue_date', 'start_date', 'end_date', 'status_reason', 'terms', 'notes'], 'The value field must be a number.'],
        'quotation' => ['quotations', ['issue_date', 'valid_until', 'tax_percent', 'notes'], 'The notes and terms field must be a string.'],
        'lead' => ['leads', ['company_name', 'contact_name', 'email', 'phone', 'location', 'branches_count', 'expected_value', 'next_follow_up_on', 'notes'], 'The company / clinic field must be a string.'],
    ] as $subject => [$route, $fields, $message]) {
        $from = route("{$route}.create");
        $this->from($from)->post(route("{$route}.store"), $lists($fields))->assertRedirect($from)->assertSessionHasErrors();
        $this->get($from)->assertOk()->assertSeeText("The {$subject} was not saved.")->assertSeeText($message);
    }
});
