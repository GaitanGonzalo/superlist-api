<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Products;
use App\Models\ProductsPricesStores;
use App\Models\Rubro;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\Stores;
use App\Models\Subrubro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class FlexibleListItemsAndProgressiveCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }

    public function test_saving_list_with_all_three_variants_and_omitted_totals_succeeds_without_db_errors(): void
    {
        $user = User::factory()->create(['role_id' => 1]);
        $headers = $this->authHeaders($user);

        // Variant 1: existing catalog product
        $catalogProduct = Products::create([
            'name' => 'LECHE ENTERA 1L',
            'ean_code' => '7790001000001',
            'user_creator_id' => $user->id,
            'review_status' => Products::REVIEW_APPROVED,
            'deleted' => 0,
        ]);

        // Variant 2: quick product with Name + EAN and no taxonomy
        $quickResponse = $this->postJson('/api/products/quick', [
            'name' => 'fideos moñito 500g',
            'ean_code' => '7790001000002',
        ], $headers);
        $quickResponse->assertStatus(201);
        $quickProductId = $quickResponse->json('data.id');

        $store = Stores::create([
            'uuid' => 'store-flex-1',
            'name' => 'SUPER MERCADO FLEX',
            'address' => 'AV. SIEMPRE VIVA 123',
            'country_id' => 1,
            'state_id' => 1,
            'location_id' => 1,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        // Save list mixing Variant 1, Variant 2, and Variant 3 (null + 0 product_id) with null/omitted totals
        $response = $this->postJson('/api/lists', [
            'uuid' => 'list-flex-3-variants',
            'store_id' => (string) $store->id,
            'store_name' => $store->name,
            'total_spent' => null,
            'actual_total' => null,
            'product_list' => [
                [
                    'uuid' => 'item-v1',
                    'product_id' => $catalogProduct->id,
                    'name' => $catalogProduct->name,
                    'quantity' => 2,
                    'price' => 1200.50,
                    'is_purchased' => true,
                ],
                [
                    'uuid' => 'item-v2',
                    'product_id' => $quickProductId,
                    'name' => 'fideos moñito 500g',
                    'quantity' => 1,
                    'price' => 950.00,
                    'is_purchased' => true,
                ],
                [
                    'uuid' => 'item-v3-null',
                    'product_id' => null,
                    'name' => 'pan casero sin código',
                    'quantity' => 1,
                    'price' => null,
                    'is_purchased' => false,
                ],
                [
                    'uuid' => 'item-v3-zero',
                    'product_id' => 0,
                    'name' => 'verdura suelta',
                    'quantity' => 3,
                    'price' => 500.00,
                    'is_purchased' => true,
                ],
            ],
        ], $headers);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('shopping_list_items', [
            'uuid' => 'item-v1',
            'product_id' => $catalogProduct->id,
            'name' => 'LECHE ENTERA 1L',
        ]);
        $this->assertDatabaseHas('shopping_list_items', [
            'uuid' => 'item-v2',
            'product_id' => $quickProductId,
            'name' => 'FIDEOS MOÑITO 500G',
        ]);
        $this->assertDatabaseHas('shopping_list_items', [
            'uuid' => 'item-v3-null',
            'product_id' => null,
            'name' => 'PAN CASERO SIN CÓDIGO',
        ]);
        $this->assertDatabaseHas('shopping_list_items', [
            'uuid' => 'item-v3-zero',
            'product_id' => null,
            'name' => 'VERDURA SUELTA',
        ]);

        // Historical prices recorded ONLY for cataloged items (Variant 1 & Variant 2)
        $this->assertDatabaseHas('products_prices_stores', [
            'store_id' => $store->id,
            'product_id' => $catalogProduct->id,
            'price' => 1200.50,
        ]);
        $this->assertDatabaseHas('products_prices_stores', [
            'store_id' => $store->id,
            'product_id' => $quickProductId,
            'price' => 950.00,
        ]);
        $this->assertEquals(2, ProductsPricesStores::where('store_id', $store->id)->count());
    }

    public function test_quick_product_endpoint_supports_all_roles_idempotent_ean_and_creator_search(): void
    {
        $standardUser = User::factory()->create(['role_id' => 1]);
        $otherUser = User::factory()->create(['role_id' => 1]);
        $admin = User::factory()->create(['role_id' => 3]);

        // Standard user creates quick product without category -> 201 pending
        $createRes = $this->postJson('/api/products/quick', [
            'name' => 'yerba cañuelas suave',
            'ean_code' => '7790387000111',
        ], $this->authHeaders($standardUser));

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('existed', false)
            ->assertJsonPath('data.name', 'YERBA CAÑUELAS SUAVE')
            ->assertJsonPath('data.ean_code', '7790387000111')
            ->assertJsonPath('data.review_status', Products::REVIEW_PENDING)
            ->assertJsonPath('data.products_category_id', null)
            ->assertJsonPath('data.rubro_id', null)
            ->assertJsonPath('data.subrubro_id', null);

        $createdId = $createRes->json('data.id');

        // Re-submitting same EAN by another user reuses existing product (HTTP 200, existed: true)
        $reuseRes = $this->postJson('/api/products/quick', [
            'name' => 'Otro Nombre Distinto',
            'ean_code' => '7790387000111',
        ], $this->authHeaders($otherUser));

        $reuseRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('existed', true)
            ->assertJsonPath('data.id', $createdId);

        $this->assertEquals(1, Products::where('ean_code', '7790387000111')->count());

        // Creator sees own pending product in search
        $creatorSearch = $this->getJson('/api/products?search=CAÑUELAS', $this->authHeaders($standardUser));
        $creatorSearch->assertStatus(200);
        $this->assertTrue(collect($creatorSearch->json('data'))->contains('id', $createdId));

        // Other standard user does NOT see unapproved pending product
        $otherSearch = $this->getJson('/api/products?search=CAÑUELAS', $this->authHeaders($otherUser));
        $otherSearch->assertStatus(200);
        $this->assertFalse(collect($otherSearch->json('data'))->contains('id', $createdId));

        // Admin creates quick product without taxonomy -> immediately approved
        $adminRes = $this->postJson('/api/products/quick', [
            'name' => 'aceite oliva extra virgen',
            'ean_code' => '7790387000222',
        ], $this->authHeaders($admin));

        $adminRes->assertStatus(201)
            ->assertJsonPath('existed', false)
            ->assertJsonPath('data.review_status', Products::REVIEW_APPROVED)
            ->assertJsonPath('data.reviewed_by', $admin->id);
    }

    public function test_promote_list_item_links_product_records_immutable_price_and_blocks_non_owner(): void
    {
        $owner = User::factory()->create(['role_id' => 1]);
        $intruder = User::factory()->create(['role_id' => 1]);

        $category = Category::create(['name' => 'ALMACÉN', 'deleted' => 0]);
        $rubro = Rubro::create(['name' => 'INFUSIONES', 'category_id' => $category->id, 'deleted' => 0]);
        $subrubro = Subrubro::create(['name' => 'YERBAS', 'rubro_id' => $rubro->id, 'deleted' => 0]);

        $store = Stores::create([
            'uuid' => 'store-promote-1',
            'name' => 'ALMACÉN BARRIO',
            'country_id' => 1,
            'state_id' => 1,
            'location_id' => 1,
            'user_creator_id' => $owner->id,
            'deleted' => 0,
        ]);

        $list = ShoppingList::create([
            'user_id' => $owner->id,
            'uuid' => 'list-promote-1',
            'store_id' => $store->id,
            'store_name' => $store->name,
            'total_spent' => 2500.00,
            'actual_total' => 2500.00,
            'deleted' => 0,
        ]);

        $item = ShoppingListItem::create([
            'shopping_list_id' => $list->id,
            'uuid' => 'item-free-1',
            'product_id' => null,
            'name' => 'YERBA MATE ORGANICA',
            'quantity' => 1,
            'price' => 2500.00,
            'is_purchased' => 1,
            'deleted' => 0,
        ]);

        // Intruder cannot promote owner's item
        $forbiddenRes = $this->postJson(
            "/api/list/{$list->uuid}/item/{$item->uuid}/promote",
            ['ean_code' => '7790387999888'],
            $this->authHeaders($intruder)
        );
        $forbiddenRes->assertStatus(404);
        $this->assertNull($item->fresh()->product_id);

        // Owner promotes free-text item with EAN + optional taxonomy
        $promoteRes = $this->postJson(
            "/api/list/{$list->uuid}/item/{$item->uuid}/promote",
            [
                'ean_code' => '7790387999888',
                'products_category_id' => $category->id,
                'rubro_id' => (string) $rubro->id,
                'subrubro_id' => $subrubro->id,
            ],
            $this->authHeaders($owner)
        );

        $promoteRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('existed', false)
            ->assertJsonPath('data.uuid', 'item-free-1')
            ->assertJsonPath('product.ean_code', '7790387999888')
            ->assertJsonPath('product.products_category_id', $category->id)
            ->assertJsonPath('product.subrubro_id', $subrubro->id);

        $linkedProductId = $promoteRes->json('product.id');
        $this->assertEquals($linkedProductId, $item->fresh()->product_id);

        // Immutable price history appended for (store_id, product_id, 2500.00)
        $this->assertDatabaseHas('products_prices_stores', [
            'store_id' => $store->id,
            'product_id' => $linkedProductId,
            'price' => 2500.00,
        ]);
    }
}
