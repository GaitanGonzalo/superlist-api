<?php

namespace App\Http\Resources\Menu;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResolvedMenuGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'key' => $this->resource['key'],
            'name' => $this->resource['name'],
            'icon' => $this->resource['icon'] ?? null,
            'sort_order' => (int) $this->resource['sort_order'],
            'items' => ResolvedMenuItemResource::collection($this->resource['items'])->resolve(),
        ];
    }
}
