<?php

namespace App\Http\Controllers;

use App\Models\Stores;
use App\Support\TextNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StoresController extends Controller
{
    public function index(Request $request)
    {
        $countryId = $request->user()->country_id;
        $stateId = $request->user()->state_id;
        $locationId = $request->user()->location_id;
        try {
            $query = Stores::query();

            // Filter by search term if provided
            if ($request->has('search') && !empty($request->query('search'))) {
                $search = $request->query('search');
                $query->where('name', 'like', '%' . $search . '%');
            }

            // Filter by country, state, location
            if ($countryId) {
                $query->where('country_id', $countryId);
            }
            if ($stateId) {
                $query->where('state_id', $stateId);
            }
            if ($locationId) {
                $query->where('location_id', $locationId);
            }

            $stores = $query->limit(50)->get();

            return response()->json([
                'success' => true,
                'data' => $stores
            ]);
        } catch (\Throwable $th) {
            Log::error('Error fetching stores: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudieron obtener los comercios',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    public function search(Request $request)
    {
        try {
            $search = $request->query('search');
            $response = !empty($search) ? Stores::getFirstSearch($search) : Stores::where(['deleted' => 0])->limit(50)->get();
            return response()->json($response);
        } catch (\Throwable $th) {
            Log::info('Find Productos', [
                'error' => $th->getMessage()
            ]);
            return response()->json([
                'message' => 'No se pudo obtener Productos -[P-001]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'identification_number' => 'nullable|string|max:20',
                'cp' => 'nullable|string|max:10',
                'razon_social' => 'nullable|string|max:255',
                'country_id' => 'required|exists:countries,id',
                'state_id' => 'required|exists:states,id',
                'location_id' => 'required|exists:locations,id',
                'address' => 'nullable|string|max:255',
                'address_number' => 'nullable|string|max:255',
                'is_subsidiary' => 'required|boolean'
            ]);

            $data = TextNormalizer::upperKeys($validated, ['name', 'razon_social', 'address', 'cp']);
            $data['user_creator_id'] = $request->user()->id;
            if (isset($data['address_number'])) {
                if (is_numeric($data['address_number'])) {
                    $data['address_number'] = (int) $data['address_number'];
                } else {
                    $numericOnly = preg_replace('/\D/', '', $data['address_number']);
                    $data['address_number'] = !empty($numericOnly) ? (int) $numericOnly : null;
                }
            }

            $store = Stores::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Tienda creada exitosamente',
                'store' => $store,
                'data' => $store
            ], 201);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al crear comercio',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Create Store error: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'No se pudo crear la tienda -[C-001]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    public function update(Request $request, $storeId)
    {
        try {
            $store = Stores::where('id', $storeId)
                ->orWhere('uuid', $storeId)
                ->first();

            if (!$store) {
                return response()->json([
                    'success' => false,
                    'message' => 'Comercio no encontrado',
                    'errors' => [
                        'error' => 'Not Found',
                        'statusCode' => 404
                    ]
                ], 404);
            }

            $user = $request->user();
            if (!$user || !$user->canEditStore($store)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para modificar este comercio de otro colaborador o administrador',
                    'errors' => [
                        'error' => 'Forbidden',
                        'statusCode' => 403
                    ]
                ], 403);
            }

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'identification_number' => 'nullable|string|max:20',
                'cp' => 'nullable|string|max:10',
                'razon_social' => 'nullable|string|max:255',
                'country_id' => 'sometimes|required|exists:countries,id',
                'state_id' => 'sometimes|required|exists:states,id',
                'location_id' => 'sometimes|required|exists:locations,id',
                'address' => 'nullable|string|max:255',
                'address_number' => 'nullable|string|max:255',
                'is_subsidiary' => 'sometimes|boolean'
            ]);

            $data = TextNormalizer::upperKeys($validated, ['name', 'razon_social', 'address', 'cp']);
            if (array_key_exists('address_number', $data) && $data['address_number'] !== null) {
                if (is_numeric($data['address_number'])) {
                    $data['address_number'] = (int) $data['address_number'];
                } else {
                    $numericOnly = preg_replace('/\D/', '', $data['address_number']);
                    $data['address_number'] = !empty($numericOnly) ? (int) $numericOnly : null;
                }
            }

            $store->update($data);
            $store->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Tienda actualizada exitosamente',
                'store' => $store,
                'data' => $store
            ], 200);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al actualizar comercio',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Update Store error: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'No se pudo actualizar la tienda -[C-002]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }
}
