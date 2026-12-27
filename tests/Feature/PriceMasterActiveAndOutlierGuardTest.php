<?php

namespace Tests\Feature;

use App\Models\Countries;
use App\Models\Locations;
use App\Models\Products;
use App\Models\ProductsPricesStores;
use App\Models\States;
use App\Models\Stores;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class PriceMasterActiveAndOutlierGuardTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }

    private function createFixture(): array
    {
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        $user1 = User::factory()->create([
            'role_id' => 1,
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
        ]);
        $user2 = User::factory()->create([
            'role_id' => 1,
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
        ]);
        $admin = User::factory()->create([
            'role_id' => 3,
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
        ]);

        $store = Stores::create([
            'name' => 'SUPER TEST ACTIVO',
            'address' => 'AV. PRINCIPAL 123',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
            'user_creator_id' => $user1->id,
        ]);

        $product = Products::create([
            'name' => 'ACEITE GIRASOL 900ML',
            'ean_code' => '7790005550001',
            'user_creator_id' => $admin->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        return [$user1, $user2, $admin, $store, $product];
    }

    public function test_newer_price_deactivates_previous_and_backdated_price_stays_inactive(): void
    {
        [$user1, , , $store, $product] = $this->createFixture();
        $headers = $this->authHeaders($user1);

        $t1 = now()->subDays(2)->toIso8601String();
        $t2 = now()->subDay()->toIso8601String();
        $t0 = now()->subDays(4)->toIso8601String();

        // 1. Initial price at T1 -> active
        $res1 = $this->withHeaders($headers)->postJson('/api/prices/report-batch', [
            'reports' => [
                ['store_id' => $store->id, 'product_id' => $product->id, 'price' => 1200.00, 'recorded_at' => $t1],
            ],
        ]);
        $res1->assertStatus(200)->assertJsonPath('data.accepted', 1);

        // 2. Newer valid price at T2 -> deactivates T1, activates T2
        $res2 = $this->withHeaders($headers)->postJson('/api/prices/report-batch', [
            'reports' => [
                ['store_id' => $store->id, 'product_id' => $product->id, 'price' => 1350.00, 'recorded_at' => $t2],
            ],
        ]);
        $res2->assertStatus(200)->assertJsonPath('data.accepted', 1);

        // 3. Backdated older price at T0 -> stored as inactive, T2 remains active
        $res3 = $this->withHeaders($headers)->postJson('/api/prices/report-batch', [
            'reports' => [
                ['store_id' => $store->id, 'product_id' => $product->id, 'price' => 1150.00, 'recorded_at' => $t0],
            ],
        ]);
        $res3->assertStatus(200)->assertJsonPath('data.accepted', 1);

        // 4. Idempotent retry of T2 -> skipped
        $resRetry = $this->withHeaders($headers)->postJson('/api/prices/report-batch', [
            'reports' => [
                ['store_id' => $store->id, 'product_id' => $product->id, 'price' => 1350.00, 'recorded_at' => $t2],
            ],
        ]);
        $resRetry->assertStatus(200)->assertJsonPath('data.skipped', 1);

        // Verify exact single active row invariant
        $activeRows = ProductsPricesStores::where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->get();

        $this->assertCount(1, $activeRows);
        $this->assertEquals(1350.00, (float) $activeRows->first()->price);

        // Total historical rows = 3 (immutable prices preserved)
        $this->assertEquals(
            3,
            ProductsPricesStores::where('store_id', $store->id)->where('product_id', $product->id)->count()
        );
    }

    public function test_outlier_is_flagged_inactive_and_excluded_from_best_option_until_consensus_or_admin(): void
    {
        [$user1, $user2, $admin, $store, $product] = $this->createFixture();

        // Establish baseline active price = 1000.00
        $this->withHeaders($this->authHeaders($user1))->postJson('/api/prices/report-batch', [
            'reports' => [
                ['store_id' => $store->id, 'product_id' => $product->id, 'price' => 1000.00],
            ],
        ])->assertStatus(200)->assertJsonPath('data.accepted', 1);

        // Single user reports extreme high price = 9500.00 -> flagged_outlier, is_active = false
        $outlierRes = $this->withHeaders($this->authHeaders($user1))->postJson('/api/prices/report-batch', [
            'reports' => [
                ['store_id' => $store->id, 'product_id' => $product->id, 'price' => 9500.00],
            ],
        ]);
        $outlierRes->assertStatus(200)
            ->assertJsonPath('data.flagged', 1)
            ->assertJsonPath('data.accepted', 0);

        $this->assertDatabaseHas('products_prices_stores', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => 9500.00,
            'is_active' => 0,
            'validation_status' => 'flagged_outlier',
            'anomaly_reason' => 'outlier_too_high',
        ]);

        // Best Option MUST still evaluate using active valid 1000.00, NOT 9500.00
        $bestRes = $this->withHeaders($this->authHeaders($user2))->postJson('/api/prices/best-option', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);
        $bestRes->assertStatus(200)
            ->assertJsonPath('data.options.0.store_id', $store->id)
            ->assertJsonPath('data.options.0.estimated_total', 1000);

        // Now user1 reports real inflation jump = 3000.00 -> initially flagged_outlier
        $this->withHeaders($this->authHeaders($user1))->postJson('/api/prices/report-batch', [
            'reports' => [
                ['store_id' => $store->id, 'product_id' => $product->id, 'price' => 3000.00],
            ],
        ])->assertStatus(200)->assertJsonPath('data.flagged', 1);

        // Distinct user2 reports concordant 3100.00 (within ±15%) -> community consensus promotes to active valid!
        $consensusRes = $this->withHeaders($this->authHeaders($user2))->postJson('/api/prices/report-batch', [
            'reports' => [
                ['store_id' => $store->id, 'product_id' => $product->id, 'price' => 3100.00],
            ],
        ]);
        $consensusRes->assertStatus(200)
            ->assertJsonPath('data.accepted', 1)
            ->assertJsonPath('data.flagged', 0);

        // Best Option now reflects consensus active price 3100.00
        $bestAfterConsensus = $this->withHeaders($this->authHeaders($user2))->postJson('/api/prices/best-option', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);
        $bestAfterConsensus->assertStatus(200)
            ->assertJsonPath('data.options.0.estimated_total', 3100);

        // Admin moderation: non-admin receives 403; admin can reject the earlier 9500 outlier
        $flaggedRow = ProductsPricesStores::where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->where('price', 9500.00)
            ->firstOrFail();

        $this->withHeaders($this->authHeaders($user1))
            ->patchJson("/api/prices/{$flaggedRow->id}/review", ['validation_status' => 'rejected'])
            ->assertStatus(403);

        $this->withHeaders($this->authHeaders($admin))
            ->patchJson("/api/prices/{$flaggedRow->id}/review", ['validation_status' => 'rejected'])
            ->assertStatus(200)
            ->assertJsonPath('data.validation_status', 'rejected')
            ->assertJsonPath('data.is_active', false);
    }
}
