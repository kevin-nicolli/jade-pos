<?php

namespace Modules\Sale\Http\Requests;

use App\Services\Pos\SalePaymentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreSaleRequest extends FormRequest
{
    public function rules()
    {
        return [
            'customer_id' => 'nullable',
            'reference' => 'required|string|max:255',
            'tax_percentage' => 'required|integer|min:0|max:100',
            'discount_percentage' => 'required|integer|min:0|max:100',
            'shipping_amount' => 'required|numeric',
            'total_amount' => 'required|numeric',
            'paid_amount' => 'required|numeric',
            'status' => 'required|string|max:255',
            'payment_method' => 'required|string|max:255',
            'note' => 'nullable|string|max:1000'
        ];
    }

    public function authorize()
    {
        return Gate::allows('create_sales');
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $payments = app(SalePaymentService::class);
            $totals = $payments->totals($this->input('total_amount', 0), $this->input('paid_amount', 0));

            if ($totals['paid'] < $totals['total']
                && !$payments->partialAllowed($this->input('payment_method'), $this->input('status'))) {
                $validator->errors()->add(
                    'paid_amount',
                    'The paid amount must be greater than or equal to the total amount unless partial or credit sale is allowed.'
                );
            }
        });
    }
}
