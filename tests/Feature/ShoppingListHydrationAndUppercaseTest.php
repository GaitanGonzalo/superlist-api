<?php

namespace Tests\Feature;

use App\Models\Countries;
use App\Models\Locations;
use App\Models\Products;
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

class ShoppingListHydrationAndUppercaseTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }

    public function test_lists_index_hydrates_from_shopping_lists_items_stores_and_products_tables(): void
    {
        $user = User::factory()->create(['role_id' => 3]);
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        $store = Stores::create([
            'name' => 'SUPERMERCADO NORTE',
            'address' => 'AV. RIVADAVIA 1234',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
            'user_creator_id' => $user->id,
        ]);

        $product = Products::create([
            'name' => 'LECHE ENTERA 1L',
            'ean_code' => '7799999000011',
            'user_creator_id' => $user->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        // Insert a list with empty store_name and a linked item with empty name to prove 3-table hydration
        $listId = DB::table('shopping_lists')->insertGetId([
            'user_id' => $user->id,
            'uuid' => (string) Str::uuid(),
            'store_id' => $store->id,
            'store_name' => '',
            'store_address' => null,
            'is_finished' => 0,
            'total_spent' => 0,
            'actual_total' => 0,
            'deleted' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('shopping_list_items')->insert([
            'shopping_list_id' => $listId,
            'uuid' => (string) Str::uuid(),
            'product_id' => $product->id,
            'name' => '',
            'quantity' => 2,
            'price' => 1500.0,
            'is_purchased' => 0,
            'deleted' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = $this->withHeaders($this->authHeaders($user))
            ->getJson('/api/lists');

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.data.0.store_name', 'SUPERMERCADO NORTE')
            ->assertJsonPath('data.data.0.store_address', 'AV. RIVADAVIA 1234')
            ->assertJsonPath('data.data.0.items.0.name', 'LECHE ENTERA 1L');
    }

    public function test_backend_normalizes_lists_stores_products_taxonomy_and_users_to_utf8_uppercase(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $headers = $this->authHeaders($admin);
        $country = Countries::first();
        $state = States::where('country_id', $country->id)->first();
        $location = Locations::where('state_id', $state->id)->first();

        // 1. Shopping list & item
        $listRes = $this->withHeaders($headers)->postJson('/api/lists', [
            'store_name' => 'almacén cañuelas',
            'store_address' => 'av. san martín 500',
            'product_list' => [
                [
                    'product_id' => null,
                    'name' => 'fideos moño 500gr',
                    'quantity' => 1,
                    'price' => 950.0,
                    'is_purchased' => false,
                ],
            ],
        ]);
        $listRes->assertStatus(201)
            ->assertJsonPath('data.store_name', 'ALMACÉN CAÑUELAS')
            ->assertJsonPath('data.store_address', 'AV. SAN MARTÍN 500')
            ->assertJsonPath('data.items.0.name', 'FIDEOS MOÑO 500GR');

        // 2. Store
        $storeRes = $this->withHeaders($headers)->postJson('/api/stores', [
            'name' => 'mercado ñandú',
            'razon_social' => 'ñandú s.a.',
            'address' => 'calle árbol',
            'cp' => 'c1425abc',
            'country_id' => $country->id,
            'state_id' => $state->id,
            'location_id' => $location->id,
            'is_subsidiary' => false,
        ]);
        $storeRes->assertStatus(201)
            ->assertJsonPath('data.name', 'MERCADO ÑANDÚ')
            ->assertJsonPath('data.razon_social', 'ÑANDÚ S.A.')
            ->assertJsonPath('data.address', 'CALLE ÁRBOL')
            ->assertJsonPath('data.cp', 'C1425ABC');

        // 3. Product
        $prodRes = $this->withHeaders($headers)->postJson('/api/products', [
            'name' => 'yerba mate orgánica',
            'ean_code' => '7798888777766',
            'caracteristics' => 'sin tacc',
            'weight' => 500,
            'um' => 'gr',
        ]);
        $prodRes->assertStatus(201)
            ->assertJsonPath('data.name', 'YERBA MATE ORGÁNICA')
            ->assertJsonPath('data.caracteristics', 'SIN TACC')
            ->assertJsonPath('data.um', 'GR')
            ->assertJsonPath('data.review_status', 'approved'); // enum untouched!

        // 4. Taxonomy (Category -> Rubro -> Subrubro)
        $catRes = $this->withHeaders($headers)->postJson('/api/categories', ['name' => 'almacén']);
        $catRes->assertStatus(201)->assertJsonPath('data.name', 'ALMACÉN');

        $rubroRes = $this->withHeaders($headers)->postJson('/api/rubros', [
            'category_id' => $catRes->json('data.id'),
            'name' => 'lácteos',
        ]);
        $rubroRes->assertStatus(201)->assertJsonPath('data.name', 'LÁCTEOS');

        $subRes = $this->withHeaders($headers)->postJson('/api/subrubros', [
            'rubro_id' => $rubroRes->json('data.id'),
            'name' => 'leches descremadas',
        ]);
        $subRes->assertStatus(201)->assertJsonPath('data.name', 'LECHES DESCREMADAS');

        // 5. User profile update keeps email untouched and uppercases name/last_name/address
        $profileRes = $this->withHeaders($headers)->patchJson('/api/user/update', [
            'name' => 'maría josé',
            'last_name' => 'pérez',
            'address' => 'belgrano sur',
        ]);
        $profileRes->assertStatus(200)
            ->assertJsonPath('name', 'MARÍA JOSÉ')
            ->assertJsonPath('last_name', 'PÉREZ')
            ->assertJsonPath('address', 'BELGRANO SUR')
            ->assertJsonPath('email', $admin->email);
    }
}
