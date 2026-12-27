<?php

namespace App\Http\Requests\Control;

use Illuminate\Foundation\Http\FormRequest;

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
        ];
    }
}
