<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'ean_code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('products', 'ean_code')->where('deleted', 0),
            ],
            'brand_id' => 'nullable|integer',
            'products_category_id' => 'nullable|integer',
            'rubro_id' => 'nullable|string|max:255',
            'subrubro_id' => 'nullable|integer|exists:subrubros,id',
            'caracteristics' => 'nullable|string|max:255',
            'weight' => 'nullable|numeric|min:0',
            'um' => 'nullable|string|max:20',
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del producto es requerido.',
            'ean_code.required' => 'El código EAN es requerido.',
            'ean_code.unique' => 'El código EAN ya se encuentra registrado.',
            'ean_code.max' => 'El código EAN no puede superar los 20 caracteres.',
        ];
    }
}
