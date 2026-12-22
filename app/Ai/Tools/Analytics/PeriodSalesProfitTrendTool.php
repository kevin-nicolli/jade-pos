<?php

namespace App\Ai\Tools\Analytics;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Stringable;

class PeriodSalesProfitTrendTool extends AnalyticsTool
{
    public function description(): Stringable|string
    {
        return 'Read-only aggregated revenue, gross profit, expenses and net profit trend for the selected date range. Optionally group by auto, daily, weekly, or monthly. Never returns customer records or raw SQL.';
    }

    public function handle(Request $request): Stringable|string
    {
        $validated = $request->validate([
            'group_by' => ['nullable', 'string', 'in:auto,daily,weekly,monthly'],
        ]);

        $result = $this->analytics()->salesProfitTrend(
            $this->range,
            (string) ($validated['group_by'] ?? 'auto')
        );

        return $this->json($this->rangeMeta() + $result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'group_by' => $schema->string()
                ->enum(['auto', 'daily', 'weekly', 'monthly'])
                ->description('Trend grouping. Use auto unless the question asks for weekly or monthly detail.'),
        ];
    }
}
