<?php

namespace App\Http\Requests;

use App\Models\Products;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user) {
            return false;
        }

        $productId = $this->route('product_id');
        $product = Products::where('deleted', 0)->find($productId);

        if (!$product) {
            // Allow controller to return 404 for authorized roles, reject standard users immediately
            return $user->canManageProducts();
        }

        return $user->canEditProduct($product);
    }

    protected function failedAuthorization()
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'No tiene permisos para modificar este producto de otro colaborador o administrador',
            'errors' => [
                'error' => 'Forbidden',
                'statusCode' => 403
            ]
        ], 403));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $productId = $this->route('product_id');

        return [
            'name' => 'sometimes|required|string|max:255',
            'ean_code' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('products', 'ean_code')->where('deleted', 0)->ignore($productId),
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
