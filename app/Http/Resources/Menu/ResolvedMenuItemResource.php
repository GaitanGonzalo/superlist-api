<?php

namespace App\Http\Resources\Menu;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResolvedMenuItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource['key'],
            'name' => $this->resource['name'],
            'route' => $this->resource['route'],
            'icon' => $this->resource['icon'],
            'order' => (int) $this->resource['order'],
            'required_permission' => $this->resource['required_permission'] ?? null,
            'group_key' => $this->resource['group_key'] ?? null,
            'source' => $this->resource['source'] ?? 'default',
        ];
    }
}
