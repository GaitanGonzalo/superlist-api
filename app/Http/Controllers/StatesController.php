<?php

namespace App\Http\Controllers;

use App\Models\Locations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StatesController extends Controller
{
    public function getLocationsByState(Request $request, string $state_id)
    {
        try {
            $search = trim((string) $request->query('search', ''));
            $response = $search !== ''
                ? Locations::getFirstSearch($search, $state_id)
                : Locations::where(['state_id' => $state_id])->orderBy('name')->get();
            return response()->json($response);
        } catch (\Throwable $th) {
            Log::info('Find Locations', [
                'error' => $th->getMessage()
            ]);
            return response()->json([
                'message' => 'No se pudo obtener Ubicaciones -[L-001]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }
}
