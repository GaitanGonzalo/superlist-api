<?php

use App\Models\Feature;
use App\Models\Role;
use App\Models\User;
use App\Models\UserFeature;
use Database\Seeders\MenuFeaturesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('features') || !Schema::hasTable('menu_groups')) {
            return;
        }

        (new MenuFeaturesSeeder())->run();

        if (!Schema::hasTable('users') || !Schema::hasTable('user_features')) {
            return;
        }

        $featureIds = Feature::query()
            ->whereIn('key', ['menu.prices_products', 'menu.price_history'])
            ->pluck('id')
            ->all();

        if (empty($featureIds)) {
            return;
        }

        $adminIds = User::query()
            ->where('role_id', Role::ADMIN_ID)
            ->pluck('id')
            ->all();

        foreach ($adminIds as $adminId) {
            foreach ($featureIds as $featureId) {
                UserFeature::firstOrCreate(
                    [
                        'user_id' => $adminId,
                        'feature_id' => $featureId,
                    ],
                    [
                        'enabled' => true,
                        'source' => 'manual',
                        'reason' => 'default_admin_menu',
                        'group_override_mode' => UserFeature::GROUP_OVERRIDE_INHERIT,
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('features')) {
            return;
        }

        $featureIds = Feature::query()
            ->whereIn('key', ['menu.prices_products', 'menu.price_history'])
            ->pluck('id')
            ->all();

        if (!empty($featureIds) && Schema::hasTable('user_features')) {
            UserFeature::query()
                ->whereIn('feature_id', $featureIds)
                ->where('reason', 'default_admin_menu')
                ->delete();
        }
    }
};
