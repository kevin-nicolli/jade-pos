<?php

namespace App\Http\Requests;

use App\Services\Analytics\AnalyticsService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Throwable;

class AnalyticsInsightsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'report_type' => ['nullable', Rule::in(['dashboard', 'profit_loss', 'sales', 'purchases', 'sales_return', 'purchases_return', 'payments'])],
            'preset' => ['nullable', Rule::in(['today', '7d', '30d', 'this_month', 'custom'])],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'required_if:preset,custom'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'required_if:preset,custom', 'after_or_equal:start_date'],
            'compare' => ['nullable', 'boolean'],
            'metric' => ['nullable', Rule::in(['revenue', 'profit', 'quantity'])],
            'channel' => ['nullable', Rule::in(['all', 'b2c', 'b2b'])],
            'refresh' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $options = $this->analyticsOptions();

            try {
                app(AnalyticsService::class)->resolveRange($options['preset'], $options['start_date'], $options['end_date'], $options['channel'] ?? 'all');
            } catch (Throwable $exception) {
                $validator->errors()->add('date_range', $exception->getMessage());
            }
        });
    }

    public function reportType(): string
    {
        return (string) ($this->validated('report_type') ?: 'dashboard');
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors()->toArray(),
        ], 422));
    }

    /**
     * @return array{preset: string, start_date: ?string, end_date: ?string, compare: bool, group_by: string, metric: string, channel: string}
     */
    public function analyticsOptions(): array
    {
        $channel = strtolower((string) ($this->validated('channel') ?: 'all'));

        return [
            'preset' => (string) ($this->validated('preset') ?: '30d'),
            'start_date' => $this->validated('start_date'),
            'end_date' => $this->validated('end_date'),
            'compare' => $this->boolean('compare', true),
            'group_by' => 'auto',
            'metric' => (string) ($this->validated('metric') ?: 'revenue'),
            'channel' => in_array($channel, ['all', 'b2c', 'b2b'], true) ? $channel : 'all',
        ];
    }
}
