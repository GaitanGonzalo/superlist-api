<?php

namespace App\Http\Controllers;

use App\Models\Products;
use App\Models\Stores;
use App\Models\ProductsPricesStores;
use App\Http\Resources\ProductResource;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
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

            // Find products matching the search query
            $products = !empty($search) 
                ? Products::getFirstSearch($search) 
                : Products::where(['deleted' => 0])->limit(50)->get();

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

            // If a valid store was resolved, fetch latest product prices for this store in a single query
            if ($storeId && $products->isNotEmpty()) {
                $productIds = $products->pluck('id')->toArray();
                $latestPrices = ProductsPricesStores::where('store_id', $storeId)
                    ->whereIn('product_id', $productIds)
                    ->whereIn('id', function ($query) use ($storeId) {
                        $query->selectRaw('MAX(id)')
                            ->from('products_prices_stores')
                            ->where('store_id', $storeId)
                            ->groupBy('product_id');
                    })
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

            $data = $request->validated();
            $data['user_creator_id'] = $user->id;
            $data['deleted'] = 0;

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

            $product->update($request->validated());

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
}
