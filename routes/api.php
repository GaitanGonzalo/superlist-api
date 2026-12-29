<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\FeatureCatalogController;
use App\Http\Controllers\Admin\MenuGroupController;
use App\Http\Controllers\Admin\UserMenuFeatureController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoriesController;
use App\Http\Controllers\Control\FeatureControlController;
use App\Http\Controllers\Control\HealthControlController;
use App\Http\Controllers\Control\SubjectControlController;
use App\Http\Controllers\Control\SubscriptionControlController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\ProductsPricesStoresController;
use App\Http\Controllers\RolesController;
use App\Http\Controllers\RubrosController;
use App\Http\Controllers\StoresController;
use App\Http\Controllers\SubrubrosController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserMenuController;
use App\Http\Controllers\CountriesController;
use App\Http\Controllers\LocationsController;
use App\Http\Controllers\StatesController;
use App\Http\Controllers\ShoppingListController;
use App\Http\Controllers\ShoppingListItemController;

Route::get('/status', HealthController::class)->name('api.status');

// CONTROL PLANE M2M (ENCODING_PANEL) — isolated from end-user JWT auth
Route::middleware(['throttle:control_panel', 'control.panel'])
    ->prefix('control/v1')
    ->name('api.control.v1.')
    ->group(function () {
        Route::get('/health', HealthControlController::class)->name('health');

        Route::get('/subscriptions/summary', [SubscriptionControlController::class, 'summary'])->name('subscriptions.summary');
        Route::get('/subscriptions', [SubscriptionControlController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions/{id}/revoke', [SubscriptionControlController::class, 'revoke'])
            ->whereNumber('id')
            ->name('subscriptions.revoke');

        Route::get('/features/catalog', [FeatureControlController::class, 'catalog'])->name('features.catalog');
        Route::get('/subjects', [SubjectControlController::class, 'index'])->name('subjects.index');
        Route::get('/subjects/{subjectId}/features', [FeatureControlController::class, 'subjectFeatures'])
            ->whereNumber('subjectId')
            ->name('subjects.features.index');
        Route::put('/subjects/{subjectId}/features/{featureKey}', [FeatureControlController::class, 'toggleSubjectFeature'])
            ->whereNumber('subjectId')
            ->name('subjects.features.toggle');
    });

Route::post('login', [AuthController::class, 'login'])->name('api.login');
Route::post('register', [UserController::class, 'store'])->name('api.register');
Route::middleware(['throttle:5,1'])->prefix('password')->group(function () {
    Route::post('/forgot', [PasswordResetController::class, 'forgot'])->name('api.password.forgot');
    Route::post('/reset', [PasswordResetController::class, 'reset'])->name('api.password.reset');
});
Route::get('countries', [CountriesController::class, 'search'])->name('api.countries.search');
Route::get('countries/{country_id}/states', [CountriesController::class, 'getStatesByCountry'])->name('api.states.search');
Route::get('states/{state_id}/locations', [StatesController::class, 'getLocationsByState'])->name('api.locations.search');
Route::get('locations/{location_id}', [LocationsController::class, 'show'])->name('api.locations.show');

//AUTH
Route::middleware(['jwt_cookies'])->group(function () {
    Route::post('refresh', [AuthController::class, 'refresh'])->name('api.refresh');
});

Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('api.logout');
});

//USER MANAGMENT
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('user')->group(function () {
    Route::get('/profile', [UserController::class, 'view'])->name('api.user.profile');
    Route::patch('/update', [UserController::class, 'update'])->name('api.user.update');
    Route::get('/menu', UserMenuController::class)->name('api.user.menu');
});

//PRODUCTS MANAGMENT
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('products')->group(function () {
    Route::get('/', [ProductsController::class, 'search'])->name('api.products.search');
    Route::get('/sync', [ProductsController::class, 'sync'])->name('api.products.sync');
    Route::post('/quick', [ProductsController::class, 'quickStore'])->name('api.products.quick');
    Route::post('/', [ProductsController::class, 'store'])->name('api.products.store');
    Route::match(['put', 'patch'], '/{product_id}', [ProductsController::class, 'update'])->name('api.products.update');
    Route::patch('/{product_id}/review', [ProductsController::class, 'review'])->name('api.products.review');
    Route::delete('/{product_id}', [ProductsController::class, 'destroy'])->name('api.products.destroy');
});

// CATALOG TAXONOMY (Categories -> Rubros -> Subrubros)
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('categories')->group(function () {
    Route::get('/', [CategoriesController::class, 'index'])->name('api.categories.index');
    Route::post('/', [CategoriesController::class, 'store'])->name('api.categories.store');
    Route::match(['put', 'patch'], '/{category_id}', [CategoriesController::class, 'update'])->name('api.categories.update');
});

Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('rubros')->group(function () {
    Route::get('/', [RubrosController::class, 'index'])->name('api.rubros.index');
    Route::post('/', [RubrosController::class, 'store'])->name('api.rubros.store');
    Route::match(['put', 'patch'], '/{rubro_id}', [RubrosController::class, 'update'])->name('api.rubros.update');
});

Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('subrubros')->group(function () {
    Route::get('/', [SubrubrosController::class, 'index'])->name('api.subrubros.index');
    Route::post('/', [SubrubrosController::class, 'store'])->name('api.subrubros.store');
    Route::match(['put', 'patch'], '/{subrubro_id}', [SubrubrosController::class, 'update'])->name('api.subrubros.update');
});

