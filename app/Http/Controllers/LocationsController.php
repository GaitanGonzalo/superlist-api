<?php

namespace App\Http\Controllers;

use App\Models\Locations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LocationsController extends Controller
{
    public function search(Request $request, string $state_id)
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
                'message' => 'No se pudo obtener Ubicaciones -[U-001]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    public function show(string $location_id)
    {
        try {
            $location = Locations::find($location_id);
            if (!$location) {
                return response()->json([
                    'success' => false,
                    'message' => 'Localidad no encontrada',
                    'errors' => [
                        'error' => 'Not Found',
                        'statusCode' => 404,
                    ],
                ], 404);
            }

            return response()->json($location, 200);
        } catch (\Throwable $th) {
            Log::info('Show Location', [
                'error' => $th->getMessage()
            ]);
            return response()->json([
                'message' => 'No se pudo obtener la localidad -[U-002]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }
}
