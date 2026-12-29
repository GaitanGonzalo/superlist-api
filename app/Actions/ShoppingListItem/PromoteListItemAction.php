<?php

namespace App\Actions\ShoppingListItem;

use App\Actions\Price\RegisterPriceAction;
use App\Actions\Product\QuickCreateOrResolveProductAction;
use App\Models\Products;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\User;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\DB;

class PromoteListItemAction
{
    public function __construct(
        protected QuickCreateOrResolveProductAction $quickProductAction,
        protected RegisterPriceAction $registerPriceAction,
    ) {
    }

    /**
     * Promote/enrich a free-text shopping list item by creating or reusing a catalog product by EAN.
     *
     * @param User $user
     * @param ShoppingList $shoppingList
     * @param ShoppingListItem $item
     * @param array<string, mixed> $data
     * @return array{item: ShoppingListItem, product: Products, existed: bool}
     */
    public function execute(User $user, ShoppingList $shoppingList, ShoppingListItem $item, array $data): array
    {
        return DB::transaction(function () use ($user, $shoppingList, $item, $data) {
            $effectiveName = !empty($data['name'])
                ? (string) $data['name']
                : (string) $item->name;

            $result = $this->quickProductAction->execute($user, array_merge($data, [
                'name' => $effectiveName,
            ]));

            /** @var Products $product */
            $product = $result['product'];

            $updatedName = !empty($data['name'])
                ? TextNormalizer::upper((string) $data['name'])
                : (!empty($item->name) ? TextNormalizer::upper((string) $item->name) : $product->name);

            $item->update([
                'product_id' => $product->id,
                'name' => $updatedName,
                'deleted' => 0,
            ]);

            // Record immutable historical price event if the list has a store and the item has a positive price
            if (!empty($shoppingList->store_id) && (float) $item->price > 0) {
                $this->registerPriceAction->execute($user->id, $shoppingList->store_id, [[
                    'product_id' => $product->id,
                    'price' => (float) $item->price,
                    'recorded_at' => $shoppingList->effectivePriceRecordedAt()->toDateTimeString(),
                ]]);
            }

            $item->load('product:id,name');

            return [
                'item' => $item,
                'product' => $product,
                'existed' => $result['existed'],
            ];
        });
    }
}
