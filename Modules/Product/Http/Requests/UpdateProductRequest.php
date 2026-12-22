<?php

namespace Modules\Product\Http\Requests;

use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Support\Validation\ValidationOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Setting\Entities\Unit;

class UpdateProductRequest extends FormRequest
{
    use NormalizesFormInput;

    public function rules()
    {
        return [
            'product_name' => ['required', 'string', 'max:255'],
            'product_code' => ['required', 'string', 'max:255', 'unique:products,product_code,' . $this->product->id],
            'product_barcode_symbology' => ['required', 'string', 'max:255', Rule::in(ValidationOptions::PRODUCT_SYMBOLOGIES)],
            'product_unit' => ['required', 'string', 'max:255', Rule::exists('units', 'short_name')->whereNull('deleted_at')],
            'product_quantity' => ['required', 'numeric', 'min:0', 'max:999999999.999', $this->quantityUnitRule()],
            'product_cost' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'product_price' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'product_wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:2147483647'],
            'product_minimum_purchase_as_wholesale' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'product_stock_alert' => ['required', 'integer', 'min:0'],
            'product_order_tax' => ['nullable', 'integer', 'min:0', 'max:100'],
            'product_tax_type' => ['nullable', 'integer', Rule::in([0, 1, 2])],
            'product_note' => ['nullable', 'string', 'max:1000'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'document' => ['nullable', 'array', 'max:3'],
            'document.*' => ['string', 'max:255', 'regex:/^(?!.*\.\.)[A-Za-z0-9][A-Za-z0-9._-]*$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = $this->normalizedMoneyFields([
            'product_cost',
            'product_price',
        ]);

        $code = $this->normalizeBarcode($this->input('product_code'));
        if ($code !== null) {
            $merge['product_code'] = $code;
        }

        foreach (['product_unit', 'product_barcode_symbology'] as $field) {
            if (is_string($this->input($field))) {
                $merge[$field] = trim((string) $this->input($field));
            }
        }

        if (array_key_exists('product_wholesale_price', $this->all())) {
            $merge['product_wholesale_price'] = $this->normalizeNullableNumber($this->input('product_wholesale_price'));
        }

        if (array_key_exists('product_minimum_purchase_as_wholesale', $this->all())) {
            $merge['product_minimum_purchase_as_wholesale'] = $this->normalizeNullableNumber($this->input('product_minimum_purchase_as_wholesale'));
        }

        $this->merge($merge);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $symbology = (string) $this->input('product_barcode_symbology');
            $code = (string) $this->input('product_code');
            $numericLengths = [
                'EAN13' => [13],
                'EAN8' => [8],
                'UPCA' => [12],
                'UPCE' => [6, 7, 8],
            ];

            if (isset($numericLengths[$symbology])) {
                if (!preg_match('/^\d+$/', $code) || !in_array(strlen($code), $numericLengths[$symbology], true)) {
                    $validator->errors()->add('product_code', 'The product code must be a valid ' . $symbology . ' numeric barcode.');
                }
            }
        });
    }

    protected function quantityUnitRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $unit = Unit::where('short_name', (string) $this->input('product_unit'))->first();
            $allowDecimal = (bool) ($unit?->allow_decimal ?? false);

            if (is_numeric($value) && !$allowDecimal && abs((float) $value - round((float) $value)) > 0.0001) {
                $fail('The product quantity must be a whole number for this unit.');
            }
        };
    }

    public function authorize()
    {
        return Gate::allows('edit_products');
    }
}
