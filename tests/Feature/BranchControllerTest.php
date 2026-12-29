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
            'db_host' => '127.0.0.1',
            'db_name' => 'branch_db',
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
            'db_host' => '10.0.0.20',
            'db_port' => '3306',
            'db_name' => 'updated_db',
            'db_username' => 'updated_user',
            'db_password' => 'updated_pass',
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

    public function test_a_branch_with_payments_is_not_deleted_and_the_page_says_why(): void
    {
        $client = Client::factory()->create();
        $branch = $this->makeBranch($client, ['name' => 'North']);
        \App\Models\Payment::create(['client_id' => $client->id, 'branch_id' => $branch->id, 'amount' => 10, 'paid_at' => '2027-01-02']);
        $this->actingAs(User::factory()->create());

        $this->from(route('clients.show', $client))->delete(route('branches.destroy', [$client, $branch]))
            ->assertRedirect(route('clients.show', $client));
        $this->get(route('clients.show', $client))->assertSee('North has 1 payment. They would be deleted with the branch');
        $this->assertNotNull($branch->fresh());
        $this->assertSame(1, \App\Models\Payment::count());

        $empty = $this->makeBranch($client, ['name' => 'Spare']);
        $this->from(route('branches.index', $client))->delete(route('branches.destroy', [$client, $empty]));
        $this->get(route('branches.index', $client))->assertSee('Branch deleted.');
        $this->assertNull($empty->fresh());
    }

    public function test_the_branch_page_shows_results_and_errors_and_loads_payment_contracts_once(): void
    {
        $client = Client::factory()->create();
        $branch = $this->makeBranch($client);
        $this->actingAs(User::factory()->create());

        $this->post(route('clients.payments.store', $client), ['branch_id' => $branch->id, 'amount' => 25, 'paid_at' => '2027-01-02'])
            ->assertRedirect(route('branches.show', [$client, $branch, 'tab' => 'payments']));
        $this->get(route('branches.show', [$client, $branch]))->assertSee('Branch payment recorded.');

        $this->from(route('branches.show', [$client, $branch]))
            ->post(route('clients.payments.store', $client), ['branch_id' => $branch->id, 'amount' => 'lots', 'paid_at' => '2027-01-02']);
        $this->get(route('branches.show', [$client, $branch]))->assertSee('The amount field must be a number.');

        foreach (range(1, 3) as $i) {
            $contract = new \App\Models\Contract(['client_id' => $client->id, 'status' => 'active', 'issue_date' => '2027-01-01', 'start_date' => '2027-01-01', 'value' => 100, 'currency' => 'USD']);
            \App\Models\DocumentNumber::save($contract, 'C');
            \App\Models\Payment::create(['client_id' => $client->id, 'branch_id' => $branch->id, 'contract_id' => $contract->id, 'amount' => 5, 'paid_at' => '2027-01-03']);
        }
        $contractQueries = 0;
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$contractQueries) {
            if (preg_match('/from [`"]contracts[`"]/', $query->sql)) {
                $contractQueries++;
            }
        });
        $this->get(route('branches.show', [$client, $branch]))->assertOk();
        $this->assertSame(1, $contractQueries);
    }
}
