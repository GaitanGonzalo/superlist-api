<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AdminFeatureCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function createUserWithRole(int $roleId): User
    {
        return User::factory()->create([
            'role_id' => $roleId,
        ]);
    }

    private function authHeadersFor(User $user): array
    {
        $token = JWTAuth::fromUser($user);

        return [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ];
    }

    public function test_admin_can_crud_and_toggle_feature_catalog(): void
    {
        $admin = $this->createUserWithRole(Role::ADMIN_ID);
        $headers = $this->authHeadersFor($admin);

        // Create
        $createRes = $this->withHeaders($headers)->postJson('/api/admin/features', [
            'key' => 'smart_cart_split',
            'name' => 'División Inteligente de Compra',
            'description' => 'Divide ítems por mejor precio',
            'category' => 'shopping',
            'default_enabled' => false,
        ]);

        $createRes->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'key' => 'smart_cart_split',
                    'name' => 'División Inteligente de Compra',
                    'default_enabled' => false,
                    'is_active' => true,
                ],
            ]);

        // List
        $listRes = $this->withHeaders($headers)->getJson('/api/admin/features');
        $listRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.key', 'smart_cart_split');

        // Update
        $updateRes = $this->withHeaders($headers)->patchJson('/api/admin/features/smart_cart_split', [
            'name' => 'División Inteligente v2',
            'default_enabled' => true,
        ]);
        $updateRes->assertStatus(200)
            ->assertJsonPath('data.name', 'División Inteligente v2')
            ->assertJsonPath('data.default_enabled', true);

        // Toggle active -> false
        $toggleRes = $this->withHeaders($headers)->patchJson('/api/admin/features/smart_cart_split/toggle', [
            'is_active' => false,
        ]);
        $toggleRes->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('features', [
            'key' => 'smart_cart_split',
            'is_active' => false,
        ]);
    }

    public function test_standard_user_receives_403_on_admin_feature_catalog(): void
    {
        $user = $this->createUserWithRole(Role::USER_ID);
        $headers = $this->authHeadersFor($user);

        Feature::create([
            'key' => 'price_alerts',
            'name' => 'Alertas de Precio',
            'default_enabled' => false,
            'is_active' => true,
        ]);

        $this->withHeaders($headers)->getJson('/api/admin/features')->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/admin/features', [
            'key' => 'blocked_feature',
            'name' => 'Bloqueada',
        ])->assertStatus(403);
        $this->withHeaders($headers)->patchJson('/api/admin/features/price_alerts', [
            'name' => 'Intento',
        ])->assertStatus(403);
        $this->withHeaders($headers)->patchJson('/api/admin/features/price_alerts/toggle', [
            'is_active' => false,
        ])->assertStatus(403);
    }
}
