<?php

namespace App\Actions\ShoppingList;

use App\Actions\Price\RegisterPriceAction;
use App\Models\ShoppingList;
use Illuminate\Support\Facades\DB;

class DeleteShoppingListAction
{
    protected RegisterPriceAction $registerPriceAction;

    public function __construct(RegisterPriceAction $registerPriceAction)
    {
        $this->registerPriceAction = $registerPriceAction;
    }

    /**
     * Soft-delete a shopping list and its items while preserving (and flushing) immutable price history.
     *
     * @param int $userId
     * @param ShoppingList $shoppingList
     * @return void
     */
    public function execute(int $userId, ShoppingList $shoppingList): void
    {
        DB::transaction(function () use ($userId, $shoppingList) {
            $activeItems = $shoppingList->items()
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->get();

            // Flush any unlogged cataloged item prices into products_prices_stores before soft-delete
            if (!empty($shoppingList->store_id) && $activeItems->isNotEmpty()) {
                $recordedAt = $shoppingList->effectivePriceRecordedAt()->toDateTimeString();
                $pricePayload = $activeItems
                    ->filter(fn ($item) => !empty($item->product_id) && (float) $item->price > 0)
                    ->map(fn ($item) => [
                        'product_id' => (int) $item->product_id,
                        'price' => (float) $item->price,
                        'recorded_at' => $recordedAt,
                    ])
                    ->values()
                    ->all();

                if (!empty($pricePayload)) {
                    $this->registerPriceAction->execute($userId, $shoppingList->store_id, $pricePayload);
                }
            }

            // Soft-delete items and list header; never touch products_prices_stores
            $shoppingList->items()->update(['deleted' => 1]);
            $shoppingList->update(['deleted' => 1]);
        });
    }
}
