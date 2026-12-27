<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\MenuGroup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class MenuBootstrapAndControlPanelConfigTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_user_menu_auto_bootstraps_when_menu_catalog_is_empty(): void
    {
        Feature::menus()->delete();
        MenuGroup::query()->delete();
        $this->assertSame(0, Feature::menus()->count());

        $admin = User::factory()->create(['role_id' => Role::ADMIN_ID]);
        $token = JWTAuth::fromUser($admin);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->getJson('/api/user/menu');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $this->assertNotEmpty($data['root_items']);
        $this->assertNotEmpty($data['groups']);
        $this->assertContains('menu.home', $data['enabled_keys']);
        $this->assertSame(13, Feature::menus()->count());
    }

    public function test_control_panel_check_config_command_reports_ok_without_leaking_secret(): void
    {
        config()->set('control_panel.key_id', 'supl-prod-2026-v1');
        config()->set('control_panel.hmac_secret', 'ultra-secret-value-never-print');

        $this->artisan('control-panel:check-config')
            ->expectsOutputToContain('supl-prod-2026-v1')
            ->expectsOutputToContain('OK: Control plane M2M authentication is configured.')
            ->doesntExpectOutputToContain('ultra-secret-value-never-print')
            ->assertExitCode(0);
    }

    public function test_control_panel_check_config_command_fails_when_secret_is_empty(): void
    {
        config()->set('control_panel.key_id', '');
        config()->set('control_panel.hmac_secret', '');

        $this->artisan('control-panel:check-config')
            ->expectsOutputToContain('FAIL-CLOSED')
            ->assertExitCode(1);
    }
}
