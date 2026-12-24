<?php

namespace App\Services\Analytics;

use Modules\Sale\Entities\Sale;

/**
 * Deterministic fallback visualizer used when AI insights are disabled,
 * offline, or the provider fails. Builds validated chart specs from aggregates only.
 */
class RuleBasedAnalyticsVisualizer
{
    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    /**
     * @return array{title: string, summary: string, recommendations: array<int, string>, chart_spec: array<string, mixed>, source: string, fallback_reason: ?string}
     */
    public function generate(string $question, array $range, ?string $reason = null): array
    {
        $q = strtolower($question);
        $rangeLabel = (string) ($range['label'] ?? 'selected period');
        $channel = Sale::normalizeChannel($range['channel'] ?? 'all');
        if ($channel !== 'all') {
            $rangeLabel .= ' (' . strtoupper($channel) . ')';
        }

        if ($this->containsAny($q, ['peak', 'hour', 'busy', 'weekday', 'day of week'])) {
            return $this->peakHours($range, $rangeLabel, $reason);
        }

        if ($this->containsAny($q, ['b2c', 'b2b', 'wholesale', 'margin', 'retail'])) {
            return $this->channelMargin($range, $rangeLabel, $reason);
        }

        if ($this->containsAny($q, ['slow', 'unsold', 'dead stock', 'not selling', 'no sales'])) {
            return $this->slowProducts($range, $rangeLabel, $reason);
        }

        if ($this->containsAny($q, ['top', 'best', 'profit item', 'product'])) {
            return $this->topProducts($question, $q, $range, $rangeLabel, $reason);
        }

        if ($this->containsAny($q, ['payment', 'cash', 'gcash', 'utang', 'credit mix', 'collection'])) {
            return $this->paymentMix($range, $rangeLabel, $reason);
        }

        if ($this->containsAny($q, ['category', 'categories'])) {
            return $this->categoryBreakdown($range, $rangeLabel, $reason);
        }

        if ($this->containsAny($q, ['unit', 'per kilo', 'kg'])) {
            return $this->unitBreakdown($range, $rangeLabel, $reason);
        }

        return $this->profitVsExpenses($range, $rangeLabel, $reason);
    }

    private function profitVsExpenses(array $range, string $rangeLabel, ?string $reason): array
    {
        $trend = $this->analytics->salesProfitTrend($range);
        $totals = $trend['totals'];
        $byKey = collect($trend['datasets'] ?? [])->keyBy('key');

        $summary = sprintf(
            'For %s, sales were %s with gross profit of %s. Expenses were %s, leaving net profit of %s.',
            $rangeLabel,
            $this->peso($totals['revenue']),
            $this->peso($totals['gross_profit']),
            $this->peso($totals['expenses']),
            $this->peso($totals['net_profit'])
        );

        $recommendations = [];
        if ($totals['net_profit'] < 0) {
            $recommendations[] = 'Expenses exceed gross profit; review the largest expense categories and trim non-essential spending.';
        } else {
            $recommendations[] = 'Protect the current margin by reviewing product costs and supplier prices before the next purchase order.';
        }
        if ($totals['expenses'] > 0 && $totals['revenue'] > 0) {
            $ratio = round(($totals['expenses'] / $totals['revenue']) * 100, 1);
            $recommendations[] = 'Operating expenses are ' . $ratio . '% of sales; set a monthly expense cap to keep net profit predictable.';
        } else {
            $recommendations[] = 'Record all store expenses to make the profit-versus-expenses comparison reliable.';
        }
        $recommendations[] = 'Use the trend line to compare daily or monthly profit and spot weak selling days early.';

        return $this->result(
            'Profit vs Expenses — ' . $rangeLabel,
            $summary,
            $recommendations,
            [
                'type' => 'line',
                'labels' => $trend['labels'],
                'datasets' => [
                    ['label' => 'Sales', 'data' => $byKey->get('revenue')['data'] ?? []],
                    ['label' => 'Expenses', 'data' => $byKey->get('expenses')['data'] ?? []],
                    ['label' => 'Net Profit', 'data' => $byKey->get('net_profit')['data'] ?? []],
                ],
                'value_format' => 'currency',
            ],
            $reason
        );
    }

