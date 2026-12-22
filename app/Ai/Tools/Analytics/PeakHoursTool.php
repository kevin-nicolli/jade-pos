<?php

namespace App\Ai\Tools\Analytics;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Stringable;

class PeakHoursTool extends AnalyticsTool
{
    public function description(): Stringable|string
    {
        return 'Read-only aggregated sales by hour of day and weekday for the selected date range, including peak hour and peak day. Returns aggregates only and never customer data.';
    }

    public function handle(Request $request): Stringable|string
    {
        return $this->json($this->rangeMeta() + $this->analytics()->peakHours($this->range));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
