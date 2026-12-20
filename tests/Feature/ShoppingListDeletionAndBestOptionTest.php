<?php

namespace Tests\Feature;

use App\Models\Countries;
use App\Models\Locations;
use App\Models\Products;
use App\Models\ProductsPricesStores;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\States;
use App\Models\Stores;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ShoppingListDeletionAndBestOptionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }

    public function test_deleting_finished_list_soft_deletes_list_and_preserves_price_history_for_stats_and_best_option(): void
    {
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        $user = User::factory()->create([
            'role_id' => 1,
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
        ]);

        $storeA = Stores::create([
            'name' => 'SUPER AHORRO',
            'address' => 'AV. COLON 100',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
            'user_creator_id' => $user->id,
        ]);

        $product = Products::create([
            'name' => 'LECHE ENTERA 1L',
            'ean_code' => '7790001000001',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $listUuid = (string) Str::uuid();
        $createRes = $this->withHeaders($this->authHeaders($user))->postJson('/api/lists', [
            'uuid' => $listUuid,
            'store_id' => (string) $storeA->id,
            'store_name' => $storeA->name,
            'is_finished' => true,
            'total_spent' => 1250.0,
            'product_list' => [
                [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'quantity' => 1,
                    'price' => 1250.0,
                    'is_purchased' => true,
                ],
            ],
        ]);
        $createRes->assertStatus(201);

        // Delete the finished list
        $delRes = $this->withHeaders($this->authHeaders($user))->deleteJson("/api/lists/{$listUuid}");
        $delRes->assertStatus(200)->assertJsonPath('success', true);

        // List no longer appears in GET /api/lists
        $indexRes = $this->withHeaders($this->authHeaders($user))->getJson('/api/lists');
        $indexRes->assertStatus(200);
        $uuids = collect($indexRes->json('data.data'))->pluck('uuid')->all();
        $this->assertNotContains($listUuid, $uuids);

        // Price record STILL exists in products_prices_stores and is returned by GET /api/prices/history
        $this->assertDatabaseHas('products_prices_stores', [
            'store_id' => $storeA->id,
            'product_id' => $product->id,
            'price' => 1250.00,
        ]);

        $historyRes = $this->withHeaders($this->authHeaders($user))
            ->getJson("/api/prices/history?product_id={$product->id}");
        $historyRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.price', 1250)
            ->assertJsonPath('data.0.product_id', $product->id)
            ->assertJsonPath('data.0.product_name', 'LECHE ENTERA 1L')
            ->assertJsonPath('data.0.store_id', $storeA->id)
            ->assertJsonPath('data.0.store_name', 'SUPER AHORRO');
        $this->assertNotEmpty($historyRes->json('data.0.recorded_at'));
    }

    public function test_deleting_pending_list_flushes_unlogged_prices_before_soft_delete(): void
    {
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        $user = User::factory()->create([
            'role_id' => 1,
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
        ]);

        $store = Stores::create([
            'name' => 'MERCADO BARRIO',
            'address' => 'CALLE 9 450',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
            'user_creator_id' => $user->id,
        ]);

        $product = Products::create([
            'name' => 'FIDEOS MOÑO 500G',
            'ean_code' => '7790001000002',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        // Insert a pending list directly with priced item not yet logged in products_prices_stores
        $list = ShoppingList::create([
            'user_id' => $user->id,
            'uuid' => (string) Str::uuid(),
            'store_id' => $store->id,
            'store_name' => $store->name,
            'is_finished' => false,
            'total_spent' => 0,
            'actual_total' => 0,
            'deleted' => 0,
        ]);

        ShoppingListItem::create([
            'shopping_list_id' => $list->id,
            'uuid' => (string) Str::uuid(),
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 2,
            'price' => 980.50,
            'is_purchased' => false,
            'deleted' => 0,
        ]);

        $this->assertDatabaseMissing('products_prices_stores', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);

        $res = $this->withHeaders($this->authHeaders($user))->deleteJson("/api/lists/{$list->uuid}");
        $res->assertStatus(200)->assertJsonPath('success', true);

        $this->assertDatabaseHas('shopping_lists', ['id' => $list->id, 'deleted' => 1]);
        $this->assertDatabaseHas('products_prices_stores', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => 980.50,
        ]);
    }

    public function test_unauthorized_user_cannot_delete_another_users_list(): void
    {
        $owner = User::factory()->create(['role_id' => 1]);
        $intruder = User::factory()->create(['role_id' => 1]);

        $list = ShoppingList::create([
            'user_id' => $owner->id,
            'uuid' => (string) Str::uuid(),
            'store_name' => 'SIN COMERCIO DEFINIDO',
            'is_finished' => false,
            'deleted' => 0,
        ]);

        $res = $this->withHeaders($this->authHeaders($intruder))->deleteJson("/api/lists/{$list->uuid}");
        $res->assertStatus(404);
        $this->assertDatabaseHas('shopping_lists', ['id' => $list->id, 'deleted' => 0]);
    }

    public function test_best_option_uses_community_location_prices_and_supports_only_mine_filter(): void
    {
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        $userA = User::factory()->create([
            'role_id' => 1,
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
        ]);
        $userB = User::factory()->create([
            'role_id' => 1,
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
        ]);

        $cheapCommunityStore = Stores::create([
            'name' => 'MAYORISTA ECONOMICO',
            'address' => 'RUTA 9 KM 10',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
            'user_creator_id' => $userB->id,
        ]);

        $myStore = Stores::create([
            'name' => 'ALMACEN PROPIO',
            'address' => 'BELGRANO 200',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
            'user_creator_id' => $userA->id,
        ]);

        $product = Products::create([
            'name' => 'YERBA MATE 1KG',
            'ean_code' => '7790001000003',
            'user_creator_id' => $userA->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        // Community price from userB (cheaper)
        ProductsPricesStores::create([
            'user_id' => $userB->id,
            'store_id' => $cheapCommunityStore->id,
            'product_id' => $product->id,
            'price' => 3200.00,
        ]);

        // Own price from userA (older higher, then newer 3800)
        ProductsPricesStores::create([
            'user_id' => $userA->id,
            'store_id' => $myStore->id,
            'product_id' => $product->id,
            'price' => 4100.00,
        ]);
        ProductsPricesStores::create([
            'user_id' => $userA->id,
            'store_id' => $myStore->id,
            'product_id' => $product->id,
            'price' => 3800.00,
        ]);

        // Create a new list for userA with quantity 2
        $list = ShoppingList::create([
            'user_id' => $userA->id,
            'uuid' => (string) Str::uuid(),
            'store_name' => 'SIN COMERCIO DEFINIDO',
            'is_finished' => false,
            'deleted' => 0,
        ]);
        ShoppingListItem::create([
            'shopping_list_id' => $list->id,
            'uuid' => (string) Str::uuid(),
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 2,
            'price' => 0,
            'is_purchased' => false,
            'deleted' => 0,
        ]);

        // 1. Default community mode -> Mayorista Economico (6400) ranks before Almacen Propio (7600)
        $communityRes = $this->withHeaders($this->authHeaders($userA))
            ->getJson("/api/lists/{$list->uuid}/best-option");
        $communityRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.scope', 'location')
            ->assertJsonPath('data.options.0.store_id', $cheapCommunityStore->id)
            ->assertJsonPath('data.options.0.estimated_total', 6400)
            ->assertJsonPath('data.options.1.store_id', $myStore->id)
            ->assertJsonPath('data.options.1.estimated_total', 7600);

        // 2. only_mine=1 -> only Almacen Propio (7600, latest price 3800 * 2)
        $mineRes = $this->withHeaders($this->authHeaders($userA))
            ->getJson("/api/lists/{$list->uuid}/best-option?only_mine=1");
        $mineRes->assertStatus(200)
            ->assertJsonPath('data.scope', 'only_mine')
            ->assertJsonCount(1, 'data.options')
            ->assertJsonPath('data.options.0.store_id', $myStore->id)
            ->assertJsonPath('data.options.0.estimated_total', 7600);

        // 3. Ad-hoc POST /api/prices/best-option works for unsynced lists too
        $adhocRes = $this->withHeaders($this->authHeaders($userA))
            ->postJson('/api/prices/best-option', [
                'only_mine' => false,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
            ]);
        $adhocRes->assertStatus(200)
            ->assertJsonPath('data.options.0.store_id', $cheapCommunityStore->id)
            ->assertJsonPath('data.options.0.estimated_total', 3200);
    }
}
