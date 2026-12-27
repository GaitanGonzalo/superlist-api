<?php

namespace App\Http\Requests\Admin;

use App\Models\UserFeature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertUserMenuFeatureRequest extends FormRequest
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
            'group_override_mode' => ['sometimes', 'string', Rule::in(UserFeature::GROUP_OVERRIDE_MODES)],
            'menu_group_id' => [
                'nullable',
                'integer',
                'exists:menu_groups,id',
                Rule::requiredIf(fn () => $this->input('group_override_mode') === UserFeature::GROUP_OVERRIDE_GROUPED),
            ],
            'menu_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'expires_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
