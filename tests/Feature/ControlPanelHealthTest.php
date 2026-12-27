<?php

namespace Tests\Feature;

use App\Services\Control\ControlHealthService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SignsControlPanelRequests;
use Tests\TestCase;

class ControlPanelHealthTest extends TestCase
{
    use SignsControlPanelRequests;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->configureControlPanel();
    }

    public function test_healthy_control_plane_health_endpoint_returns_200(): void
    {
        $response = $this->controlGet('/api/control/v1/health');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'status' => 'ok',
                    'subject_type' => 'user',
                    'checks' => [
                        'database' => 'ok',
                        'storage' => 'ok',
                    ],
                ],
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'status',
                    'version',
                    'app_name',
                    'subject_type',
                    'latency_ms',
                    'checks' => ['database', 'storage'],
                    'timestamp',
                ],
            ]);
    }

    public function test_degraded_database_returns_503_without_exposing_raw_sql_errors(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with('SELECT 1')
            ->andThrow(new \RuntimeException('SQLSTATE[HY000] [2002] Connection refused on secret-host:3306'));

        $response = $this->controlGet('/api/control/v1/health');

        $response->assertStatus(503)
            ->assertJson([
                'success' => false,
                'data' => [
                    'status' => 'degraded',
                    'subject_type' => 'user',
                    'checks' => [
                        'database' => 'error',
                    ],
                ],
            ]);

        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $content);
        $this->assertStringNotContainsString('secret-host', $content);
    }

    public function test_degraded_storage_returns_503(): void
    {
        $this->app->bind(ControlHealthService::class, function () {
            return new class extends ControlHealthService {
                protected function checkStorage(): bool
                {
                    return false;
                }
            };
        });

        $response = $this->controlGet('/api/control/v1/health');

        $response->assertStatus(503)
            ->assertJson([
                'success' => false,
                'data' => [
                    'status' => 'degraded',
                    'checks' => [
                        'database' => 'ok',
                        'storage' => 'error',
                    ],
                ],
            ]);
    }
}
