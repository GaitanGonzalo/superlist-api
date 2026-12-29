<?php

namespace App\Http\Controllers;

use App\Actions\Price\ComputeBestOptionAction;
use App\Actions\Price\RegisterPriceAction;
use App\Http\Resources\PriceHistoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Products;
use App\Models\Stores;
use App\Models\ProductsPricesStores;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ProductsPricesStoresController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Ingresa al metodo index'
        ]);
    }

    /**
     * Search products and append their latest price at a specific store.
     *
     * @param int|string $storeIdInput
     * @param Request $request
     * @return JsonResponse
     */
    public function searchProducts($storeIdInput, Request $request): JsonResponse
    {
        try {
            $search = $request->query('search');

            // Find products matching the search query
            $products = !empty($search) 
                ? Products::getFirstSearch($search) 
                : Products::where(['deleted' => 0])->limit(50)->get();

            // Resolve store to get primary key ID (bigInteger)
            $store = Stores::where('id', $storeIdInput)
                ->orWhere('uuid', $storeIdInput)
                ->first();

            $storeId = $store ? $store->id : null;

            if ($storeId && $products->isNotEmpty()) {
                $productIds = $products->pluck('id')->toArray();
                $latestPrices = ProductsPricesStores::query()
                    ->activeValid()
                    ->where('store_id', $storeId)
                    ->whereIn('product_id', $productIds)
                    ->pluck('price', 'product_id')
                    ->toArray();

                foreach ($products as $product) {
                    $product->latest_price = $latestPrices[$product->id] ?? null;
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Productos del comercio obtenidos exitosamente',
                'data' => ProductResource::collection($products)
            ]);
        } catch (\Throwable $th) {
            Log::error('Error searching store products: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudieron obtener los productos del comercio',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Expose immutable price history records (price, date, product, store) for statistics.
     */
    public function history(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $perPage = max(1, min((int) $request->query('per_page', 50), 200));

            $query = ProductsPricesStores::query()
                ->with([
                    'product:id,name,ean_code',
                    'store:id,name,address',
                    'user:id,name,last_name',
                ])
                ->orderByDesc('recorded_at')
                ->orderByDesc('id');

            if ($request->filled('product_id')) {
                $query->where('product_id', (int) $request->query('product_id'));
            }

            if ($request->filled('is_active')) {
                $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
            }

            if ($request->filled('validation_status')) {
                $statusFilter = (string) $request->query('validation_status');
                if (in_array($statusFilter, [
                    ProductsPricesStores::STATUS_VALID,
                    ProductsPricesStores::STATUS_FLAGGED_OUTLIER,
                    ProductsPricesStores::STATUS_REJECTED,
                ], true)) {
                    $query->where('validation_status', $statusFilter);
                }
            }

            if ($request->filled('store_id')) {
                $storeInput = $request->query('store_id');
                $store = Stores::where('id', $storeInput)
                    ->orWhere('uuid', $storeInput)
                    ->first();
                if ($store) {
                    $query->where('store_id', $store->id);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }

            if (filter_var($request->query('only_mine', false), FILTER_VALIDATE_BOOLEAN)) {
                $query->where('user_id', $user->id);
            }

            if ($request->filled('from')) {
                try {
                    $from = Carbon::parse((string) $request->query('from'))->startOfDay();
                    $query->where('created_at', '>=', $from);
                } catch (\Throwable $e) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Fecha "from" inválida',
                        'errors' => ['from' => ['Formato de fecha inválido']],
                    ], 422);
                }
            }

            if ($request->filled('to')) {
                try {
                    $to = Carbon::parse((string) $request->query('to'))->endOfDay();
                    $query->where('created_at', '<=', $to);
                } catch (\Throwable $e) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Fecha "to" inválida',
                        'errors' => ['to' => ['Formato de fecha inválido']],
                    ], 422);
                }
            }

            $paginator = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'message' => 'Historial de precios obtenido exitosamente',
                'data' => PriceHistoryResource::collection($paginator->items()),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error fetching price history: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo obtener el historial de precios',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }

    /**
     * Compute best store options for an ad-hoc/unsynced list of product items.
     */
    public function bestOption(Request $request, ComputeBestOptionAction $action): JsonResponse
    {
        try {
            $validated = $request->validate([
                'items' => 'required|array',
                'items.*.product_id' => 'nullable|integer',
                'items.*.quantity' => 'nullable|numeric|gt:0',
                'items.*.unit' => ['nullable', 'string', \Illuminate\Validation\Rule::in(\App\Models\ShoppingListItem::ALLOWED_UNITS)],
                'only_mine' => 'nullable|boolean',
                'include_stale' => 'nullable|boolean',
            ]);

            $onlyMine = filter_var(
                $validated['only_mine'] ?? $request->query('only_mine', false),
                FILTER_VALIDATE_BOOLEAN
            );
            $includeStale = array_key_exists('include_stale', $validated)
                ? filter_var($validated['include_stale'], FILTER_VALIDATE_BOOLEAN)
                : ($request->has('include_stale')
                    ? filter_var($request->query('include_stale', true), FILTER_VALIDATE_BOOLEAN)
                    : true);

            $result = $action->execute($request->user(), $validated['items'], $onlyMine, $includeStale);

            return response()->json([
                'success' => true,
                'message' => 'Mejor opción calculada exitosamente',
                'data' => $result,
            ], 200);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al calcular mejor opción',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error computing ad-hoc best option: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo calcular la mejor opción',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }

    /**
     * Receive daily batch price reports from client devices.
     */
    public function reportBatch(Request $request, RegisterPriceAction $action): JsonResponse
    {
        try {
            $validated = $request->validate([
                'reports' => 'required|array|max:500',
                'reports.*.store_id' => 'required',
                'reports.*.product_id' => 'required|integer|min:1',
                'reports.*.price' => 'required|numeric|gt:0',
                'reports.*.recorded_at' => 'nullable|date',
            ]);

            $summary = $action->executeBatch((int) $request->user()->id, $validated['reports']);

            return response()->json([
                'success' => true,
                'message' => 'Lote de precios procesado exitosamente',
                'data' => $summary,
            ], 200);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación en el lote de precios',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error reporting price batch: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo procesar el lote de precios',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }

    /**
     * Direct append-only price creation / audit correction for authorized users.
     */
    public function store(
        Request $request,
        RegisterPriceAction $action,
        \App\Services\Control\FeatureFlagService $featureFlagService
    ): JsonResponse {
        try {
            $user = $request->user();
            if (!$user || (!$user->isAdmin() && !$featureFlagService->isEnabled($user, 'menu.prices_products'))) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para auditar o registrar precios directos',
                    'errors' => [
                        'error' => 'Forbidden',
                        'statusCode' => 403,
                    ],
                ], 403);
            }

            $validated = $request->validate([
                'store_id' => 'required',
                'product_id' => 'required|integer|exists:products,id',
                'price' => 'required|numeric|gt:0',
                'recorded_at' => 'nullable|date',
            ]);

            $priceRow = $action->recordDirectAuditPrice(
                (int) $user->id,
                $validated['store_id'],
                (int) $validated['product_id'],
                (float) $validated['price'],
                $validated['recorded_at'] ?? null
            );

            if (!$priceRow) {
                return response()->json([
                    'success' => false,
                    'message' => 'Comercio no encontrado',
                    'errors' => [
                        'store_id' => ['El comercio especificado no existe'],
                    ],
                ], 404);
            }

            $priceRow->load([
                'product:id,name,ean_code',
                'store:id,name,address',
                'user:id,name,last_name',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Precio registrado exitosamente',
                'data' => new PriceHistoryResource($priceRow),
            ], 201);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación al registrar precio',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error storing direct audit price: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo registrar el precio',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }

    /**
     * Admin / authorized auditor moderation endpoint to approve or reject a flagged outlier price.
     */
    public function review(
        Request $request,
        $priceId,
        \App\Services\Control\FeatureFlagService $featureFlagService
    ): JsonResponse {
        try {
            $user = $request->user();
            if (!$user || (!$user->isAdmin() && !$featureFlagService->isEnabled($user, 'menu.prices_products'))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo los administradores o auditores habilitados pueden moderar precios marcados',
                    'errors' => [
                        'error' => 'Forbidden',
                        'statusCode' => 403,
                    ],
                ], 403);
            }

            $priceRow = ProductsPricesStores::find($priceId);
            if (!$priceRow) {
                return response()->json([
                    'success' => false,
                    'message' => 'Registro de precio no encontrado',
                    'errors' => [
                        'error' => 'Not Found',
                        'statusCode' => 404,
                    ],
                ], 404);
            }

            $validated = $request->validate([
                'validation_status' => 'required|string|in:valid,rejected',
            ]);

            $newStatus = $validated['validation_status'];

            DB::transaction(function () use ($priceRow, $newStatus) {
                if ($newStatus === ProductsPricesStores::STATUS_REJECTED) {
                    $priceRow->validation_status = ProductsPricesStores::STATUS_REJECTED;
                    $priceRow->is_active = false;
                    $priceRow->save();
                    return;
                }

                // Approving as valid: activate if it is the newest valid price for (store_id, product_id)
                $priceRow->validation_status = ProductsPricesStores::STATUS_VALID;
                $priceRow->anomaly_reason = null;

                $currentActive = ProductsPricesStores::query()
                    ->activeValid()
                    ->where('store_id', $priceRow->store_id)
                    ->where('product_id', $priceRow->product_id)
                    ->where('id', '!=', $priceRow->id)
                    ->orderByDesc('recorded_at')
                    ->orderByDesc('id')
                    ->first();

                $rowDate = $priceRow->recorded_at ?? $priceRow->created_at;
                $activeDate = $currentActive?->recorded_at ?? $currentActive?->created_at;

                $shouldActivate = $currentActive === null ||
                    $activeDate === null ||
                    ($rowDate !== null && $rowDate->greaterThanOrEqualTo($activeDate));

                if ($shouldActivate) {
                    ProductsPricesStores::query()
                        ->where('store_id', $priceRow->store_id)
                        ->where('product_id', $priceRow->product_id)
                        ->where('is_active', true)
                        ->update(['is_active' => false]);
                    $priceRow->is_active = true;
                } else {
                    $priceRow->is_active = false;
                }

                $priceRow->save();
            });

            $priceRow->refresh()->load([
                'product:id,name,ean_code',
                'store:id,name,address',
                'user:id,name,last_name',
            ]);

            return response()->json([
                'success' => true,
                'message' => $newStatus === ProductsPricesStores::STATUS_VALID
                    ? 'Precio aprobado exitosamente'
                    : 'Precio rechazado exitosamente',
                'data' => new PriceHistoryResource($priceRow),
            ], 200);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => 'Estado de validación inválido',
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $th) {
            Log::error('Error reviewing price record: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo moderar el registro de precio',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }
}
