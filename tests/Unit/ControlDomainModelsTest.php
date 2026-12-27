<?php

namespace Tests\Unit;

use App\Models\ControlAuditLog;
use App\Models\Feature;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserFeature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControlDomainModelsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_subscription_lifecycle_casts_and_effective_active_logic(): void
    {
        $user = User::factory()->create();

        $active = Subscription::create([
            'user_id' => $user->id,
            'plan_code' => 'pro_monthly',
            'status' => Subscription::STATUS_ACTIVE,
            'started_at' => now()->subDays(5),
            'expires_at' => now()->addDays(25),
            'provider' => 'manual',
        ]);

        $expiredPast = Subscription::create([
            'user_id' => $user->id,
            'plan_code' => 'pro_monthly',
            'status' => Subscription::STATUS_ACTIVE,
            'started_at' => now()->subDays(40),
            'expires_at' => now()->subDay(),
        ]);

        $grace = Subscription::create([
            'user_id' => $user->id,
            'plan_code' => 'pro_monthly',
            'status' => Subscription::STATUS_GRACE,
            'started_at' => now()->subDays(31),
            'expires_at' => now()->subHours(2),
        ]);

        $revoked = Subscription::create([
            'user_id' => $user->id,
            'plan_code' => 'pro_monthly',
            'status' => Subscription::STATUS_REVOKED,
            'started_at' => now()->subDays(10),
            'expires_at' => now()->addDays(20),
            'revoked_at' => now(),
            'revoke_reason' => 'Policy violation',
            'revoked_by' => 'owner@encoding.dev',
        ]);

        $this->assertTrue($active->isEffectivelyActive());
        $this->assertFalse($expiredPast->isEffectivelyActive());
        $this->assertTrue($grace->isEffectivelyActive());
        $this->assertFalse($revoked->isEffectivelyActive());
        $this->assertTrue($revoked->isRevoked());

        $this->assertCount(4, $user->subscriptions);
        $this->assertEquals(2, Subscription::effectivelyActive()->count());
        $this->assertEquals(1, Subscription::withStatus(Subscription::STATUS_REVOKED)->count());
    }

    public function test_feature_user_feature_and_control_audit_log_models(): void
    {
        $user = User::factory()->create();

        $feature = Feature::create([
            'key' => 'smart_cart_split',
            'name' => 'División Inteligente de Compra',
            'description' => 'Divide la compra entre comercios',
            'category' => 'shopping',
            'default_enabled' => false,
            'is_active' => true,
        ]);

        $override = UserFeature::create([
            'user_id' => $user->id,
            'feature_id' => $feature->id,
            'enabled' => true,
            'expires_at' => now()->addDay(),
            'reason' => 'Beta tester',
            'updated_by' => 'owner@encoding.dev',
        ]);

        $log = ControlAuditLog::create([
            'actor' => 'owner@encoding.dev',
            'action' => 'feature.toggle',
            'target_type' => 'user',
            'target_id' => (string) $user->id,
            'reason' => 'Beta tester',
            'ip_address' => '127.0.0.1',
            'metadata' => ['feature_key' => 'smart_cart_split', 'enabled' => true],
            'created_at' => now(),
        ]);

        $this->assertFalse($feature->default_enabled);
        $this->assertTrue($feature->is_active);
        $this->assertFalse($override->isExpired());
        $this->assertSame($user->id, $override->user->id);
        $this->assertSame($feature->id, $override->feature->id);
        $this->assertCount(1, $user->userFeatures);
        $this->assertSame('smart_cart_split', $log->metadata['feature_key']);
    }
}
