<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserStoreRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Models\User;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function view(Request $request)
    {
        $user = $request->user()->load([
            'country:id,name',
            'state:id,name',
            'location:id,name',
            'role.permissions',
        ]);
    
        return response()->json($user);
    }

    public function store(UserStoreRequest $request)
    {
        try {
            $user = TextNormalizer::upperKeys($request->all(), ['name', 'last_name', 'address', 'cp']);
            $user['password'] = bcrypt($user['password']);
            $newUser = User::create($user);

            return response()->json($newUser, 201);
        } catch (\Throwable $th) {
            Log::info('Create User', [
                'error' => $th->getMessage()
            ]);
            return response()->json([
                'message' => 'No se pudo crear el usuario -[U-001]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    public function update(UserUpdateRequest $request)
    {
        try {
            $data = TextNormalizer::upperKeys(
                $request->except(['role_id', 'deleted', 'id']),
                ['name', 'last_name', 'address', 'cp']
            );
            $user = $request->user();
            $user->update($data);

            return response()->json($user, 200);
        } catch (\Throwable $th) {
            Log::info('Update User', [
                'error' => $th->getMessage()
            ]);
            return response()->json([
                'message' => 'No se pudo actualizar el usuario -[U-002]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    public function updateAdmin(UserUpdateRequest $request)
    {
        try {
            $data = $request->all();
            $user = $request->user();
            $user->update($data);

            return response()->json($user, 200);
        } catch (\Throwable $th) {
            Log::info('Update User', [
                'error' => $th->getMessage()
            ]);
            return response()->json([
                'message' => 'No se pudo actualizar el usuario -[U-002]',
                'errors' => [
                    'error' => 'Internal error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * List active users filtered by name/email and role (Admin only).
     */
    public function indexAdmin(Request $request): JsonResponse
    {
        try {
            $authUser = $request->user();
            if (!$authUser || !$authUser->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo los administradores pueden ver los usuarios activos',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $query = User::query()
                ->where('deleted', 0)
                ->with(['country:id,name', 'state:id,name', 'location:id,name', 'role.permissions']);

            if ($search = trim((string) $request->query('search', ''))) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%')
                        ->orWhere('last_name', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%');
                });
            }

            if ($request->filled('role_id')) {
                $roleId = (int) $request->query('role_id');
                if (in_array($roleId, [1, 2, 3], true)) {
                    $query->where('role_id', $roleId);
                }
            }

            $users = $query->orderBy('name', 'asc')->limit(100)->get();

            return response()->json([
                'success' => true,
                'message' => 'Usuarios activos obtenidos exitosamente',
                'data' => $users,
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error listing active users: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener usuarios activos',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }

    /**
     * Update another active user's role (Admin only).
     */
    public function updateUserRole(Request $request, $userId): JsonResponse
    {
        try {
            $authUser = $request->user();
            if (!$authUser || !$authUser->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo los administradores pueden cambiar roles de usuarios',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $targetUser = User::where('deleted', 0)->find($userId);
            if (!$targetUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Usuario no encontrado',
                    'errors' => ['error' => 'Not Found', 'statusCode' => 404],
                ], 404);
            }

            if ((int) $targetUser->id === (int) $authUser->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'No puedes modificar tu propio rol de administrador',
                    'errors' => ['role_id' => ['No se permite cambiar el rol propio']],
                ], 422);
            }

            $validated = $request->validate([
                'role_id' => 'required|integer|exists:roles,id',
            ]);

            $targetUser->role_id = (int) $validated['role_id'];
            $targetUser->save();

            return response()->json([
                'success' => true,
                'message' => 'Rol de usuario actualizado exitosamente',
                'data' => $targetUser->fresh()->load(['country:id,name', 'state:id,name', 'location:id,name', 'role.permissions']),
            ], 200);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al cambiar rol',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error updating user role: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar el rol del usuario',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }
}
