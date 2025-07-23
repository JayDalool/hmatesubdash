<?php
namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;



namespace Tests\Feature;


class ContactControllerTest extends TestCase
{

    protected function setUp(): void
    {
        parent::setUp();
        // Create a user and authenticate
        $user = User::factory()->create();
        $this->actingAs($user);
    }

    public function test_store_contact()
    {
        $client = Client::factory()->create();

        $response = $this->post(route('clients.contacts.store', $client), [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'phone' => '1234567890',
            'location' => 'New York',
            'branch_id' => null,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', 'Contact saved.');
        $this->assertDatabaseHas('contacts', [
            'name' => 'John Doe',
            'client_id' => $client->id,
        ]);
    }

    public function test_update_contact()
    {
        $contact = Contact::factory()->create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
        ]);

        $response = $this->put(route('contacts.update', $contact), [
            'name' => 'Jane Smith',
            'email' => 'jane.smith@example.com',
            'phone' => '9876543210',
            'location' => 'Los Angeles',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', 'Contact updated successfully.');
        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'name' => 'Jane Smith',
            'email' => 'jane.smith@example.com',
        ]);
    }

    public function test_destroy_contact()
    {
        $contact = Contact::factory()->create();

        $response = $this->delete(route('contacts.destroy', $contact));

        $response->assertRedirect();
        $response->assertSessionHas('success', 'Contact deleted.');
        $this->assertDatabaseMissing('contacts', [
            'id' => $contact->id,
        ]);
    }

    public function test_store_contact_validation_error()
    {
        $client = Client::factory()->create();

        $response = $this->post(route('clients.contacts.store', $client), [
            'name' => '', // required
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_update_contact_validation_error()
    {
        $contact = Contact::factory()->create();

        $response = $this->put(route('contacts.update', $contact), [
            'name' => '', // required
        ]);

        $response->assertSessionHasErrors('name');
    }
}
