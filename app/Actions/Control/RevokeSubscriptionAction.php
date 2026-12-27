<?php

namespace App\Actions\Control;

use App\Exceptions\SubscriptionAlreadyRevokedException;
use App\Models\Subscription;
use App\Services\Control\ControlAuditService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class RevokeSubscriptionAction
{
    public function __construct(
        private readonly ControlAuditService $auditService,
    ) {}

    /**
     * Atomically revoke a subscription inside a DB transaction with row-level lock.
     *
     * @throws ModelNotFoundException
     * @throws SubscriptionAlreadyRevokedException
     */
    public function execute(
        int $subscriptionId,
        string $reason,
        string $actor,
        ?string $ipAddress = null,
    ): Subscription {
        return DB::transaction(function () use ($subscriptionId, $reason, $actor, $ipAddress) {
            $subscription = Subscription::query()
                ->whereKey($subscriptionId)
                ->lockForUpdate()
                ->first();

            if (!$subscription) {
                throw (new ModelNotFoundException())->setModel(Subscription::class, [$subscriptionId]);
            }

            if ($subscription->isRevoked()) {
                throw new SubscriptionAlreadyRevokedException();
            }

            $previousStatus = $subscription->status;

            $subscription->forceFill([
                'status' => Subscription::STATUS_REVOKED,
                'revoked_at' => now(),
                'revoke_reason' => $reason,
                'revoked_by' => $actor,
            ])->save();

            $this->auditService->record(
                actor: $actor,
                action: 'subscription.revoke',
                targetType: 'subscription',
                targetId: $subscription->id,
                reason: $reason,
                ipAddress: $ipAddress,
                metadata: [
                    'user_id' => $subscription->user_id,
                    'plan_code' => $subscription->plan_code,
                    'previous_status' => $previousStatus,
                ],
            );

            return $subscription->fresh(['user']);
        });
    }
}
