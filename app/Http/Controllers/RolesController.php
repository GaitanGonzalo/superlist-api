<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRolePermissionsRequest;
use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RolesController extends Controller
{
    private function formatRole(Role $role): array
    {
        $permissions = $role->permissions
            ->sortBy(['module', 'id'])
            ->values();

        return [
            'id' => (int) $role->id,
            'slug' => $role->slug,
            'name' => $role->name,
            'description' => $role->description,
            'is_system' => (bool) $role->is_system,
            'permission_ids' => $permissions->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'permission_slugs' => $permissions->pluck('slug')->values()->all(),
            'permissions' => $permissions->map(fn (Permission $p) => [
                'id' => (int) $p->id,
                'slug' => $p->slug,
                'name' => $p->name,
                'module' => $p->module,
                'description' => $p->description,
            ])->values()->all(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $authUser = $request->user();
            if (!$authUser || !$authUser->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo los administradores pueden consultar los roles y permisos',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $roles = Role::with('permissions')->orderBy('id')->get();

            return response()->json([
                'success' => true,
                'message' => 'Roles obtenidos exitosamente',
                'data' => $roles->map(fn (Role $r) => $this->formatRole($r))->values()->all(),
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error listing roles: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener roles',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }

    public function permissions(Request $request): JsonResponse
    {
        try {
            $authUser = $request->user();
            if (!$authUser || !$authUser->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo los administradores pueden consultar los permisos',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $permissions = Permission::orderBy('module')->orderBy('id')->get();

            return response()->json([
                'success' => true,
                'message' => 'Permisos obtenidos exitosamente',
                'data' => $permissions->map(fn (Permission $p) => [
                    'id' => (int) $p->id,
                    'slug' => $p->slug,
                    'name' => $p->name,
                    'module' => $p->module,
                    'description' => $p->description,
                ])->values()->all(),
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error listing permissions: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener permisos',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }

    public function updatePermissions(UpdateRolePermissionsRequest $request, $roleId): JsonResponse
    {
        try {
            $authUser = $request->user();
            if (!$authUser || !$authUser->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo los administradores pueden modificar permisos de roles',
                    'errors' => ['error' => 'Forbidden', 'statusCode' => 403],
                ], 403);
            }

            $role = Role::find($roleId);
            if (!$role) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rol no encontrado',
                    'errors' => ['error' => 'Not Found', 'statusCode' => 404],
                ], 404);
            }

            $validated = $request->validated();
            if (!array_key_exists('permission_ids', $validated) && !array_key_exists('permission_slugs', $validated)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Debe proporcionar permission_ids o permission_slugs',
                    'errors' => ['permission_ids' => ['Se requiere al menos permission_ids o permission_slugs.']],
                ], 422);
            }

            if (array_key_exists('permission_ids', $validated)) {
                $permissions = Permission::whereIn('id', $validated['permission_ids'])->get();
            } else {
                $permissions = Permission::whereIn('slug', $validated['permission_slugs'])->get();
            }

            $resolvedSlugs = $permissions->pluck('slug')->all();
            if ((int) $role->id === Role::ADMIN_ID) {
                foreach (RolesAndPermissionsSeeder::CORE_ADMIN_PERMISSIONS as $requiredSlug) {
                    if (!in_array($requiredSlug, $resolvedSlugs, true)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'El rol Admin debe conservar los permisos críticos de administración (' . implode(', ', RolesAndPermissionsSeeder::CORE_ADMIN_PERMISSIONS) . ').',
                            'errors' => [
                                'permission_ids' => ['No se pueden revocar permisos críticos del rol Admin.'],
                            ],
                        ], 422);
                    }
                }
            }

            $role->permissions()->sync($permissions->pluck('id')->all());
            $role->load('permissions');

            return response()->json([
                'success' => true,
                'message' => 'Permisos del rol actualizados exitosamente',
                'data' => $this->formatRole($role),
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error updating role permissions: ' . $th->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar permisos del rol',
                'errors' => ['error' => 'Internal Server Error', 'statusCode' => 500],
            ], 500);
        }
    }
}
