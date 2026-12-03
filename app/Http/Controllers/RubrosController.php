<?php

namespace App\Http\Controllers;

use App\Models\Rubro;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RubrosController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Rubro::query()
                ->where('deleted', 0)
                ->with('category:id,name');

            if ($categoryId = $request->query('category_id')) {
                $query->where('category_id', $categoryId);
            }

            if ($search = $request->query('search')) {
                $query->where('name', 'like', '%' . $search . '%');
            }

            $rubros = $query->orderBy('name', 'asc')->get();

            return response()->json([
                'success' => true,
                'message' => 'Rubros obtenidos exitosamente',
                'data' => $rubros,
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error fetching rubros: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener rubros',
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
                    'message' => 'No tiene permisos para administrar rubros',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            if ($request->has('name') && is_string($request->input('name'))) {
                $request->merge(['name' => TextNormalizer::upper($request->input('name'))]);
            }

            $validated = $request->validate([
                'category_id' => 'required|integer|exists:categories,id',
                'name' => [
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('rubros', 'name')->where('category_id', $request->input('category_id')),
                ],
            ]);

            $rubro = Rubro::create([
                'category_id' => (int) $validated['category_id'],
                'name' => TextNormalizer::upper($validated['name']),
                'user_creator_id' => $user->id,
                'deleted' => 0,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Rubro creado exitosamente',
                'data' => $rubro->load('category:id,name'),
            ], 201);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al crear rubro',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error creating rubro: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al crear rubro',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }

    public function update(Request $request, $rubroId): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user || !$user->canManageProducts()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para administrar rubros',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $rubro = Rubro::where('deleted', 0)->find($rubroId);
            if (!$rubro) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rubro no encontrado',
                    'errors' => ['error' => 'Not Found', 'statusCode' => 404],
                ], 404);
            }

            if (!$user->canEditTaxonomy($rubro->user_creator_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para editar este rubro de otro usuario',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $targetCategoryId = $request->input('category_id', $rubro->category_id);

            if ($request->has('name') && is_string($request->input('name'))) {
                $request->merge(['name' => TextNormalizer::upper($request->input('name'))]);
            }

            $validated = $request->validate([
                'category_id' => 'sometimes|required|integer|exists:categories,id',
                'name' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('rubros', 'name')
                        ->where('category_id', $targetCategoryId)
                        ->ignore($rubro->id),
                ],
            ]);

            if (isset($validated['name'])) {
                $validated['name'] = TextNormalizer::upper($validated['name']);
            }

            $rubro->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Rubro actualizado exitosamente',
                'data' => $rubro->fresh()->load('category:id,name'),
            ], 200);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al actualizar rubro',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error updating rubro: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar rubro',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }
}
