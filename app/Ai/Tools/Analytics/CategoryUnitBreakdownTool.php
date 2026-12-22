<?php

namespace App\Ai\Tools\Analytics;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Stringable;

class CategoryUnitBreakdownTool extends AnalyticsTool
{
    public function description(): Stringable|string
    {
        return 'Read-only aggregated revenue and profit breakdown by product category, selling unit, or B2C/B2B (retail/wholesale) channel for the selected date range. Returns aggregates only and never customer data.';
    }

    public function handle(Request $request): Stringable|string
    {
        $validated = $request->validate([
            'dimension' => ['nullable', 'string', 'in:category,unit,channel'],
        ]);

        $result = $this->analytics()->categoryUnitBreakdown(
            $this->range,
            (string) ($validated['dimension'] ?? 'category')
        );

        return $this->json($this->rangeMeta() + $result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'dimension' => $schema->string()
                ->enum(['category', 'unit', 'channel'])
                ->description('Breakdown dimension: category, unit, or channel (B2C vs B2B).'),
        ];
    }
}
