<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RolesAndPermissionsSeeder extends Seeder
{
    public const CORE_ADMIN_PERMISSIONS = [
        'roles.manage',
        'users.manage_roles',
    ];

    public const BOOTSTRAP_ADMIN_EMAIL = 'gaitan.jorgegonzalo959@gmail.com';

    public function run(): void
    {
        $rolesData = [
            [
                'id' => Role::USER_ID,
                'slug' => 'user',
                'name' => 'Usuario',
                'description' => 'Usuario estándar con gestión de listas de compras y comercios propios.',
                'is_system' => true,
            ],
            [
                'id' => Role::COLLABORATOR_ID,
                'slug' => 'collaborator',
                'name' => 'Colaborador',
                'description' => 'Puede agregar productos al catálogo (sujetos a aprobación) y gestionar taxonomía.',
                'is_system' => true,
            ],
            [
                'id' => Role::ADMIN_ID,
                'slug' => 'admin',
                'name' => 'Admin',
                'description' => 'Acceso completo al catálogo, moderación, usuarios activos y roles/permisos.',
                'is_system' => true,
            ],
        ];

        foreach ($rolesData as $roleAttrs) {
            Role::updateOrCreate(['id' => $roleAttrs['id']], $roleAttrs);
        }

        $permissionsData = [
            [
                'slug' => 'catalog.products.view',
                'name' => 'Ver administración de productos',
                'module' => 'catalog',
                'description' => 'Permite acceder al menú y listado de administración de productos.',
            ],
            [
                'slug' => 'catalog.products.create',
                'name' => 'Crear productos en catálogo',
                'module' => 'catalog',
                'description' => 'Permite dar de alta nuevos productos en el catálogo oficial.',
            ],
            [
                'slug' => 'catalog.products.edit_own',
                'name' => 'Editar productos propios',
                'module' => 'catalog',
                'description' => 'Permite editar productos creados por el propio usuario.',
            ],
            [
                'slug' => 'catalog.products.edit_any',
                'name' => 'Editar cualquier producto',
                'module' => 'catalog',
                'description' => 'Permite editar productos del catálogo sin importar el autor.',
            ],
            [
                'slug' => 'catalog.products.review',
                'name' => 'Aprobar o rechazar productos',
                'module' => 'catalog',
                'description' => 'Permite moderar productos pendientes para publicarlos en el catálogo maestro.',
            ],
            [
                'slug' => 'catalog.taxonomy.manage',
                'name' => 'Gestionar Categorías, Rubros y Subrubros',
                'module' => 'taxonomy',
                'description' => 'Permite acceder y administrar categorías, rubros y subrubros.',
            ],
            [
                'slug' => 'stores.manage',
                'name' => 'Gestionar comercios propios',
                'module' => 'stores',
                'description' => 'Permite crear y editar comercios propios.',
            ],
            [
                'slug' => 'stores.edit_any',
                'name' => 'Editar cualquier comercio',
                'module' => 'stores',
                'description' => 'Permite editar comercios creados por cualquier usuario.',
            ],
            [
                'slug' => 'users.view',
                'name' => 'Ver usuarios activos',
                'module' => 'users',
                'description' => 'Permite acceder al listado y filtros de usuarios activos.',
            ],
            [
                'slug' => 'users.manage_roles',
                'name' => 'Cambiar roles de usuarios',
                'module' => 'users',
                'description' => 'Permite reasignar el rol de otros usuarios activos.',
            ],
            [
                'slug' => 'roles.manage',
                'name' => 'Administrar roles y permisos',
                'module' => 'roles',
                'description' => 'Permite consultar y modificar los permisos asignados a cada rol.',
            ],
        ];

        $permissionsBySlug = [];
        foreach ($permissionsData as $permAttrs) {
            $perm = Permission::updateOrCreate(['slug' => $permAttrs['slug']], $permAttrs);
            $permissionsBySlug[$perm->slug] = $perm->id;
        }

        $rolePermissionsMap = [
            Role::USER_ID => [
                'stores.manage',
            ],
            Role::COLLABORATOR_ID => [
                'catalog.products.view',
                'catalog.products.create',
                'catalog.products.edit_own',
                'catalog.taxonomy.manage',
                'stores.manage',
            ],
            Role::ADMIN_ID => array_keys($permissionsBySlug),
        ];

        foreach ($rolePermissionsMap as $roleId => $slugs) {
            $role = Role::find($roleId);
            if ($role) {
                $ids = array_values(array_map(fn ($s) => $permissionsBySlug[$s], $slugs));
                $role->permissions()->syncWithoutDetaching($ids);
            }
        }

        // Idempotently promote bootstrap Admin account if present
        if (Schema::hasTable('users')) {
            DB::table('users')
                ->where('email', self::BOOTSTRAP_ADMIN_EMAIL)
                ->update(['role_id' => Role::ADMIN_ID]);
        }
    }
}
