<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoriesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Category::query()->where('deleted', 0);

            if ($search = $request->query('search')) {
                $query->where('name', 'like', '%' . $search . '%');
            }

            $categories = $query->orderBy('name', 'asc')->get();

            return response()->json([
                'success' => true,
                'message' => 'Categorías obtenidas exitosamente',
                'data' => $categories,
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error fetching categories: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener categorías',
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
                    'message' => 'No tiene permisos para administrar categorías',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            if ($request->has('name') && is_string($request->input('name'))) {
                $request->merge(['name' => TextNormalizer::upper($request->input('name'))]);
            }

            $validated = $request->validate([
                'name' => 'required|string|max:150|unique:categories,name',
            ]);

            $category = Category::create([
                'name' => TextNormalizer::upper($validated['name']),
                'user_creator_id' => $user->id,
                'deleted' => 0,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Categoría creada exitosamente',
                'data' => $category,
            ], 201);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al crear categoría',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error creating category: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al crear categoría',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }

    public function update(Request $request, $categoryId): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user || !$user->canManageProducts()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para administrar categorías',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $category = Category::where('deleted', 0)->find($categoryId);
            if (!$category) {
                return response()->json([
                    'success' => false,
                    'message' => 'Categoría no encontrada',
                    'errors' => ['error' => 'Not Found', 'statusCode' => 404],
                ], 404);
            }

            if (!$user->canEditTaxonomy($category->user_creator_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para editar esta categoría de otro usuario',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            if ($request->has('name') && is_string($request->input('name'))) {
                $request->merge(['name' => TextNormalizer::upper($request->input('name'))]);
            }

            $validated = $request->validate([
                'name' => [
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('categories', 'name')->ignore($category->id),
                ],
            ]);

            $category->update(['name' => TextNormalizer::upper($validated['name'])]);

            return response()->json([
                'success' => true,
                'message' => 'Categoría actualizada exitosamente',
                'data' => $category->fresh(),
            ], 200);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al actualizar categoría',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error updating category: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar categoría',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }
}
