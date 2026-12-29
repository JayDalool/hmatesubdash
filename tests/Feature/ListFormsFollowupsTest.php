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
