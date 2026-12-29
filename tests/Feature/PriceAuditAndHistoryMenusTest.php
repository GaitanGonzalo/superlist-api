<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Products;
use App\Models\ProductsPricesStores;
use App\Models\Role;
use App\Models\Stores;
use App\Models\User;
use App\Models\UserFeature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class PriceAuditAndHistoryMenusTest extends TestCase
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

    public function test_price_audit_and_history_menus_exist_in_catalog_and_can_be_toggled_per_user(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $standard = User::factory()->create(['role_id' => Role::USER_ID]);

        // Both features exist in admin feature catalog (also exposed to control panel)
        $catalogRes = $this->withHeaders($this->authHeadersFor($admin))
            ->getJson('/api/admin/features');

        $catalogRes->assertStatus(200);
        $keys = collect($catalogRes->json('data'))->pluck('key')->all();
        $this->assertContains('menu.prices_products', $keys);
        $this->assertContains('menu.price_history', $keys);

        // Standard user does not have them enabled by default
        $menuBefore = $this->withHeaders($this->authHeadersFor($standard))
            ->getJson('/api/user/menu');
        $menuBefore->assertStatus(200);
        $this->assertNotContains('menu.prices_products', $menuBefore->json('data.enabled_keys'));
        $this->assertNotContains('menu.price_history', $menuBefore->json('data.enabled_keys'));

        // Admin enables both for standard user via /api/admin/users/{id}/menu-features/{key}
        $this->withHeaders($this->authHeadersFor($admin))
            ->putJson("/api/admin/users/{$standard->id}/menu-features/menu.prices_products", [
                'enabled' => true,
                'group_override_mode' => 'inherit',
            ])
            ->assertStatus(200);

        $this->withHeaders($this->authHeadersFor($admin))
            ->putJson("/api/admin/users/{$standard->id}/menu-features/menu.price_history", [
                'enabled' => true,
                'group_override_mode' => 'inherit',
            ])
            ->assertStatus(200);

        // Standard user now receives both menus
        $menuAfter = $this->withHeaders($this->authHeadersFor($standard))
            ->getJson('/api/user/menu');
        $menuAfter->assertStatus(200);
        $this->assertContains('menu.prices_products', $menuAfter->json('data.enabled_keys'));
        $this->assertContains('menu.price_history', $menuAfter->json('data.enabled_keys'));
    }

    public function test_admin_and_enabled_auditor_can_record_append_only_prices_and_standard_user_gets_403(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $standard = User::factory()->create(['role_id' => Role::USER_ID]);

        $store = Stores::create([
            'name' => 'SUPER AUDITORIA',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $admin->id,
            'deleted' => 0,
        ]);

        $product = Products::create([
            'name' => 'ARROZ GALLO ORO 1KG',
            'ean_code' => '7790007771111',
            'user_creator_id' => $admin->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        // Standard user without menu.prices_products gets 403
        $this->withHeaders($this->authHeadersFor($standard))
            ->postJson('/api/prices', [
                'store_id' => $store->id,
                'product_id' => $product->id,
                'price' => 2500,
            ])
            ->assertStatus(403);

        // Admin records initial price
        $firstRes = $this->withHeaders($this->authHeadersFor($admin))
            ->postJson('/api/prices', [
                'store_id' => $store->id,
                'product_id' => $product->id,
                'price' => 1000.00,
            ]);
        $firstRes->assertStatus(201)
            ->assertJsonPath('data.price', 1000)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.validation_status', 'valid');
        $firstId = $firstRes->json('data.id');

        // Admin edits/corrects price to 4500 (> 2.5x) -> append-only, NOT flagged as outlier, previous row immutable & inactive
        $secondRes = $this->withHeaders($this->authHeadersFor($admin))
            ->postJson('/api/prices', [
                'store_id' => $store->id,
                'product_id' => $product->id,
                'price' => 4500.00,
            ]);
        $secondRes->assertStatus(201)
            ->assertJsonPath('data.price', 4500)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.validation_status', 'valid');

        $firstRow = ProductsPricesStores::find($firstId);
        $this->assertNotNull($firstRow);
        $this->assertEquals(1000.00, (float) $firstRow->price);
        $this->assertFalse((bool) $firstRow->is_active);
    }

    public function test_user_with_prices_products_feature_can_moderate_flagged_requests_and_history_returns_user_name(): void
    {
        $auditor = User::factory()->create([
            'name' => 'ANA',
            'last_name' => 'AUDITORA',
            'role_id' => Role::USER_ID,
        ]);
        $otherUser = User::factory()->create([
            'name' => 'CARLOS',
            'last_name' => 'COMUNIDAD',
            'role_id' => Role::USER_ID,
        ]);

        $feature = Feature::where('key', 'menu.prices_products')->firstOrFail();
        UserFeature::create([
            'user_id' => $auditor->id,
            'feature_id' => $feature->id,
            'enabled' => true,
            'source' => 'manual',
            'group_override_mode' => UserFeature::GROUP_OVERRIDE_INHERIT,
        ]);

        $store = Stores::create([
            'name' => 'SUPER MODERACION',
            'country_id' => 5,
            'state_id' => 1819,
            'user_creator_id' => $auditor->id,
            'deleted' => 0,
        ]);

        $product = Products::create([
            'name' => 'FIDEOS MATARAZZO 500G',
            'ean_code' => '7790007772222',
            'user_creator_id' => $auditor->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $flagged = ProductsPricesStores::create([
            'user_id' => $otherUser->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => 3200.00,
            'is_active' => false,
            'recorded_at' => now(),
            'validation_status' => ProductsPricesStores::STATUS_FLAGGED_OUTLIER,
            'anomaly_reason' => 'Precio inusualmente alto',
        ]);

        // History endpoint returns user_name and filters by validation_status
        $historyRes = $this->withHeaders($this->authHeadersFor($auditor))
            ->getJson("/api/prices/history?store_id={$store->id}&product_id={$product->id}&validation_status=flagged_outlier");

        $historyRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $flagged->id)
            ->assertJsonPath('data.0.user_name', 'CARLOS COMUNIDAD');

        // Enabled auditor can approve the flagged price
        $reviewRes = $this->withHeaders($this->authHeadersFor($auditor))
            ->patchJson("/api/prices/{$flagged->id}/review", [
                'validation_status' => 'valid',
            ]);

        $reviewRes->assertStatus(200)
            ->assertJsonPath('data.validation_status', 'valid')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.user_name', 'CARLOS COMUNIDAD');
    }
}
