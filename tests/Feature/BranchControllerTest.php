<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchControllerTest extends TestCase
{
    use RefreshDatabase;

    private function makeBranch(Client $client, array $overrides = []): Branch
    {
        return Branch::create(array_merge([
            'client_id' => $client->id,
            'name' => 'Main Branch',
            'location' => 'Doha',
            'price_per_month' => 45.00,
            'db_host' => '127.0.0.1',
            'db_name' => 'branch_db',
            'subscription_start_date' => '2026-04-01',
            'subscription_end_date' => '2026-06-01',
        ], $overrides));
    }

    public function test_it_can_list_branches(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create();
        $branchA = $this->makeBranch($client, ['name' => 'Branch A']);
        $branchB = $this->makeBranch($client, ['name' => 'Branch B']);

        $response = $this->actingAs($user)->get(route('branches.index', $client));

        $response->assertOk()->assertSee($branchA->name)->assertSee($branchB->name);
    }

    public function test_it_can_create_a_branch(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create();

        $response = $this->actingAs($user)->post(route('branches.store', $client), [
            'name' => 'New Branch',
            'location' => 'Downtown',
            'price_per_month' => 90.00,
            'subscription_start_date' => '2026-04-01',
            'subscription_end_date' => '2026-07-01',
            'db_name' => 'new_branch_db',
            'db_host' => '10.0.0.10',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('branches', [
            'client_id' => $client->id,
            'name' => 'New Branch',
            'location' => 'Downtown',
        ]);
    }

    public function test_it_can_show_a_branch(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create();
        $branch = $this->makeBranch($client);

        $response = $this->actingAs($user)->get(route('branches.show', [$client, $branch]));

        $response->assertOk()->assertSee($branch->name);
    }

    public function test_it_can_update_a_branch(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create();
        $branch = $this->makeBranch($client);

        $response = $this->actingAs($user)->put(route('branches.update', [$client, $branch]), [
            'name' => 'Updated Branch',
            'location' => 'Updated Location',
            'price_per_month' => 120.00,
            'db_host' => '10.0.0.20',
            'db_port' => '3306',
            'db_name' => 'updated_db',
            'db_username' => 'updated_user',
            'db_password' => 'updated_pass',
            'subscription_start_date' => '2026-04-01',
            'subscription_end_date' => '2026-08-01',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'name' => 'Updated Branch',
            'location' => 'Updated Location',
        ]);
    }

    public function test_it_can_delete_a_branch(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create();
        $branch = $this->makeBranch($client);

        $response = $this->actingAs($user)->delete(route('branches.destroy', [$client, $branch]));

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('branches', ['id' => $branch->id]);
    }
}
