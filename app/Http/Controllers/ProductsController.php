<?php

namespace App\Http\Controllers;

use App\Actions\Product\QuickCreateOrResolveProductAction;
use App\Models\Products;
use App\Models\Stores;
use App\Models\ProductsPricesStores;
use App\Support\TextNormalizer;
use App\Http\Resources\ProductResource;
use App\Http\Requests\QuickStoreProductRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Requests\ReviewProductRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;

class ProductsController extends Controller
{
    /**
     * Search and suggest products, optionally including the latest price for a specific store.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $search = $request->query('search');
            $storeIdInput = $request->query('store_id');
            $includePending = filter_var($request->query('include_pending', false), FILTER_VALIDATE_BOOLEAN);
            $reviewStatusFilter = $request->query('review_status');
            $user = $request->user();

            $query = Products::query()->where('deleted', 0);

            if ($includePending || !empty($reviewStatusFilter)) {
                if ($user && $user->isAdmin()) {
                    if (!empty($reviewStatusFilter) && in_array($reviewStatusFilter, [
                        Products::REVIEW_APPROVED,
                        Products::REVIEW_PENDING,
                        Products::REVIEW_REJECTED,
                    ], true)) {
                        $query->where('review_status', $reviewStatusFilter);
                    }
                } elseif ($user && $user->isCollaborator()) {
                    $query->where(function ($q) use ($user) {
                        $q->where('review_status', Products::REVIEW_APPROVED)
                            ->orWhere('user_creator_id', $user->id);
                    });
                    if (!empty($reviewStatusFilter) && in_array($reviewStatusFilter, [
                        Products::REVIEW_APPROVED,
                        Products::REVIEW_PENDING,
                        Products::REVIEW_REJECTED,
                    ], true)) {
                        $query->where('review_status', $reviewStatusFilter);
                    }
                } else {
                    $query->where('review_status', Products::REVIEW_APPROVED);
                }
            } else {
                if ($user) {
                    $query->where(function ($q) use ($user) {
                        $q->where('review_status', Products::REVIEW_APPROVED)
                            ->orWhere(function ($own) use ($user) {
                                $own->where('user_creator_id', $user->id)
                                    ->where('review_status', Products::REVIEW_PENDING);
                            });
                    });
                } else {
                    $query->where('review_status', Products::REVIEW_APPROVED);
                }
            }

            if (!empty($search)) {
                $query->searchTerms($search, !$includePending);
            }

            if ($includePending) {
                $query->orderByRaw("CASE WHEN review_status = 'pending' THEN 0 ELSE 1 END")
                    ->orderBy('id', 'desc');
            }

            $products = $query->limit(50)->get();

            // Resolve store to get primary key ID (bigInteger) if store_id was provided
            $storeId = null;
            if (!empty($storeIdInput)) {
                $store = Stores::where('id', $storeIdInput)
                    ->orWhere('uuid', $storeIdInput)
                    ->first();
                if ($store) {
                    $storeId = $store->id;
                }
            }

            // If a valid store was resolved, fetch active valid product prices for this store in a single query
            if ($storeId && $products->isNotEmpty()) {
                $productIds = $products->pluck('id')->toArray();
                $latestPrices = ProductsPricesStores::query()
                    ->activeValid()
                    ->where('store_id', $storeId)
                    ->whereIn('product_id', $productIds)
                    ->pluck('price', 'product_id')
                    ->toArray();

                foreach ($products as $product) {
                    // Set latest_price dynamically on the model so ProductResource can output it
                    $product->latest_price = $latestPrices[$product->id] ?? null;
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Productos obtenidos exitosamente',
                'data' => ProductResource::collection($products)
            ]);
        } catch (\Throwable $th) {
            Log::error('Error searching products: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo obtener Productos -[P-001]',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Store a new product in the catalog (Admin or Collaborator only).
     *
     * @param StoreProductRequest $request
     * @return JsonResponse
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        try {
            $user = auth()->user();
            if (!$user || !$user->canManageProducts()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para administrar productos',
                    'errors' => [
                        'error' => 'Forbidden',
                        'statusCode' => 403
                    ]
                ], 403);
            }

            $data = TextNormalizer::upperKeys($request->validated(), ['name', 'caracteristics', 'um']);
            $data['user_creator_id'] = $user->id;
            $data['weight'] = isset($data['weight']) && $data['weight'] !== null ? (float) $data['weight'] : 0.0;
            $data['deleted'] = 0;

            if ($user->isAdmin()) {
                $data['review_status'] = Products::REVIEW_APPROVED;
                $data['reviewed_by'] = $user->id;
                $data['reviewed_at'] = now();
            } else {
                $data['review_status'] = Products::REVIEW_PENDING;
                $data['reviewed_by'] = null;
                $data['reviewed_at'] = null;
            }

            $product = Products::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Producto creado exitosamente',
                'data' => new ProductResource($product)
            ], 201);
        } catch (\Throwable $th) {
            Log::error('Error storing product: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al crear producto',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Quick-create or idempotently resolve a catalog product by EAN (all authenticated users).
     *
     * @param QuickStoreProductRequest $request
     * @param QuickCreateOrResolveProductAction $action
     * @return JsonResponse
     */
    public function quickStore(
        QuickStoreProductRequest $request,
        QuickCreateOrResolveProductAction $action
    ): JsonResponse {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'No autenticado',
                    'errors' => [
                        'error' => 'Unauthorized',
                        'statusCode' => 401
                    ]
                ], 401);
            }

            $result = $action->execute($user, $request->validated());
            $product = $result['product'];
            $existed = $result['existed'];

            return response()->json([
                'success' => true,
                'message' => $existed
                    ? 'Producto existente vinculado por código EAN'
                    : ($product->review_status === Products::REVIEW_APPROVED
                        ? 'Producto creado y aprobado exitosamente'
                        : 'Producto creado exitosamente (pendiente de revisión)'),
                'existed' => $existed,
                'data' => new ProductResource($product),
            ], $existed ? 200 : 201);
        } catch (\Throwable $th) {
            Log::error('Error in quickStore product: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al guardar el producto',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Update an existing product in the catalog (Admin or creator Collaborator only).
     *
     * @param UpdateProductRequest $request
     * @param int|string $productId
     * @return JsonResponse
     */
    public function update(UpdateProductRequest $request, $productId): JsonResponse
    {
        try {
            $product = Products::where('deleted', 0)->find($productId);

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Producto no encontrado',
                    'errors' => [
                        'error' => 'Not Found',
                        'statusCode' => 404
                    ]
                ], 404);
            }

            $user = $request->user();
            if (!$user || !$user->canEditProduct($product)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para modificar este producto de otro colaborador o administrador',
                    'errors' => [
                        'error' => 'Forbidden',
                        'statusCode' => 403
                    ]
                ], 403);
            }

            $updateData = TextNormalizer::upperKeys($request->validated(), ['name', 'caracteristics', 'um']);
            if (array_key_exists('weight', $updateData)) {
                $updateData['weight'] = $updateData['weight'] !== null ? (float) $updateData['weight'] : 0.0;
            }
            $product->update($updateData);

            return response()->json([
                'success' => true,
                'message' => 'Producto actualizado exitosamente',
                'data' => new ProductResource($product->fresh())
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error updating product: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar producto',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Soft-delete a catalog product (Admin any, Collaborator own only, preserving price history).
     *
     * @param Request $request
     * @param int|string $productId
     * @return JsonResponse
     */
    public function destroy(Request $request, $productId): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user || !$user->canManageProducts()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para eliminar productos del catálogo',
                    'errors' => [
                        'error' => 'Forbidden',
                        'statusCode' => 403,
                    ],
                ], 403);
            }

            $product = Products::where('deleted', 0)->find($productId);
            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Producto no encontrado',
                    'errors' => [
                        'error' => 'Not Found',
                        'statusCode' => 404,
                    ],
                ], 404);
            }

            if (!$user->canEditProduct($product)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para eliminar este producto de otro colaborador o administrador',
                    'errors' => [
                        'error' => 'Forbidden',
                        'statusCode' => 403,
                    ],
                ], 403);
            }

            $product->deleted = 1;
            $product->updated_at = now();
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Producto eliminado exitosamente',
                'data' => [
                    'id' => (int) $product->id,
                ],
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error deleting product: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar producto',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }

    /**
     * Review (approve or reject) a product (Admin only).
     *
     * @param ReviewProductRequest $request
     * @param int|string $productId
     * @return JsonResponse
     */
    public function review(ReviewProductRequest $request, $productId): JsonResponse
    {
        try {
            $product = Products::where('deleted', 0)->find($productId);

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Producto no encontrado',
                    'errors' => [
                        'error' => 'Not Found',
                        'statusCode' => 404
                    ]
                ], 404);
            }

            $validated = $request->validated();
            $product->review_status = $validated['review_status'];
            $product->reviewed_by = $request->user()->id;
            $product->reviewed_at = now();
            $product->updated_at = now();
            $product->save();

            return response()->json([
                'success' => true,
                'message' => $validated['review_status'] === Products::REVIEW_APPROVED
                    ? 'Producto aprobado exitosamente'
                    : 'Producto rechazado exitosamente',
                'data' => new ProductResource($product->fresh())
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error reviewing product: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al revisar producto',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Paginated full and incremental delta synchronization of approved products for mobile devices.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function sync(Request $request): JsonResponse
    {
        try {
            $serverTime = now()->toIso8601String();
            $perPage = min(max((int) $request->query('per_page', 1000), 1), 2000);
            $page = max((int) $request->query('page', 1), 1);
            $sinceInput = $request->query('since');

            $since = null;
            if (!empty($sinceInput)) {
                try {
                    $since = Carbon::parse($sinceInput);
                } catch (\Throwable $e) {
                    return response()->json([
                        'success' => false,
                        'message' => 'El parámetro since no es una fecha ISO-8601 válida',
                        'errors' => [
                            'since' => ['Formato de fecha inválido']
                        ]
                    ], 422);
                }
            }

            $query = Products::query()
                ->where('deleted', 0)
                ->where('review_status', Products::REVIEW_APPROVED)
                ->orderBy('id', 'asc');

            if ($since !== null) {
                $query->where('updated_at', '>', $since);
            }

            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            $removedIds = [];
            if ($since !== null && $page === 1) {
                $removedIds = Products::query()
                    ->where('updated_at', '>', $since)
                    ->where(function ($q) {
                        $q->where('deleted', '!=', 0)
                            ->orWhere('review_status', '!=', Products::REVIEW_APPROVED);
                    })
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->toArray();
            }

            return response()->json([
                'success' => true,
                'message' => 'Sincronización de catálogo obtenida exitosamente',
                'data' => ProductResource::collection($paginator->items()),
                'removed_ids' => $removedIds,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'server_time' => $serverTime,
                ],
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error syncing products catalog: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al sincronizar catálogo de productos',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }
}
