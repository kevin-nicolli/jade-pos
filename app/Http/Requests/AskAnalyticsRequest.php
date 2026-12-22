<?php

namespace App\Http\Requests;

use App\Services\Analytics\AnalyticsService;
use Illuminate\Contracts\Validation\Validator;
use Modules\Sale\Entities\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Throwable;

class AskAnalyticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:2', 'max:300'],
            'date_range' => ['nullable', 'string', Rule::in(['today', '7d', '30d', 'this_month', 'custom'])],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'required_if:date_range,custom'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'required_if:date_range,custom', 'after_or_equal:start_date'],
            'report_type' => ['nullable', 'string', Rule::in(['dashboard', 'profit_loss', 'sales', 'purchases', 'sales_return', 'purchases_return', 'payments'])],
            'channel' => ['nullable', 'string', Rule::in(['all', 'b2c', 'b2b'])],
            'refresh' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('question'))) {
            $this->merge([
                'question' => trim(preg_replace('/\s+/u', ' ', $this->input('question')) ?? $this->input('question')),
            ]);
        }
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $range = $this->dateRange();

            try {
                app(AnalyticsService::class)->resolveRange(
                    $range['preset'],
                    $range['start_date'],
                    $range['end_date'],
                    $range['channel']
                );
            } catch (Throwable $exception) {
                $validator->errors()->add('date_range', $exception->getMessage());
            }
        });
    }

    /**
     * @return array{preset: string, start_date: ?string, end_date: ?string, channel: string}
     */
    public function dateRange(): array
    {
        $validated = $this->validated();

        return [
            'preset' => (string) ($validated['date_range'] ?? '30d'),
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'channel' => Sale::normalizeChannel($validated['channel'] ?? 'all'),
        ];
    }

    public function reportType(): string
    {
        return (string) ($this->validated('report_type') ?? 'dashboard');
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors()->toArray(),
        ], 422));
    }
}
