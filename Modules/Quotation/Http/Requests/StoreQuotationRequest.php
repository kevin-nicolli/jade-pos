<?php

namespace Modules\Quotation\Http\Requests;

use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Support\Validation\ValidationOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreQuotationRequest extends FormRequest
{
    use NormalizesFormInput;

    public function rules()
    {
        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'date' => ['required', 'date'],
            'reference' => ['required', 'string', 'max:255'],
            'tax_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'discount_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'shipping_amount' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'total_amount' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'status' => ['required', 'string', Rule::in(ValidationOptions::QUOTATION_STATUSES)],
            'sale_channel' => ['nullable', 'string', 'in:b2c,b2b'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge($this->normalizedMoneyFields(['shipping_amount', 'total_amount']));
    }

    public function authorize()
    {
        return Gate::allows('create_quotations');
    }
}
