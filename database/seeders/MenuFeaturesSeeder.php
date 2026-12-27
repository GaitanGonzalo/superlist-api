<?php

namespace Database\Seeders;

use App\Models\Feature;
use App\Models\MenuGroup;
use Illuminate\Database\Seeder;

class MenuFeaturesSeeder extends Seeder
{
    public function run(): void
    {
        $catalogGroup = MenuGroup::firstOrCreate(
            ['key' => 'catalog'],
            [
                'name' => 'Catálogo',
                'icon' => 'inventory_2',
                'sort_order' => 10,
                'is_active' => true,
            ]
        );

        $adminGroup = MenuGroup::firstOrCreate(
            ['key' => 'admin'],
            [
                'name' => 'Administración',
                'icon' => 'admin_panel_settings',
                'sort_order' => 20,
                'is_active' => true,
            ]
        );

        $menuFeatures = [
            [
                'key' => 'menu.home',
                'name' => 'Inicio',
                'description' => 'Acceso a la pantalla principal de listas',
                'category' => 'navigation',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/',
                'menu_icon' => 'home',
                'menu_group_id' => null,
                'menu_order' => 10,
                'required_permission' => null,
            ],
            [
                'key' => 'menu.lists',
                'name' => 'Mis listas',
                'description' => 'Acceso al listado de listas de compras',
                'category' => 'navigation',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/lists',
                'menu_icon' => 'shopping_cart',
                'menu_group_id' => null,
                'menu_order' => 20,
                'required_permission' => null,
            ],
            [
                'key' => 'menu.lists_new',
                'name' => 'Nueva lista',
                'description' => 'Crear una nueva lista de compras',
                'category' => 'navigation',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/lists/new',
                'menu_icon' => 'add_shopping_cart',
                'menu_group_id' => null,
                'menu_order' => 30,
                'required_permission' => null,
            ],
            [
                'key' => 'menu.stores',
                'name' => 'Comercios',
                'description' => 'Gestión y consulta de comercios',
                'category' => 'navigation',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/stores',
                'menu_icon' => 'store',
                'menu_group_id' => null,
                'menu_order' => 40,
                'required_permission' => null,
            ],
            [
                'key' => 'menu.catalog_products',
                'name' => 'Productos',
                'description' => 'Administración del catálogo de productos',
                'category' => 'catalog',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/admin/products',
                'menu_icon' => 'inventory_2',
                'menu_group_id' => $catalogGroup->id,
                'menu_order' => 10,
                'required_permission' => 'catalog.products.view',
            ],
            [
                'key' => 'menu.catalog_categories',
                'name' => 'Categorías',
                'description' => 'Administración de categorías de productos',
                'category' => 'catalog',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/admin/categories',
                'menu_icon' => 'category',
                'menu_group_id' => $catalogGroup->id,
                'menu_order' => 20,
                'required_permission' => 'catalog.taxonomy.manage',
            ],
            [
                'key' => 'menu.catalog_rubros',
                'name' => 'Rubros',
                'description' => 'Administración de rubros del catálogo',
                'category' => 'catalog',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/admin/rubros',
                'menu_icon' => 'folder',
                'menu_group_id' => $catalogGroup->id,
                'menu_order' => 30,
                'required_permission' => 'catalog.taxonomy.manage',
            ],
            [
                'key' => 'menu.catalog_subrubros',
                'name' => 'Subrubros',
                'description' => 'Administración de subrubros del catálogo',
                'category' => 'catalog',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/admin/subrubros',
                'menu_icon' => 'subdirectory_arrow_right',
                'menu_group_id' => $catalogGroup->id,
                'menu_order' => 40,
                'required_permission' => 'catalog.taxonomy.manage',
            ],
            [
                'key' => 'menu.admin_users',
                'name' => 'Usuarios Activos',
                'description' => 'Listado y asignación de roles a usuarios activos',
                'category' => 'admin',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/admin/users',
                'menu_icon' => 'people',
                'menu_group_id' => $adminGroup->id,
                'menu_order' => 10,
                'required_permission' => 'users.view',
            ],
            [
                'key' => 'menu.admin_roles',
                'name' => 'Roles y Permisos',
                'description' => 'Configuración de roles y permisos RBAC',
                'category' => 'admin',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/admin/roles',
                'menu_icon' => 'admin_panel_settings',
                'menu_group_id' => $adminGroup->id,
                'menu_order' => 20,
                'required_permission' => 'roles.manage',
            ],
            [
                'key' => 'menu.admin_menus',
                'name' => 'Menús y Funcionalidades',
                'description' => 'Gestión de grupos, activación y agrupación de menús por usuario',
                'category' => 'admin',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/admin/menus',
                'menu_icon' => 'tune',
                'menu_group_id' => $adminGroup->id,
                'menu_order' => 30,
                'required_permission' => 'roles.manage',
            ],
            [
                'key' => 'menu.favorites',
                'name' => 'Favoritos',
                'description' => 'Acceso a productos y comercios favoritos',
                'category' => 'navigation',
                'default_enabled' => false,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/favorites',
                'menu_icon' => 'favorite',
                'menu_group_id' => null,
                'menu_order' => 90,
                'required_permission' => null,
            ],
            [
                'key' => 'menu.profile',
                'name' => 'Perfil',
                'description' => 'Perfil y configuración de cuenta del usuario',
                'category' => 'account',
                'default_enabled' => true,
                'is_active' => true,
                'is_menu' => true,
                'menu_route' => '/user/profile',
                'menu_icon' => 'person',
                'menu_group_id' => null,
                'menu_order' => 100,
                'required_permission' => null,
            ],
        ];

        foreach ($menuFeatures as $item) {
            Feature::firstOrCreate(
                ['key' => $item['key']],
                $item
            );
        }
    }
}
