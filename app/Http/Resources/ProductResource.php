<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'ean_code' => $this->ean_code,
            'user_creator_id' => $this->user_creator_id ? (int)$this->user_creator_id : null,
            'brand_id' => $this->brand_id ? (int)$this->brand_id : null,
            'products_category_id' => $this->products_category_id ? (int)$this->products_category_id : null,
            'rubro_id' => $this->rubro_id,
            'subrubro_id' => $this->subrubro_id ? (int)$this->subrubro_id : null,
            'caracteristics' => $this->caracteristics,
            'weight' => $this->weight !== null ? (float) $this->weight : 0.0,
            'um' => $this->um,
            'review_status' => $this->review_status ?? 'approved',
            'reviewed_by' => $this->reviewed_by ? (int)$this->reviewed_by : null,
            'reviewed_at' => $this->reviewed_at ? $this->reviewed_at->toIso8601String() : null,
            'updated_at' => $this->updated_at ? $this->updated_at->toIso8601String() : null,
            // Appends latest_price if it was dynamically loaded
            'latest_price' => $this->when(isset($this->latest_price), function () {
                return $this->latest_price !== null ? (float)$this->latest_price : null;
            }),
        ];
    }
}
