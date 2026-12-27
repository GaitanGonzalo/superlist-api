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

class MultiTermProductSearchTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }

    public function test_products_search_splits_terms_independently_of_order_and_matches_characteristics_and_ean(): void
    {
        $user = User::factory()->create(['role_id' => 1]);
        $headers = $this->authHeaders($user);

        $lecheDescremada = Products::create([
            'name' => 'LECHE LA SERENISIMA DESCREMADA 1L',
            'ean_code' => '7790742000010',
            'caracteristics' => 'SIN TACC',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $lecheEntera = Products::create([
            'name' => 'LECHE LA SERENISIMA ENTERA 1L',
            'ean_code' => '7790742000027',
            'caracteristics' => 'CLASICA',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        // 1. Out-of-order non-contiguous terms ("1l leche") match both
        $resOutOfOrder = $this->withHeaders($headers)->getJson('/api/products?search=1l+leche');
        $resOutOfOrder->assertStatus(200);
        $ids1 = collect($resOutOfOrder->json('data'))->pluck('id')->all();
        $this->assertContains($lecheDescremada->id, $ids1);
        $this->assertContains($lecheEntera->id, $ids1);

        // 2. Adding "descremada" excludes entera
        $resNarrow = $this->withHeaders($headers)->getJson('/api/products?search=descremada+leche');
        $resNarrow->assertStatus(200);
        $ids2 = collect($resNarrow->json('data'))->pluck('id')->all();
        $this->assertContains($lecheDescremada->id, $ids2);
        $this->assertNotContains($lecheEntera->id, $ids2);

        // 3. Cross-field match (name + caracteristics) with extra spaces
        $resCross = $this->withHeaders($headers)->getJson('/api/products?search=' . urlencode('  leche   tacc  '));
        $resCross->assertStatus(200);
        $ids3 = collect($resCross->json('data'))->pluck('id')->all();
        $this->assertContains($lecheDescremada->id, $ids3);
        $this->assertNotContains($lecheEntera->id, $ids3);

        // 4. EAN search with surrounding whitespace
        $resEan = $this->withHeaders($headers)->getJson('/api/products?search=' . urlencode('  7790742000010  '));
        $resEan->assertStatus(200);
        $ids4 = collect($resEan->json('data'))->pluck('id')->all();
        $this->assertEquals([$lecheDescremada->id], $ids4);
    }

    public function test_store_products_search_supports_multi_term_and_returns_latest_price(): void
    {
        $user = User::factory()->create(['role_id' => 1]);
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        $store = Stores::create([
            'name' => 'SUPER MERCADO TEST',
            'address' => 'CALLE 1',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
            'user_creator_id' => $user->id,
        ]);

        $product = Products::create([
            'name' => 'FIDEOS MATARAZZO TALLARIN UNICO99 500G',
            'ean_code' => '7790070411119',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        ProductsPricesStores::create([
            'user_id' => $user->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => 1450.00,
        ]);

        $res = $this->withHeaders($this->authHeaders($user))
            ->getJson("/api/stores/{$store->id}/products?search=500g+unico99+fideos");

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.latest_price', 1450);
    }
}
