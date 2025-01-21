<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StorePosSaleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'customer_id' => 'nullable',
            'tax_percentage' => 'required|integer|min:0|max:100',
            'discount_percentage' => 'required|integer|min:0|max:100',
            'shipping_amount' => 'required|numeric',
            'total_amount' => 'required|numeric',
            'paid_amount' => ['required', 'numeric',
//                function ($attribute, $value, $fail) {
//                    if ($value < request()->input('total_amount')) {
//                        $fail('The paid amount must be greater than the total amount.');
//                    }
//                },
            ],
            'note' => 'nullable|string|max:1000'
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return Gate::allows('create_pos_sales');
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'total_amount' => str_replace(',', '', $this->total_amount),
            'paid_amount' => str_replace(',', '', $this->paid_amount),
        ]);
    }
}
