<?php

namespace Tests\Unit;

use App\Models\Feature;
use App\Models\MenuGroup;
use App\Models\Role;
use App\Models\User;
use App\Models\UserFeature;
use App\Services\Control\FeatureFlagService;
use App\Services\Control\UserMenuService;
use Database\Seeders\MenuFeaturesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserMenuAndGroupingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_menu_features_seeder_is_idempotent_and_preserves_customizations(): void
    {
        $initialCount = Feature::menus()->count();
        $this->assertSame(15, $initialCount);

        $favorites = Feature::where('key', 'menu.favorites')->firstOrFail();
        $products = Feature::where('key', 'menu.catalog_products')->firstOrFail();

        $favorites->update(['default_enabled' => true]);
        $products->update(['menu_group_id' => null]);

        (new MenuFeaturesSeeder())->run();

        $this->assertSame(15, Feature::menus()->count());
        $this->assertTrue($favorites->fresh()->default_enabled);
        $this->assertNull($products->fresh()->menu_group_id);
    }

    public function test_feature_flag_service_resolves_grouping_precedence(): void
    {
        $service = app(FeatureFlagService::class);
        $user = User::factory()->create(['role_id' => Role::ADMIN_ID]);

        $products = Feature::where('key', 'menu.catalog_products')->firstOrFail();
        $adminGroup = MenuGroup::where('key', 'admin')->firstOrFail();

        // 1. Default inherits catalog group
        $defaultEval = $service->evaluate($user, 'menu.catalog_products');
        $this->assertTrue($defaultEval['enabled']);
        $this->assertSame('catalog', $defaultEval['menu_group']['key']);

        // 2. Override: ungrouped -> menu_group null
        $override = UserFeature::create([
            'user_id' => $user->id,
            'feature_id' => $products->id,
            'enabled' => true,
            'group_override_mode' => UserFeature::GROUP_OVERRIDE_UNGROUPED,
            'menu_group_id' => null,
            'reason' => 'Pin to root',
            'updated_by' => 'admin@test.com',
        ]);
        $ungroupedEval = $service->evaluate($user, 'menu.catalog_products');
        $this->assertNull($ungroupedEval['menu_group']);
        $this->assertSame(UserFeature::GROUP_OVERRIDE_UNGROUPED, $ungroupedEval['group_override_mode']);

        // 3. Override: grouped -> moved to admin group
        $override->update([
            'group_override_mode' => UserFeature::GROUP_OVERRIDE_GROUPED,
            'menu_group_id' => $adminGroup->id,
        ]);
        $groupedEval = $service->evaluate($user, 'menu.catalog_products');
        $this->assertSame('admin', $groupedEval['menu_group']['key']);

        // 4. Expired override falls back to catalog default
        $override->update(['expires_at' => now()->subMinute()]);
        $expiredEval = $service->evaluate($user, 'menu.catalog_products');
        $this->assertSame('catalog', $expiredEval['menu_group']['key']);
    }

    public function test_user_menu_service_combines_rbac_features_and_omits_empty_groups(): void
    {
        $menuService = app(UserMenuService::class);
        $standardUser = User::factory()->create(['role_id' => Role::USER_ID]);
        $adminUser = User::factory()->create(['role_id' => Role::ADMIN_ID]);

        // Standard user should not see catalog or admin groups
        $stdMenu = $menuService->resolveForUser($standardUser);
        $this->assertEmpty($stdMenu['groups']);
        $this->assertContains('menu.stores', $stdMenu['enabled_keys']);
        $this->assertNotContains('menu.catalog_products', $stdMenu['enabled_keys']);
        $this->assertNotContains('menu.favorites', $stdMenu['enabled_keys']); // default_enabled = false

        // Admin sees both catalog and admin groups
        $adminMenu = $menuService->resolveForUser($adminUser);
        $groupKeys = array_column($adminMenu['groups'], 'key');
        $this->assertSame(['catalog', 'admin'], $groupKeys);
    }
}
