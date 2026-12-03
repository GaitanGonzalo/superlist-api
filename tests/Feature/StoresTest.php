<?php

namespace Tests\Feature;

use App\Models\Countries;
use App\Models\Locations;
use App\Models\States;
use App\Models\Stores;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class StoresTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function getAuthHeaderForUser(User $user): array
    {
        $token = JWTAuth::fromUser($user);
        return ['Authorization' => 'Bearer ' . $token];
    }

    public function test_user_can_create_store_successfully(): void
    {
        $user = User::first();
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        $payload = [
            'name' => 'Supermercado Central',
            'razon_social' => 'Super Central S.A.',
            'identification_number' => '30-71123456-8',
            'cp' => '1425',
            'address' => 'Av. Santa Fe',
            'address_number' => '3200',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaderForUser($user))
            ->postJson('/api/stores', $payload);

        $response->assertStatus(201);
        $response->assertJson([
            'success' => true,
            'message' => 'Tienda creada exitosamente',
        ]);

        $responseData = $response->json();
        $createdStore = $responseData['store'] ?? $responseData['data'];
        $this->assertNotEmpty($createdStore['uuid']);
        $this->assertEquals('SUPERMERCADO CENTRAL', $createdStore['name']);

        $this->assertDatabaseHas('stores', [
            'name' => 'SUPERMERCADO CENTRAL',
            'uuid' => $createdStore['uuid'],
            'location_id' => $location->id,
            'address_number' => 3200,
        ]);
    }

    public function test_store_creation_returns_422_on_validation_failure(): void
    {
        $user = User::first();

        $payload = [
            // missing 'name'
            'country_id' => 999999, // non-existent country
            'state_id' => 999999,
            'location_id' => 999999,
            'is_subsidiary' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaderForUser($user))
            ->postJson('/api/stores', $payload);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);
        $response->assertJsonValidationErrors(['name', 'country_id', 'state_id', 'location_id']);
    }

    public function test_address_number_sanitizes_alphanumeric_input(): void
    {
        $user = User::first();
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        $payload = [
            'name' => 'Almacen Don Pepe',
            'address' => 'Calle Falsa',
            'address_number' => '742B',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaderForUser($user))
            ->postJson('/api/stores', $payload);

        $response->assertStatus(201);
        $this->assertDatabaseHas('stores', [
            'name' => 'ALMACEN DON PEPE',
            'address_number' => 742,
        ]);
    }

    public function test_user_can_list_stores(): void
    {
        $user = User::first();
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        Stores::create([
            'name' => 'Comercio Para Listar',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
        ]);

        $response = $this->withHeaders($this->getAuthHeaderForUser($user))
            ->getJson('/api/stores?search=Comercio');

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }
}
