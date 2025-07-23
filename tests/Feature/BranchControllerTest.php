<?php


namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Client;


class BranchControllerTest extends TestCase
{

    /** @test */
    public function it_can_list_branches()
    {
        Branch::factory()->count(3)->create();

        $response = $this->getJson('/api/branches');

        $response->assertStatus(200)
                 ->assertJsonCount(3, 'data');
    }

    /** @test */
    public function it_can_create_a_branch()
    {
        $data = [
            'name' => 'New Branch',
            'address' => '123 Main St',
        ];

        $response = $this->postJson('/api/branches', $data);

        $response->assertStatus(201)
                 ->assertJsonFragment(['name' => 'New Branch']);
        $this->assertDatabaseHas('branches', $data);
    }

    /** @test */
    public function it_can_show_a_branch()
    {
        $branch = Branch::factory()->create();

        $response = $this->getJson("/api/branches/{$branch->id}");

        $response->assertStatus(200)
                 ->assertJsonFragment(['id' => $branch->id]);
    }

    /** @test */
    public function it_can_update_a_branch()
    {
        $branch = Branch::factory()->create();

        $data = [
            'name' => 'Updated Branch',
            'address' => '456 New St',
        ];

        $response = $this->putJson("/api/branches/{$branch->id}", $data);

        $response->assertStatus(200)
                 ->assertJsonFragment(['name' => 'Updated Branch']);
        $this->assertDatabaseHas('branches', $data);
    }

    /** @test */
    public function it_can_delete_a_branch()
    {
        $branch = Branch::factory()->create();

        $response = $this->deleteJson("/api/branches/{$branch->id}");

        $response->assertStatus(204);
        $this->assertDatabaseMissing('branches', ['id' => $branch->id]);
    }
}
