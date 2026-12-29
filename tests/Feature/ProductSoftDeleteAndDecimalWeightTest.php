<?php

namespace Tests\Feature;

use App\Models\Products;
use App\Models\ProductsPricesStores;
use App\Models\Role;
use App\Models\Stores;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ProductSoftDeleteAndDecimalWeightTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authHeadersFor(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . JWTAuth::fromUser($user),
            'Accept' => 'application/json',
        ];
    }

    public function test_admin_can_create_and_update_product_with_decimal_weight_6_25(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $headers = $this->authHeadersFor($admin);

        $createRes = $this->withHeaders($headers)->postJson('/api/products', [
            'name' => 'QUESO CREMOSO LA PAULINA',
            'ean_code' => '7790009996251',
            'weight' => 6.25,
            'um' => 'KG',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.weight', 6.25);

        $productId = $createRes->json('data.id');

        $updateRes = $this->withHeaders($headers)->putJson("/api/products/{$productId}", [
            'weight' => 1.75,
        ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.weight', 1.75);
    }

    public function test_admin_soft_deletes_product_sync_emits_removed_id_and_preserves_price_history(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $headers = $this->authHeadersFor($admin);

        $product = Products::create([
            'name' => 'DUPLICADO PRUEBA',
            'ean_code' => '7790009998888',
            'user_creator_id' => $admin->id,
            'weight' => 1.5,
            'um' => 'KG',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now()->subMinutes(10),
        ]);

        $store = Stores::create([
            'name' => 'SUPER TEST',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $admin->id,
            'deleted' => 0,
        ]);

        $priceRow = ProductsPricesStores::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'price' => 4500.0,
            'is_active' => true,
            'recorded_at' => now(),
            'validation_status' => 'valid',
        ]);

        $since = now()->subSeconds(5)->toIso8601String();

        $delRes = $this->withHeaders($headers)->deleteJson("/api/products/{$product->id}");
        $delRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $product->id);

        $this->assertSame(1, (int) $product->fresh()->deleted);

        // Excluded from active search
        $searchRes = $this->withHeaders($headers)->getJson('/api/products?search=DUPLICADO PRUEBA');
        $searchRes->assertStatus(200)
            ->assertJsonMissing(['id' => $product->id]);

        // Included in delta sync removed_ids
        $syncRes = $this->withHeaders($headers)->getJson('/api/products/sync?since=' . urlencode($since));
        $syncRes->assertStatus(200);
        $removedIds = $syncRes->json('removed_ids') ?? [];
        $this->assertContains($product->id, $removedIds);

        // Historical price row remains completely intact
        $this->assertDatabaseHas('products_prices_stores', [
            'id' => $priceRow->id,
            'product_id' => $product->id,
            'price' => 4500.0,
        ]);

        // EAN can be reused now that duplicate is soft-deleted
        $this->withHeaders($headers)->postJson('/api/products', [
            'name' => 'PRODUCTO CORREGIDO',
            'ean_code' => '7790009998888',
            'weight' => 6.25,
            'um' => 'KG',
        ])->assertStatus(201);
    }

    public function test_soft_delete_enforces_role_and_ownership_authorization(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $collab = User::factory()->create(['role_id' => Role::COLLABORATOR_ID]);
        $stdUser = User::factory()->create(['role_id' => Role::USER_ID]);

        $adminProduct = Products::create([
            'name' => 'PROD ADMIN',
            'ean_code' => '7790009991111',
            'user_creator_id' => $admin->id,
            'weight' => 1,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $collabProduct = Products::create([
            'name' => 'PROD COLAB',
            'ean_code' => '7790009992222',
            'user_creator_id' => $collab->id,
            'weight' => 1,
            'deleted' => 0,
            'review_status' => Products::REVIEW_PENDING,
        ]);

        // Standard user -> 403
        $this->withHeaders($this->authHeadersFor($stdUser))
            ->deleteJson("/api/products/{$collabProduct->id}")
            ->assertStatus(403);

        // Collaborator deleting Admin's product -> 403
        $this->withHeaders($this->authHeadersFor($collab))
            ->deleteJson("/api/products/{$adminProduct->id}")
            ->assertStatus(403);

        // Collaborator deleting own product -> 200
        $this->withHeaders($this->authHeadersFor($collab))
            ->deleteJson("/api/products/{$collabProduct->id}")
            ->assertStatus(200);

        $this->assertSame(1, (int) $collabProduct->fresh()->deleted);
        $this->assertSame(0, (int) $adminProduct->fresh()->deleted);
    }
}