// ADMIN USERS & ROLES MANAGEMENT
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('admin')->group(function () {
    Route::get('/users', [UserController::class, 'indexAdmin'])->name('api.admin.users.index');
    Route::patch('/users/{user_id}/role', [UserController::class, 'updateUserRole'])->name('api.admin.users.update_role');

    Route::get('/roles', [RolesController::class, 'index'])->name('api.admin.roles.index');
    Route::get('/permissions', [RolesController::class, 'permissions'])->name('api.admin.permissions.index');
    Route::put('/roles/{role_id}/permissions', [RolesController::class, 'updatePermissions'])->name('api.admin.roles.update_permissions');
});

// ADMIN FEATURE CATALOG, MENU GROUPS & USER MENU OVERRIDES (Strict admin role)
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api', 'admin'])->prefix('admin')->group(function () {
    Route::prefix('features')->group(function () {
        Route::get('/', [FeatureCatalogController::class, 'index'])->name('api.admin.features.index');
        Route::post('/', [FeatureCatalogController::class, 'store'])->name('api.admin.features.store');
        Route::match(['put', 'patch'], '/{feature_key}', [FeatureCatalogController::class, 'update'])->name('api.admin.features.update');
        Route::patch('/{feature_key}/toggle', [FeatureCatalogController::class, 'toggle'])->name('api.admin.features.toggle');
    });

    Route::prefix('menu-groups')->group(function () {
        Route::get('/', [MenuGroupController::class, 'index'])->name('api.admin.menu_groups.index');
        Route::post('/', [MenuGroupController::class, 'store'])->name('api.admin.menu_groups.store');
        Route::match(['put', 'patch'], '/{id}', [MenuGroupController::class, 'update'])->whereNumber('id')->name('api.admin.menu_groups.update');
        Route::delete('/{id}', [MenuGroupController::class, 'destroy'])->whereNumber('id')->name('api.admin.menu_groups.destroy');
    });

    Route::get('/users/{user_id}/menu-features', [UserMenuFeatureController::class, 'index'])
        ->whereNumber('user_id')
        ->name('api.admin.users.menu_features.index');
    Route::put('/users/{user_id}/menu-features/{feature_key}', [UserMenuFeatureController::class, 'upsert'])
        ->whereNumber('user_id')
        ->name('api.admin.users.menu_features.upsert');
});


//STORES AND PRODUCTS
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('stores')->group(function () {
    Route::get('/', [StoresController::class, 'index'])->name('api.stores.index');
    Route::post('/', [StoresController::class, 'store'])->name('api.stores.store');
    Route::match(['put', 'patch'], '/{store_id}', [StoresController::class, 'update'])->name('api.stores.update');
    Route::get('/{store_id}/products', [ProductsPricesStoresController::class, 'searchProducts'])->name('api.stores.search_products');
});

// SHOPPING LISTS
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('lists')->group(function () {
    Route::get('/', [ShoppingListController::class, 'index'])->name('api.lists.index');
    Route::post('/', [ShoppingListController::class, 'store'])->name('api.lists.store');
    Route::get('/{list_id}', [ShoppingListController::class, 'show'])->name('api.lists.show');
    Route::put('/{list_id}', [ShoppingListController::class, 'update'])->name('api.lists.update');
    Route::delete('/{list_id}', [ShoppingListController::class, 'destroy'])->name('api.lists.destroy');
    Route::get('/{list_id}/best-option', [ShoppingListController::class, 'bestOption'])->name('api.lists.best_option');
});

// PRICE HISTORY & BEST OPTION
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('prices')->group(function () {
    Route::post('/', [ProductsPricesStoresController::class, 'store'])->name('api.prices.store');
    Route::get('/history', [ProductsPricesStoresController::class, 'history'])->name('api.prices.history');
    Route::post('/best-option', [ProductsPricesStoresController::class, 'bestOption'])->name('api.prices.best_option');
    Route::post('/report-batch', [ProductsPricesStoresController::class, 'reportBatch'])->name('api.prices.report_batch');
    Route::patch('/{price_id}/review', [ProductsPricesStoresController::class, 'review'])->name('api.prices.review');
});

// SHOPPING LIST ITEMS (Singular 'list')
Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api'])->prefix('list')->group(function () {
    Route::post('/{list_id}/item', [ShoppingListItemController::class, 'store'])->name('api.list.item.store');
    Route::post('/{list_id}/item/{item_id}/promote', [ShoppingListItemController::class, 'promote'])->name('api.list.item.promote');
    Route::match(['put', 'patch'], '/{list_id}/item/{item_id}', [ShoppingListItemController::class, 'update'])->name('api.list.item.update');
    Route::delete('/{list_id}/item/{item_id}', [ShoppingListItemController::class, 'destroy'])->name('api.list.item.destroy');
});


Route::middleware(['jwt_cookies', 'jwt_auth', 'auth:api', 'admin'])->prefix('stores')->group(function () {

    //Route::patch('/{store_id}', [ProductsPricesStoresController::class, 'search'])->name('api.stores.search');
    //Route::delete('/{store_id}', [ProductsPricesStoresController::class, 'search'])->name('api.stores.search');

    //Route::get('/{store_id}/products', [ProductsPricesStoresController::class, 'searchProducts'])->name('api.stores.search_products');
    //Route::patch('/update', [UserController::class, 'update'])->name('api.user.profile');
});
