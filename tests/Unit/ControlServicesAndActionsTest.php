<?php

namespace Tests\Unit;

use App\Actions\Control\RevokeSubscriptionAction;
use App\Exceptions\SubscriptionAlreadyRevokedException;
use App\Models\ControlAuditLog;
use App\Models\Feature;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserFeature;
use App\Services\Control\ControlAuditService;
use App\Services\Control\FeatureFlagService;
use App\Services\Control\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControlServicesAndActionsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_feature_flag_service_deterministic_precedence(): void
    {
        $service = app(FeatureFlagService::class);
        $user = User::factory()->create();

        // 1. Missing feature -> false
        $missing = $service->evaluate($user, 'non_existent_feature');
        $this->assertFalse($missing['enabled']);
        $this->assertSame('missing', $missing['source']);

        // 2. Default fallback when no override
        $feature = Feature::create([
            'key' => 'smart_cart_split',
            'name' => 'División Inteligente',
            'default_enabled' => false,
            'is_active' => true,
        ]);
        $defaultEval = $service->evaluate($user, 'smart_cart_split');
        $this->assertFalse($defaultEval['enabled']);
        $this->assertSame('default', $defaultEval['source']);

        // 3. Unexpired override takes precedence over default
        $override = UserFeature::create([
            'user_id' => $user->id,
            'feature_id' => $feature->id,
            'enabled' => true,
            'expires_at' => now()->addDay(),
            'reason' => 'Pro grant',
            'updated_by' => 'owner@encoding.dev',
        ]);
        $overrideEval = $service->evaluate($user, 'smart_cart_split');
        $this->assertTrue($overrideEval['enabled']);
        $this->assertSame('override', $overrideEval['source']);

        // 4. Expired override falls back to default
        $override->update(['expires_at' => now()->subMinute()]);
        $expiredEval = $service->evaluate($user, 'smart_cart_split');
        $this->assertFalse($expiredEval['enabled']);
        $this->assertSame('default', $expiredEval['source']);

        // 5. Globally inactive feature overrides even unexpired user grant
        $override->update(['expires_at' => now()->addDays(5)]);
        $feature->update(['is_active' => false]);
        $inactiveEval = $service->evaluate($user, 'smart_cart_split');
        $this->assertFalse($inactiveEval['enabled']);
        $this->assertSame('inactive', $inactiveEval['source']);
    }

    public function test_revoke_subscription_action_is_atomic_and_rejects_already_revoked(): void
    {
        $action = app(RevokeSubscriptionAction::class);
        $user = User::factory()->create();

        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_code' => 'pro_monthly',
            'status' => Subscription::STATUS_ACTIVE,
            'started_at' => now()->subDays(5),
            'expires_at' => now()->addDays(25),
        ]);

        $revoked = $action->execute($subscription->id, 'Policy violation', 'owner@encoding.dev', '127.0.0.1');

        $this->assertSame(Subscription::STATUS_REVOKED, $revoked->status);
        $this->assertNotNull($revoked->revoked_at);
        $this->assertSame('Policy violation', $revoked->revoke_reason);
        $this->assertSame('owner@encoding.dev', $revoked->revoked_by);

        $this->assertDatabaseHas('control_audit_logs', [
            'actor' => 'owner@encoding.dev',
            'action' => 'subscription.revoke',
            'target_type' => 'subscription',
            'target_id' => (string) $subscription->id,
            'reason' => 'Policy violation',
        ]);

        $originalRevokedAt = $revoked->revoked_at->toIso8601String();

        try {
            $action->execute($subscription->id, 'Second attempt', 'other@encoding.dev', '127.0.0.1');
            $this->fail('Expected SubscriptionAlreadyRevokedException was not thrown.');
        } catch (SubscriptionAlreadyRevokedException $e) {
            $this->assertSame(409, $e->getCode());
        }

        $subscription->refresh();
        $this->assertSame('Policy violation', $subscription->revoke_reason);
        $this->assertSame($originalRevokedAt, $subscription->revoked_at->toIso8601String());
        $this->assertSame(1, ControlAuditLog::where('action', 'subscription.revoke')->count());
    }

    public function test_subscription_service_active_check_and_summary(): void
    {
        $service = app(SubscriptionService::class);
        $user = User::factory()->create();

        $this->assertFalse($service->hasActiveSubscription($user));

        Subscription::create([
            'user_id' => $user->id,
            'plan_code' => 'pro_monthly',
            'status' => Subscription::STATUS_ACTIVE,
            'started_at' => now()->subDays(2),
            'expires_at' => now()->addDays(28),
        ]);

        $this->assertTrue($service->hasActiveSubscription($user));

        $summary = $service->summary();
        $this->assertSame(1, $summary['total']);
        $this->assertSame(1, $summary['active']);
        $this->assertSame(0, $summary['revoked']);
    }

    public function test_control_audit_service_records_entry(): void
    {
        $audit = app(ControlAuditService::class);
        $entry = $audit->record('admin@superlist.app', 'test.action', 'user', 42, 'Audit check', '127.0.0.1', ['k' => 'v']);

        $this->assertDatabaseHas('control_audit_logs', [
            'id' => $entry->id,
            'actor' => 'admin@superlist.app',
            'action' => 'test.action',
            'target_type' => 'user',
            'target_id' => '42',
        ]);
    }
}
