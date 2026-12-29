<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\SubscriptionPriceHistory;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

function userWithRole(string $role, array $attributes = []): User
{
    return User::factory()->role($role)->create($attributes);
}

test('role permissions come from config, with per-user grants and revocations', function () {
    $staff = userWithRole('staff');
    expect($staff->hasPermission('payments.view'))->toBeTrue()
        ->and($staff->hasPermission('credentials.view'))->toBeFalse();

    $staff->forceFill([
        'granted_permissions' => ['credentials.view'],
        'revoked_permissions' => ['payments.edit'],
    ])->save();

    expect($staff->fresh()->hasPermission('credentials.view'))->toBeTrue()
        ->and($staff->fresh()->hasPermission('payments.edit'))->toBeFalse();

    expect(userWithRole('admin')->effectivePermissions())->toEqual(User::allPermissions());
    expect(userWithRole('disabled')->effectivePermissions())->toBe([]);
});

test('unknown permission names in a user record are ignored', function () {
    $viewer = userWithRole('viewer', ['granted_permissions' => ['everything']]);

    expect($viewer->effectivePermissions())->toBe(['clients.view']);
});

test('a viewer can read but cannot change anything', function () {
    $client = Client::factory()->create();
    $this->actingAs(userWithRole('viewer'));

    $this->get(route('dashboard'))->assertOk();
    $this->get(route('clients.index'))->assertOk();
    $this->get(route('clients.show', $client))->assertOk();

    $this->get(route('clients.create'))->assertForbidden();
    $this->post(route('clients.store'), ['name' => 'X', 'location' => 'Y'])->assertForbidden();
    $this->put(route('clients.update', $client), ['name' => 'X', 'location' => 'Y'])->assertForbidden();
    $this->delete(route('clients.destroy', $client))->assertForbidden();
    $this->post(route('clients.payments.store', $client), ['amount' => 10, 'paid_at' => '2026-01-01'])->assertForbidden();
    $this->get(route('products.create'))->assertForbidden();
    $this->get(route('users.index'))->assertForbidden();

    expect(Client::find($client->id))->not->toBeNull();
});

test('a viewer sees no comment, contact or branch controls', function () {
    $client = Client::factory()->create();
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'Main']);
    $contact = $client->contacts()->create(['name' => 'Desk', 'branch_id' => $branch->id]);
    $client->notes()->create(['note' => 'Called', 'user_id' => User::factory()->create()->id]);

    $this->actingAs(userWithRole('viewer'));
    $this->get(route('clients.show', $client))->assertOk()
        ->assertDontSee(route('clients.notes.store', $client))
        ->assertDontSee(route('clients.contacts.store', $client))
        ->assertDontSee(route('contacts.destroy', $contact))
        ->assertDontSee('action="' . route('branches.store', $client) . '"', false)
        ->assertDontSee('action="' . route('branches.destroy', [$client, $branch]) . '"', false)
        ->assertDontSee(route('notes.destroy', $client->notes()->sole()))
        ->assertDontSee('Save branch')
        ->assertDontSee('Save note');
    $this->get(route('branches.show', [$client, $branch]))->assertOk()
        ->assertDontSee(route('clients.contacts.store', $client))
        ->assertDontSee(route('contacts.update', $contact));

    $this->actingAs(userWithRole('staff'));
    $this->get(route('clients.show', $client))->assertOk()
        ->assertSee('action="' . route('branches.store', $client) . '"', false)
        ->assertSee(route('notes.destroy', $client->notes()->sole()))
        ->assertSee(route('clients.notes.store', $client))
        ->assertSee(route('contacts.destroy', $contact));
});

test('the seeded account is an admin, and seeding keeps other accounts', function () {
    $other = User::factory()->create();
    $this->seed(\Database\Seeders\DatabaseSeeder::class);
    $this->seed(\Database\Seeders\DatabaseSeeder::class);

    expect(User::where('email', 'test@example.com')->sole()->role)->toBe('admin')
        ->and(User::where('email', $other->email)->exists())->toBeTrue(); // by email: a truncate reuses ids
});