    private function peakHours(array $range, string $rangeLabel, ?string $reason): array
    {
        $data = $this->analytics->peakHours($range);
        $labels = $data['labels'];
        $revenue = $data['datasets'][0]['data'];

        $summary = sprintf(
            'For %s, the busiest hour is %s with %s in sales. The strongest weekday is %s.',
            $rangeLabel,
            $data['peak_hour'],
            $this->peso($data['peak_hour_revenue']),
            $data['peak_day']
        );

        $recommendations = [
            'Schedule extra staff coverage around ' . $data['peak_hour'] . ' when customer traffic is highest.',
            'Plan stock replenishment and cashier breaks outside ' . $data['peak_hour'] . ' to avoid queues.',
            'Run promotions on ' . $data['peak_day'] . ' slow hours to smooth daily sales.',
        ];

        return $this->result(
            'Peak Sales Hours — ' . $rangeLabel,
            $summary,
            $recommendations,
            [
                'type' => 'bar',
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'Sales', 'data' => $revenue],
                ],
                'value_format' => 'currency',
            ],
            $reason
        );
    }

    private function channelMargin(array $range, string $rangeLabel, ?string $reason): array
    {
        $data = $this->analytics->channelBreakdown($range);
        $rows = collect($data['rows']);
        $b2c = $rows->firstWhere('bucket', 'B2C');
        $b2b = $rows->firstWhere('bucket', 'B2B');

        $summary = sprintf(
            'For %s, B2C gross margin is %s%% and B2B gross margin is %s%%.',
            $rangeLabel,
            number_format((float) ($b2c['margin_percent'] ?? 0), 1),
            number_format((float) ($b2b['margin_percent'] ?? 0), 1)
        );

        $recommendations = [
            'Compare wholesale prices against B2B product cost; adjust bulk tiers if margin falls below the retail target.',
            'Keep B2C pricing premiums on fast-moving items to offset volume discounts given to wholesale buyers.',
            'Review low-margin wholesale accounts and set a minimum order quantity for free delivery or discounts.',
        ];

        return $this->result(
            'B2C vs B2B Gross Margin — ' . $rangeLabel,
            $summary,
            $recommendations,
            [
                'type' => 'bar',
                'labels' => $data['labels'],
                'datasets' => [
                    ['label' => 'Gross Margin %', 'data' => $data['datasets'][2]['data']],
                ],
                'value_format' => 'percent',
            ],
            $reason
        );
    }

    private function topProducts(string $question, string $q, array $range, string $rangeLabel, ?string $reason): array
    {
        $metric = str_contains($q, 'profit') ? 'profit' : (str_contains($q, 'quantity') || str_contains($q, 'unit') ? 'quantity' : 'revenue');
        $metricLabel = $metric === 'revenue' ? 'sales' : $metric;
        $limit = preg_match('/\btop\s+(\d{1,2})\b/', $q, $matches) ? max(1, min(20, (int) $matches[1])) : 10;
        $data = $this->analytics->topProducts($range, $metric, $limit);
        $rows = $data['rows'];

        if ($rows === []) {
            $summary = 'No completed product sales were found for ' . $rangeLabel . '.';
            $recommendations = [
                'Confirm that completed sales are recorded for the selected period.',
                'Record product costs so profit rankings are meaningful once sales are added.',
                'Check product categories and slow-moving stock before placing new orders.',
            ];

            return $this->result(
                'Top Products — ' . $rangeLabel,
                $summary,
                $recommendations,
                [
                    'type' => 'bar',
                    'labels' => ['No sales'],
                    'datasets' => [['label' => ucfirst($metricLabel), 'data' => [0]]],
                    'value_format' => $metric === 'quantity' ? 'number' : 'currency',
                ],
                $reason
            );
        }

        $top = $rows[0];
        $summary = sprintf(
            'For %s, the top product by %s is %s at %s. The chart shows the top %d items.',
            $rangeLabel,
            $metricLabel,
            $top['product_name'],
            $metric === 'quantity' ? number_format((float) $top['quantity'], 2) . ' ' . $top['unit'] : $this->peso($top[$metric]),
            count($rows)
        );

        $recommendations = [
            'Keep ' . $top['product_name'] . ' in stock with a safety buffer above its average selling quantity.',
            'Feature high-profit items near the counter or checkout to increase basket value.',
            'Review low-ranked items in the list for discounting, bundling, or reduced reordering.',
        ];

        return $this->result(
            'Top ' . ucfirst($metricLabel) . ' Items — ' . $rangeLabel,
            $summary,
            $recommendations,
            [
                'type' => 'bar',
                'labels' => $data['labels'],
                'datasets' => [
                    ['label' => ucfirst($metricLabel), 'data' => $data['datasets'][0]['data']],
                ],
                'value_format' => $metric === 'quantity' ? 'number' : 'currency',
            ],
            $reason
        );
    }

    private function slowProducts(array $range, string $rangeLabel, ?string $reason): array
    {
        $data = $this->analytics->slowProducts($range, 10);

        if ($data['labels'] === []) {
            $summary = 'Every in-stock product had completed sales during ' . $rangeLabel . '.';
            $recommendations = [
                'Continue monitoring stock cover so fast-moving items do not run out.',
                'Review reorder points weekly using the latest sales trend.',
                'Promote slower categories before increasing their stock levels.',
            ];
            $data = [
                'labels' => ['None'],
                'datasets' => [['label' => 'Stock on hand', 'data' => [0]]],
            ];
        } else {
            $summary = 'For ' . $rangeLabel . ', ' . count($data['labels']) . ' in-stock products had no completed sales. The largest stock holder is ' . $data['labels'][0] . '.';
            $recommendations = [
                'Create a clearance or bundle promo for products with no sales in ' . $rangeLabel . '.',
                'Pause reordering slow products until existing stock is reduced.',
                'Move slow stock to a visible shelf or offer it to wholesale buyers.',
            ];
        }

        return $this->result(
            'Slow-Moving Products — ' . $rangeLabel,
            $summary,
            $recommendations,
            [
                'type' => 'bar',
                'labels' => $data['labels'],
                'datasets' => [
                    ['label' => 'Stock on hand', 'data' => $data['datasets'][0]['data']],
                ],
                'value_format' => 'number',
            ],
            $reason
        );
    }

    private function paymentMix(array $range, string $rangeLabel, ?string $reason): array
    {
        $data = $this->analytics->paymentMix($range);
        $labels = $data['labels'];
        $revenue = $data['datasets'][0]['data'];

        if ($labels === [] || array_sum(array_map('floatval', $revenue)) <= 0) {
            $summary = 'No completed payments were recorded for ' . $rangeLabel . '.';
            $labels = ['No payments'];
            $revenue = [0];
        } else {
            $topMethod = collect($data['methods'] ?? [])->sortByDesc('revenue')->first() ?? ['method' => $labels[0], 'percent' => 0];
            $summary = sprintf(
                'For %s, %s leads the payment mix at %s%% of collected payments. Open credit (utang) on completed sales is %s.',
                $rangeLabel,
                $topMethod['method'],
                number_format((float) $topMethod['percent'], 1),
                $this->peso($data['open_credit'])
            );
        }

        $recommendations = [
            'Reconcile ' . ($labels[0] ?? 'Cash') . ' collections daily against recorded sales.',
            'Encourage GCash or bank payments for large orders to reduce cash handling risk.',
            'Set a follow-up schedule for store credit balances shown on completed sales.',
        ];

        return $this->result(
            'Payment Mix — ' . $rangeLabel,
            $summary,
            $recommendations,
            [
                'type' => 'doughnut',
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'Sales', 'data' => $revenue],
                ],
                'value_format' => 'currency',
            ],
            $reason
        );
    }

    private function categoryBreakdown(array $range, string $rangeLabel, ?string $reason): array
    {
        $data = $this->analytics->categoryUnitBreakdown($range, 'category');
        $labels = $data['labels'];
        $revenue = $data['datasets'][0]['data'];
        $profit = $data['datasets'][1]['data'];

        if ($labels === []) {
            $labels = ['No sales'];
            $revenue = [0];
            $profit = [0];
            $summary = 'No completed category sales were recorded for ' . $rangeLabel . '.';
        } else {
            $summary = 'For ' . $rangeLabel . ', ' . $labels[0] . ' is the top category by sales.';
        }

        $recommendations = [
            'Allocate more shelf space and stock to the top sales category.',
            'Review categories with high sales but low profit for supplier cost savings.',
            'Bundle slow categories with top-selling items to improve turnover.',
        ];

        return $this->result(
            'Category Sales & Profit — ' . $rangeLabel,
            $summary,
            $recommendations,
            [
                'type' => 'bar',
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'Sales', 'data' => $revenue],
                    ['label' => 'Profit', 'data' => $profit],
                ],
                'value_format' => 'currency',
            ],
            $reason
        );
    }

    private function unitBreakdown(array $range, string $rangeLabel, ?string $reason): array
    {
        $data = $this->analytics->categoryUnitBreakdown($range, 'unit');
        $labels = $data['labels'];
        $revenue = $data['datasets'][0]['data'];
        $profit = $data['datasets'][1]['data'];

        if ($labels === []) {
            $labels = ['No sales'];
            $revenue = [0];
            $profit = [0];
            $summary = 'No completed unit sales were recorded for ' . $rangeLabel . '.';
        } else {
            $summary = 'For ' . $rangeLabel . ', ' . $labels[0] . ' generated the most sales.';
        }

        $recommendations = [
            'Check unit conversion factors so bulk and retail units report consistent profit.',
            'Promote high-margin units with clear price-per-unit labels.',
            'Review unit-level sales before changing pack sizes or wholesale tiers.',
        ];

        return $this->result(
            'Sales & Profit by Unit — ' . $rangeLabel,
            $summary,
            $recommendations,
            [
                'type' => 'bar',
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'Sales', 'data' => $revenue],
                    ['label' => 'Profit', 'data' => $profit],
                ],
                'value_format' => 'currency',
            ],
            $reason
        );
    }

    private function result(string $title, string $summary, array $recommendations, array $chartSpec, ?string $reason): array
    {
        $labels = array_map(function ($label) {
            $clean = mb_substr(trim((string) $label), 0, 80);

            return $clean !== '' ? $clean : 'Unspecified';
        }, array_slice(array_values((array) ($chartSpec['labels'] ?? [])), 0, 40));
        if ($labels === []) {
            $labels = ['No data'];
        }

        $datasets = [];
        foreach ((array) ($chartSpec['datasets'] ?? []) as $dataset) {
            $data = [];
            $rawData = array_slice(array_values((array) ($dataset['data'] ?? [])), 0, count($labels));
            foreach ($rawData as $value) {
                $number = is_numeric($value) ? (float) $value : 0.0;
                $data[] = is_finite($number) ? (str_contains((string) $value, '.') ? round($number, 4) : (int) $value) : 0;
            }
            while (count($data) < count($labels)) {
                $data[] = 0;
            }
            $label = mb_substr(trim((string) ($dataset['label'] ?? 'Value')), 0, 80);
            $datasets[] = ['label' => $label !== '' ? $label : 'Value', 'data' => $data];
        }
        if ($datasets === []) {
            $datasets = [['label' => 'Value', 'data' => array_fill(0, count($labels), 0)]];
        }

        $chartSpec['labels'] = $labels;
        $chartSpec['datasets'] = $datasets;

        return [
            'title' => $title,
            'summary' => $summary,
            'recommendations' => array_values($recommendations),
            'chart_spec' => $chartSpec,
            'source' => 'rule_based',
            'fallback_reason' => $reason,
        ];
    }

    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function peso(float|int $amount): string
    {
        return '₱' . number_format((float) $amount, 2);
    }
}
