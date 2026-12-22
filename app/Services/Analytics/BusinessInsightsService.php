<?php

namespace App\Services\Analytics;

use App\Services\Analytics\Insights\RuleBasedInsightGenerator;
use App\Services\Analytics\Insights\TextGenerator;
use App\Services\Cache\CacheInvalidator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Setting\Entities\Setting;
use Throwable;

class BusinessInsightsService
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly RuleBasedInsightGenerator $ruleBasedGenerator,
        private readonly TextGenerator $textGenerator,
    ) {
    }

    /**
     * Build a cached executive summary and recommendations from aggregated metrics only.
     *
     * @param  array{preset?: string, start_date?: ?string, end_date?: ?string, metric?: string, group_by?: string}  $options
     * @return array<string, mixed>
     */
    public function summary(string $reportType = 'dashboard', array $options = [], bool $refresh = false): array
    {
        $reportType = in_array($reportType, ['dashboard', 'profit_loss', 'sales', 'purchases', 'sales_return', 'purchases_return', 'payments'], true)
            ? $reportType
            : 'dashboard';
        $preset = (string) ($options['preset'] ?? '30d');
        $startDate = $options['start_date'] ?? null;
        $endDate = $options['end_date'] ?? null;
        $channel = strtolower((string) ($options['channel'] ?? 'all'));
        if (!in_array($channel, ['all', 'b2c', 'b2b'], true)) {
            $channel = 'all';
        }
        $range = $this->analytics->resolveRange($preset, $startDate, $endDate, $channel);
        $metric = in_array(($options['metric'] ?? 'revenue'), ['revenue', 'profit', 'quantity'], true) ? (string) ($options['metric'] ?? 'revenue') : 'revenue';
        $groupBy = in_array(($options['group_by'] ?? 'auto'), ['auto', 'daily', 'weekly', 'monthly'], true) ? (string) ($options['group_by'] ?? 'auto') : 'auto';

        $cacheKey = $this->cacheKey($reportType, $range, $metric, $groupBy);
        $enabled = $this->isEnabled();

        if (!$refresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && $this->canReuseCached($cached, $enabled)) {
                return array_merge($cached, ['cached' => true]);
            }
        }

        $overview = $this->analytics->overview($range, ['group_by' => $groupBy, 'metric' => $metric]);

        if (!$enabled) {
            $text = $this->ruleBasedGenerator->generate($reportType, $overview);
            $result = $this->package($reportType, $text, 'rule_based', 'disabled', $range, false);
        } elseif (!$this->hasConfiguredProviderApiKey()) {
            Log::warning('Business insights fell back to rule-based output.', [
                'report_type' => $reportType,
                'reason' => 'missing_api_key',
                'provider' => $this->resolveProvider(),
            ]);
            $text = $this->ruleBasedGenerator->generate($reportType, $overview);
            $result = $this->package($reportType, $text, 'rule_based', 'provider_error', $range, true);
        } else {
            try {
                $prompt = $this->buildPrompt($reportType, $range, $overview);
                $raw = $this->textGenerator->generate($prompt);
                $parsed = $this->parseNarration($raw);
                $result = $this->package($reportType, $parsed, 'ai', null, $range, true);
            } catch (Throwable $exception) {
                $reason = $exception instanceof ValidationException ? 'invalid_output' : 'provider_error';
                Log::warning('Business insights fell back to rule-based output.', [
                    'report_type' => $reportType,
                    'reason' => $reason,
                    'exception' => $exception::class,
                ]);
                $text = $this->ruleBasedGenerator->generate($reportType, $overview);
                $result = $this->package($reportType, $text, 'rule_based', $reason, $range, true);
            }
        }

        $result['cached'] = false;

        // Cache AI answers and intentional disabled-mode fallbacks. Do not cache
        // temporary provider or invalid-output fallbacks so the next try can use AI.
        if ($result['source'] === 'ai' || !$enabled) {
            Cache::put($cacheKey, $result, now()->addMinutes($this->cacheMinutes()));
        }

        return $result;
    }

    public function isEnabled(): bool
    {
        return Setting::aiInsightsEnabled();
    }

    public function resolveProvider(): string
    {
        return trim((string) (config('ai.insights.provider') ?: config('ai.default', 'openai')));
    }

    public function hasConfiguredProviderApiKey(): bool
    {
        $provider = $this->resolveProvider();
        if ($provider === '') {
            return false;
        }

        $config = config('ai.providers.' . $provider);
        if (!is_array($config)) {
            return false;
        }

        $driver = (string) ($config['driver'] ?? $provider);

        // Local Ollama does not require an API key.
        if ($driver === 'ollama') {
            return true;
        }

        $key = $config['key'] ?? null;
        if (is_string($key) && trim($key) !== '') {
            return true;
        }

        // Bedrock can authenticate with AWS credentials or the default provider chain.
        if ($driver === 'bedrock') {
            $usesDefaultCredentials = filter_var(
                $config['use_default_credential_provider'] ?? true,
                FILTER_VALIDATE_BOOLEAN
            );
            if ($usesDefaultCredentials) {
                return true;
            }

            return trim((string) ($config['access_key_id'] ?? '')) !== ''
                && trim((string) ($config['secret_access_key'] ?? '')) !== '';
        }

        return false;
    }

    public function cacheMinutes(): int
    {
        $minutes = (int) config('ai.insights.cache_minutes', 30);

        return $minutes > 0 ? $minutes : 30;
    }

    public function cacheKey(string $reportType, array $range, string $metric = 'revenue', string $groupBy = 'auto'): string
    {
        $baseKey = 'analytics:insights:' . sha1((string) json_encode([
            'report_type' => $reportType,
            'preset' => $range['preset'] ?? null,
            'start_date' => $range['start_date'] ?? null,
            'end_date' => $range['end_date'] ?? null,
            'channel' => $range['channel'] ?? 'all',
            'metric' => $metric,
            'group_by' => $groupBy,
        ]));

        $invalidator = app(CacheInvalidator::class);
        $cacheKey = $invalidator->key($baseKey);
        $invalidator->track($cacheKey);

        return $cacheKey;
    }

    private function canReuseCached(array $cached, bool $enabled): bool
    {
        $source = $cached['source'] ?? null;

        if ($enabled) {
            return $source === 'ai';
        }

        return $source === 'rule_based' && ($cached['fallback_reason'] ?? null) === 'disabled';
    }

    /**
     * @return array{summary: string, recommendations: array<int, string>}
     */
    private function parseNarration(string $raw): array
    {
        $text = trim($raw);
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
        $text = preg_replace('/\s*```$/', '', $text) ?? $text;

        if (!str_starts_with($text, '{') && preg_match('/\{.*\}/s', $text, $matches)) {
            $text = $matches[0];
        }

        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            throw ValidationException::withMessages(['summary' => 'The AI response was not valid JSON.']);
        }

        $validator = Validator::make($decoded, [
            'summary' => ['required', 'string', 'max:2000'],
            'recommendations' => ['required', 'array', 'min:1', 'max:5'],
            'recommendations.*' => ['required', 'string', 'max:300'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $summary = trim((string) $validated['summary']);
        $recommendations = array_values(array_map(
            fn ($item) => trim((string) $item),
            (array) $validated['recommendations']
        ));

        if ($summary === '' || in_array('', $recommendations, true)) {
            throw ValidationException::withMessages([
                'summary' => 'The AI summary and recommendations must not be blank.',
            ]);
        }

        return [
            'summary' => $summary,
            'recommendations' => $recommendations,
        ];
    }

    private function buildPrompt(string $reportType, array $range, array $overview): string
    {
        $kpis = $overview['kpis'] ?? [];
        $payments = $overview['payments'] ?? [];
        $peak = $overview['peak'] ?? [];
        $exceptions = $overview['exceptions'] ?? [];
        $cash = $overview['cash_summary'] ?? [];
        $products = $overview['products'] ?? [];

        $payload = [
            'report_type' => $reportType,
            'period' => $this->analytics->rangeForResponse($range),
            'kpis' => collect($kpis)->map(fn ($kpi) => [
                'value' => $kpi['value'] ?? null,
                'previous_value' => $kpi['previous_value'] ?? null,
                'delta_percent' => $kpi['delta_percent'] ?? null,
                'direction' => $kpi['direction'] ?? null,
            ])->all(),
            'payments' => [
                'methods' => $payments['methods'] ?? [],
                'open_credit_balance' => $payments['open_credit_balance'] ?? 0,
                'open_credit_sales' => $payments['open_credit_sales'] ?? 0,
            ],
            'peak' => [
                'peak_hour' => $peak['peak_hour'] ?? null,
                'peak_hour_revenue' => $peak['peak_hour_revenue'] ?? 0,
                'peak_day' => $peak['peak_day'] ?? null,
                'peak_day_revenue' => $peak['peak_day_revenue'] ?? 0,
                'weekday_labels' => $peak['weekday_labels'] ?? [],
                'weekday_revenue' => $peak['weekday_revenue'] ?? [],
            ],
            'exceptions' => $exceptions,
            'cash_summary' => $cash,
            'b2c_b2b' => $overview['breakdown']['channel']['rows'] ?? [],
            'unit_mix' => collect($overview['breakdown']['units']['rows'] ?? [])->map(fn ($row) => [
                'unit' => $row['bucket'] ?? null,
                'revenue' => $row['revenue'] ?? 0,
                'profit' => $row['profit'] ?? 0,
                'quantity' => $row['quantity'] ?? 0,
            ])->take(8)->all(),
            'low_stock_items' => collect($overview['low_stock_items'] ?? [])->map(fn ($item) => [
                'name' => $item['name'] ?? null,
                'quantity' => $item['quantity'] ?? null,
                'alert_quantity' => $item['alert_quantity'] ?? null,
                'unit' => $item['unit'] ?? null,
            ])->take(5)->all(),
            'top_products' => collect($products['top']['rows'] ?? [])->map(fn ($row) => [
                'product_name' => $row['product_name'] ?? null,
                'revenue' => $row['revenue'] ?? 0,
                'profit' => $row['profit'] ?? 0,
                'quantity' => $row['quantity'] ?? 0,
            ])->take(5)->all(),
            'slow_products' => collect($products['slow'] ?? [])->map(fn ($row) => [
                'name' => $row['name'] ?? $row['product_name'] ?? null,
                'stock_quantity' => $row['stock_quantity'] ?? 0,
                'stock_value' => $row['stock_value'] ?? 0,
                'last_sale_date' => $row['last_sale_date'] ?? null,
                'days_since_last_sale' => $row['days_since_last_sale'] ?? null,
            ])->take(5)->all(),
        ];

        return "Aggregated store metrics (JSON). Use only these numbers. Do not request or output customer PII, raw tables, SQL, notes, or secrets.\n"
            . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /**
     * @param  array{summary: string, recommendations: array<int, string>}  $text
     * @return array<string, mixed>
     */
    private function package(string $reportType, array $text, string $source, ?string $fallbackReason, array $range, bool $enabled): array
    {
        return [
            'report_type' => $reportType,
            'summary' => trim((string) ($text['summary'] ?? '')),
            'recommendations' => array_values(array_map(
                fn ($item) => trim((string) $item),
                (array) ($text['recommendations'] ?? [])
            )),
            'source' => $source,
            'fallback_reason' => $fallbackReason,
            'enabled' => $enabled,
            'cached' => false,
            'generated_at' => now()->toIso8601String(),
            'range' => $this->analytics->rangeForResponse($range),
        ];
    }
}
