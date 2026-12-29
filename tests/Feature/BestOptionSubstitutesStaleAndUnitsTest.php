<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Products;
use App\Models\ProductsPricesStores;
use App\Models\Role;
use App\Models\Rubro;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\Stores;
use App\Models\Subrubro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class BestOptionSubstitutesStaleAndUnitsTest extends TestCase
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

    public function test_stale_price_over_90_days_is_flagged_and_can_be_excluded_via_include_stale_false(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        $storeOld = Stores::create([
            'name' => 'SUPER ANTIGUO',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);
        $storeFresh = Stores::create([
            'name' => 'SUPER RECIENTE',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        $product = Products::create([
            'name' => 'YERBA MATE PLAYADITO 1KG',
            'ean_code' => '7790005550001',
            'user_creator_id' => $user->id,
            'weight' => 1,
            'um' => 'KG',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $storeOld->id,
            'product_id' => $product->id,
            'price' => 3000.00,
            'is_active' => true,
            'recorded_at' => now()->subDays(115),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);

        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $storeFresh->id,
            'product_id' => $product->id,
            'price' => 3800.00,
            'is_active' => true,
            'recorded_at' => now()->subDays(10),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);

        // Default include_stale=true includes both and flags storeOld as stale
        $resWithStale = $this->withHeaders($headers)->postJson('/api/prices/best-option', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit' => 'u'],
            ],
        ]);

        $resWithStale->assertStatus(200)
            ->assertJsonPath('data.include_stale', true);

        $options = $resWithStale->json('data.options');
        $this->assertCount(2, $options);
        // Cheapest first (storeOld), marked stale
        $this->assertSame('SUPER ANTIGUO', $options[0]['store_name']);
        $this->assertSame(1, $options[0]['stale_count']);
        $this->assertTrue($options[0]['items'][0]['is_stale']);
        $this->assertGreaterThanOrEqual(114, $options[0]['items'][0]['age_days']);

        $this->assertSame('SUPER RECIENTE', $options[1]['store_name']);
        $this->assertSame(0, $options[1]['stale_count']);
        $this->assertFalse($options[1]['items'][0]['is_stale']);

        // include_stale=false excludes prices > 90 days
        $resFreshOnly = $this->withHeaders($headers)->postJson('/api/prices/best-option', [
            'include_stale' => false,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit' => 'u'],
            ],
        ]);

        $resFreshOnly->assertStatus(200)
            ->assertJsonPath('data.include_stale', false)
            ->assertJsonCount(1, 'data.options')
            ->assertJsonPath('data.options.0.store_name', 'SUPER RECIENTE');
    }

    public function test_level_1_substitute_matches_by_taxonomy_and_weight_within_25_percent(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        $category = Category::create(['name' => 'ALMACEN', 'deleted' => 0]);
        $rubro = Rubro::create(['name' => 'CONSERVAS', 'category_id' => $category->id, 'deleted' => 0]);
        $subrubro = Subrubro::create(['name' => 'ATUN', 'rubro_id' => $rubro->id, 'deleted' => 0]);

        $requested = Products::create([
            'name' => 'LOMITO ATUN VALDEZ 170G',
            'ean_code' => '7790005550101',
            'user_creator_id' => $user->id,
            'products_category_id' => $category->id,
            'rubro_id' => (string) $rubro->id,
            'subrubro_id' => $subrubro->id,
            'weight' => 170,
            'um' => 'G',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $substituteGoodWeight = Products::create([
            'name' => 'LOMITO ATUN BAHIA 170G',
            'ean_code' => '7790005550102',
            'user_creator_id' => $user->id,
            'products_category_id' => $category->id,
            'rubro_id' => (string) $rubro->id,
            'subrubro_id' => $subrubro->id,
            'weight' => 170,
            'um' => 'G',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        // Incompatible weight (>25% difference) should NOT beat good weight
        $substituteHuge = Products::create([
            'name' => 'ATUN INDUSTRIAL 1000G',
            'ean_code' => '7790005550103',
            'user_creator_id' => $user->id,
            'products_category_id' => $category->id,
            'rubro_id' => (string) $rubro->id,
            'subrubro_id' => $subrubro->id,
            'weight' => 1000,
            'um' => 'G',
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $store = Stores::create([
            'name' => 'SUPER BAHIA',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'product_id' => $substituteGoodWeight->id,
            'price' => 2100.00,
            'is_active' => true,
            'recorded_at' => now()->subDays(5),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);
        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'product_id' => $substituteHuge->id,
            'price' => 1800.00,
            'is_active' => true,
            'recorded_at' => now()->subDays(5),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);

        $res = $this->withHeaders($headers)->postJson('/api/prices/best-option', [
            'items' => [
                ['product_id' => $requested->id, 'quantity' => 2, 'unit' => 'u'],
            ],
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.options.0.store_name', 'SUPER BAHIA')
            ->assertJsonPath('data.options.0.exact_matched_count', 0)
            ->assertJsonPath('data.options.0.substitute_count', 1)
            ->assertJsonPath('data.options.0.matched_count', 1)
            ->assertJsonPath('data.options.0.estimated_total', 4200)
            ->assertJsonPath('data.options.0.items.0.is_substitute', true)
            ->assertJsonPath('data.options.0.items.0.match_level', 'substitute_taxonomy')
            ->assertJsonPath('data.options.0.items.0.requested_product_name', 'LOMITO ATUN VALDEZ 170G')
            ->assertJsonPath('data.options.0.items.0.substitute_product_name', 'LOMITO ATUN BAHIA 170G');
    }

    public function test_level_2_substitute_matches_by_core_tokens_and_exact_outranks_substitute(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        // No taxonomy assigned
        $requested = Products::create([
            'name' => 'LOMITO ATUN VALDEZ',
            'ean_code' => '7790005550201',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $substitute = Products::create([
            'name' => 'LOMITO ATUN BAHIA',
            'ean_code' => '7790005550202',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $storeExact = Stores::create([
            'name' => 'SUPER EXACTO',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);
        $storeSub = Stores::create([
            'name' => 'SUPER SUSTITUTO',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        // Even though substitute is slightly cheaper, exact match at equal coverage ranks first
        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $storeExact->id,
            'product_id' => $requested->id,
            'price' => 2300.00,
            'is_active' => true,
            'recorded_at' => now()->subDays(2),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);
        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $storeSub->id,
            'product_id' => $substitute->id,
            'price' => 1900.00,
            'is_active' => true,
            'recorded_at' => now()->subDays(2),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);

        $res = $this->withHeaders($headers)->postJson('/api/prices/best-option', [
            'items' => [
                ['product_id' => $requested->id, 'quantity' => 1, 'unit' => 'u'],
            ],
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.options.0.store_name', 'SUPER EXACTO')
            ->assertJsonPath('data.options.0.exact_matched_count', 1)
            ->assertJsonPath('data.options.0.substitute_count', 0)
            ->assertJsonPath('data.options.1.store_name', 'SUPER SUSTITUTO')
            ->assertJsonPath('data.options.1.exact_matched_count', 0)
            ->assertJsonPath('data.options.1.substitute_count', 1)
            ->assertJsonPath('data.options.1.items.0.match_level', 'substitute_tokens')
            ->assertJsonPath('data.options.1.items.0.substitute_product_name', 'LOMITO ATUN BAHIA');
    }

    public function test_best_option_calculates_decimal_quantities_for_grams_and_liters(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        $store = Stores::create([
            'name' => 'FIAMBRERIA Y LACTEOS',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $user->id,
            'deleted' => 0,
        ]);

        $ham = Products::create([
            'name' => 'JAMON COCIDO NATURAL',
            'ean_code' => '7790005550301',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);
        $milk = Products::create([
            'name' => 'LECHE SUELTA ENTERA',
            'ean_code' => '7790005550302',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'product_id' => $ham->id,
            'price' => 10000.00, // per kg
            'is_active' => true,
            'recorded_at' => now()->subDays(1),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);
        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'product_id' => $milk->id,
            'price' => 1400.00, // per liter
            'is_active' => true,
            'recorded_at' => now()->subDays(1),
            'validation_status' => ProductsPricesStores::STATUS_VALID,
        ]);

        $list = ShoppingList::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'store_name' => 'SIN COMERCIO DEFINIDO',
            'deleted' => 0,
        ]);
        ShoppingListItem::create([
            'uuid' => (string) Str::uuid(),
            'shopping_list_id' => $list->id,
            'product_id' => $ham->id,
            'name' => $ham->name,
            'quantity' => 250,
            'unit' => 'g',
            'price' => 0,
            'deleted' => 0,
        ]);
        ShoppingListItem::create([
            'uuid' => (string) Str::uuid(),
            'shopping_list_id' => $list->id,
            'product_id' => $milk->id,
            'name' => $milk->name,
            'quantity' => 1.5,
            'unit' => 'l',
            'price' => 0,
            'deleted' => 0,
        ]);

        $res = $this->withHeaders($headers)->getJson("/api/lists/{$list->uuid}/best-option");
        $res->assertStatus(200)
            ->assertJsonPath('data.options.0.estimated_total', 4600)
            ->assertJsonPath('data.options.0.items.0.unit', 'g')
            ->assertJsonPath('data.options.0.items.0.quantity', 250)
            ->assertJsonPath('data.options.0.items.0.subtotal', 2500)
            ->assertJsonPath('data.options.0.items.1.unit', 'l')
            ->assertJsonPath('data.options.0.items.1.quantity', 1.5)
            ->assertJsonPath('data.options.0.items.1.subtotal', 2100);
    }
}
