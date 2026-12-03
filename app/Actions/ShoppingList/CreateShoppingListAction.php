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
                'is_finished' => isset($data['is_finished']) ? ($data['is_finished'] ? 1 : 0) : 0,
                'finished_at' => $data['finished_at'] ?? null,
                'total_spent' => $data['total_spent'] ?? 0.00,
                'actual_total' => $data['actual_total'] ?? 0.00,
                'deleted' => 0,
            ]);

            $productList = $data['product_list'] ?? [];

            if (!empty($productList)) {
                $now = now();
                $itemsToInsert = [];

                foreach ($productList as $item) {
                    $itemsToInsert[] = [
                        'shopping_list_id' => $shoppingList->id,
                        'uuid' => !empty($item['uuid']) ? $item['uuid'] : (string) Str::uuid(),
                        'product_id' => $item['product_id'] ?? null,
                        'name' => TextNormalizer::upper((string) $item['name']),
                        'quantity' => $item['quantity'],
                        'price' => $item['price'],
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
                    $catalogItems = array_filter($productList, fn($item) => !empty($item['product_id']));
                    if (!empty($catalogItems)) {
                        $this->registerPriceAction->execute($userId, $shoppingList->store_id, $catalogItems);
                    }
                }
            }

            return $shoppingList;
        });
    }
}
