<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;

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
