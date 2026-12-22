<?php

namespace Modules\People\Http\Requests;

use App\Enums\SaleChannel;
use App\Http\Requests\Concerns\NormalizesFormInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    use NormalizesFormInput;

    public function authorize(): bool
    {
        return Gate::allows('create_customers');
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_type' => ['nullable', 'string', Rule::in(SaleChannel::values())],
            'business_name' => ['nullable', 'string', 'max:255'],
            'tin' => ['nullable', 'string', 'max:64'],
            'credit_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'customer_phone' => ['required', 'string', 'max:255', $this->phoneValidationRule()],
            'customer_email' => ['required', 'email', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'country' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'customer_phone' => $this->normalizePhilippinePhone($this->input('customer_phone')),
            'customer_type' => $this->input('customer_type') ?: SaleChannel::B2C->value,
            'business_name' => $this->normalizeNullableString($this->input('business_name')),
            'tin' => $this->normalizeNullableString($this->input('tin')),
        ]);
    }
}
