<?php

namespace App\Http\Controllers;

use App\Actions\Price\ComputeBestOptionAction;
use App\Actions\ShoppingList\CreateShoppingListAction;
use App\Actions\ShoppingList\DeleteShoppingListAction;
use App\Actions\ShoppingList\UpdateShoppingListAction;
use App\Http\Requests\StoreListRequest;
use App\Http\Resources\ShoppingListResource;
use App\Models\ShoppingList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ShoppingListController extends Controller
{
    /**
     * Display a listing of the user's shopping lists.
     *
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $userId = $request->user()->id;

            $perPage = (int) $request->query('per_page', 50);
            $perPage = max(1, min($perPage, 100));

            $lists = ShoppingList::where('user_id', $userId)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->with([
                    'store:id,name,address',
                    'items' => function ($query) {
                        $query->where(function ($q) {
                            $q->where('deleted', 0)->orWhereNull('deleted');
                        })->with('product:id,name');
                    },
                ])
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);

            return response()->json([
                'success' => true,
                'message' => 'Listas de compras obtenidas exitosamente',
                'data' => ShoppingListResource::collection($lists)->response()->getData(true)
            ]);
        } catch (\Throwable $th) {
            Log::error('Error fetching shopping lists: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudieron obtener las listas',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Store a newly created shopping list in storage.
     *
     * @param StoreListRequest $request
     * @param CreateShoppingListAction $action
     * @return JsonResponse
     */
    public function store(StoreListRequest $request, CreateShoppingListAction $action): JsonResponse
    {
        try {
            $userId = $request->user()->id;
            $shoppingList = $action->execute($userId, $request->validated());

            // Load store and items relationships to return in resource
            $shoppingList->load([
                'store:id,name,address',
                'items' => function ($query) {
                    $query->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    })->with('product:id,name');
                },
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Lista de compras creada exitosamente',
                'data' => ShoppingListResource::make($shoppingList)
            ], 201);
        } catch (\Throwable $th) {
            Log::error('Error creating shopping list: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo crear la lista de compras',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Display the specified shopping list.
     *
     * @param int|string $listId
     * @return JsonResponse
     */
    public function show($listId, Request $request): JsonResponse
    {
        try {
            $userId = $request->user()->id;

            $shoppingList = ShoppingList::where('user_id', $userId)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->with([
                    'store:id,name,address',
                    'items' => function ($query) {
                        $query->where(function ($q) {
                            $q->where('deleted', 0)->orWhereNull('deleted');
                        })->with('product:id,name');
                    },
                ])
                ->where(function ($query) use ($listId) {
                    $query->where('id', $listId)
                        ->orWhere('uuid', $listId);
                })
                ->first();

            if (!$shoppingList) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lista de compras no encontrada o no autorizada'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Detalle de la lista obtenido exitosamente',
                'data' => ShoppingListResource::make($shoppingList)
            ]);
        } catch (\Throwable $th) {
            Log::error('Error showing shopping list: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo obtener el detalle de la lista',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Update the specified shopping list in storage.
     *
     * @param StoreListRequest $request
     * @param int|string $listId
     * @param UpdateShoppingListAction $action
     * @return JsonResponse
     */
    public function update(StoreListRequest $request, $listId, UpdateShoppingListAction $action): JsonResponse
    {
        try {
            $userId = $request->user()->id;

            $shoppingList = ShoppingList::where('user_id', $userId)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->where(function ($query) use ($listId) {
                    $query->where('id', $listId)
                        ->orWhere('uuid', $listId);
                })
                ->first();

            if (!$shoppingList) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lista de compras no encontrada o no autorizada'
                ], 404);
            }

            $updatedList = $action->execute($userId, $shoppingList, $request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Lista de compras actualizada exitosamente',
                'data' => ShoppingListResource::make($updatedList)
            ]);
        } catch (\Throwable $th) {
            Log::error('Error updating shopping list: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo actualizar la lista de compras',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500
                ]
            ], 500);
        }
    }

    /**
     * Soft-delete a shopping list while preserving (and flushing) immutable price history.
     *
     * @param int|string $listId
     * @param Request $request
     * @param DeleteShoppingListAction $action
     * @return JsonResponse
     */
    public function destroy($listId, Request $request, DeleteShoppingListAction $action): JsonResponse
    {
        try {
            $userId = $request->user()->id;

            $shoppingList = ShoppingList::where('user_id', $userId)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->where(function ($query) use ($listId) {
                    $query->where('id', $listId)
                        ->orWhere('uuid', $listId);
                })
                ->first();

            if (!$shoppingList) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lista de compras no encontrada o no autorizada',
                ], 404);
            }

            $action->execute($userId, $shoppingList);

            return response()->json([
                'success' => true,
                'message' => 'Lista de compras eliminada exitosamente. El historial de precios se conserva.',
                'data' => [
                    'id' => $shoppingList->id,
                    'uuid' => $shoppingList->uuid,
                ],
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error deleting shopping list: ' . $th->getMessage(), [
                'trace' => $th->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo eliminar la lista de compras',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        }
    }

    /**
     * Compute the best store options for a shopping list using immutable price history.
     *
     * @param int|string $listId
     * @param Request $request
     * @param ComputeBestOptionAction $action
     * @return JsonResponse
     */
    public function bestOption($listId, Request $request, ComputeBestOptionAction $action): JsonResponse
    {
        try {
            $user = $request->user();

            $shoppingList = ShoppingList::where('user_id', $user->id)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->with([
                    'items' => function ($query) {
                        $query->where(function ($q) {
                            $q->where('deleted', 0)->orWhereNull('deleted');
                        });
                    },
                ])
                ->where(function ($query) use ($listId) {
                    $query->where('id', $listId)
                        ->orWhere('uuid', $listId);
                })
                ->first();

            if (!$shoppingList) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lista de compras no encontrada o no autorizada',
                ], 404);
            }

            $onlyMine = filter_var($request->query('only_mine', false), FILTER_VALIDATE_BOOLEAN);
            $includeStale = $request->has('include_stale')
                ? filter_var($request->query('include_stale', true), FILTER_VALIDATE_BOOLEAN)
                : true;
            $itemsPayload = $shoppingList->items
                ->map(fn ($item) => [
                    'product_id' => $item->product_id !== null ? (int) $item->product_id : null,
                    'quantity' => (float) $item->quantity > 0 ? (float) $item->quantity : 1.0,
                    'unit' => !empty($item->unit) ? strtolower((string) $item->unit) : 'u',
                ])
                ->values()
                ->all();

            $result = $action->execute($user, $itemsPayload, $onlyMine, $includeStale);

            return response()->json([
                'success' => true,
                'message' => 'Mejor opción calculada exitosamente',
                'data' => $result,
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Error computing best option for list: ' . $th->getMessage(), [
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
}
