<?php

namespace App\Actions\ShoppingListItem;

use App\Actions\Price\RegisterPriceAction;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\DB;

class UpdateListItemAction
{
    protected $registerPriceAction;

    public function __construct(RegisterPriceAction $registerPriceAction)
    {
        $this->registerPriceAction = $registerPriceAction;
    }

    /**
     * Update a shopping list item and register its price if applicable.
     *
     * @param int $userId
     * @param ShoppingList $shoppingList
     * @param ShoppingListItem $item
     * @param array $data
     * @return ShoppingListItem
     */
    public function execute(int $userId, ShoppingList $shoppingList, ShoppingListItem $item, array $data): ShoppingListItem
    {
        return DB::transaction(function () use ($userId, $shoppingList, $item, $data) {
            $productId = array_key_exists('product_id', $data)
                ? ((is_numeric($data['product_id']) && (int) $data['product_id'] > 0) ? (int) $data['product_id'] : null)
                : $item->product_id;

            $item->update([
                'product_id' => $productId,
                'name' => isset($data['name']) ? TextNormalizer::upper((string) $data['name']) : $item->name,
                'quantity' => isset($data['quantity']) ? (float) $data['quantity'] : $item->quantity,
                'unit' => isset($data['unit']) ? strtolower((string) $data['unit']) : ($item->unit ?: ShoppingListItem::UNIT_UNITS),
                'price' => array_key_exists('price', $data) && $data['price'] !== null ? (float) $data['price'] : $item->price,
                'is_purchased' => isset($data['is_purchased']) ? ($data['is_purchased'] ? 1 : 0) : $item->is_purchased,
                'deleted' => 0, // Reactivate if updated
            ]);

            // Register price if list has store_id defined and item is cataloged
            if (!empty($shoppingList->store_id) && !empty($item->product_id)) {
                $this->registerPriceAction->execute($userId, $shoppingList->store_id, [[
                    'product_id' => $item->product_id,
                    'price' => (float) $item->price,
                    'recorded_at' => $shoppingList->effectivePriceRecordedAt()->toDateTimeString(),
                ]]);
            }

            return $item;
        });
    }
}
