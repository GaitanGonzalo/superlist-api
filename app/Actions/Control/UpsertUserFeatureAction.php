<?php

namespace App\Actions\Control;

use App\Models\Feature;
use App\Models\MenuGroup;
use App\Models\User;
use App\Models\UserFeature;
use App\Services\Control\ControlAuditService;
use App\Services\Control\FeatureFlagService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class UpsertUserFeatureAction
{
    public function __construct(
        private readonly ControlAuditService $auditService,
        private readonly FeatureFlagService $featureFlagService,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException
     */
    public function execute(
        int $subjectId,
        string $featureKey,
        bool $enabled,
        ?string $expiresAt,
        string $reason,
        string $actor,
        ?string $ipAddress = null,
        ?string $groupOverrideMode = null,
        ?int $menuGroupId = null,
        ?int $menuOrder = null,
        ?string $menuGroupKey = null,
    ): array {
        return DB::transaction(function () use (
            $subjectId,
            $featureKey,
            $enabled,
            $expiresAt,
            $reason,
            $actor,
            $ipAddress,
            $groupOverrideMode,
            $menuGroupId,
            $menuOrder,
            $menuGroupKey,
        ) {
            $user = User::query()->find($subjectId);
            if (!$user) {
                throw (new ModelNotFoundException())->setModel(User::class, [$subjectId]);
            }

            $feature = Feature::query()->with('menuGroup')->where('key', $featureKey)->first();
            if (!$feature) {
                throw (new ModelNotFoundException())->setModel(Feature::class, [$featureKey]);
            }

            $resolvedGroupId = $menuGroupId;
            if ($resolvedGroupId === null && $menuGroupKey !== null && $menuGroupKey !== '') {
                $group = MenuGroup::query()->where('key', $menuGroupKey)->first();
                if ($group) {
                    $resolvedGroupId = $group->id;
                }
            }

            $mode = $groupOverrideMode ?? UserFeature::GROUP_OVERRIDE_INHERIT;
            if ($mode !== UserFeature::GROUP_OVERRIDE_GROUPED) {
                $resolvedGroupId = null;
            }

            $parsedExpiresAt = $expiresAt !== null ? Carbon::parse($expiresAt) : null;

            $attributes = [
                'enabled' => $enabled,
                'expires_at' => $parsedExpiresAt,
                'reason' => $reason,
                'updated_by' => $actor,
            ];

            if ($groupOverrideMode !== null) {
                $attributes['group_override_mode'] = $mode;
                $attributes['menu_group_id'] = $resolvedGroupId;
            }

            if ($menuOrder !== null) {
                $attributes['menu_order'] = $menuOrder;
            }

            UserFeature::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'feature_id' => $feature->id,
                ],
                $attributes
            );

            $this->auditService->record(
                actor: $actor,
                action: 'feature.override.upsert',
                targetType: 'user',
                targetId: $user->id,
                reason: $reason,
                ipAddress: $ipAddress,
                metadata: [
                    'feature_id' => $feature->id,
                    'feature_key' => $feature->key,
                    'enabled' => $enabled,
                    'group_override_mode' => $mode,
                    'menu_group_id' => $resolvedGroupId,
                    'menu_order' => $menuOrder,
                    'expires_at' => $parsedExpiresAt?->toIso8601String(),
                ],
            );

            $evaluated = $this->featureFlagService->evaluate($user, $feature->key);

            return [
                'subject' => [
                    'id' => $user->id,
                    'type' => 'user',
                    'email' => $user->email,
                ],
                'feature' => array_merge($evaluated, [
                    'id' => $feature->id,
                    'name' => $feature->name,
                    'default_enabled' => (bool) $feature->default_enabled,
                    'is_active' => (bool) $feature->is_active,
                    'is_menu' => (bool) $feature->is_menu,
                    'menu_route' => $feature->menu_route,
                    'menu_icon' => $feature->menu_icon,
                ]),
            ];
        });
    }
}
