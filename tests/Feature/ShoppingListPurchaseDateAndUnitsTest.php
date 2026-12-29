<?php

namespace Tests\Feature;

use App\Models\Products;
use App\Models\ProductsPricesStores;
use App\Models\Role;
use App\Models\ShoppingList;
use App\Models\Stores;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ShoppingListPurchaseDateAndUnitsTest extends TestCase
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

    public function test_shopping_list_persists_purchase_date_and_liter_unit(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        $store = Stores::create([
            'name' => 'SUPERMERCADO CENTRAL',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        $product = Products::create([
            'name' => 'LECHE SUELTA ENTERA',
            'ean_code' => '7790001112223',
            'user_creator_id' => $user->id,
            'weight' => 1,
            'um' => 'L',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $listUuid = (string) Str::uuid();
        $itemUuid = (string) Str::uuid();

        $createRes = $this->withHeaders($headers)->postJson('/api/lists', [
            'uuid' => $listUuid,
            'store_id' => (string) $store->id,
            'store_name' => $store->name,
            'purchase_date' => '2026-12-20',
            'product_list' => [
                [
                    'uuid' => $itemUuid,
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'quantity' => 2.5,
                    'unit' => 'L',
                    'price' => 1400.00,
                    'is_purchased' => true,
                ],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.purchase_date', '2026-12-20')
            ->assertJsonPath('data.items.0.unit', 'l')
            ->assertJsonPath('data.items.0.quantity', 2.5);

        $indexRes = $this->withHeaders($headers)->getJson('/api/lists');
        $indexRes->assertStatus(200)
            ->assertJsonPath('data.data.0.purchase_date', '2026-12-20')
            ->assertJsonPath('data.data.0.items.0.unit', 'l');

        // Update purchase_date via PUT
        $updateRes = $this->withHeaders($headers)->putJson("/api/lists/{$listUuid}", [
            'store_id' => (string) $store->id,
            'store_name' => $store->name,
            'purchase_date' => '2026-12-22',
            'product_list' => [
                [
                    'uuid' => $itemUuid,
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'quantity' => 3.0,
                    'unit' => 'l',
                    'price' => 1450.00,
                    'is_purchased' => true,
                ],
            ],
        ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.purchase_date', '2026-12-22')
            ->assertJsonPath('data.items.0.unit', 'l');
    }

    public function test_backdated_purchase_date_records_price_as_inactive_without_replacing_newer_active_price(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        $store = Stores::create([
            'name' => 'ALMACEN HISTORICO',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        $product = Products::create([
            'name' => 'ACEITE GIRASOL 1.5L',
            'ean_code' => '7790001119991',
            'user_creator_id' => $user->id,
            'weight' => 1.5,
            'um' => 'L',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        // Existing newer active price on 2026-12-28
        $newerPrice = ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => 1500.00,
            'is_active' => true,
            'recorded_at' => Carbon::parse('2026-12-28 10:00:00'),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);

        // Save a backdated list for 2026-12-20
        $res = $this->withHeaders($headers)->postJson('/api/lists', [
            'uuid' => (string) Str::uuid(),
            'store_id' => (string) $store->id,
            'store_name' => $store->name,
            'purchase_date' => '2026-12-20',
            'product_list' => [
                [
                    'uuid' => (string) Str::uuid(),
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'quantity' => 1,
                    'unit' => 'l',
                    'price' => 1350.00,
                    'is_purchased' => true,
                ],
            ],
        ]);

        $res->assertStatus(201);

        // Newer price remains active and untouched
        $this->assertTrue((bool) $newerPrice->fresh()->is_active);
        $this->assertEquals(1500.00, (float) $newerPrice->fresh()->price);

        // Backdated price was appended under 2026-12-20 as inactive
        $backdatedRow = ProductsPricesStores::where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->where('price', 1350.00)
            ->first();

        $this->assertNotNull($backdatedRow);
        $this->assertFalse((bool) $backdatedRow->is_active);
        $this->assertSame('2026-12-20', Carbon::parse($backdatedRow->recorded_at)->toDateString());
    }

    public function test_newer_purchase_date_deactivates_older_price_and_activates_new_price(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        $store = Stores::create([
            'name' => 'MERCADO ACTUAL',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        $product = Products::create([
            'name' => 'JUGO NARANJA 1L',
            'ean_code' => '7790001117775',
            'user_creator_id' => $user->id,
            'weight' => 1,
            'um' => 'L',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $olderPrice = ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => 1350.00,
            'is_active' => true,
            'recorded_at' => Carbon::parse('2026-12-20 12:00:00'),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);

        $res = $this->withHeaders($headers)->postJson('/api/lists', [
            'uuid' => (string) Str::uuid(),
            'store_id' => (string) $store->id,
            'store_name' => $store->name,
            'purchase_date' => '2026-12-28',
            'product_list' => [
                [
                    'uuid' => (string) Str::uuid(),
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'quantity' => 2,
                    'unit' => 'l',
                    'price' => 1480.00,
                    'is_purchased' => true,
                ],
            ],
        ]);

        $res->assertStatus(201);

        $this->assertFalse((bool) $olderPrice->fresh()->is_active);
        $this->assertEquals(1350.00, (float) $olderPrice->fresh()->price);

        $activeRow = ProductsPricesStores::where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->first();

        $this->assertNotNull($activeRow);
        $this->assertEquals(1480.00, (float) $activeRow->price);
        $this->assertSame('2026-12-28', Carbon::parse($activeRow->recorded_at)->toDateString());
    }

    public function test_item_endpoint_supports_liter_unit_and_uses_list_purchase_date(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        $store = Stores::create([
            'name' => 'AUTOSERVICIO SUR',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        $product = Products::create([
            'name' => 'AGUA MINERAL 2L',
            'ean_code' => '7790001115559',
            'user_creator_id' => $user->id,
            'weight' => 2,
            'um' => 'L',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $list = ShoppingList::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'store_id' => $store->id,
            'store_name' => $store->name,
            'purchase_date' => '2026-12-18',
            'deleted' => 0,
        ]);

        $itemRes = $this->withHeaders($headers)->postJson("/api/list/{$list->uuid}/item", [
            'uuid' => (string) Str::uuid(),
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => 1.5,
            'unit' => 'l',
            'price' => 980.00,
            'is_purchased' => true,
        ]);

        $itemRes->assertStatus(201)
            ->assertJsonPath('data.unit', 'l');

        $priceRow = ProductsPricesStores::where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->first();

        $this->assertNotNull($priceRow);
        $this->assertSame('2026-12-18', Carbon::parse($priceRow->recorded_at)->toDateString());
    }
}
