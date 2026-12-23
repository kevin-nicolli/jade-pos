<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Support\Validation\ValidationOptions;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SyncSaleRequest extends FormRequest
{
    use NormalizesFormInput;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'client_temp_ref' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'date'],
            'customer_id' => ['nullable', 'integer'],
            'tax_percentage' => ['nullable', 'integer', 'min:0', 'max:100'],
            'discount_percentage' => ['nullable', 'integer', 'min:0', 'max:100'],
            'discount_type' => ['nullable', 'string', Rule::in(['none', 'sc', 'pwd', 'sc_pwd', 'senior'])],
            'beneficiary_name' => ['nullable', 'string', 'max:255'],
            'beneficiary_id_no' => ['nullable', 'string', 'max:64'],
            'shipping_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
            'payments' => ['nullable', 'array', 'min:1'],
            'payments.*.method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'pricing_mode' => ['nullable', 'string', 'in:b2c,b2b'],
            'sale_channel' => ['nullable', 'string', 'in:b2c,b2b'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.is_misc' => ['nullable', 'boolean'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.unit_short_name' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_type' => ['nullable', 'in:fixed,percentage'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $items = $this->input('items');
            if (is_array($items)) {
                foreach ($items as $index => $item) {
                    if (!is_array($item)) {
                        continue;
                    }

                    $isMisc = filter_var($item['is_misc'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    if ($isMisc) {
                        $amount = $item['amount'] ?? null;
                        if (!is_numeric($amount) || (float) $amount <= 0) {
                            $validator->errors()->add(
                                "items.$index.amount",
                                'The amount must be greater than zero for an open price item.'
                            );
                        }

                        if (trim((string) ($item['note'] ?? '')) === '') {
                            $validator->errors()->add(
                                "items.$index.note",
                                'The note field is required for an open price item.'
                            );
                        }
                    } elseif (($item['product_id'] ?? null) === null || $item['product_id'] === '') {
                        $validator->errors()->add(
                            "items.$index.product_id",
                            'The product_id field is required for a stock item.'
                        );
                    }

                    $type = $item['discount_type'] ?? null;
                    $discount = $item['discount'] ?? null;
                    if ($type === 'percentage' && is_numeric($discount) && (float) $discount > 100) {
                        $validator->errors()->add("items.$index.discount", 'The discount percentage must not be greater than 100.');
                    }
                }
            }

            $discountType = strtolower(trim((string) $this->input('discount_type', 'none')));
            if (in_array($discountType, ['sc', 'pwd', 'sc_pwd', 'senior'], true)) {
                if (trim((string) $this->input('beneficiary_name', '')) === '') {
                    $validator->errors()->add('beneficiary_name', 'The beneficiary name is required for a Senior or PWD discount.');
                }
                if (trim((string) $this->input('beneficiary_id_no', '')) === '') {
                    $validator->errors()->add('beneficiary_id_no', 'The beneficiary ID number is required for a Senior or PWD discount.');
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $merge = $this->normalizedMoneyFields(['shipping_amount', 'paid_amount']);

        $items = $this->input('items');
        if (is_array($items)) {
            foreach ($items as $index => $item) {
                if (!is_array($item)) {
                    continue;
                }
                if (array_key_exists('discount', $item)) {
                    $items[$index]['discount'] = $this->normalizeMoney($item['discount']);
                }
                if (array_key_exists('amount', $item)) {
                    $items[$index]['amount'] = $this->normalizeMoney($item['amount']);
                }
            }
            $merge['items'] = $items;
        }

        $payments = $this->input('payments');
        if (is_array($payments)) {
            foreach ($payments as $index => $payment) {
                if (is_array($payment) && array_key_exists('amount', $payment)) {
                    $payments[$index]['amount'] = $this->normalizeMoney($payment['amount']);
                }
            }
            $merge['payments'] = $payments;
        }

        $this->merge($merge);
    }

    protected function failedValidation(Validator|ValidatorContract $validator): void
    {
        $errors = [];

        foreach ($validator->errors()->messages() as $field => $messages) {
            foreach ($messages as $message) {
                $errors[] = [
                    'status' => '422',
                    'title' => 'Validation failed',
                    'detail' => $message,
                    'source' => ['pointer' => '/data/attributes/' . str_replace('.', '/', $field)],
                ];
            }
        }

        throw new HttpResponseException(
            response()->json([
                'jsonapi' => ['version' => '1.0'],
                'errors' => $errors,
                'meta' => ['server_time' => now()->toIso8601String()],
            ], 422)->header('Content-Type', 'application/vnd.api+json')
        );
    }
}
