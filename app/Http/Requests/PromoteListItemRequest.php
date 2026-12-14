<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PromoteListItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();

        if (isset($input['ean_code']) && is_string($input['ean_code'])) {
            $input['ean_code'] = trim($input['ean_code']);
        }
        if (array_key_exists('weight', $input) && ($input['weight'] === null || $input['weight'] === '')) {
            $input['weight'] = 0;
        }
        if (array_key_exists('rubro_id', $input) && $input['rubro_id'] !== null) {
            $input['rubro_id'] = (string) $input['rubro_id'];
        }

        $this->replace($input);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ean_code' => 'required|string|max:20',
            'name' => 'nullable|string|max:255',
            'brand_id' => 'nullable|integer',
            'products_category_id' => 'nullable|integer',
            'rubro_id' => 'nullable|string|max:255',
            'subrubro_id' => 'nullable|integer|exists:subrubros,id',
            'caracteristics' => 'nullable|string|max:255',
            'weight' => 'nullable|integer|min:0',
            'um' => 'nullable|string|max:20',
        ];
    }

    public function messages(): array
    {
        return [
            'ean_code.required' => 'El código EAN es requerido para vincular el producto.',
            'ean_code.max' => 'El código EAN no puede superar los 20 caracteres.',
        ];
    }
}
