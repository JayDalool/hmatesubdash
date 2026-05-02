<?php

namespace Tests\Unit;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_clients_list(): void
    {
        $user = User::factory()->create();
        Client::factory()->count(2)->create();

        $response = $this->actingAs($user)->get('/clients');

        $response->assertOk();
    }

    public function test_user_can_create_a_client(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/clients', [
            'name' => 'New Client',
            'location' => 'Winnipeg',
        ]);

        $response->assertRedirect('/clients');
        $this->assertDatabaseHas('clients', [
            'name' => 'New Client',
            'location' => 'Winnipeg',
        ]);
    }

    public function test_user_can_update_a_client(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create([
            'name' => 'Old Name',
            'location' => 'Old City',
        ]);

        $response = $this->actingAs($user)->put("/clients/{$client->id}", [
            'name' => 'Updated Name',
            'location' => 'New City',
        ]);

        $response->assertRedirect('/clients');
        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'name' => 'Updated Name',
            'location' => 'New City',
        ]);
    }

    public function test_user_can_delete_a_client(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create();

        $response = $this->actingAs($user)->delete("/clients/{$client->id}");

        $response->assertRedirect('/clients');
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }
}
