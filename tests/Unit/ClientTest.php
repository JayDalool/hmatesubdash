<?php

namespace Tests\Unit;

use Tests\TestCase;

class ClientTest extends TestCase
{
    public function test_client_index_contains_client_name()
    {
        $client = \App\Models\Client::factory()->create(['name' => 'Test Client']);

        $response = $this->get('/dashboard');

        $response->assertSee('Test Client');
    }

    public function test_user_can_view_clients_list()
    {
        $client = \App\Models\Client::factory()->create();

        $response = $this->get('/dashboard');

        $response->assertStatus(200);
        $response->assertViewHas('clients');
        $response->assertSee($client->name);
    }

    public function test_client_status_is_set_correctly()
    {
        $client = \App\Models\Client::factory()->create([
            'subscription_end_date' => now()->addMonths(2),
        ]);

        $response = $this->get('/dashboard');

        $response->assertStatus(200);
        $response->assertViewHas('clients', function ($clients) use ($client) {
            return $clients->firstWhere('id', $client->id)->status === 'Expiring Soon';
        });
    }



}
