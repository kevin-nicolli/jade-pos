<?php

namespace App\Services\Analytics\Insights;

use App\Ai\Agents\BusinessAdvisorAgent;

class LaravelAiTextGenerator implements TextGenerator
{
    public function __construct(private readonly GeminiKeyRotator $keys)
    {
    }

    public function generate(string $prompt): string
    {
        $provider = config('ai.insights.provider') ?: config('ai.default', 'openai');
        $model = config('ai.insights.model') ?: null;
        $timeout = max(5, (int) config('ai.insights.timeout', 20));

        $agent = new BusinessAdvisorAgent();

        $response = $this->keys->run(fn () => $agent->prompt(
            $prompt,
            provider: $provider,
            model: $model,
            timeout: $timeout,
        ));

        return trim((string) ($response->text ?? ''));
    }
}
