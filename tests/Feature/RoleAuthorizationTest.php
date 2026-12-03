<?php

namespace Tests\Feature;

use App\Models\Countries;
use App\Models\Locations;
use App\Models\Products;
use App\Models\States;
use App\Models\Stores;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function getAuthHeaderForUser(User $user): array
    {
        $token = JWTAuth::fromUser($user);
        return ['Authorization' => 'Bearer ' . $token];
    }

    private function getLocationIds(): array
    {
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        return [
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
        ];
    }

    public function test_seeded_default_admin_user_has_role_id_3(): void
    {
        $admin = User::where('email', 'gaitan.jorgegonzalo959@gmail.com')->first();

        $this->assertNotNull($admin);
        $this->assertEquals(3, $admin->role_id);
        $this->assertTrue($admin->isAdmin());
    }

    public function test_user_model_authorization_helpers(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab1 = User::factory()->create(['role_id' => 2]);
        $collab2 = User::factory()->create(['role_id' => 2]);
        $standard = User::factory()->create(['role_id' => 1]);

        $productByCollab1 = Products::create([
            'name' => 'Producto Collab 1',
            'ean_code' => '7790001112221',
            'user_creator_id' => $collab1->id,
            'deleted' => 0,
        ]);

        $loc = $this->getLocationIds();
        $storeByCollab1 = Stores::create(array_merge([
            'name' => 'Comercio Collab 1',
            'user_creator_id' => $collab1->id,
            'is_subsidiary' => false,
        ], $loc));

        $legacyStore = Stores::create(array_merge([
            'name' => 'Comercio Legacy',
            'user_creator_id' => null,
            'is_subsidiary' => false,
        ], $loc));

        // Product permissions
        $this->assertTrue($admin->canEditProduct($productByCollab1));
        $this->assertTrue($collab1->canEditProduct($productByCollab1));
        $this->assertFalse($collab2->canEditProduct($productByCollab1));
        $this->assertFalse($standard->canEditProduct($productByCollab1));

        // Store permissions
        $this->assertTrue($admin->canEditStore($storeByCollab1));
        $this->assertTrue($collab1->canEditStore($storeByCollab1));
        $this->assertFalse($collab2->canEditStore($storeByCollab1));
        $this->assertFalse($standard->canEditStore($storeByCollab1));

        // Legacy store (null creator) only admin can edit
        $this->assertTrue($admin->canEditStore($legacyStore));
        $this->assertFalse($collab1->canEditStore($legacyStore));
        $this->assertFalse($standard->canEditStore($legacyStore));
    }

    public function test_admin_can_edit_any_product(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab = User::factory()->create(['role_id' => 2]);

        $product = Products::create([
            'name' => 'Leche Entera 1L',
            'ean_code' => '7791112223331',
            'user_creator_id' => $collab->id,
            'deleted' => 0,
        ]);

        $response = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->putJson("/api/products/{$product->id}", [
                'name' => 'Leche Entera 1L Editada por Admin',
                'ean_code' => '7791112223331',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Producto actualizado exitosamente',
            ])
            ->assertJsonPath('data.name', 'LECHE ENTERA 1L EDITADA POR ADMIN')
            ->assertJsonPath('data.user_creator_id', $collab->id);
    }

    public function test_collaborator_can_edit_own_product_but_not_others(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab1 = User::factory()->create(['role_id' => 2]);
        $collab2 = User::factory()->create(['role_id' => 2]);

        $productByCollab1 = Products::create([
            'name' => 'Fideos 500g',
            'ean_code' => '7791112223332',
            'user_creator_id' => $collab1->id,
            'deleted' => 0,
        ]);

        $productByAdmin = Products::create([
            'name' => 'Aceite Girasol 1.5L',
            'ean_code' => '7791112223333',
            'user_creator_id' => $admin->id,
            'deleted' => 0,
        ]);

        // Collab 1 edits own product -> 200
        $resOwn = $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->putJson("/api/products/{$productByCollab1->id}", [
                'name' => 'Fideos 500g Actualizado',
            ]);
        $resOwn->assertStatus(200)
            ->assertJsonPath('data.name', 'FIDEOS 500G ACTUALIZADO');

        // Collab 2 tries to edit Collab 1's product -> 403
        $resOtherCollab = $this->withHeaders($this->getAuthHeaderForUser($collab2))
            ->putJson("/api/products/{$productByCollab1->id}", [
                'name' => 'Intento Hack Collab 2',
            ]);
        $resOtherCollab->assertStatus(403)
            ->assertJson(['success' => false]);

        // Collab 1 tries to edit Admin's product -> 403
        $resAdminProd = $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->putJson("/api/products/{$productByAdmin->id}", [
                'name' => 'Intento Hack Admin Prod',
            ]);
        $resAdminProd->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_standard_user_cannot_edit_catalog_product(): void
    {
        $standard = User::factory()->create(['role_id' => 1]);
        $collab = User::factory()->create(['role_id' => 2]);

        $product = Products::create([
            'name' => 'Yerba Mate 1kg',
            'ean_code' => '7791112223334',
            'user_creator_id' => $collab->id,
            'deleted' => 0,
        ]);

        $response = $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->putJson("/api/products/{$product->id}", [
                'name' => 'Intento Usuario Normal',
            ]);

        $response->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_store_creation_records_user_creator_id_and_enforces_update_permissions(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab1 = User::factory()->create(['role_id' => 2]);
        $collab2 = User::factory()->create(['role_id' => 2]);
        $standard = User::factory()->create(['role_id' => 1]);
        $loc = $this->getLocationIds();

        // Standard user registers a store -> succeeds and records user_creator_id
        $createRes = $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->postJson('/api/stores', array_merge([
                'name' => 'Kiosco del Barrio',
                'address' => 'Calle 10',
                'address_number' => '123',
                'is_subsidiary' => false,
            ], $loc));

        $createRes->assertStatus(201)
            ->assertJsonPath('data.user_creator_id', $standard->id);

        $storeId = $createRes->json('data.id');

        // Standard user edits own store -> 200
        $editOwnStd = $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->putJson("/api/stores/{$storeId}", [
                'name' => 'Kiosco del Barrio Renovado',
            ]);
        $editOwnStd->assertStatus(200)
            ->assertJsonPath('data.name', 'KIOSCO DEL BARRIO RENOVADO');

        // Collab 1 creates a store
        $collabStoreRes = $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->postJson('/api/stores', array_merge([
                'name' => 'Supermercado Collab 1',
                'address' => 'Av. Libertador',
                'is_subsidiary' => false,
            ], $loc));
        $collabStoreRes->assertStatus(201)
            ->assertJsonPath('data.user_creator_id', $collab1->id);
        $collabStoreId = $collabStoreRes->json('data.id');

        // Collab 1 edits own store -> 200
        $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->putJson("/api/stores/{$collabStoreId}", ['name' => 'Supermercado Collab 1 V2'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'SUPERMERCADO COLLAB 1 V2');

        // Collab 2 tries to edit Collab 1's store -> 403
        $this->withHeaders($this->getAuthHeaderForUser($collab2))
            ->putJson("/api/stores/{$collabStoreId}", ['name' => 'Intento Collab 2'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Standard user tries to edit Collab 1's store -> 403
        $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->putJson("/api/stores/{$collabStoreId}", ['name' => 'Intento Std'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Admin edits Collab 1's store -> 200
        $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->putJson("/api/stores/{$collabStoreId}", ['name' => 'Editado por Admin'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'EDITADO POR ADMIN');
    }

    public function test_product_search_exposes_user_creator_id(): void
    {
        $collab = User::factory()->create(['role_id' => 2]);
        Products::create([
            'name' => 'GalletitasUnicasTest123',
            'ean_code' => '7791112223399',
            'user_creator_id' => $collab->id,
            'deleted' => 0,
        ]);

        $response = $this->withHeaders($this->getAuthHeaderForUser($collab))
            ->getJson('/api/products?search=GalletitasUnicasTest123');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.user_creator_id', $collab->id);
    }
}
