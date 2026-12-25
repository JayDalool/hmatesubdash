<?php

use App\Models\Branch;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

function storedPassword(string $table, int $id): ?string
{
    return DB::table($table)->where('id', $id)->value('db_password');
}

test('database passwords entered in the portal are encrypted in the database', function () {
    $this->actingAs(User::factory()->create());

    $client = Client::factory()->create(['db_password' => null]);
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'Main']);

    $details = [
        'db_host' => '10.0.0.5',
        'db_port' => '3306',
        'db_name' => 'clinic',
        'db_username' => 'clinic_user',
    ];

    $this->post(route('clients.db.store', $client), $details + ['db_password' => 'client-secret'])
        ->assertSessionHasNoErrors();
    $this->put(route('branches.db.update', [$client, $branch]), $details + ['db_password' => 'branch-secret'])
        ->assertSessionHasNoErrors();

    foreach ([['clients', $client, 'client-secret'], ['branches', $branch, 'branch-secret']] as [$table, $model, $secret]) {
        $stored = storedPassword($table, $model->id);

        expect($stored)->not->toContain($secret);
        expect(Crypt::decryptString($stored))->toBe($secret);
        expect($model->fresh()->db_password)->toBe($secret);
    }
});

test('a rejected form does not leave the database password in the session', function () {
    $this->actingAs(User::factory()->create());
    $client = Client::factory()->create();

    $this->put(route('clients.db.update', $client), ['db_username' => 'clinic_user', 'db_password' => 'typed-secret'])
        ->assertSessionHasErrors('db_host');

    expect(session()->getOldInput('db_username'))->toBe('clinic_user');
    expect(json_encode(session()->all()))->not->toContain('typed-secret');
});

test('the migration encrypts existing passwords, can be repeated, and can be reversed', function () {
    $client = Client::factory()->create();
    $blank = Client::factory()->create();
    $none = Client::factory()->create(['db_password' => null]);
    $branch = Branch::create(['client_id' => $client->id, 'name' => 'Main']);

    // Rows as they were saved before encryption was added.
    DB::table('clients')->where('id', $client->id)->update(['db_password' => 'old-client']);
    DB::table('clients')->where('id', $blank->id)->update(['db_password' => '']);
    DB::table('branches')->where('id', $branch->id)->update(['db_password' => 'old-branch']);

    $migration = require database_path('migrations/2026_12_24_000000_encrypt_saved_database_passwords.php');
    $migration->up();

    $encrypted = storedPassword('clients', $client->id);
    expect($encrypted)->not->toContain('old-client');
    expect($client->fresh()->db_password)->toBe('old-client');
    expect($branch->fresh()->db_password)->toBe('old-branch');
    expect($blank->fresh()->db_password)->toBeNull();
    expect($none->fresh()->db_password)->toBeNull();

    $migration->up();
    expect(storedPassword('clients', $client->id))->toBe($encrypted);

    $migration->down();
    expect(storedPassword('clients', $client->id))->toBe('old-client');
    expect(storedPassword('branches', $branch->id))->toBe('old-branch');
});
