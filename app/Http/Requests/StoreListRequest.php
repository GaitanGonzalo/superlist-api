<?php

namespace App\Http\Requests;

use App\Models\ShoppingListItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreListRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();

        if (!array_key_exists('total_spent', $input) || $input['total_spent'] === null || $input['total_spent'] === '') {
            $input['total_spent'] = 0.00;
        }
        if (!array_key_exists('actual_total', $input) || $input['actual_total'] === null || $input['actual_total'] === '') {
            $input['actual_total'] = 0.00;
        }

        if (isset($input['product_list']) && is_array($input['product_list'])) {
            foreach ($input['product_list'] as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                if (array_key_exists('product_id', $item)) {
                    $pid = $item['product_id'];
                    if ($pid === '' || $pid === null || (is_numeric($pid) && (int) $pid <= 0)) {
                        $input['product_list'][$idx]['product_id'] = null;
                    }
                }
                if (!array_key_exists('price', $item) || $item['price'] === null || $item['price'] === '') {
                    $input['product_list'][$idx]['price'] = 0.00;
                }
                if (!array_key_exists('is_purchased', $item) || $item['is_purchased'] === null) {
                    $input['product_list'][$idx]['is_purchased'] = false;
                }
                if (!array_key_exists('unit', $item) || $item['unit'] === null || trim((string) $item['unit']) === '') {
                    $input['product_list'][$idx]['unit'] = ShoppingListItem::UNIT_UNITS;
                } else {
                    $input['product_list'][$idx]['unit'] = strtolower(trim((string) $item['unit']));
                }
            }
        }

        $this->replace($input);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'uuid' => 'nullable|string',
            'store_id' => 'nullable|string',
            'store_name' => 'nullable|string|max:255',
            'store_address' => 'nullable|string|max:255',
            'purchase_date' => 'nullable|date',
            'is_finished' => 'nullable|boolean',
            'finished_at' => 'nullable|date_format:Y-m-d H:i:s',
            'total_spent' => 'nullable|numeric',
            'actual_total' => 'nullable|numeric',
            'product_list' => 'nullable|array',
            'product_list.*.uuid' => 'nullable|string',
            'product_list.*.product_id' => 'nullable|integer|exists:products,id',
            'product_list.*.name' => 'required|string|max:255',
            'product_list.*.quantity' => 'required|numeric|gt:0',
            'product_list.*.unit' => ['nullable', 'string', Rule::in(ShoppingListItem::ALLOWED_UNITS)],
            'product_list.*.price' => 'nullable|numeric|min:0',
            'product_list.*.is_purchased' => 'nullable|boolean',
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'total_spent.required' => 'El total gastado es requerido.',
            'total_spent.numeric' => 'El total gastado debe ser un número.',
            'actual_total.required' => 'El total actual es requerido.',
            'actual_total.numeric' => 'El total actual debe ser un número.',
            'product_list.array' => 'La lista de productos debe ser un arreglo.',
            'product_list.*.uuid.required' => 'El UUID de cada producto en la lista es requerido.',
            'product_list.*.product_id.required' => 'El ID del producto es requerido.',
            'product_list.*.product_id.exists' => 'El producto seleccionado no existe en el catálogo.',
            'product_list.*.name.required' => 'El nombre del producto es requerido.',
            'product_list.*.quantity.required' => 'La cantidad del producto es requerida.',
            'product_list.*.quantity.min' => 'La cantidad del producto debe ser al menos 1.',
            'product_list.*.price.required' => 'El precio del producto es requerido.',
            'product_list.*.price.min' => 'El precio del producto no puede ser negativo.',
            'product_list.*.is_purchased.required' => 'El estado de compra del producto es requerido.',
        ];
    }
}
