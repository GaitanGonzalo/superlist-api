<?php

namespace App\Services\Control;

use App\Models\Feature;
use App\Models\MenuGroup;
use App\Models\User;
use App\Models\UserFeature;
use Carbon\CarbonInterface;

class FeatureFlagService
{
    /**
     * Deterministic evaluation of enabled state and effective menu grouping.
     *
     * @return array<string, mixed>
     */
    public function evaluate(User $user, string $featureKey, ?CarbonInterface $now = null): array
    {
        $reference = $now ?? now();
        $feature = Feature::query()->with('menuGroup')->where('key', $featureKey)->first();

        if (!$feature) {
            return [
                'key' => $featureKey,
                'enabled' => false,
                'source' => 'missing',
                'expires_at' => null,
                'reason' => null,
                'updated_by' => null,
                'group_override_mode' => UserFeature::GROUP_OVERRIDE_INHERIT,
                'menu_group' => null,
                'menu_order' => 0,
            ];
        }

        $override = UserFeature::query()
            ->with('menuGroup')
            ->where('user_id', $user->id)
            ->where('feature_id', $feature->id)
            ->first();

        return $this->resolveFeatureWithOverride($feature, $override, $reference);
    }

    public function isEnabled(User $user, string $featureKey, ?CarbonInterface $now = null): bool
    {
        return (bool) $this->evaluate($user, $featureKey, $now)['enabled'];
    }

    /**
     * Evaluate all catalog features for a given user without N+1 queries.
     *
     * @return list<array<string, mixed>>
     */
    public function evaluateAllForUser(User $user, ?CarbonInterface $now = null, bool $onlyMenus = false): array
    {
        $reference = $now ?? now();
        $query = Feature::query()->with('menuGroup');

        if ($onlyMenus) {
            $query->menus()->orderBy('menu_order')->orderBy('key');
        } else {
            $query->orderBy('key');
        }

        $features = $query->get();
        $overrides = UserFeature::query()
            ->with('menuGroup')
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('feature_id');

        $result = [];
        foreach ($features as $feature) {
            $override = $overrides->get($feature->id);
            $eval = $this->resolveFeatureWithOverride($feature, $override, $reference);

            $result[] = [
                'id' => $feature->id,
                'key' => $feature->key,
                'name' => $feature->name,
                'description' => $feature->description,
                'category' => $feature->category,
                'default_enabled' => (bool) $feature->default_enabled,
                'is_active' => (bool) $feature->is_active,
                'is_menu' => (bool) $feature->is_menu,
                'menu_route' => $feature->menu_route,
                'menu_icon' => $feature->menu_icon,
                'default_menu_group_id' => $feature->menu_group_id,
                'default_menu_group' => $this->formatGroup($feature->menuGroup),
                'default_menu_order' => (int) $feature->menu_order,
                'required_permission' => $feature->required_permission,
                'enabled' => $eval['enabled'],
                'source' => $eval['source'],
                'group_override_mode' => $eval['group_override_mode'],
                'override_menu_group_id' => ($override && !$override->isExpired($reference)) ? $override->menu_group_id : null,
                'menu_group' => $eval['menu_group'],
                'menu_order' => $eval['menu_order'],
                'expires_at' => $eval['expires_at'],
                'reason' => $eval['reason'],
                'updated_by' => $eval['updated_by'],
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveFeatureWithOverride(
        Feature $feature,
        ?UserFeature $override,
        CarbonInterface $reference,
    ): array {
        $activeOverride = ($override !== null && !$override->isExpired($reference)) ? $override : null;

        $groupMode = $activeOverride
            ? ($activeOverride->group_override_mode ?: UserFeature::GROUP_OVERRIDE_INHERIT)
            : UserFeature::GROUP_OVERRIDE_INHERIT;

        $effectiveGroup = $this->resolveEffectiveGroup($feature, $activeOverride, $groupMode);
        $effectiveOrder = $activeOverride && $activeOverride->menu_order !== null
            ? (int) $activeOverride->menu_order
            : (int) $feature->menu_order;

        if (!$feature->is_active) {
            return [
                'key' => $feature->key,
                'enabled' => false,
                'source' => 'inactive',
                'expires_at' => null,
                'reason' => null,
                'updated_by' => null,
                'group_override_mode' => $groupMode,
                'menu_group' => $effectiveGroup,
                'menu_order' => $effectiveOrder,
            ];
        }

        if ($activeOverride !== null) {
            return [
                'key' => $feature->key,
                'enabled' => (bool) $activeOverride->enabled,
                'source' => 'override',
                'expires_at' => $activeOverride->expires_at?->toIso8601String(),
                'reason' => $activeOverride->reason,
                'updated_by' => $activeOverride->updated_by,
                'group_override_mode' => $groupMode,
                'menu_group' => $effectiveGroup,
                'menu_order' => $effectiveOrder,
            ];
        }

        return [
            'key' => $feature->key,
            'enabled' => (bool) $feature->default_enabled,
            'source' => 'default',
            'expires_at' => null,
            'reason' => null,
            'updated_by' => null,
            'group_override_mode' => UserFeature::GROUP_OVERRIDE_INHERIT,
            'menu_group' => $effectiveGroup,
            'menu_order' => $effectiveOrder,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveEffectiveGroup(Feature $feature, ?UserFeature $override, string $mode): ?array
    {
        if ($mode === UserFeature::GROUP_OVERRIDE_UNGROUPED) {
            return null;
        }

        if ($mode === UserFeature::GROUP_OVERRIDE_GROUPED && $override !== null) {
            $group = $override->relationLoaded('menuGroup')
                ? $override->menuGroup
                : ($override->menu_group_id ? MenuGroup::find($override->menu_group_id) : null);

            return ($group && $group->is_active) ? $this->formatGroup($group) : null;
        }

        $defaultGroup = $feature->relationLoaded('menuGroup')
            ? $feature->menuGroup
            : ($feature->menu_group_id ? MenuGroup::find($feature->menu_group_id) : null);

        return ($defaultGroup && $defaultGroup->is_active) ? $this->formatGroup($defaultGroup) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatGroup(?MenuGroup $group): ?array
    {
        if (!$group) {
            return null;
        }

        return [
            'id' => $group->id,
            'key' => $group->key,
            'name' => $group->name,
            'icon' => $group->icon,
            'sort_order' => (int) $group->sort_order,
        ];
    }
}
