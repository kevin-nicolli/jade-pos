<?php

namespace Modules\Sale\Http\Requests;

use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Services\Pos\SalePaymentService;
use App\Support\Validation\ValidationOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Quotation\Entities\Quotation;
use Modules\Sale\Entities\Sale;

class StoreSaleRequest extends FormRequest
{
    use NormalizesFormInput;

    public function rules()
    {
        return [
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'quotation_id' => ['nullable', 'integer', Rule::exists('quotations', 'id')->whereNull('deleted_at')],
            'date' => ['required', 'date'],
            'reference' => ['required', 'string', 'max:255'],
            'tax_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'discount_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'shipping_amount' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'total_amount' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'paid_amount' => ['required', 'numeric', 'min:0', 'max:2147483647'],
            'status' => ['required', 'string', Rule::in(ValidationOptions::SALE_STATUSES)],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
            'sale_channel' => ['nullable', 'string', 'in:b2c,b2b'],
            'discount_type' => ['nullable', 'string', 'max:32'],
            'beneficiary_name' => ['nullable', 'string', 'max:255'],
            'beneficiary_id_no' => ['nullable', 'string', 'max:64'],
            'is_20pct_sc_pwd_eligible' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge($this->normalizedMoneyFields(['shipping_amount', 'total_amount', 'paid_amount']));
    }

    public function authorize()
    {
        if (Gate::allows('create_sales')) {
            return true;
        }

        return $this->filled('quotation_id') && Gate::allows('create_quotation_sales');
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->filled('quotation_id')) {
                $quotation = Quotation::find($this->input('quotation_id'));
                if (!$quotation || $quotation->isConverted() || Sale::where('quotation_id', $quotation->id)->exists()) {
                    $validator->errors()->add('quotation_id', 'This quotation has already been converted to a sale.');
                    return;
                }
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

            if ($totals['change'] > 0 && $this->input('payment_method') !== 'Cash') {
                $validator->errors()->add('paid_amount', 'Overpayment is only allowed for cash payments.');
            }
        });
    }
}
