<?php

namespace App\Http\Requests;

use App\Services\Analytics\AnalyticsService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Throwable;

class AnalyticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'preset' => ['nullable', Rule::in(['today', '7d', '30d', 'this_month', 'custom'])],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'required_if:preset,custom'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'required_if:preset,custom', 'after_or_equal:start_date'],
            'compare' => ['nullable', 'boolean'],
            'group_by' => ['nullable', Rule::in(['auto', 'daily', 'weekly', 'monthly'])],
            'metric' => ['nullable', Rule::in(['revenue', 'profit', 'quantity'])],
            'channel' => ['nullable', Rule::in(['all', 'b2c', 'b2b'])],
            'report_type' => ['nullable', Rule::in(['dashboard', 'profit_loss', 'sales', 'purchases', 'sales_return', 'purchases_return', 'payments'])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                app(AnalyticsService::class)->resolveRange(
                    $this->preset(),
                    $this->validated('start_date'),
                    $this->validated('end_date'),
                    $this->channel()
                );
            } catch (Throwable $exception) {
                $validator->errors()->add('date_range', $exception->getMessage());
            }
        });
    }

    public function preset(): string
    {
        return (string) ($this->validated('preset') ?: '30d');
    }

    public function compare(): bool
    {
        return $this->boolean('compare', true);
    }

    public function groupBy(): string
    {
        return (string) ($this->validated('group_by') ?: 'auto');
    }

    public function metric(): string
    {
        return (string) ($this->validated('metric') ?: 'revenue');
    }

    public function channel(): string
    {
        $channel = strtolower((string) ($this->validated('channel') ?: 'all'));

        return in_array($channel, ['all', 'b2c', 'b2b'], true) ? $channel : 'all';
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
        return [
            'preset' => $this->preset(),
            'start_date' => $this->validated('start_date'),
            'end_date' => $this->validated('end_date'),
            'compare' => $this->compare(),
            'group_by' => $this->groupBy(),
            'metric' => $this->metric(),
            'channel' => $this->channel(),
        ];
    }
}
