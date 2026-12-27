<?php

namespace App\Http\Controllers\Control;

use App\Http\Controllers\Controller;
use App\Http\Resources\Control\ControlHealthResource;
use App\Services\Control\ControlHealthService;
use Illuminate\Http\JsonResponse;

class HealthControlController extends Controller
{
    public function __construct(
        private readonly ControlHealthService $healthService,
    ) {}

    public function __invoke(): JsonResponse
    {
        $report = $this->healthService->check();
        $healthy = (bool) $report['healthy'];

        return response()->json([
            'success' => $healthy,
            'message' => $healthy ? 'Servicio saludable.' : 'Servicio degradado.',
            'data' => (new ControlHealthResource($report))->resolve(),
        ], $healthy ? 200 : 503);
    }
}
