<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Client;

class ClientControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_clients_list()
    {
        $response = $this->get('/clients');
        $response->assertStatus(200);
    }

    public function test_user_can_create_a_client()
    {
        $response = $this->post('/clients', [
            'name' => 'New Client',
            'email' => 'client@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('clients', ['email' => 'client@example.com']);
    }

    public function test_user_can_update_a_client()
    {
        $client = Client::factory()->create(['name' => 'Old Name']);
        $response = $this->put("/clients/{$client->id}", [
            'name' => 'Updated Name',
            'email' => $client->email,
        ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('clients', ['name' => 'Updated Name']);
    }

    public function test_user_can_delete_a_client()
    {
        $client = Client::factory()->create();
        $response = $this->delete("/clients/{$client->id}");
        $response->assertRedirect();
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }
}
