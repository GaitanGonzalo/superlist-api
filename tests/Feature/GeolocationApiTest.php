<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class GeolocationApiTest extends TestCase
{
    use RefreshDatabase;
    protected $seed = true;
    /**
     * Test GET /countries returns list of countries.
     */
    public function test_can_get_countries_list(): void
    {
        $response = $this->getJson('/api/countries');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            '*' => [
                'id',
                'name',
            ]
        ]);
    }

    /**
     * Test GET /api/countries with search query.
     */
    public function test_can_search_countries(): void
    {
        $response = $this->getJson('/api/countries?search=Argentina');

        $response->assertStatus(200);
        $this->assertNotEmpty($response->json());
        $this->assertEquals('Argentina', $response->json()[0]['name']);
    }

    /**
     * Test GET /api/countries/{country_id}/states returns states for that country.
     */
    public function test_can_get_states_by_country(): void
    {
        // Country 5 is Argentina
        $response = $this->getJson('/api/countries/5/states');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            '*' => [
                'id',
                'country_id',
                'name',
            ]
        ]);
        
        $states = $response->json();
        $this->assertNotEmpty($states);
        foreach ($states as $state) {
            $this->assertEquals(5, $state['country_id']);
        }
    }

    /**
     * Test GET /api/states/{state_id}/locations returns locations for that state.
     */
    public function test_can_get_locations_by_state(): void
    {
        // State 1818 has locations in LocalidadesLatan.sql
        $response = $this->getJson('/api/states/1818/locations');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            '*' => [
                'id',
                'state_id',
                'name',
            ]
        ]);

        $locations = $response->json();
        $this->assertNotEmpty($locations);
        foreach ($locations as $location) {
            $this->assertEquals(1818, $location['state_id']);
        }
    }

    /**
     * Test end-to-end user registration using IDs obtained from mobile local database (Argentina -> Buenos Aires -> D'Orbigny).
     */
    public function test_user_registration_with_mobile_offline_ids(): void
    {
        $payload = [
            'name' => 'Usuario Móvil',
            'last_name' => 'Test',
            'email' => 'mobile.geo.user@example.com',
            'password' => 'Password123!',
            'country_id' => 5,
            'state_id' => 1818,
            'location_id' => 8,
            'address' => 'Calle Falsa 123',
        ];

        $response = $this->postJson('/api/register', $payload);

        $response->assertStatus(201);
        $this->assertDatabaseHas('users', [
            'email' => 'mobile.geo.user@example.com',
            'country_id' => 5,
            'state_id' => 1818,
            'location_id' => 8,
        ]);
    }

    /**
     * Test predictive search on GET /api/states/{state_id}/locations?search=... returns ordered bounded results.
     */
    public function test_can_predictively_search_locations_by_state(): void
    {
        $response = $this->getJson('/api/states/1818/locations?search=Orb');

        $response->assertStatus(200);
        $locations = $response->json();
        $this->assertNotEmpty($locations);
        $this->assertLessThanOrEqual(50, count($locations));

        $names = array_column($locations, 'name');
        $this->assertTrue(
            collect($names)->contains(fn ($n) => str_contains(mb_strtolower($n, 'UTF-8'), 'orb'))
        );

        foreach ($locations as $location) {
            $this->assertEquals(1818, $location['state_id']);
        }
    }

    /**
     * Test GET /api/locations/{location_id} resolves a single locality and returns 404 when missing.
     */
    public function test_can_resolve_single_location_by_id(): void
    {
        $response = $this->getJson('/api/locations/8');

        $response->assertStatus(200)
            ->assertJson([
                'id' => 8,
                'state_id' => 1818,
            ]);
        $this->assertNotEmpty($response->json('name'));

        $notFound = $this->getJson('/api/locations/999999999');
        $notFound->assertStatus(404)
            ->assertJsonPath('success', false);
    }
}
