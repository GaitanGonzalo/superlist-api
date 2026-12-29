<?php

namespace App\Actions\ShoppingListItem;

use App\Actions\Price\RegisterPriceAction;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\DB;

class CreateListItemAction
{
    protected $registerPriceAction;

    public function __construct(RegisterPriceAction $registerPriceAction)
    {
        $this->registerPriceAction = $registerPriceAction;
    }

    /**
     * Create a shopping list item and register its price if applicable.
     *
     * @param int $userId
     * @param ShoppingList $shoppingList
     * @param array $data
     * @return ShoppingListItem
     */
    public function execute(int $userId, ShoppingList $shoppingList, array $data): ShoppingListItem
    {
        return DB::transaction(function () use ($userId, $shoppingList, $data) {
            $productId = (isset($data['product_id']) && is_numeric($data['product_id']) && (int) $data['product_id'] > 0)
                ? (int) $data['product_id']
                : null;

            $item = ShoppingListItem::create([
                'shopping_list_id' => $shoppingList->id,
                'uuid' => !empty($data['uuid']) ? $data['uuid'] : (string) \Illuminate\Support\Str::uuid(),
                'product_id' => $productId,
                'name' => TextNormalizer::upper((string) $data['name']),
                'quantity' => (float) $data['quantity'],
                'unit' => !empty($data['unit']) ? strtolower((string) $data['unit']) : ShoppingListItem::UNIT_UNITS,
                'price' => (float) ($data['price'] ?? 0.00),
                'is_purchased' => !empty($data['is_purchased']) ? 1 : 0,
                'deleted' => 0,
            ]);

            // Register price if list has store_id defined and item is cataloged
            if (!empty($shoppingList->store_id) && $productId !== null) {
                $this->registerPriceAction->execute($userId, $shoppingList->store_id, [[
                    'product_id' => $productId,
                    'price' => (float) ($data['price'] ?? 0.00),
                    'recorded_at' => $shoppingList->effectivePriceRecordedAt()->toDateTimeString(),
                ]]);
            }

            return $item;
        });
    }
}
