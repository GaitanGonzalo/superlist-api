<?php

namespace App\Http\Controllers;

use App\Models\Subrubro;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SubrubrosController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Subrubro::query()
                ->where('deleted', 0)
                ->with(['rubro:id,category_id,name', 'rubro.category:id,name']);

            if ($rubroId = $request->query('rubro_id')) {
                $query->where('rubro_id', $rubroId);
            }

            if ($categoryId = $request->query('category_id')) {
                $query->whereHas('rubro', fn ($q) => $q->where('category_id', $categoryId));
            }

            if ($search = $request->query('search')) {
                $query->where('name', 'like', '%' . $search . '%');
            }

            $subrubros = $query->orderBy('name', 'asc')->get();

            return response()->json([
                'success' => true,
                'message' => 'Subrubros obtenidos exitosamente',
                'data' => $subrubros,
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error fetching subrubros: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener subrubros',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user || !$user->canManageProducts()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para administrar subrubros',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            if ($request->has('name') && is_string($request->input('name'))) {
                $request->merge(['name' => TextNormalizer::upper($request->input('name'))]);
            }

            $validated = $request->validate([
                'rubro_id' => 'required|integer|exists:rubros,id',
                'name' => [
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('subrubros', 'name')->where('rubro_id', $request->input('rubro_id')),
                ],
            ]);

            $subrubro = Subrubro::create([
                'rubro_id' => (int) $validated['rubro_id'],
                'name' => TextNormalizer::upper($validated['name']),
                'user_creator_id' => $user->id,
                'deleted' => 0,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Subrubro creado exitosamente',
                'data' => $subrubro->load(['rubro:id,category_id,name', 'rubro.category:id,name']),
            ], 201);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al crear subrubro',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error creating subrubro: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al crear subrubro',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }

    public function update(Request $request, $subrubroId): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user || !$user->canManageProducts()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para administrar subrubros',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $subrubro = Subrubro::where('deleted', 0)->find($subrubroId);
            if (!$subrubro) {
                return response()->json([
                    'success' => false,
                    'message' => 'Subrubro no encontrado',
                    'errors' => ['error' => 'Not Found', 'statusCode' => 404],
                ], 404);
            }

            if (!$user->canEditTaxonomy($subrubro->user_creator_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para editar este subrubro de otro usuario',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $targetRubroId = $request->input('rubro_id', $subrubro->rubro_id);

            if ($request->has('name') && is_string($request->input('name'))) {
                $request->merge(['name' => TextNormalizer::upper($request->input('name'))]);
            }

            $validated = $request->validate([
                'rubro_id' => 'sometimes|required|integer|exists:rubros,id',
                'name' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('subrubros', 'name')
                        ->where('rubro_id', $targetRubroId)
                        ->ignore($subrubro->id),
                ],
            ]);

            if (isset($validated['name'])) {
                $validated['name'] = TextNormalizer::upper($validated['name']);
            }

            $subrubro->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Subrubro actualizado exitosamente',
                'data' => $subrubro->fresh()->load(['rubro:id,category_id,name', 'rubro.category:id,name']),
            ], 200);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al actualizar subrubro',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error updating subrubro: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar subrubro',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }
}