test('staff can edit clients and payments but not delete clients or touch database details', function () {
    $client = Client::factory()->create(['db_host' => 'old-host']);
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'Main']);
    $this->actingAs(userWithRole('staff'));

    $this->post(route('clients.payments.store', $client), ['amount' => 10, 'paid_at' => '2026-01-01', 'method' => 'cash'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($client->payments()->count())->toBe(1);

    $this->delete(route('clients.destroy', $client))->assertForbidden();
    $this->post(route('clients.db.store', $client), ['db_host' => 'x'])->assertForbidden();
    $this->put(route('clients.db.update', $client), ['db_host' => 'x'])->assertForbidden();
    $this->put(route('branches.db.update', [$client, $branch]), ['db_host' => 'x'])->assertForbidden();
});

test('the client and branch forms drop database fields for users without credentials.edit', function () {
    $this->actingAs(userWithRole('staff'));

    $this->post(route('clients.store'), [
        'name' => 'Clinic A',
        'location' => 'Riyadh',
        'db_host' => '10.0.0.9',
        'db_password' => 'should-not-save',
    ])->assertSessionHasNoErrors();

    $created = Client::where('name', 'Clinic A')->firstOrFail();
    expect($created->db_host)->toBeNull()
        ->and($created->db_password)->toBeNull();

    $this->post(route('branches.store', $created), ['name' => 'B1', 'db_host' => '10.0.0.9'])
        ->assertSessionHasNoErrors();
    $branch = $created->branches()->firstOrFail();
    expect($branch->db_host)->toBeNull();

    $branch->forceFill(['db_host' => 'kept-host'])->save();
    $this->put(route('branches.update', [$created, $branch]), [
        'name' => 'B1 renamed',
        'db_host' => 'changed-host',
        'db_password' => 'should-not-save',
    ])->assertSessionHasNoErrors();

    $branch->refresh();
    expect($branch->name)->toBe('B1 renamed')
        ->and($branch->db_host)->toBe('kept-host')
        ->and($branch->db_password)->toBeNull();
});

test('the client and branch forms still save database fields for admins', function () {
    $this->actingAs(userWithRole('admin'));

    $this->post(route('clients.store'), ['name' => 'Clinic B', 'location' => 'Jeddah', 'db_host' => '10.0.0.7'])
        ->assertSessionHasNoErrors();

    expect(Client::where('name', 'Clinic B')->value('db_host'))->toBe('10.0.0.7');
});

test('database details are hidden from staff and shown to technical users', function () {
    $client = Client::factory()->create(['db_host' => 'db-host-marker.internal']);

    $this->actingAs(userWithRole('staff'));
    $this->get(route('clients.show', $client))->assertOk()->assertDontSee('db-host-marker.internal');
    $this->get(route('clients.index'))->assertOk()->assertDontSee('db-host-marker.internal');
    $this->get(route('dashboard'))->assertOk()->assertDontSee('db-host-marker.internal');
    // Searching by host would reveal which client sits on it: the global search never matches it.
    $this->get(route('search', ['q' => 'db-host-marker']))->assertOk()->assertSee('Nothing found')->assertDontSee($client->name);

    $this->actingAs(userWithRole('technical'));
    $this->get(route('clients.show', $client))->assertOk()->assertSee('db-host-marker.internal');
});

test('the branches list hides database details from users without credentials.view', function () {
    $client = Client::factory()->create();
    Branch::create(['client_id' => $client->id, 'name' => 'North', 'db_host' => 'branch-host-marker', 'db_name' => 'branch-db-marker']);

    $this->actingAs(userWithRole('staff'));
    $this->get(route('branches.index', $client))->assertOk()->assertDontSee('branch-host-marker')->assertDontSee('branch-db-marker');

    $this->actingAs(userWithRole('technical'));
    $this->get(route('branches.index', $client))->assertOk()->assertSee('branch-host-marker');
});

test('search by database host only works for users who can see database details', function () {
    Client::factory()->create(['name' => 'Searchable Clinic', 'db_host' => 'host-findme']);

    $this->actingAs(userWithRole('staff'));
    $this->get(route('clients.index', ['q' => 'host-findme']))->assertOk()->assertDontSee('Searchable Clinic');

    $this->actingAs(userWithRole('technical'));
    $this->get(route('clients.index', ['q' => 'host-findme']))->assertOk()->assertSee('Searchable Clinic');
});

