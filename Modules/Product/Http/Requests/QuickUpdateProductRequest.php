<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class QuickUpdateProductRequest extends FormRequest
{
    public function rules()
    {
        return [
            'product_price' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'product_stock_alert' => ['required', 'integer', 'min:0'],
        ];
    }

    public function authorize()
    {
        return Gate::allows('edit_products');
    }
}
