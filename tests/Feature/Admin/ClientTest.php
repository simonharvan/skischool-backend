<?php

namespace Tests\Feature\Admin;

use App\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_paginates_searches_and_hides_reserved_client()
    {
        Client::factory()->count(3)->create();
        Client::factory()->create(['name' => 'Peter Needle', 'email' => 'p@n.sk']);
        Client::factory()->create(['name' => 'Xxx']);
        $h = $this->adminHeaders();

        $this->getJson('/api/admin/clients?limit=2&offset=0', $h)
            ->assertOk()
            ->assertJsonCount(2, 'clients')
            ->assertJsonPath('clientsCount', 4)
            ->assertJsonStructure(['clients' => [['id', 'name', 'email', 'phone', 'phone_2']], 'clientsCount']);

        $this->getJson('/api/admin/clients?query=Needle', $h)
            ->assertJsonCount(1, 'clients')->assertJsonPath('clients.0.name', 'Peter Needle');
    }

    public function test_update()
    {
        $client = Client::factory()->create();

        $this->putJson('/api/admin/clients/' . $client->id, ['client' => [
            'name' => 'New Name', 'email' => 'new@x.sk', 'phone' => '111', 'phone_2' => '222',
        ]], $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('client.name', 'New Name')
            ->assertJsonPath('client.phone_2', '222');
    }
}
