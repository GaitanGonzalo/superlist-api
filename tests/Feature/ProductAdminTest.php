<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Products;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ProductAdminTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function getAuthHeaderForUser(User $user): array
    {
        $token = JWTAuth::fromUser($user);
        return ['Authorization' => 'Bearer ' . $token];
    }

    public function test_admin_can_create_product_successfully(): void
    {
        $admin = User::factory()->create([
            'role_id' => 3, // Admin
        ]);

        $headers = $this->getAuthHeaderForUser($admin);
        $payload = [
            'name' => 'Arroz Integral 1kg',
            'ean_code' => '7791234567890',
            'brand_id' => 1,
            'caracteristics' => 'Sin TACC',
            'weight' => 1000,
            'um' => 'gr',
        ];

        $response = $this->postJson('/api/products', $payload, $headers);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Producto creado exitosamente',
            ])
            ->assertJsonPath('data.name', 'ARROZ INTEGRAL 1KG')
            ->assertJsonPath('data.ean_code', '7791234567890');

        $this->assertDatabaseHas('products', [
            'name' => 'ARROZ INTEGRAL 1KG',
            'ean_code' => '7791234567890',
            'user_creator_id' => $admin->id,
            'deleted' => 0,
        ]);
    }

    public function test_collaborator_can_create_product_successfully(): void
    {
        $collaborator = User::factory()->create([
            'role_id' => 2, // Collaborator
        ]);

        $headers = $this->getAuthHeaderForUser($collaborator);
        $payload = [
            'name' => 'Leche Descremada 1L',
            'ean_code' => '7799876543210',
            'weight' => 1000,
            'um' => 'ml',
        ];

        $response = $this->postJson('/api/products', $payload, $headers);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
            ]);

        $this->assertDatabaseHas('products', [
            'name' => 'LECHE DESCREMADA 1L',
            'ean_code' => '7799876543210',
            'user_creator_id' => $collaborator->id,
        ]);
    }

    public function test_standard_user_cannot_create_product(): void
    {
        $standardUser = User::factory()->create([
            'role_id' => 1, // Standard User
        ]);

        $headers = $this->getAuthHeaderForUser($standardUser);
        $payload = [
            'name' => 'Producto No Permitido',
            'ean_code' => '7790000000001',
        ];

        $response = $this->postJson('/api/products', $payload, $headers);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'No tiene permisos para administrar productos',
            ]);
    }

    public function test_cannot_create_product_with_duplicate_ean_code(): void
    {
        $admin = User::factory()->create([
            'role_id' => 3,
        ]);

        Products::create([
            'name' => 'Producto Existente',
            'ean_code' => '7791111111111',
            'user_creator_id' => $admin->id,
        ]);

        $headers = $this->getAuthHeaderForUser($admin);
        $payload = [
            'name' => 'Otro Producto',
            'ean_code' => '7791111111111',
        ];

        $response = $this->postJson('/api/products', $payload, $headers);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ean_code']);
    }
}
