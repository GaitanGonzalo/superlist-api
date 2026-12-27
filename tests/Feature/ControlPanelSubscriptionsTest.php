<?php

namespace Tests\Feature;

use App\Models\ControlAuditLog;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\SignsControlPanelRequests;
use Tests\TestCase;

class ControlPanelSubscriptionsTest extends TestCase
{
    use RefreshDatabase;
    use SignsControlPanelRequests;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->configureControlPanel();
    }

    public function test_subscriptions_summary_returns_accurate_status_counts(): void
    {
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();

        Subscription::create(['user_id' => $u1->id, 'plan_code' => 'pro', 'status' => Subscription::STATUS_ACTIVE]);
        Subscription::create(['user_id' => $u1->id, 'plan_code' => 'pro', 'status' => Subscription::STATUS_ACTIVE]);
        Subscription::create(['user_id' => $u2->id, 'plan_code' => 'trial', 'status' => Subscription::STATUS_TRIAL]);
        Subscription::create(['user_id' => $u2->id, 'plan_code' => 'pro', 'status' => Subscription::STATUS_REVOKED, 'revoked_at' => now()]);

        $response = $this->controlGet('/api/control/v1/subscriptions/summary');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'total' => 4,
                    'active' => 2,
                    'trial' => 1,
                    'grace' => 0,
                    'cancelled' => 0,
                    'expired' => 0,
                    'revoked' => 1,
                ],
            ]);
    }

    public function test_subscriptions_listing_filters_by_status_and_search(): void
    {
        $maria = User::factory()->create(['name' => 'Maria', 'last_name' => 'Gomez', 'email' => 'maria@example.com']);
        $juan = User::factory()->create(['name' => 'Juan', 'last_name' => 'Perez', 'email' => 'juan@example.com']);

        Subscription::create(['user_id' => $maria->id, 'plan_code' => 'trial_14d', 'status' => Subscription::STATUS_TRIAL]);
        Subscription::create(['user_id' => $maria->id, 'plan_code' => 'pro_monthly', 'status' => Subscription::STATUS_ACTIVE]);
        Subscription::create(['user_id' => $juan->id, 'plan_code' => 'trial_14d', 'status' => Subscription::STATUS_TRIAL]);

        $response = $this->controlGet('/api/control/v1/subscriptions?status=trial&search=maria');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.status', 'trial')
            ->assertJsonPath('data.items.0.subject.type', 'user')
            ->assertJsonPath('data.items.0.subject.email', 'maria@example.com')
            ->assertJsonPath('data.pagination.total', 1);
    }

    public function test_revoke_subscription_updates_atomically_audits_and_returns_409_on_duplicate(): void
    {
        $user = User::factory()->create();
        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_code' => 'pro_monthly',
            'status' => Subscription::STATUS_ACTIVE,
            'started_at' => now()->subDays(5),
            'expires_at' => now()->addDays(25),
        ]);

        // Missing reason -> 422
        $this->controlPost("/api/control/v1/subscriptions/{$subscription->id}/revoke", [])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // Valid revocation -> 200
        $revokeRes = $this->controlPost(
            "/api/control/v1/subscriptions/{$subscription->id}/revoke",
            ['reason' => 'Manual administrative revocation'],
            'owner@encoding.dev'
        );

        $revokeRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'revoked')
            ->assertJsonPath('data.revoke_reason', 'Manual administrative revocation')
            ->assertJsonPath('data.revoked_by', 'owner@encoding.dev');

        $this->assertDatabaseHas('control_audit_logs', [
            'actor' => 'owner@encoding.dev',
            'action' => 'subscription.revoke',
            'target_type' => 'subscription',
            'target_id' => (string) $subscription->id,
            'reason' => 'Manual administrative revocation',
        ]);

        // Second revoke -> 409 Conflict
        $dupRes = $this->controlPost(
            "/api/control/v1/subscriptions/{$subscription->id}/revoke",
            ['reason' => 'Another reason'],
            'other@encoding.dev'
        );

        $dupRes->assertStatus(409)
            ->assertJson([
                'success' => false,
                'errors' => [
                    'error' => 'Conflict',
                    'statusCode' => 409,
                ],
            ]);

        $this->assertSame(1, ControlAuditLog::where('action', 'subscription.revoke')->count());
        $this->assertSame('Manual administrative revocation', $subscription->fresh()->revoke_reason);

        // Non-existent subscription -> 404
        $this->controlPost('/api/control/v1/subscriptions/999999/revoke', ['reason' => 'Does not exist'])
            ->assertStatus(404);
    }
}
