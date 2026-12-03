<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HealthController extends Controller
{
    private const SERVICE_NAME = 'Super List App API';
    private const API_VERSION = '1.0.0';

    public function __invoke(): JsonResponse
    {
        $databaseStatus = 'ok';
        $healthy = true;

        try {
            DB::select('SELECT 1');
        } catch (\Throwable $th) {
            $healthy = false;
            $databaseStatus = 'unavailable';
            Log::error('Health check database failure: ' . $th->getMessage());
        }

        $statusLabel = $healthy ? 'healthy' : 'degraded';

        return response()->json([
            'success' => $healthy,
            'status' => $healthy ? 'OK' : 'degraded',
            'data' => [
                'service' => self::SERVICE_NAME,
                'version' => self::API_VERSION,
                'status' => $statusLabel,
                'database' => $databaseStatus,
                'timestamp' => now()->toIso8601String(),
            ],
        ], $healthy ? 200 : 503);
    }
}