test('payments are hidden from technical users unless granted payments.view', function () {
    $client = Client::factory()->create();
    $client->payments()->create(['amount' => 4321.99, 'paid_at' => '2026-01-01', 'method' => 'bank']);

    $technical = userWithRole('technical');
    $this->actingAs($technical);
    $this->get(route('clients.show', $client))->assertOk()
        ->assertDontSee('Paid in ' . today()->year)->assertDontSee('4,321.99');

    $technical->forceFill(['granted_permissions' => ['payments.view']])->save();
    $this->actingAs($technical->fresh());
    $this->get(route('clients.show', $client))->assertOk()
        ->assertSee('Paid in ' . today()->year)->assertSee('4,321.99')
        ->assertDontSee(route('clients.payments.store', $client))->assertDontSee('Save payment');
});

test('only admins can delete subscription price history', function () {
    $client = Client::factory()->create();
    $entry = SubscriptionPriceHistory::forceCreate([
        'client_id' => $client->id, 'old_price' => 1, 'new_price' => 2, 'changed_at' => now(),
    ]);
    $route = route('subscription-history.destroy', [$client, $entry]);

    foreach (['viewer', 'staff', 'technical'] as $role) {
        $this->actingAs(userWithRole($role));
        $this->delete($route)->assertForbidden();
    }
    expect(SubscriptionPriceHistory::find($entry->id))->not->toBeNull();

    $this->actingAs(userWithRole('admin'));
    $this->delete($route)->assertRedirect();
    expect(SubscriptionPriceHistory::find($entry->id))->toBeNull();
});

