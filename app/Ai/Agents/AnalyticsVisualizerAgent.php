<?php

namespace App\Ai\Agents;

use App\Ai\Tools\Analytics\CategoryUnitBreakdownTool;
use App\Ai\Tools\Analytics\PaymentMixTool;
use App\Ai\Tools\Analytics\PeakHoursTool;
use App\Ai\Tools\Analytics\PeriodSalesProfitTrendTool;
use App\Ai\Tools\Analytics\TopSlowProductsTool;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

class AnalyticsVisualizerAgent implements Agent, HasStructuredOutput, HasTools
{
    use Promptable;

    public function __construct(private readonly ?array $range = null)
    {
    }

    public function instructions(): Stringable|string
    {
        return 'You are a retail analytics visualizer for a Philippine store. '
            . 'Use ONLY the provided read-only analytics tools to fetch aggregated metrics for the selected date range. '
            . 'Never write, generate, or execute SQL. Never request or return customer names, phone numbers, emails, addresses, notes, passwords, secrets, raw receipt images, or any personal data. '
            . 'Never generate or return PNG, JPEG, SVG, base64, URLs, HTML, or markdown images. '
            . 'Return a structured answer with a concise title, a 2-3 sentence summary grounded in the tool results, 3-5 short actionable recommendations, and a chart_spec. '
            . 'The chart_spec must use type bar, line, or doughnut only. Keep labels short (3-40 labels), use 1-4 datasets, and make every dataset data array the same length as labels with finite numbers only. '
            . 'Use value_format currency for peso amounts, percent for margins/percentages, and number for counts or quantities. '
            . 'Use Philippine peso (₱) context in summaries. Call sales amounts "Sales" (not "Revenue") in all text and chart labels. If data is empty, still return a valid chart_spec with a single zero-value label such as "No sales".';
    }

    public function tools(): iterable
    {
        $range = $this->range ?? app(AnalyticsService::class)->resolveRange('30d');

        return [
            new PeriodSalesProfitTrendTool($range),
            new CategoryUnitBreakdownTool($range),
            new PaymentMixTool($range),
            new PeakHoursTool($range),
            new TopSlowProductsTool($range),
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Short chart title, max 100 characters.')->required(),
            'summary' => $schema->string()->description('2-3 concise sentences grounded in aggregated tools.')->required(),
            'recommendations' => $schema->array()
                ->items($schema->string()->description('Short actionable recommendation.'))
                ->min(1)
                ->max(5)
                ->required(),
            'chart_spec' => $schema->object(function ($schema) {
                return [
                    'type' => $schema->string()
                        ->enum(['bar', 'line', 'doughnut'])
                        ->required(),
                    'labels' => $schema->array()
                        ->items($schema->string())
                        ->min(1)
                        ->max(40)
                        ->required(),
                    'datasets' => $schema->array()
                        ->items($schema->object(function ($schema) {
                            return [
                                'label' => $schema->string()->required(),
                                'data' => $schema->array()
                                    ->items($schema->number())
                                    ->min(1)
                                    ->max(40)
                                    ->required(),
                            ];
                        })->withoutAdditionalProperties())
                        ->min(1)
                        ->max(6)
                        ->required(),
                    'value_format' => $schema->string()
                        ->enum(['currency', 'number', 'percent'])
                        ->required(),
                ];
            })->withoutAdditionalProperties()->required(),
        ];
    }
}
