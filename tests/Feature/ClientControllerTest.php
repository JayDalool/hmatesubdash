<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Client;


class ClientControllerTest extends TestCase
{

    public function test_index_displays_clients()
    {
        $client = Client::factory()->create();

        $response = $this->get(route('clients.index'));

        $response->assertStatus(200);
        $response->assertViewIs('clients.index');
        $response->assertSee($client->name);
    }

    public function test_create_displays_form()
    {
        $response = $this->get(route('clients.create'));

        $response->assertStatus(200);
        $response->assertViewIs('clients.create');
    }

    public function test_store_creates_client_and_redirects()
    {
        $data = Client::factory()->make()->toArray();

        $response = $this->post(route('clients.store'), $data);

        $response->assertRedirect(route('clients.index'));
        $this->assertDatabaseHas('clients', ['name' => $data['name']]);
    }

    public function test_edit_displays_edit_form()
    {
        $client = Client::factory()->create();

        $response = $this->get(route('clients.edit', $client));

        $response->assertStatus(200);
        $response->assertViewIs('clients.edit');
        $response->assertSee($client->name);
    }

    public function test_update_modifies_client_and_redirects()
    {
        $client = Client::factory()->create();
        $newData = ['name' => 'Updated Name'] + $client->toArray();

        $response = $this->put(route('clients.update', $client), $newData);

        $response->assertRedirect(route('clients.index'));
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Updated Name']);
    }

    public function test_destroy_deletes_client_and_redirects()
    {
        $client = Client::factory()->create();

        $response = $this->delete(route('clients.destroy', $client));

        $response->assertRedirect(route('clients.index'));
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }

    public function test_show_displays_client_details()
    {
        $client = Client::factory()->create();

        $response = $this->get(route('clients.show', $client));

        $response->assertStatus(200);
        $response->assertViewIs('clients.show');
        $response->assertSee($client->name);
    }
}
