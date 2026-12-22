<?php

namespace App\Services\Analytics\Insights;

use Laravel\Ai\Ai;
use Throwable;

class GeminiKeyRotator
{
    /**
     * Run an AI call. If Gemini fails, retry once with the fallback API key.
     */
    public function run(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            $provider = trim((string) (config('ai.insights.provider') ?: config('ai.default', 'openai')));
            $fallbackKey = trim((string) config('ai.insights.fallback_key', ''));

            if ($provider !== 'gemini' || $fallbackKey === '') {
                throw $exception;
            }

            $currentKey = (string) config('ai.providers.gemini.key', '');
            if ($fallbackKey === $currentKey) {
                throw $exception;
            }

            config(['ai.providers.gemini.key' => $fallbackKey]);
            Ai::forgetInstance($provider);

            try {
                return $callback();
            } finally {
                config(['ai.providers.gemini.key' => $currentKey]);
                Ai::forgetInstance($provider);
            }
        }
    }
}
