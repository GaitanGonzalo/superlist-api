<?php

namespace App\Http\Resources\Control;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ControlFeatureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $menuGroup = $this->relationLoaded('menuGroup') ? $this->menuGroup : null;

        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'default_enabled' => (bool) $this->default_enabled,
            'is_active' => (bool) $this->is_active,
            'is_menu' => (bool) $this->is_menu,
            'menu_route' => $this->menu_route,
            'menu_icon' => $this->menu_icon,
            'menu_group_id' => $this->menu_group_id,
            'menu_group' => $menuGroup ? [
                'id' => $menuGroup->id,
                'key' => $menuGroup->key,
                'name' => $menuGroup->name,
                'icon' => $menuGroup->icon,
                'sort_order' => (int) $menuGroup->sort_order,
            ] : null,
            'menu_order' => (int) $this->menu_order,
            'required_permission' => $this->required_permission,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
