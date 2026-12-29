<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceHistoryResource extends JsonResource
{
    /**
     * Transform the immutable price event into a statistics-friendly JSON structure.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $effectiveDate = $this->recorded_at ?? $this->created_at;

        return [
            'id' => (int) $this->id,
            'price' => (float) $this->price,
            'is_active' => (bool) $this->is_active,
            'validation_status' => $this->validation_status ?? 'valid',
            'anomaly_reason' => $this->anomaly_reason,
            'recorded_at' => $effectiveDate?->toIso8601String(),
            'product_id' => (int) $this->product_id,
            'product_name' => $this->whenLoaded('product', fn () => $this->product?->name),
            'ean_code' => $this->whenLoaded('product', fn () => $this->product?->ean_code),
            'store_id' => (int) $this->store_id,
            'store_name' => $this->whenLoaded('store', fn () => $this->store?->name),
            'store_address' => $this->whenLoaded('store', fn () => $this->store?->address),
            'user_id' => (int) $this->user_id,
            'user_name' => $this->whenLoaded('user', function () {
                if (!$this->user) {
                    return null;
                }
                return trim(($this->user->name ?? '') . ' ' . ($this->user->last_name ?? ''));
            }),
        ];
    }
}
