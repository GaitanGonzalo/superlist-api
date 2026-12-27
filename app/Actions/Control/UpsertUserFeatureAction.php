<?php

namespace App\Actions\Control;

use App\Models\Feature;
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
    ): array {
        return DB::transaction(function () use ($subjectId, $featureKey, $enabled, $expiresAt, $reason, $actor, $ipAddress) {
            $user = User::query()->find($subjectId);
            if (!$user) {
                throw (new ModelNotFoundException())->setModel(User::class, [$subjectId]);
            }

            $feature = Feature::query()->where('key', $featureKey)->first();
            if (!$feature) {
                throw (new ModelNotFoundException())->setModel(Feature::class, [$featureKey]);
            }

            $parsedExpiresAt = $expiresAt !== null ? Carbon::parse($expiresAt) : null;

            UserFeature::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'feature_id' => $feature->id,
                ],
                [
                    'enabled' => $enabled,
                    'expires_at' => $parsedExpiresAt,
                    'reason' => $reason,
                    'updated_by' => $actor,
                ]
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
                ]),
            ];
        });
    }
}
