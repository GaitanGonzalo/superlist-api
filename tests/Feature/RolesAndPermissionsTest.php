<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
    }

    public function test_rbac_tables_and_core_roles_permissions_are_seeded_idempotently(): void
    {
        $this->assertDatabaseHas('roles', ['id' => 1, 'slug' => 'user', 'name' => 'Usuario']);
        $this->assertDatabaseHas('roles', ['id' => 2, 'slug' => 'collaborator', 'name' => 'Colaborador']);
        $this->assertDatabaseHas('roles', ['id' => 3, 'slug' => 'admin', 'name' => 'Admin']);

        $this->assertDatabaseHas('permissions', ['slug' => 'catalog.products.view']);
        $this->assertDatabaseHas('permissions', ['slug' => 'catalog.taxonomy.manage']);
        $this->assertDatabaseHas('permissions', ['slug' => 'users.view']);
        $this->assertDatabaseHas('permissions', ['slug' => 'users.manage_roles']);
        $this->assertDatabaseHas('permissions', ['slug' => 'roles.manage']);

        // Simulate bootstrap admin starting as standard user, then re-run seeder idempotently
        $owner = User::where('email', RolesAndPermissionsSeeder::BOOTSTRAP_ADMIN_EMAIL)->first();
        $this->assertNotNull($owner);
        $owner->role_id = 1;
        $owner->save();

        (new RolesAndPermissionsSeeder())->run();

        $this->assertSame(3, (int) $owner->fresh()->role_id);
        $this->assertSame(3, Role::count());
    }

    public function test_login_refresh_and_profile_return_integer_role_id_role_name_and_permissions(): void
    {
        $admin = User::where('email', RolesAndPermissionsSeeder::BOOTSTRAP_ADMIN_EMAIL)->first();
        $this->assertNotNull($admin);

        // Login
        $loginRes = $this->postJson('/api/login', [
            'email' => $admin->email,
            'password' => 'Prueba123',
        ]);
        $loginRes->assertStatus(200)
            ->assertJsonPath('user.role_id', 3)
            ->assertJsonPath('user.role_name', 'Admin');
        $this->assertContains('roles.manage', $loginRes->json('user.permissions'));
        $this->assertContains('catalog.products.view', $loginRes->json('user.permissions'));

        $token = $loginRes->json('auth_token');

        // Profile
        $profileRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/user/profile');
        $profileRes->assertStatus(200)
            ->assertJsonPath('role_id', 3)
            ->assertJsonPath('role_name', 'Admin');
        $this->assertContains('users.view', $profileRes->json('permissions'));

        // Refresh
        $refreshRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/refresh');
        $refreshRes->assertStatus(200)
            ->assertJsonPath('user.role_id', 3)
            ->assertJsonPath('user.role_name', 'Admin');
        $this->assertContains('roles.manage', $refreshRes->json('user.permissions'));
    }

    public function test_admin_can_list_roles_permissions_and_update_collaborator_permissions(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $collab = User::factory()->create(['role_id' => Role::COLLABORATOR_ID]);

        // List roles
        $rolesRes = $this->withHeaders($this->authHeaders($admin))
            ->getJson('/api/admin/roles');
        $rolesRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data');

        // List permissions
        $permsRes = $this->withHeaders($this->authHeaders($admin))
            ->getJson('/api/admin/permissions');
        $permsRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertGreaterThanOrEqual(10, count($permsRes->json('data')));

        // Update Collaborator permissions to include users.view
        $updateRes = $this->withHeaders($this->authHeaders($admin))
            ->putJson('/api/admin/roles/2/permissions', [
                'permission_slugs' => [
                    'catalog.products.view',
                    'catalog.products.create',
                    'users.view',
                ],
            ]);
        $updateRes->assertStatus(200)
            ->assertJsonPath('success', true);

        $updatedSlugs = $updateRes->json('data.permission_slugs');
        $this->assertContains('users.view', $updatedSlugs);
        $this->assertNotContains('catalog.taxonomy.manage', $updatedSlugs);

        // Fresh collaborator user reflects updated permissions
        $freshCollab = $collab->fresh()->load('role.permissions');
        $this->assertTrue($freshCollab->hasPermission('users.view'));
        $this->assertFalse($freshCollab->hasPermission('catalog.taxonomy.manage'));
    }

    public function test_admin_cannot_revoke_core_admin_permissions_and_non_admins_are_forbidden(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $collab = User::factory()->create(['role_id' => Role::COLLABORATOR_ID]);
        $standard = User::factory()->create(['role_id' => Role::USER_ID]);

        // Admin self-lockout guard -> 422
        $lockoutRes = $this->withHeaders($this->authHeaders($admin))
            ->putJson('/api/admin/roles/3/permissions', [
                'permission_slugs' => ['catalog.products.view'],
            ]);
        $lockoutRes->assertStatus(422)
            ->assertJsonPath('success', false);

        // Non-admins -> 403 on all role/permission endpoints
        foreach ([$collab, $standard] as $nonAdmin) {
            $headers = $this->authHeaders($nonAdmin);
            $this->withHeaders($headers)->getJson('/api/admin/roles')->assertStatus(403);
            $this->withHeaders($headers)->getJson('/api/admin/permissions')->assertStatus(403);
            $this->withHeaders($headers)->putJson('/api/admin/roles/2/permissions', [
                'permission_slugs' => ['stores.manage'],
            ])->assertStatus(403);
        }
    }
}
