<?php

namespace App\Services\Analytics;

use App\Ai\Agents\AnalyticsVisualizerAgent;
use App\Services\Analytics\Insights\GeminiKeyRotator;
use App\Services\Cache\CacheInvalidator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Setting\Entities\Setting;
use Throwable;

class AnalyticsAskService
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly ChartSpecValidator $validator,
        private readonly RuleBasedAnalyticsVisualizer $fallback,
        private readonly GeminiKeyRotator $keys,
    ) {
    }

    /**
     * Answer a data question with a validated structured chart payload.
     *
     * @return array<string, mixed>
     */
    public function ask(
        string $question,
        string $preset = '30d',
        ?string $startDate = null,
        ?string $endDate = null,
        string $reportType = 'dashboard',
        bool $refresh = false,
        string $channel = 'all'
    ): array {
        $question = trim(preg_replace('/\s+/u', ' ', $question) ?? $question);
        $range = $this->analytics->resolveRange($preset, $startDate, $endDate, $channel);
        $cacheKey = $this->cacheKey($question, $range, $reportType);
        $enabled = $this->isEnabled();

        if (!$refresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && $this->canReuseCached($cached, $enabled)) {
                return array_merge($cached, ['cached' => true]);
            }
        }

        if (!$enabled) {
            $result = $this->validateFallback($this->fallback->generate($question, $range, 'disabled'));
        } else {
            try {
                $result = $this->askAgent($question, $range, $reportType);
                $result['source'] = 'ai';
                $result['fallback_reason'] = null;
            } catch (Throwable $exception) {
                $reason = $exception instanceof ValidationException ? 'invalid_output' : 'provider_error';
                Log::warning('Analytics visualizer fell back to rule-based output.', [
                    'reason' => $reason,
                    'exception' => $exception::class,
                ]);
                $result = $this->validateFallback($this->fallback->generate($question, $range, $reason));
            }
        }

        $result['enabled'] = $enabled;
        $result['cached'] = false;
        $result['range'] = $this->analytics->rangeForResponse($range);
        $result['question'] = $question;
        $result['generated_at'] = now()->toIso8601String();

        // Cache AI answers and intentional disabled-mode fallbacks. Do not cache
        // transient provider or invalid-output fallbacks so the next try can use AI.
        if ($result['source'] === 'ai' || !$enabled) {
            Cache::put($cacheKey, $result, now()->addMinutes($this->cacheMinutes()));
        }

        return $result;
    }

    /**
     * Local deterministic fallback for offline rendering (does not call AI or cache).
     *
     * @return array<string, mixed>
     */
    public function fallbackFor(string $question = 'Profit vs Expenses (30d)', string $preset = '30d', ?string $startDate = null, ?string $endDate = null, string $channel = 'all'): array
    {
        $question = trim(preg_replace('/\s+/u', ' ', $question) ?? $question);
        $range = $this->analytics->resolveRange($preset, $startDate, $endDate, $channel);
        $result = $this->validateFallback($this->fallback->generate($question, $range, 'offline'));
        $result['enabled'] = $this->isEnabled();
        $result['cached'] = false;
        $result['range'] = $this->analytics->rangeForResponse($range);
        $result['question'] = $question;
        $result['generated_at'] = now()->toIso8601String();

        return $result;
    }

    public function isEnabled(): bool
    {
        return Setting::aiInsightsEnabled();
    }

    public function cacheMinutes(): int
    {
        $minutes = (int) config('ai.insights.cache_minutes', 30);

        return $minutes > 0 ? $minutes : 30;
    }

    public function cacheKey(string $question, array $range, string $reportType = 'dashboard'): string
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $question) ?? $question));

        $baseKey = 'analytics:ask:' . sha1((string) json_encode([
            'question' => $normalized,
            'report_type' => $reportType,
            'preset' => $range['preset'] ?? null,
            'start_date' => $range['start_date'] ?? null,
            'end_date' => $range['end_date'] ?? null,
            'channel' => $range['channel'] ?? 'all',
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
     * Keep rule-based chart specs inside the same validation contract as AI output.
     *
     * @return array<string, mixed>
     */
    private function validateFallback(array $result): array
    {
        $result['chart_spec'] = $this->validator->validateSpec($result['chart_spec'] ?? []);

        return $result;
    }

    /**
     * @return array{title: string, summary: string, recommendations: array<int, string>, chart_spec: array<string, mixed>}
     */
    private function askAgent(string $question, array $range, string $reportType): array
    {
        $agent = new AnalyticsVisualizerAgent($range);
        $channel = (string) ($range['channel'] ?? 'all');
        $prompt = implode("\n", [
            'Question: ' . $question,
            'Date range: ' . $range['label'] . ' (' . $range['start_date'] . ' to ' . $range['end_date'] . ').',
            'Channel: ' . ($channel === 'all' ? 'All channels' : strtoupper($channel)) . '.',
            'Report page: ' . $reportType . '.',
            'Use the read-only analytics tools to gather aggregated metrics for this exact date range and channel.',
            'Return only the structured answer required by the schema. Do not generate SQL, images, URLs or raw customer data.',
        ]);

        $response = $this->keys->run(fn () => $agent->prompt(
            $prompt,
            provider: config('ai.insights.provider') ?: config('ai.default', 'openai'),
            model: config('ai.insights.model') ?: null,
            timeout: (int) (config('ai.insights.timeout') ?: 20),
        ));

        $data = method_exists($response, 'toArray') ? $response->toArray() : (array) ($response->structured ?? []);

        return $this->validator->validateResponse((array) $data);
    }
}
