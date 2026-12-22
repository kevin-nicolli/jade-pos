<?php

namespace App\Ai\Tools\Analytics;

use App\Services\Analytics\AnalyticsService;
use Laravel\Ai\Contracts\Tool;

abstract class AnalyticsTool implements Tool
{
    public function __construct(
        protected readonly array $range,
        protected readonly ?AnalyticsService $analytics = null,
    ) {
    }

    protected function analytics(): AnalyticsService
    {
        return $this->analytics ?? app(AnalyticsService::class);
    }

    protected function json(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    protected function rangeMeta(): array
    {
        return $this->analytics()->rangeForResponse($this->range);
    }
}
