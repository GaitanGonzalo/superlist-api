<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShoppingListItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->relationLoaded('product') ? $this->getRelation('product') : null;
        $resolvedName = !empty($this->name)
            ? $this->name
            : ($product && !empty($product->name) ? $product->name : '');

        return [
            'id' => $this->id,
            'uuid' => !empty($this->uuid) ? $this->uuid : (string) $this->id,
            'shopping_list_id' => (int) $this->shopping_list_id,
            'product_id' => $this->product_id !== null ? (int) $this->product_id : null,
            'name' => $resolvedName,
            'quantity' => (int) $this->quantity,
            'price' => (float) $this->price,
            'is_purchased' => (int) $this->is_purchased,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
