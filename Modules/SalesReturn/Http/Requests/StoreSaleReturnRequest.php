<?php

namespace Modules\SalesReturn\Http\Requests;

use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Support\Validation\ValidationOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreSaleReturnRequest extends FormRequest
{
    use NormalizesFormInput;

    public function rules()
    {
        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'sale_id' => ['nullable', 'integer', Rule::exists('sales', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->where('status', '!=', 'Void'))],
            'return_condition' => ['nullable', 'string', Rule::in(['resellable', 'damaged', 'spoiled'])],
            'restock' => ['nullable', 'boolean'],
            'date' => ['required', 'date'],
            'reference' => ['required', 'string', 'max:255'],
            'tax_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'discount_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'shipping_amount' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'total_amount' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'paid_amount' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'status' => ['required', 'string', Rule::in(ValidationOptions::RETURN_STATUSES)],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge($this->normalizedMoneyFields(['shipping_amount', 'total_amount', 'paid_amount']));
    }

    public function authorize()
    {
        return Gate::allows('create_sale_returns');
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->toCents($this->input('paid_amount')) > $this->toCents($this->input('total_amount'))) {
                $validator->errors()->add('paid_amount', 'The paid amount must not be greater than the total amount.');
            }

            if ($this->filled('sale_id')) {
                $sale = \Modules\Sale\Entities\Sale::find($this->input('sale_id'));
                if ($sale && $sale->customer_id !== null && (int) $sale->customer_id !== (int) $this->input('customer_id')) {
                    $validator->errors()->add('sale_id', 'The selected sale does not belong to the selected customer.');
                }
            }
        });
    }
}
