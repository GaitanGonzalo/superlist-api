<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.-]+$/', 'unique:features,key'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', 'string', 'max:80'],
            'default_enabled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'is_menu' => ['sometimes', 'boolean'],
            'menu_route' => ['nullable', 'string', 'max:150'],
            'menu_icon' => ['nullable', 'string', 'max:80'],
            'menu_group_id' => ['nullable', 'integer', 'exists:menu_groups,id'],
            'menu_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'required_permission' => ['nullable', 'string', 'max:100'],
        ];
    }
}
