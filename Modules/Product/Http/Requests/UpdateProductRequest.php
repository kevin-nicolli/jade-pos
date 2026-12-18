<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Modules\Setting\Entities\Unit;

class UpdateProductRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'product_name' => ['required', 'string', 'max:255'],
            'product_code' => ['required', 'string', 'max:255', 'unique:products,product_code,' . $this->product->id],
            'product_barcode_symbology' => ['required', 'string', 'max:255'],
            'product_unit' => ['required', 'string', 'max:255'],
            'product_quantity' => ['required', 'numeric', 'min:0', 'max:999999999.999', $this->quantityUnitRule()],
            'product_cost' => ['required', 'numeric', 'max:2147483647'],
            'product_price' => ['required', 'numeric', 'max:2147483647'],
            'product_stock_alert' => ['required', 'integer', 'min:0'],
            'product_order_tax' => ['nullable', 'integer', 'min:0', 'max:100'],
            'product_tax_type' => ['nullable', 'integer'],
            'product_note' => ['nullable', 'string', 'max:1000'],
            'category_id' => ['required', 'integer']
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    protected function quantityUnitRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $unit = Unit::where('short_name', (string) $this->input('product_unit'))->first();
            $allowDecimal = (bool) ($unit?->allow_decimal ?? false);

            if (!$allowDecimal && abs((float) $value - round((float) $value)) > 0.0001) {
                $fail('The product quantity must be a whole number for this unit.');
            }
        };
    }

    public function authorize()
    {
        return Gate::allows('edit_products');
    }
}
