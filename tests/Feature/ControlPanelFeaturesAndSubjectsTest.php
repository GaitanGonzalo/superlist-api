<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\SignsControlPanelRequests;
use Tests\TestCase;

class ControlPanelFeaturesAndSubjectsTest extends TestCase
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

    public function test_catalog_subjects_and_per_user_feature_override_with_audit(): void
    {
        $user = User::factory()->create([
            'name' => 'Lucas',
            'last_name' => 'Fernandez',
            'email' => 'lucas@example.com',
        ]);

        Feature::create([
            'key' => 'price_alerts',
            'name' => 'Alertas de Precio',
            'category' => 'prices',
            'default_enabled' => false,
            'is_active' => true,
        ]);

        // 1. Catalog
        $this->controlGet('/api/control/v1/features/catalog')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.key', 'price_alerts');

        // 2. Subjects directory
        $this->controlGet('/api/control/v1/subjects?search=lucas')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $user->id)
            ->assertJsonPath('data.items.0.type', 'user')
            ->assertJsonPath('data.items.0.email', 'lucas@example.com');

        // 3. Initial subject features (default false)
        $this->controlGet("/api/control/v1/subjects/{$user->id}/features")
            ->assertStatus(200)
            ->assertJsonPath('data.subject.id', $user->id)
            ->assertJsonPath('data.subject.type', 'user')
            ->assertJsonPath('data.features.0.key', 'price_alerts')
            ->assertJsonPath('data.features.0.enabled', false)
            ->assertJsonPath('data.features.0.source', 'default');

        // 4. Upsert override with expires_at
        $expiresAt = now()->addDays(30)->toIso8601String();
        $toggleRes = $this->controlPut(
            "/api/control/v1/subjects/{$user->id}/features/price_alerts",
            [
                'enabled' => true,
                'expires_at' => $expiresAt,
                'reason' => 'Pro plan grant',
            ],
            'owner@encoding.dev'
        );

        $toggleRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.feature.key', 'price_alerts')
            ->assertJsonPath('data.feature.enabled', true)
            ->assertJsonPath('data.feature.source', 'override')
            ->assertJsonPath('data.feature.reason', 'Pro plan grant')
            ->assertJsonPath('data.feature.updated_by', 'owner@encoding.dev');

        $this->assertDatabaseHas('user_features', [
            'user_id' => $user->id,
            'enabled' => true,
            'reason' => 'Pro plan grant',
            'updated_by' => 'owner@encoding.dev',
        ]);

        $this->assertDatabaseHas('control_audit_logs', [
            'actor' => 'owner@encoding.dev',
            'action' => 'feature.override.upsert',
            'target_type' => 'user',
            'target_id' => (string) $user->id,
            'reason' => 'Pro plan grant',
        ]);

        // 5. Non-existent feature returns 404
        $this->controlPut(
            "/api/control/v1/subjects/{$user->id}/features/unknown_feature",
            [
                'enabled' => true,
                'expires_at' => null,
                'reason' => 'Testing unknown feature',
            ]
        )->assertStatus(404)
            ->assertJson(['success' => false]);

        // 6. Non-existent subject returns 404
        $this->controlPut(
            '/api/control/v1/subjects/999999/features/price_alerts',
            [
                'enabled' => true,
                'expires_at' => null,
                'reason' => 'Testing unknown user',
            ]
        )->assertStatus(404)
            ->assertJson(['success' => false]);
    }
}
