<?php

namespace App\Actions\ShoppingList;

use App\Actions\Price\RegisterPriceAction;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\Stores;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\DB;

class UpdateShoppingListAction
{
    protected $registerPriceAction;

    public function __construct(RegisterPriceAction $registerPriceAction)
    {
        $this->registerPriceAction = $registerPriceAction;
    }

    /**
     * Update an existing shopping list and sync its items.
     *
     * @param int $userId
     * @param ShoppingList $shoppingList
     * @param array $data
     * @return ShoppingList
     */
    public function execute(int $userId, ShoppingList $shoppingList, array $data): ShoppingList
    {
        return DB::transaction(function () use ($userId, $shoppingList, $data) {
            $storeId = $shoppingList->store_id;
            if (array_key_exists('store_id', $data)) {
                if (!empty($data['store_id'])) {
                    $store = Stores::where('id', $data['store_id'])
                        ->orWhere('uuid', $data['store_id'])
                        ->first();
                    $storeId = $store ? $store->id : null;
                } else {
                    $storeId = null;
                }
            }

            // Update Shopping List Details
            $shoppingList->update([
                'store_id' => $storeId,
                'store_name' => array_key_exists('store_name', $data)
                    ? (!empty($data['store_name']) ? TextNormalizer::upper($data['store_name']) : 'SIN COMERCIO DEFINIDO')
                    : $shoppingList->store_name,
                'store_address' => array_key_exists('store_address', $data)
                    ? TextNormalizer::upper($data['store_address'])
                    : $shoppingList->store_address,
                'purchase_date' => array_key_exists('purchase_date', $data) && !empty($data['purchase_date'])
                    ? \Carbon\Carbon::parse((string) $data['purchase_date'])->toDateString()
                    : $shoppingList->purchase_date,
                'is_finished' => isset($data['is_finished']) ? ($data['is_finished'] ? 1 : 0) : $shoppingList->is_finished,
                'finished_at' => $data['finished_at'] ?? $shoppingList->finished_at,
                'total_spent' => (float) ($data['total_spent'] ?? $shoppingList->total_spent ?? 0.00),
                'actual_total' => (float) ($data['actual_total'] ?? $shoppingList->actual_total ?? 0.00),
            ]);

            $productList = $data['product_list'] ?? [];

            // Get existing active items of this list (tolerating deleted = 0 OR deleted IS NULL)
            $existingItems = ShoppingListItem::where('shopping_list_id', $shoppingList->id)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->get()
                ->keyBy('uuid');

            $processedUuids = [];

            foreach ($productList as $itemData) {
                $uuid = !empty($itemData['uuid']) ? $itemData['uuid'] : (string) \Illuminate\Support\Str::uuid();
                $productId = (isset($itemData['product_id']) && is_numeric($itemData['product_id']) && (int) $itemData['product_id'] > 0)
                    ? (int) $itemData['product_id']
                    : null;

                $processedUuids[] = $uuid;

                if ($existingItems->has($uuid)) {
                    // Update existing item
                    $item = $existingItems->get($uuid);
                    $item->update([
                        'product_id' => $productId,
                        'name' => TextNormalizer::upper((string) $itemData['name']),
                        'quantity' => (float) $itemData['quantity'],
                        'unit' => !empty($itemData['unit']) ? strtolower((string) $itemData['unit']) : ($item->unit ?: ShoppingListItem::UNIT_UNITS),
                        'price' => (float) ($itemData['price'] ?? $item->price ?? 0.00),
                        'is_purchased' => !empty($itemData['is_purchased']) ? 1 : 0,
                        'deleted' => 0, // Ensure it's active
                    ]);
                } else {
                    // Create new item
                    ShoppingListItem::create([
                        'shopping_list_id' => $shoppingList->id,
                        'uuid' => $uuid,
                        'product_id' => $productId,
                        'name' => TextNormalizer::upper((string) $itemData['name']),
                        'quantity' => (float) $itemData['quantity'],
                        'unit' => !empty($itemData['unit']) ? strtolower((string) $itemData['unit']) : ShoppingListItem::UNIT_UNITS,
                        'price' => (float) ($itemData['price'] ?? 0.00),
                        'is_purchased' => !empty($itemData['is_purchased']) ? 1 : 0,
                        'deleted' => 0,
                    ]);
                }
            }

            // Soft-delete items that were in DB but are not in the updated request
            foreach ($existingItems as $uuid => $item) {
                if (!in_array($uuid, $processedUuids)) {
                    $item->update(['deleted' => 1]);
                }
            }

            // Register prices if store is defined and items have catalog product_id
            $storeId = $shoppingList->store_id;
            if (!empty($storeId) && !empty($productList)) {
                $recordedAt = $shoppingList->effectivePriceRecordedAt()->toDateTimeString();
                $catalogItems = array_map(
                    fn($item) => array_merge($item, ['recorded_at' => $item['recorded_at'] ?? $recordedAt]),
                    array_filter($productList, fn($item) => !empty($item['product_id']))
                );
                if (!empty($catalogItems)) {
                    $this->registerPriceAction->execute($userId, $storeId, $catalogItems);
                }
            }

            // Reload store and items relations
            $shoppingList->load([
                'store:id,name,address',
                'items' => function ($query) {
                    $query->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    })->with('product:id,name');
                },
            ]);

            return $shoppingList;
        });
    }
}
