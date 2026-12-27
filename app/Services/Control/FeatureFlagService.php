<?php

namespace App\Services\Control;

use App\Models\Feature;
use App\Models\User;
use App\Models\UserFeature;
use Carbon\CarbonInterface;

class FeatureFlagService
{
    /**
     * Deterministic evaluation:
     * 1. Feature does not exist or is_active == false -> enabled: false
     * 2. Unexpired override in user_features -> override.enabled (source: "override")
     * 3. Fallback -> feature.default_enabled (source: "default")
     *
     * @return array{
     *     key: string,
     *     enabled: bool,
     *     source: string,
     *     expires_at: ?string,
     *     reason: ?string,
     *     updated_by: ?string
     * }
     */
    public function evaluate(User $user, string $featureKey, ?CarbonInterface $now = null): array
    {
        $reference = $now ?? now();
        $feature = Feature::query()->where('key', $featureKey)->first();

        if (!$feature) {
            return [
                'key' => $featureKey,
                'enabled' => false,
                'source' => 'missing',
                'expires_at' => null,
                'reason' => null,
                'updated_by' => null,
            ];
        }

        $override = UserFeature::query()
            ->where('user_id', $user->id)
            ->where('feature_id', $feature->id)
            ->first();

        return $this->resolveFeatureWithOverride($feature, $override, $reference);
    }

    public function isEnabled(User $user, string $featureKey, ?CarbonInterface $now = null): bool
    {
        return $this->evaluate($user, $featureKey, $now)['enabled'];
    }

    /**
     * Evaluate all catalog features for a given user without N+1 queries.
     *
     * @return list<array<string, mixed>>
     */
    public function evaluateAllForUser(User $user, ?CarbonInterface $now = null): array
    {
        $reference = $now ?? now();
        $features = Feature::query()->orderBy('key')->get();
        $overrides = UserFeature::query()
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
                'enabled' => $eval['enabled'],
                'source' => $eval['source'],
                'expires_at' => $eval['expires_at'],
                'reason' => $eval['reason'],
                'updated_by' => $eval['updated_by'],
            ];
        }

        return $result;
    }

    /**
     * @return array{
     *     key: string,
     *     enabled: bool,
     *     source: string,
     *     expires_at: ?string,
     *     reason: ?string,
     *     updated_by: ?string
     * }
     */
    private function resolveFeatureWithOverride(
        Feature $feature,
        ?UserFeature $override,
        CarbonInterface $reference,
    ): array {
        if (!$feature->is_active) {
            return [
                'key' => $feature->key,
                'enabled' => false,
                'source' => 'inactive',
                'expires_at' => null,
                'reason' => null,
                'updated_by' => null,
            ];
        }

        if ($override !== null && !$override->isExpired($reference)) {
            return [
                'key' => $feature->key,
                'enabled' => (bool) $override->enabled,
                'source' => 'override',
                'expires_at' => $override->expires_at?->toIso8601String(),
                'reason' => $override->reason,
                'updated_by' => $override->updated_by,
            ];
        }

        return [
            'key' => $feature->key,
            'enabled' => (bool) $feature->default_enabled,
            'source' => 'default',
            'expires_at' => null,
            'reason' => null,
            'updated_by' => null,
        ];
    }
}
