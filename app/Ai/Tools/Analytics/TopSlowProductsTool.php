<?php

namespace App\Ai\Tools\Analytics;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Stringable;

class TopSlowProductsTool extends AnalyticsTool
{
    public function description(): Stringable|string
    {
        return 'Read-only aggregated top-selling or slow-moving product metrics for the selected date range. Mode top ranks by revenue, profit or quantity; mode slow lists in-stock products with no completed sales. Never returns customer data.';
    }

    public function handle(Request $request): Stringable|string
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'string', 'in:top,slow'],
            'metric' => ['nullable', 'string', 'in:revenue,profit,quantity'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $mode = (string) ($validated['mode'] ?? 'top');
        $metric = (string) ($validated['metric'] ?? 'revenue');
        $limit = (int) ($validated['limit'] ?? 10);

        $result = $this->analytics()->topProducts($this->range, $metric, $limit, $mode === 'slow');

        return $this->json($this->rangeMeta() + $result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mode' => $schema->string()
                ->enum(['top', 'slow'])
                ->description('Use top for best sellers, slow for in-stock products with no sales in the range.'),
            'metric' => $schema->string()
                ->enum(['revenue', 'profit', 'quantity'])
                ->description('Ranking metric for top mode.'),
            'limit' => $schema->integer()
                ->min(1)
                ->max(20)
                ->description('Maximum number of products to return (default 10).'),
        ];
    }
}