test('a disabled user cannot log in', function () {
    $user = userWithRole('disabled', ['email' => 'off@example.test']);

    $this->post('/login', ['email' => 'off@example.test', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('a user disabled while signed in is signed out on the next request', function () {
    $user = userWithRole('staff');
    $this->actingAs($user);
    $this->get(route('dashboard'))->assertOk();

    $user->forceFill(['role' => 'disabled'])->save();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('only users with users.manage can open user management', function () {
    $this->actingAs(userWithRole('staff'));
    $this->get(route('users.index'))->assertForbidden();
    $this->post(route('users.store'), [])->assertForbidden();

    $this->actingAs(userWithRole('admin'));
    $this->get(route('users.index'))->assertOk();
    $this->get(route('users.create'))->assertOk();
});

test('an admin can create a user with a role, and the change is logged', function () {
    $admin = userWithRole('admin');
    $this->actingAs($admin);

    $this->post(route('users.store'), [
        'name' => 'New Tech',
        'email' => 'NewTech@Example.test',
        'password' => 'a-long-password-123',
        'password_confirmation' => 'a-long-password-123',
        'role' => 'technical',
    ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

    $user = User::where('email', 'newtech@example.test')->firstOrFail();
    expect($user->role)->toBe('technical');

    $log = Activity::where('log_name', 'users')->latest('id')->firstOrFail();
    expect($log->causer_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe($user->id)
        ->and($log->properties['new']['role'])->toBe('technical')
        ->and(json_encode($log->properties))->not->toContain('a-long-password-123');
});

test('ticked permissions are stored as differences from the role and logged with old and new values', function () {
    $admin = userWithRole('admin');
    $staff = userWithRole('staff');
    $this->actingAs($admin);

    $ticked = array_values(array_diff(User::rolePermissions('staff'), ['payments.edit']));
    $ticked[] = 'credentials.view';

    $this->put(route('users.update', $staff), [
        'name' => $staff->name,
        'email' => $staff->email,
        'role' => 'staff',
        'permissions' => $ticked,
    ])->assertSessionHasNoErrors();

    $staff->refresh();
    expect($staff->granted_permissions)->toBe(['credentials.view'])
        ->and($staff->revoked_permissions)->toBe(['payments.edit'])
        ->and($staff->hasPermission('credentials.view'))->toBeTrue()
        ->and($staff->hasPermission('payments.edit'))->toBeFalse();

    $log = Activity::where('log_name', 'users')->latest('id')->firstOrFail();
    expect($log->properties['old']['granted_permissions'])->toBe([])
        ->and($log->properties['new']['granted_permissions'])->toBe(['credentials.view'])
        ->and($log->properties['new']['revoked_permissions'])->toBe(['payments.edit']);
});

test('changing the role clears the individual grants and revocations', function () {
    $this->actingAs(userWithRole('admin'));
    $user = userWithRole('staff', ['granted_permissions' => ['credentials.view']]);

    $this->put(route('users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'role' => 'viewer',
        'permissions' => ['credentials.view', 'clients.view'],
    ])->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->role)->toBe('viewer')
        ->and($user->granted_permissions)->toBeNull()
        ->and($user->effectivePermissions())->toBe(['clients.view']);
});

test('an admin cannot change their own role or permissions', function () {
    $admin = userWithRole('admin');
    $this->actingAs($admin);

    $this->put(route('users.update', $admin), [
        'name' => 'Renamed Admin',
        'email' => $admin->email,
        'role' => 'viewer',
        'permissions' => ['clients.view'],
    ])->assertSessionHasNoErrors();

    $admin->refresh();
    expect($admin->name)->toBe('Renamed Admin')
        ->and($admin->role)->toBe('admin')
        ->and($admin->revoked_permissions)->toBeNull()
        ->and($admin->hasPermission('users.manage'))->toBeTrue();
});

test('user:create takes a role and rejects unknown roles', function () {
    $this->artisan('user:create', ['name' => 'Ops', 'email' => 'ops@example.test', '--role' => 'technical'])
        ->expectsQuestion('Password', 'a-long-password-123')
        ->expectsQuestion('Confirm password', 'a-long-password-123')
        ->assertSuccessful();
    expect(User::where('email', 'ops@example.test')->value('role'))->toBe('technical');

    $this->artisan('user:create', ['name' => 'Bad', 'email' => 'bad@example.test', '--role' => 'superuser'])
        ->expectsQuestion('Password', 'a-long-password-123')
        ->expectsQuestion('Confirm password', 'a-long-password-123')
        ->assertFailed();
    expect(User::where('email', 'bad@example.test')->exists())->toBeFalse();

    $this->artisan('user:create', ['name' => 'Plain', 'email' => 'plain@example.test'])
        ->expectsQuestion('Password', 'a-long-password-123')
        ->expectsQuestion('Confirm password', 'a-long-password-123')
        ->assertSuccessful();
    expect(User::where('email', 'plain@example.test')->value('role'))->toBe(config('permissions.default_role'));
});

test('the roles migration makes existing users admins and new database rows default to viewer', function () {
    $migration = require database_path('migrations/2026_12_27_000000_add_roles_and_permissions_to_users_table.php');
    $migration->down();

    DB::table('users')->insert([
        'name' => 'Existing', 'email' => 'existing@example.test', 'password' => 'x',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $migration->up();

    expect(DB::table('users')->where('email', 'existing@example.test')->value('role'))->toBe('admin');

    DB::table('users')->insert([
        'name' => 'Later', 'email' => 'later@example.test', 'password' => 'x',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(DB::table('users')->where('email', 'later@example.test')->value('role'))->toBe('viewer');
});

test('every active role can open the pages it is allowed to see', function () {
    $client = Client::factory()->create(['db_host' => 'smoke-host']);
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'Main']);
    $admin = userWithRole('admin');

    $pages = [
        route('dashboard'),
        route('clients.index'),
        route('clients.show', $client),
        route('branches.index', $client),
        route('branches.show', [$client, $branch]),
        route('products.index'),
        route('licenses.index'),
        // Where Expiry Alerts now lives; its old address redirects here.
        route('licenses.index', ['view' => 'renewal']),
        route('profile.edit'),
    ];

    foreach (['admin', 'staff', 'technical', 'viewer'] as $role) {
        $this->actingAs(userWithRole($role));
        foreach ($pages as $page) {
            $this->get($page)->assertOk();
        }
        $this->get(route('expiry-alerts.index'))->assertRedirect(route('licenses.index', ['view' => 'renewal']));
    }

    $this->actingAs($admin);
    $this->get(route('users.edit', $admin))->assertOk()->assertSee('This is your own account');
    $this->get(route('users.edit', userWithRole('viewer')))->assertOk()->assertDontSee('This is your own account');
    $this->get(route('dashboard'))->assertSee(route('users.index'));

    $this->actingAs(userWithRole('staff'));
    $this->get(route('dashboard'))->assertDontSee(route('users.index'));
});
