<?php

namespace App\Services\Control;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ControlHealthService
{
    /**
     * @return array{
     *     healthy: bool,
     *     status: string,
     *     version: string,
     *     app_name: string,
     *     subject_type: string,
     *     latency_ms: float,
     *     checks: array{database: string, storage: string},
     *     timestamp: string
     * }
     */
    public function check(): array
    {
        $start = hrtime(true);

        $databaseOk = $this->checkDatabase();
        $storageOk = $this->checkStorage();

        $healthy = $databaseOk && $storageOk;
        $latencyMs = round((hrtime(true) - $start) / 1_000_000, 2);

        return [
            'healthy' => $healthy,
            'status' => $healthy ? 'ok' : 'degraded',
            'version' => (string) config('control_panel.version', '1.0.0'),
            'app_name' => (string) config('control_panel.app_name', config('app.name', 'Super List App API')),
            'subject_type' => 'user',
            'latency_ms' => $latencyMs,
            'checks' => [
                'database' => $databaseOk ? 'ok' : 'error',
                'storage' => $storageOk ? 'ok' : 'error',
            ],
            'timestamp' => now()->toIso8601String(),
        ];
    }

    protected function checkDatabase(): bool
    {
        try {
            DB::select('SELECT 1');

            return true;
        } catch (\Throwable $e) {
            Log::error('Control plane health database check failed: ' . $e->getMessage());

            return false;
        }
    }

    protected function checkStorage(): bool
    {
        try {
            $logsDir = storage_path('logs');
            if (!is_dir($logsDir) || !is_writable($logsDir)) {
                return false;
            }

            $probeFile = $logsDir . DIRECTORY_SEPARATOR . '.health_probe_' . bin2hex(random_bytes(4));
            $written = @file_put_contents($probeFile, 'ok');
            if ($written === false) {
                return false;
            }

            @unlink($probeFile);

            return true;
        } catch (\Throwable $e) {
            Log::error('Control plane health storage check failed: ' . $e->getMessage());

            return false;
        }
    }
}
