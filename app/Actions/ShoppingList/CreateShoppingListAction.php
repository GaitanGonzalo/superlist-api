<?php

namespace App\Actions\ShoppingList;

use App\Actions\Price\RegisterPriceAction;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\Stores;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateShoppingListAction
{
    protected $registerPriceAction;

    public function __construct(RegisterPriceAction $registerPriceAction)
    {
        $this->registerPriceAction = $registerPriceAction;
    }

    /**
     * Create a new shopping list with its items.
     *
     * @param int $userId
     * @param array $data
     * @return ShoppingList
     */
    public function execute(int $userId, array $data): ShoppingList
    {
        return DB::transaction(function () use ($userId, $data) {
            $storeId = null;
            if (!empty($data['store_id'])) {
                $store = Stores::where('id', $data['store_id'])
                    ->orWhere('uuid', $data['store_id'])
                    ->first();
                if ($store) {
                    $storeId = $store->id;
                }
            }

            // Create Shopping List
            $shoppingList = ShoppingList::create([
                'user_id' => $userId,
                'uuid' => !empty($data['uuid']) ? $data['uuid'] : (string) Str::uuid(),
                'store_id' => $storeId,
                'store_name' => !empty($data['store_name'])
                    ? TextNormalizer::upper($data['store_name'])
                    : 'SIN COMERCIO DEFINIDO',
                'store_address' => isset($data['store_address'])
                    ? TextNormalizer::upper($data['store_address'])
                    : null,
                'purchase_date' => !empty($data['purchase_date'])
                    ? \Carbon\Carbon::parse((string) $data['purchase_date'])->toDateString()
                    : now()->toDateString(),
                'is_finished' => isset($data['is_finished']) ? ($data['is_finished'] ? 1 : 0) : 0,
                'finished_at' => $data['finished_at'] ?? null,
                'total_spent' => (float) ($data['total_spent'] ?? 0.00),
                'actual_total' => (float) ($data['actual_total'] ?? 0.00),
                'deleted' => 0,
            ]);

            $productList = $data['product_list'] ?? [];

            if (!empty($productList)) {
                $now = now();
                $itemsToInsert = [];

                foreach ($productList as $item) {
                    $productId = (isset($item['product_id']) && is_numeric($item['product_id']) && (int) $item['product_id'] > 0)
                        ? (int) $item['product_id']
                        : null;

                    $itemsToInsert[] = [
                        'shopping_list_id' => $shoppingList->id,
                        'uuid' => !empty($item['uuid']) ? $item['uuid'] : (string) Str::uuid(),
                        'product_id' => $productId,
                        'name' => TextNormalizer::upper((string) $item['name']),
                        'quantity' => (float) $item['quantity'],
                        'unit' => !empty($item['unit']) ? strtolower((string) $item['unit']) : ShoppingListItem::UNIT_UNITS,
                        'price' => (float) ($item['price'] ?? 0.00),
                        'is_purchased' => !empty($item['is_purchased']) ? 1 : 0,
                        'deleted' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // Insert items using ShoppingListItem model insert for bulk timestamps
                ShoppingListItem::insert($itemsToInsert);

                // Register prices if store is defined and items have catalog product_id
                if (!empty($shoppingList->store_id)) {
                    $recordedAt = $shoppingList->effectivePriceRecordedAt()->toDateTimeString();
                    $catalogItems = array_map(
                        fn($item) => array_merge($item, ['recorded_at' => $item['recorded_at'] ?? $recordedAt]),
                        array_filter($productList, fn($item) => !empty($item['product_id']))
                    );
                    if (!empty($catalogItems)) {
                        $this->registerPriceAction->execute($userId, $shoppingList->store_id, $catalogItems);
                    }
                }
            }

            return $shoppingList;
        });
    }
}
