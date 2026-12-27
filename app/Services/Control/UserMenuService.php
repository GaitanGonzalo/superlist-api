<?php

namespace App\Services\Control;

use App\Models\Feature;
use App\Models\User;
use App\Models\UserFeature;
use Carbon\CarbonInterface;
use Database\Seeders\MenuFeaturesSeeder;

class UserMenuService
{
    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
    ) {}

    /**
     * Resolve the navigation menu structure for a given user:
     * - Combines FeatureFlagService enabled state + RBAC required_permission
     * - Applies catalog & per-user grouping/ungrouping overrides
     * - Omits empty groups
     *
     * @return array{
     *     root_items: list<array<string, mixed>>,
     *     groups: list<array<string, mixed>>,
     *     enabled_keys: list<string>
     * }
     */
    public function resolveForUser(User $user, ?CarbonInterface $now = null): array
    {
        $reference = $now ?? now();
        $user->loadMissing('role.permissions');

        if (!Feature::menus()->exists()) {
            (new MenuFeaturesSeeder())->run();
        }

        $menuFeatures = Feature::query()
            ->menus()
            ->with('menuGroup')
            ->orderBy('menu_order')
            ->orderBy('id')
            ->get();

        $overrides = UserFeature::query()
            ->with('menuGroup')
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('feature_id');

        $rootItems = [];
        $groupsMap = [];
        $enabledKeys = [];

        foreach ($menuFeatures as $feature) {
            $override = $overrides->get($feature->id);
            $eval = $this->featureFlagService->resolveFeatureWithOverride($feature, $override, $reference);

            if (!$eval['enabled']) {
                continue;
            }

            if ($feature->required_permission !== null && $feature->required_permission !== '') {
                if (!$user->hasPermission($feature->required_permission)) {
                    continue;
                }
            }

            $enabledKeys[] = $feature->key;
            $group = $eval['menu_group'];

            $itemPayload = [
                'key' => $feature->key,
                'name' => $feature->name,
                'route' => $feature->menu_route ?? '/',
                'icon' => $feature->menu_icon ?? 'circle',
                'order' => (int) $eval['menu_order'],
                'required_permission' => $feature->required_permission,
                'group_key' => $group['key'] ?? null,
                'source' => $eval['source'],
            ];

            if ($group === null) {
                $rootItems[] = $itemPayload;
            } else {
                $groupId = (int) $group['id'];
                if (!isset($groupsMap[$groupId])) {
                    $groupsMap[$groupId] = [
                        'id' => $groupId,
                        'key' => $group['key'],
                        'name' => $group['name'],
                        'icon' => $group['icon'],
                        'sort_order' => (int) $group['sort_order'],
                        'items' => [],
                    ];
                }
                $groupsMap[$groupId]['items'][] = $itemPayload;
            }
        }

        usort($rootItems, static fn (array $a, array $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        $groups = [];
        foreach ($groupsMap as $groupData) {
            if (empty($groupData['items'])) {
                continue;
            }

            usort($groupData['items'], static fn (array $a, array $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);
            $groups[] = $groupData;
        }

        usort($groups, static fn (array $a, array $b) => [$a['sort_order'], $a['key']] <=> [$b['sort_order'], $b['key']]);

        return [
            'root_items' => $rootItems,
            'groups' => $groups,
            'enabled_keys' => $enabledKeys,
        ];
    }
}
