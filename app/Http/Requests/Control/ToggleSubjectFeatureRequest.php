<?php

namespace App\Http\Requests\Control;

use App\Models\UserFeature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleSubjectFeatureRequest extends FormRequest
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
            'enabled' => ['required', 'boolean'],
            'expires_at' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'group_override_mode' => ['sometimes', 'string', Rule::in(UserFeature::GROUP_OVERRIDE_MODES)],
            'menu_group_id' => ['nullable', 'integer', 'exists:menu_groups,id'],
            'menu_group_key' => ['nullable', 'string', 'exists:menu_groups,key'],
            'menu_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ];
    }
}
