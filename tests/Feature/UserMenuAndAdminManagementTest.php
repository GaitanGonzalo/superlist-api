<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\MenuGroup;
use App\Models\Role;
use App\Models\User;
use App\Models\UserFeature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\SignsControlPanelRequests;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class UserMenuAndAdminManagementTest extends TestCase
{
    use RefreshDatabase;
    use SignsControlPanelRequests;

    protected $seed = true;

    private function authHeadersFor(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . JWTAuth::fromUser($user),
            'Accept' => 'application/json',
        ];
    }

    public function test_user_menu_endpoint_respects_per_user_disable_and_ungroup_overrides(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $collaborator = User::factory()->create(['role_id' => Role::COLLABORATOR_ID]);

        // Admin disables menu.stores and ungroups menu.catalog_products for collaborator
        $this->withHeaders($this->authHeadersFor($admin))
            ->putJson("/api/admin/users/{$collaborator->id}/menu-features/menu.stores", [
                'enabled' => false,
                'group_override_mode' => 'inherit',
                'reason' => 'Hide stores for collaborator',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.feature.enabled', false);

        $this->withHeaders($this->authHeadersFor($admin))
            ->putJson("/api/admin/users/{$collaborator->id}/menu-features/menu.catalog_products", [
                'enabled' => true,
                'group_override_mode' => 'ungrouped',
                'reason' => 'Pin products to root',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.feature.group_override_mode', 'ungrouped')
            ->assertJsonPath('data.feature.menu_group', null);

        // Collaborator fetches resolved menu
        $menuRes = $this->withHeaders($this->authHeadersFor($collaborator))
            ->getJson('/api/user/menu');

        $menuRes->assertStatus(200)
            ->assertJsonPath('success', true);

        $data = $menuRes->json('data');
        $rootKeys = array_column($data['root_items'], 'key');

        $this->assertNotContains('menu.stores', $data['enabled_keys']);
        $this->assertContains('menu.catalog_products', $rootKeys);

        $this->assertDatabaseHas('control_audit_logs', [
            'action' => 'feature.override.upsert',
            'target_type' => 'user',
            'target_id' => (string) $collaborator->id,
            'reason' => 'Pin products to root',
        ]);
    }

    public function test_admin_can_crud_menu_groups_and_delete_safely_cleans_references(): void
    {
        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($admin);

        // Create group
        $createRes = $this->withHeaders($headers)->postJson('/api/admin/menu-groups', [
            'key' => 'compras_extra',
            'name' => 'Compras Extra',
            'icon' => 'shopping_bag',
            'sort_order' => 5,
        ]);
        $createRes->assertStatus(201)->assertJsonPath('data.key', 'compras_extra');
        $groupId = $createRes->json('data.id');

        // Assign user override to this group
        $this->withHeaders($headers)
            ->putJson("/api/admin/users/{$user->id}/menu-features/menu.stores", [
                'enabled' => true,
                'group_override_mode' => 'grouped',
                'menu_group_id' => $groupId,
                'reason' => 'Group stores',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.feature.menu_group.key', 'compras_extra');

        // Update group name
        $this->withHeaders($headers)
            ->patchJson("/api/admin/menu-groups/{$groupId}", ['name' => 'Compras VIP'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Compras VIP');

        // Delete group -> user override cleanly falls back to inherit + null group
        $this->withHeaders($headers)
            ->deleteJson("/api/admin/menu-groups/{$groupId}")
            ->assertStatus(200);

        $storesFeature = Feature::where('key', 'menu.stores')->firstOrFail();
        $override = UserFeature::where('user_id', $user->id)
            ->where('feature_id', $storesFeature->id)
            ->firstOrFail();

        $this->assertSame(UserFeature::GROUP_OVERRIDE_INHERIT, $override->group_override_mode);
        $this->assertNull($override->menu_group_id);
    }

    public function test_standard_user_receives_403_on_admin_menu_endpoints(): void
    {
        $user = User::factory()->create(['role_id' => Role::USER_ID]);
        $headers = $this->authHeadersFor($user);

        $this->withHeaders($headers)->getJson('/api/admin/menu-groups')->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/admin/menu-groups', ['key' => 'x', 'name' => 'X'])->assertStatus(403);
        $this->withHeaders($headers)->getJson("/api/admin/users/{$user->id}/menu-features")->assertStatus(403);
        $this->withHeaders($headers)->putJson("/api/admin/users/{$user->id}/menu-features/menu.stores", [
            'enabled' => false,
        ])->assertStatus(403);
    }

    public function test_control_panel_endpoint_supports_optional_grouping_fields_backwards_compatibly(): void
    {
        Cache::flush();
        $this->configureControlPanel();

        $user = User::factory()->create(['role_id' => Role::ADMIN_ID]);

        $res = $this->controlPut(
            "/api/control/v1/subjects/{$user->id}/features/menu.stores",
            [
                'enabled' => true,
                'expires_at' => null,
                'reason' => 'Group stores from ENCODING_PANEL',
                'group_override_mode' => 'grouped',
                'menu_group_key' => 'catalog',
            ],
            'owner@encoding.dev'
        );

        $res->assertStatus(200)
            ->assertJsonPath('data.feature.enabled', true)
            ->assertJsonPath('data.feature.group_override_mode', 'grouped')
            ->assertJsonPath('data.feature.menu_group.key', 'catalog');
    }
}
