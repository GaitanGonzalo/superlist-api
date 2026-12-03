<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Products;
use App\Models\Rubro;
use App\Models\Subrubro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class CatalogTaxonomyAndUsersAdminTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function getAuthHeaderForUser(User $user): array
    {
        $token = JWTAuth::fromUser($user);
        return ['Authorization' => 'Bearer ' . $token];
    }

    public function test_cascading_taxonomy_crud_and_product_subrubro_assignment(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $headers = $this->getAuthHeaderForUser($admin);

        // 1. Create Category
        $catRes = $this->withHeaders($headers)
            ->postJson('/api/categories', ['name' => 'Almacén']);
        $catRes->assertStatus(201)
            ->assertJsonPath('data.name', 'ALMACÉN')
            ->assertJsonPath('data.user_creator_id', $admin->id);
        $categoryId = $catRes->json('data.id');

        // 2. Create Rubro under Category
        $rubroRes = $this->withHeaders($headers)
            ->postJson('/api/rubros', [
                'category_id' => $categoryId,
                'name' => 'Pastas Secas',
            ]);
        $rubroRes->assertStatus(201)
            ->assertJsonPath('data.category_id', $categoryId)
            ->assertJsonPath('data.name', 'PASTAS SECAS');
        $rubroId = $rubroRes->json('data.id');

        // 3. Create Subrubro under Rubro
        $subrubroRes = $this->withHeaders($headers)
            ->postJson('/api/subrubros', [
                'rubro_id' => $rubroId,
                'name' => 'Fideos Tallarines',
            ]);
        $subrubroRes->assertStatus(201)
            ->assertJsonPath('data.rubro_id', $rubroId)
            ->assertJsonPath('data.name', 'FIDEOS TALLARINES');
        $subrubroId = $subrubroRes->json('data.id');

        // 4. Query cascading GET endpoints
        $this->withHeaders($headers)
            ->getJson("/api/rubros?category_id={$categoryId}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withHeaders($headers)
            ->getJson("/api/subrubros?rubro_id={$rubroId}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // 5. Create Product linked to Category -> Rubro -> Subrubro
        $prodRes = $this->withHeaders($headers)
            ->postJson('/api/products', [
                'name' => 'Tallarines Don Vicente 500g',
                'ean_code' => '7797770001234',
                'products_category_id' => $categoryId,
                'rubro_id' => (string) $rubroId,
                'subrubro_id' => $subrubroId,
            ]);
        $prodRes->assertStatus(201)
            ->assertJsonPath('data.products_category_id', $categoryId)
            ->assertJsonPath('data.rubro_id', (string) $rubroId)
            ->assertJsonPath('data.subrubro_id', $subrubroId)
            ->assertJsonPath('data.review_status', Products::REVIEW_APPROVED);
    }

    public function test_taxonomy_role_and_ownership_authorization(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab1 = User::factory()->create(['role_id' => 2]);
        $collab2 = User::factory()->create(['role_id' => 2]);
        $standard = User::factory()->create(['role_id' => 1]);

        // Standard user forbidden from creating any taxonomy level
        $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->postJson('/api/categories', ['name' => 'Prohibida'])
            ->assertStatus(403);

        // Collab 1 creates Category -> Rubro -> Subrubro
        $cat = $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->postJson('/api/categories', ['name' => 'Bebidas'])
            ->assertStatus(201)
            ->json('data');

        $rubro = $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->postJson('/api/rubros', ['category_id' => $cat['id'], 'name' => 'Gaseosas'])
            ->assertStatus(201)
            ->json('data');

        $sub = $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->postJson('/api/subrubros', ['rubro_id' => $rubro['id'], 'name' => 'Cola'])
            ->assertStatus(201)
            ->json('data');

        // Collab 1 can edit own Category, Rubro, Subrubro
        $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->putJson("/api/categories/{$cat['id']}", ['name' => 'Bebidas y Jugos'])
            ->assertStatus(200);

        // Collab 2 CANNOT edit Collab 1's Category, Rubro, or Subrubro -> 403
        $this->withHeaders($this->getAuthHeaderForUser($collab2))
            ->putJson("/api/categories/{$cat['id']}", ['name' => 'Hack Cat'])
            ->assertStatus(403);
        $this->withHeaders($this->getAuthHeaderForUser($collab2))
            ->putJson("/api/rubros/{$rubro['id']}", ['name' => 'Hack Rubro'])
            ->assertStatus(403);
        $this->withHeaders($this->getAuthHeaderForUser($collab2))
            ->putJson("/api/subrubros/{$sub['id']}", ['name' => 'Hack Sub'])
            ->assertStatus(403);

        // Admin CAN edit Collab 1's Category, Rubro, Subrubro -> 200
        $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->putJson("/api/categories/{$cat['id']}", ['name' => 'Bebidas Admin'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'BEBIDAS ADMIN');
        $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->putJson("/api/rubros/{$rubro['id']}", ['name' => 'Gaseosas Admin'])
            ->assertStatus(200);
        $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->putJson("/api/subrubros/{$sub['id']}", ['name' => 'Cola Admin'])
            ->assertStatus(200);
    }

    public function test_admin_can_list_filter_active_users_and_update_roles(): void
    {
        $admin = User::factory()->create(['name' => 'AdminMaster', 'role_id' => 3]);
        $collab = User::factory()->create(['name' => 'JuanColab', 'role_id' => 2]);
        $standard = User::factory()->create(['name' => 'JuanNormal', 'role_id' => 1]);
        $deletedUser = User::factory()->create(['name' => 'JuanBorrado', 'role_id' => 1, 'deleted' => 1]);

        // Non-admins receive 403
        $this->withHeaders($this->getAuthHeaderForUser($collab))
            ->getJson('/api/admin/users')
            ->assertStatus(403);
        $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->getJson('/api/admin/users')
            ->assertStatus(403);

        // Admin searches by name "Juan" -> excludes deleted user (returns 2)
        $resSearch = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->getJson('/api/admin/users?search=Juan');
        $resSearch->assertStatus(200);
        $names = collect($resSearch->json('data'))->pluck('name')->all();
        $this->assertContains('JuanColab', $names);
        $this->assertContains('JuanNormal', $names);
        $this->assertNotContains('JuanBorrado', $names);

        // Admin filters by name "Juan" AND role_id = 2 -> returns only JuanColab
        $resFiltered = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->getJson('/api/admin/users?search=Juan&role_id=2');
        $resFiltered->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'JuanColab');

        // Admin promotes JuanNormal to Collaborator (role_id = 2)
        $promoteRes = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->patchJson("/api/admin/users/{$standard->id}/role", ['role_id' => 2]);
        $promoteRes->assertStatus(200)
            ->assertJsonPath('data.role_id', 2);
        $this->assertDatabaseHas('users', ['id' => $standard->id, 'role_id' => 2]);

        // Admin cannot change own role -> 422
        $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->patchJson("/api/admin/users/{$admin->id}/role", ['role_id' => 1])
            ->assertStatus(422);

        // Collaborator cannot change roles -> 403
        $this->withHeaders($this->getAuthHeaderForUser($collab))
            ->patchJson("/api/admin/users/{$standard->id}/role", ['role_id' => 3])
            ->assertStatus(403);
    }
}
