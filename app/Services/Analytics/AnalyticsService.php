<?php

namespace App\Services\Analytics;

use App\Services\Cache\CacheInvalidator;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Sale\Entities\Sale;
use Throwable;

/**
 * Read-only analytics queries. Every public method returns aggregated metrics only.
 * Customer records, notes, credentials and other PII are never selected.
 *
 * Channel policy: a sale is B2B when sale_channel is b2b or any line is wholesale.
 * Returns, COGS and sale payments follow the parent sale. Store-wide costs without
 * a channel (expenses, purchases, purchase returns, purchase payments, purchase
 * return payments) are allocated in summaries by gross sales share so
 * B2C + B2B always equals All. Transaction lists show those shared records only
 * under All Channels.
 */
class AnalyticsService
{
    private const MAX_RANGE_DAYS = 366;

    private const CACHE_MINUTES = 5;

    private const BASE_QTY_SQL = '(CASE WHEN sale_details.base_quantity > 0 THEN sale_details.base_quantity ELSE sale_details.quantity END)';

    private const RETURN_QTY_SQL = '(CASE WHEN sale_return_details.base_quantity > 0 THEN sale_return_details.base_quantity ELSE sale_return_details.quantity END)';

    private const PAYMENT_BUCKETS = [
        'Cash',
        'GCash',
        'Maya',
        'GrabPay',
        'Store Credit / Utang',
        'Other',
    ];

    /**
     * Resolve a preset or custom date range into a normalized array.
     *
     * @return array{preset: string, start_date: string, end_date: string, label: string, previous_start_date: string, previous_end_date: string, days: int}
     */
    public function resolveRange(string $preset = '30d', ?string $startDate = null, ?string $endDate = null, string $channel = 'all'): array
    {
        $preset = $preset !== '' ? $preset : '30d';
        $channel = Sale::normalizeChannel($channel);
        $today = CarbonImmutable::today();

        switch ($preset) {
            case 'today':
                $start = $today;
                $end = $today;
                $label = 'Today';
                break;
            case '7d':
                $start = $today->subDays(6);
                $end = $today;
                $label = 'Last 7 days';
                break;
            case '30d':
                $start = $today->subDays(29);
                $end = $today;
                $label = 'Last 30 days';
                break;
            case 'this_month':
                $start = $today->startOfMonth();
                $end = $today;
                $label = 'This month';
                break;
            case 'custom':
                if (!$startDate || !$endDate) {
                    throw new InvalidArgumentException('Custom ranges need both a start date and an end date.');
                }
                $start = $this->parseDate($startDate);
                $end = $this->parseDate($endDate);
                $label = $start->format('M j, Y') . ' – ' . $end->format('M j, Y');
                break;
            default:
                throw new InvalidArgumentException('Unsupported date range preset.');
        }

        if ($start->greaterThan($end)) {
            throw new InvalidArgumentException('The start date must be on or before the end date.');
        }

        $days = (int) $start->diffInDays($end) + 1;
        if ($days > self::MAX_RANGE_DAYS) {
            throw new InvalidArgumentException('Date ranges are limited to 366 days.');
        }

        $previousEnd = $start->subDay();
        $previousStart = $previousEnd->subDays($days - 1);

        return [
            'preset' => $preset,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'label' => $label,
            'previous_start_date' => $previousStart->toDateString(),
            'previous_end_date' => $previousEnd->toDateString(),
            'days' => $days,
            'channel' => $channel,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rangeForResponse(array $range): array
    {
        return [
            'preset' => $range['preset'] ?? '30d',
            'start_date' => $range['start_date'] ?? null,
            'end_date' => $range['end_date'] ?? null,
            'label' => $range['label'] ?? 'Selected period',
            'previous_start_date' => $range['previous_start_date'] ?? null,
            'previous_end_date' => $range['previous_end_date'] ?? null,
            'days' => $range['days'] ?? null,
            'channel' => $range['channel'] ?? 'all',
        ];
    }

    /**
     * KPI summary with previous-period comparisons.
     *
     * @return array<string, array{value: float|int, previous_value: float|int|null, delta_percent: float|null, direction: string, delta_available: bool}>
     */
    public function kpis(array $range): array
    {
        return $this->remember('kpis', $range, [], function () use ($range) {
            $current = $this->periodTotals($range['start_date'], $range['end_date'], $range);
            $previous = $this->periodTotals(
                $range['previous_start_date'] ?? $range['start_date'],
                $range['previous_end_date'] ?? $range['end_date'],
                $range
            );

            $lowStock = $this->lowStockCount();

            return [
                'revenue' => $this->kpiEntry($current['revenue'], $previous['revenue']),
                'gross_profit' => $this->kpiEntry($current['gross_profit'], $previous['gross_profit']),
                'expenses' => $this->kpiEntry($current['expenses'], $previous['expenses']),
                'net_profit' => $this->kpiEntry($current['net_profit'], $previous['net_profit']),
                'transactions' => $this->kpiEntry($current['transactions'], $previous['transactions']),
                'average_basket' => $this->kpiEntry($current['average_basket'], $previous['average_basket']),
                'low_stock_count' => [
                    'value' => $lowStock,
                    'previous_value' => null,
                    'delta_percent' => null,
                    'direction' => 'flat',
                    'delta_available' => false,
                ],
            ];
        });
    }

    /**
     * Revenue, gross profit, expenses, net profit and purchases time series.
     *
     * @return array<string, mixed>
     */
    public function salesProfitTrend(array $range, string $groupBy = 'auto'): array
    {
        $groupBy = in_array($groupBy, ['daily', 'weekly', 'monthly', 'auto'], true) ? $groupBy : 'auto';
        $days = (int) CarbonImmutable::parse($range['start_date'])->diffInDays(CarbonImmutable::parse($range['end_date'])) + 1;
        $resolvedGroup = $groupBy === 'auto' ? ($days <= 31 ? 'daily' : ($days <= 120 ? 'weekly' : 'monthly')) : $groupBy;

        return $this->remember('timeseries', $range, ['group_by' => $resolvedGroup], function () use ($range, $resolvedGroup) {
            $start = CarbonImmutable::parse($range['start_date'])->startOfDay();
            $end = CarbonImmutable::parse($range['end_date'])->startOfDay();

            $daily = [];
            for ($cursor = $start->copy(); $cursor->lessThanOrEqualTo($end); $cursor = $cursor->addDay()) {
                $daily[$cursor->toDateString()] = [
                    'sales' => 0.0,
                    'returns' => 0.0,
                    'cogs' => 0.0,
                    'return_cogs' => 0.0,
                    'expenses' => 0.0,
                    'purchases' => 0.0,
                    'purchase_returns' => 0.0,
                ];
            }

            $dateRange = [$range['start_date'], $range['end_date']];

            $dateAggregates = [
                'sales' => $this->applySaleChannel(DB::table('sales')
                    ->whereNull('deleted_at')
                    ->where('status', 'Completed')
                    ->whereBetween('date', $dateRange), $range)
                    ->selectRaw('date as bucket, SUM(total_amount) as value')
                    ->groupBy('date')
                    ->pluck('value', 'bucket'),
                'returns' => $this->applySaleReturnChannel(DB::table('sale_returns')
                    ->whereNull('deleted_at')
                    ->where('status', 'Completed')
                    ->whereBetween('date', $dateRange), $range)
                    ->selectRaw('date as bucket, SUM(total_amount) as value')
                    ->groupBy('date')
                    ->pluck('value', 'bucket'),
                'cogs' => $this->applySaleChannel(DB::table('sale_details')
                    ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
                    ->leftJoin('products', 'products.id', '=', 'sale_details.product_id')
                    ->whereNull('sales.deleted_at')
                    ->where('sales.status', 'Completed')
                    ->whereBetween('sales.date', $dateRange), $range)
                    ->selectRaw('sales.date as bucket, SUM(' . self::BASE_QTY_SQL . ' * COALESCE(sale_details.unit_cost, products.product_cost, 0)) as value')
                    ->groupBy('sales.date')
                    ->pluck('value', 'bucket'),
                'return_cogs' => $this->completedSaleReturnCogsByDate($dateRange, $range),
                'expenses' => DB::table('expenses')
                    ->whereNull('deleted_at')
                    ->whereBetween('date', $dateRange)
                    ->selectRaw('date as bucket, SUM(amount) as value')
                    ->groupBy('date')
                    ->pluck('value', 'bucket'),
                'purchases' => DB::table('purchases')
                    ->whereNull('deleted_at')
                    ->where('status', 'Completed')
                    ->whereBetween('date', $dateRange)
                    ->selectRaw('date as bucket, SUM(total_amount) as value')
                    ->groupBy('date')
                    ->pluck('value', 'bucket'),
                'purchase_returns' => DB::table('purchase_returns')
                    ->whereNull('deleted_at')
                    ->whereIn('status', ['Shipped', 'Completed'])
                    ->whereBetween('date', $dateRange)
                    ->selectRaw('date as bucket, SUM(total_amount) as value')
                    ->groupBy('date')
                    ->pluck('value', 'bucket'),
            ];

            $dailyShares = $this->dailyChannelShares($dateRange);
            $sharedFields = ['expenses', 'purchases', 'purchase_returns'];
            foreach ($dateAggregates as $field => $rows) {
                foreach ($rows as $date => $value) {
                    $key = substr((string) $date, 0, 10);
                    if (isset($daily[$key])) {
                        $amount = (float) $value;
                        if (in_array($field, $sharedFields, true)) {
                            $amount = $this->allocateSharedForDay($amount, $key, $range, $dailyShares);
                        }
                        $daily[$key][$field] += $amount;
                    }
                }
            }

            foreach ($daily as &$dayValues) {
                $dayValues['cogs'] -= $dayValues['return_cogs'];
                $dayValues['purchases'] -= $dayValues['purchase_returns'];
            }
            unset($dayValues);

            $buckets = [];
            $orderedBucketKeys = [];
            foreach ($daily as $date => $values) {
                $carbon = CarbonImmutable::parse($date);
                if ($resolvedGroup === 'daily') {
                    $key = $date;
                    $label = $carbon->format('M j');
                } elseif ($resolvedGroup === 'weekly') {
                    $key = $carbon->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
                    $label = CarbonImmutable::parse($key)->format('M j');
                } else {
                    $key = $carbon->format('Y-m');
                    $label = $carbon->format('M Y');
                }

                if (!isset($buckets[$key])) {
                    $buckets[$key] = [
                        'label' => $label,
                        'revenue_cents' => 0.0,
                        'cogs_cents' => 0.0,
                        'expenses_cents' => 0.0,
                        'purchases_cents' => 0.0,
                    ];
                    $orderedBucketKeys[] = $key;
                }

                $buckets[$key]['revenue_cents'] += $values['sales'] - $values['returns'];
                $buckets[$key]['cogs_cents'] += $values['cogs'];
                $buckets[$key]['expenses_cents'] += $values['expenses'];
                $buckets[$key]['purchases_cents'] += $values['purchases'];
            }

            $labels = [];
            $revenue = [];
            $grossProfit = [];
            $expenses = [];
            $netProfit = [];
            $purchases = [];

            foreach ($orderedBucketKeys as $key) {
                $bucket = $buckets[$key];
                $rev = $this->cents($bucket['revenue_cents']);
                $cogs = $this->cents($bucket['cogs_cents']);
                $exp = $this->cents($bucket['expenses_cents']);
                $gross = round($rev - $cogs, 2);

                $labels[] = $bucket['label'];
                $revenue[] = $rev;
                $grossProfit[] = $gross;
                $expenses[] = $exp;
                $netProfit[] = round($gross - $exp, 2);
                $purchases[] = $this->cents($bucket['purchases_cents']);
            }

            return [
                'group_by' => $resolvedGroup,
                'labels' => $labels,
                'datasets' => [
                    ['key' => 'revenue', 'label' => 'Sales', 'data' => $revenue],
                    ['key' => 'gross_profit', 'label' => 'Gross Profit', 'data' => $grossProfit],
                    ['key' => 'expenses', 'label' => 'Expenses', 'data' => $expenses],
                    ['key' => 'net_profit', 'label' => 'Net Profit', 'data' => $netProfit],
                    ['key' => 'purchases', 'label' => 'Purchases', 'data' => $purchases],
                ],
                'totals' => [
                    'revenue' => round(array_sum($revenue), 2),
                    'gross_profit' => round(array_sum($grossProfit), 2),
                    'expenses' => round(array_sum($expenses), 2),
                    'net_profit' => round(array_sum($netProfit), 2),
                    'purchases' => round(array_sum($purchases), 2),
                ],
                'value_format' => 'currency',
            ];
        });
    }

    /**
     * Alias used by focused analytics endpoints.
     *
     * @return array<string, mixed>
     */
    public function timeSeries(array $range, string $groupBy = 'auto'): array
    {
        return $this->salesProfitTrend($range, $groupBy);
    }

    /**
     * B2C/B2B, unit type and category breakdowns.
     *
     * @return array<string, mixed>
     */
    public function breakdown(array $range): array
    {
        return [
            'channel' => $this->channelBreakdown($range),
            'units' => $this->categoryUnitBreakdown($range, 'unit'),
            'categories' => $this->categoryUnitBreakdown($range, 'category'),
        ];
    }

    /**
     * Revenue and profit grouped by category, unit, or B2C/B2B channel.
     *
     * @return array<string, mixed>
     */
    public function categoryUnitBreakdown(array $range, string $dimension = 'category'): array
    {
        $dimension = in_array($dimension, ['category', 'unit', 'channel'], true) ? $dimension : 'category';

        if ($dimension === 'channel') {
            return $this->channelBreakdown($range);
        }

        return $this->remember('breakdown_' . $dimension, $range, [], function () use ($range, $dimension) {
            $query = $this->applySaleChannel(DB::table('sale_details')
                ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
                ->leftJoin('products', 'products.id', '=', 'sale_details.product_id')
                ->whereNull('sales.deleted_at')
                ->where('sales.status', 'Completed')
                ->whereBetween('sales.date', [$range['start_date'], $range['end_date']]), $range);

            if ($dimension === 'category') {
                $query->leftJoin('categories', 'categories.id', '=', 'products.category_id');
                $bucketExpression = "COALESCE(NULLIF(categories.category_name, ''), 'Uncategorized')";
            } else {
                $bucketExpression = "COALESCE(NULLIF(sale_details.unit_short_name, ''), NULLIF(products.product_unit, ''), 'Unit')";
            }

            $rows = $query
                ->selectRaw("{$bucketExpression} as bucket, SUM(sale_details.sub_total) as revenue_cents, SUM(" . $this->netCogsQtySql() . " * COALESCE(sale_details.unit_cost, products.product_cost, 0)) as cogs_cents, SUM(sale_details.quantity) as quantity, SUM(" . self::BASE_QTY_SQL . ') as base_quantity')
                ->groupByRaw($bucketExpression)
                ->get()
                ->map(function ($row) {
                    $revenue = $this->cents($row->revenue_cents);
                    $profit = round($revenue - $this->cents($row->cogs_cents), 2);

                    return [
                        'bucket' => (string) ($row->bucket ?: 'Unspecified'),
                        'revenue' => $revenue,
                        'profit' => $profit,
                        'quantity' => round((float) $row->quantity, 3),
                        'base_quantity' => round((float) $row->base_quantity, 3),
                        'margin_percent' => $revenue > 0 ? round(($profit / $revenue) * 100, 1) : 0.0,
                    ];
                })
                ->sortByDesc('revenue')
                ->take(12)
                ->values();

            return [
                'dimension' => $dimension,
                'labels' => $rows->pluck('bucket')->all(),
                'datasets' => [
                    ['label' => 'Sales', 'data' => $rows->pluck('revenue')->all()],
                    ['label' => 'Profit', 'data' => $rows->pluck('profit')->all()],
                    ['label' => 'Quantity', 'data' => $rows->pluck('quantity')->all()],
                ],
                'rows' => $rows->all(),
                'value_format' => 'currency',
            ];
        });
    }

    /**
     * B2C (retail) vs B2B (wholesale) revenue, profit, margin and quantity.
     *
     * @return array<string, mixed>
     */
    public function channelBreakdown(array $range): array
    {
        return $this->remember('breakdown_channel', $range, [], function () use ($range) {
            $channelExpr = 'CASE WHEN ' . Sale::b2bConditionSql() . ' THEN 1 ELSE 0 END';
            $raw = $this->applySaleChannel(DB::table('sale_details')
                ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
                ->leftJoin('products', 'products.id', '=', 'sale_details.product_id')
                ->whereNull('sales.deleted_at')
                ->where('sales.status', 'Completed')
                ->whereBetween('sales.date', [$range['start_date'], $range['end_date']]), $range)
                ->selectRaw("{$channelExpr} as is_b2b, SUM(sale_details.sub_total) as revenue_cents, SUM(" . $this->netCogsQtySql() . ' * COALESCE(sale_details.unit_cost, products.product_cost, 0)) as cogs_cents, SUM(' . self::BASE_QTY_SQL . ') as quantity')
                ->groupByRaw($channelExpr)
                ->get()
                ->keyBy('is_b2b');

            $rows = [];
            foreach ([0 => 'B2C', 1 => 'B2B'] as $flag => $label) {
                $row = $raw->get($flag);
                $revenue = $this->cents($row->revenue_cents ?? 0);
                $profit = round($revenue - $this->cents($row->cogs_cents ?? 0), 2);
                $margin = $revenue > 0 ? round(($profit / $revenue) * 100, 1) : 0.0;
                $rows[] = [
                    'bucket' => $label,
                    'revenue' => $revenue,
                    'profit' => $profit,
                    'quantity' => round((float) ($row->quantity ?? 0), 3),
                    'margin_percent' => $margin,
                ];
            }

            return [
                'dimension' => 'channel',
                'labels' => array_column($rows, 'bucket'),
                'datasets' => [
                    ['label' => 'Sales', 'data' => array_column($rows, 'revenue')],
                    ['label' => 'Profit', 'data' => array_column($rows, 'profit')],
                    ['label' => 'Gross Margin %', 'data' => array_column($rows, 'margin_percent')],
                    ['label' => 'Quantity', 'data' => array_column($rows, 'quantity')],
                ],
                'rows' => $rows,
                'value_format' => 'currency',
            ];
        });
    }

    /**
     * Fixed payment method mix with aggregate open credit balance.
     *
     * @return array<string, mixed>
     */
    public function paymentMix(array $range): array
    {
        return $this->remember('payments', $range, [], function () use ($range) {
            $dateRange = [$range['start_date'], $range['end_date']];

            $paymentRows = $this->applySaleChannel(DB::table('sale_payments')
                ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
                ->whereNull('sale_payments.deleted_at')
                ->whereNull('sales.deleted_at')
                ->where('sales.status', 'Completed')
                ->whereBetween('sale_payments.date', $dateRange), $range)
                ->selectRaw('sale_payments.payment_method as payment_method, SUM(sale_payments.amount) as revenue_cents, COUNT(DISTINCT sale_payments.sale_id) as transactions')
                ->groupBy('sale_payments.payment_method')
                ->get();

            // Legacy sales without any payment history keep the parent payment method.
            // Soft-deleted payment rows still count as history so they are not resurrected.
            $legacyRows = $this->applySaleChannel(DB::table('sales')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->where('paid_amount', '>', 0)
                ->whereBetween('date', $dateRange)
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('sale_payments')
                        ->whereColumn('sale_payments.sale_id', 'sales.id');
                }), $range)
                ->selectRaw('payment_method, SUM(paid_amount) as revenue_cents, COUNT(*) as transactions')
                ->groupBy('payment_method')
                ->get();

            $raw = $paymentRows->concat($legacyRows);

            $buckets = [];
            foreach (self::PAYMENT_BUCKETS as $bucket) {
                $buckets[$bucket] = [
                    'method' => $bucket,
                    'revenue_cents' => 0.0,
                    'transactions' => 0,
                ];
            }

            foreach ($raw as $row) {
                $method = strtolower(trim((string) ($row->payment_method ?? '')));
                $bucket = match (true) {
                    $method === 'cash' => 'Cash',
                    $method === 'gcash' => 'GCash',
                    $method === 'maya' => 'Maya',
                    $method === 'grabpay' => 'GrabPay',
                    in_array($method, ['store credit', 'utang', 'store credit / utang', 'credit'], true) => 'Store Credit / Utang',
                    default => 'Other',
                };

                $buckets[$bucket]['revenue_cents'] += (float) $row->revenue_cents;
                $buckets[$bucket]['transactions'] += (int) $row->transactions;
            }

            $total = 0.0;
            foreach ($buckets as $bucket) {
                $total += $this->cents($bucket['revenue_cents']);
            }
            $total = round($total, 2);

            $methods = [];
            foreach ($buckets as $bucket) {
                $revenue = $this->cents($bucket['revenue_cents']);
                $methods[] = [
                    'method' => $bucket['method'],
                    'revenue' => $revenue,
                    'transactions' => $bucket['transactions'],
                    'percent' => $total > 0 ? round(($revenue / $total) * 100, 1) : 0.0,
                ];
            }

            $openCreditQuery = $this->applySaleChannel(DB::table('sales')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->whereBetween('date', $dateRange)
                ->where('due_amount', '>', 0), $range);

            $openCreditCents = (float) (clone $openCreditQuery)->sum('due_amount');
            $openCreditSales = (int) (clone $openCreditQuery)->count();
            $openCredit = $this->cents($openCreditCents);

            return [
                'labels' => array_column($methods, 'method'),
                'datasets' => [
                    ['label' => 'Sales', 'data' => array_column($methods, 'revenue')],
                ],
                'methods' => $methods,
                'open_credit' => $openCredit,
                'open_credit_balance' => $openCredit,
                'open_credit_sales' => $openCreditSales,
                'value_format' => 'currency',
            ];
        });
    }

    /**
     * Revenue and transaction counts by hour of day and weekday.
     *
     * @return array<string, mixed>
     */
    public function peakHours(array $range): array
    {
        return $this->remember('peak', $range, [], function () use ($range) {
            $driver = DB::connection()->getDriverName();
            $hourExpression = match ($driver) {
                'sqlite' => "CAST(strftime('%H', sales.created_at) AS INTEGER)",
                'pgsql' => 'CAST(EXTRACT(HOUR FROM sales.created_at) AS INTEGER)',
                default => 'HOUR(sales.created_at)',
            };
            $weekdayExpression = match ($driver) {
                'sqlite' => "CAST(strftime('%w', sales.created_at) AS INTEGER)",
                'pgsql' => 'CAST(EXTRACT(DOW FROM sales.created_at) AS INTEGER)',
                default => 'DAYOFWEEK(sales.created_at)',
            };

            $dateRange = [$range['start_date'], $range['end_date']];

            $hourRows = $this->applySaleChannel(DB::table('sales')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->whereBetween('date', $dateRange), $range)
                ->selectRaw("{$hourExpression} as bucket, SUM(total_amount) as revenue_cents, COUNT(*) as transactions")
                ->groupByRaw($hourExpression)
                ->get()
                ->keyBy(fn ($row) => (int) $row->bucket);

            $hourLabels = [];
            $hourRevenue = [];
            $hourTransactions = [];
            $peakHour = '00:00';
            $peakHourRevenue = 0.0;

            for ($hour = 0; $hour < 24; $hour++) {
                $row = $hourRows->get($hour);
                $revenue = $this->cents($row->revenue_cents ?? 0);
                $label = sprintf('%02d:00', $hour);
                $hourLabels[] = $label;
                $hourRevenue[] = $revenue;
                $hourTransactions[] = (int) ($row->transactions ?? 0);
                if ($revenue > $peakHourRevenue) {
                    $peakHourRevenue = $revenue;
                    $peakHour = $label;
                }
            }

            $weekdayRows = $this->applySaleChannel(DB::table('sales')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->whereBetween('date', $dateRange), $range)
                ->selectRaw("{$weekdayExpression} as bucket, SUM(total_amount) as revenue_cents, COUNT(*) as transactions")
                ->groupByRaw($weekdayExpression)
                ->get();

            $weekdayTotals = [];
            foreach ($weekdayRows as $row) {
                $bucket = (int) $row->bucket;
                $dow = in_array($driver, ['mysql', 'mariadb'], true) ? (($bucket - 1) % 7 + 7) % 7 : $bucket;
                $dow = (($dow % 7) + 7) % 7;
                $weekdayTotals[$dow] = [
                    'revenue' => ($weekdayTotals[$dow]['revenue'] ?? 0) + $this->cents($row->revenue_cents),
                    'transactions' => ($weekdayTotals[$dow]['transactions'] ?? 0) + (int) $row->transactions,
                ];
            }

            $weekdayOrder = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun'];
            $weekdayLabels = [];
            $weekdayRevenue = [];
            $weekdayTransactions = [];
            $peakDay = 'Mon';
            $peakDayRevenue = 0.0;

            foreach ($weekdayOrder as $dow => $label) {
                $revenue = round($weekdayTotals[$dow]['revenue'] ?? 0, 2);
                $weekdayLabels[] = $label;
                $weekdayRevenue[] = $revenue;
                $weekdayTransactions[] = (int) ($weekdayTotals[$dow]['transactions'] ?? 0);
                if ($revenue > $peakDayRevenue) {
                    $peakDayRevenue = $revenue;
                    $peakDay = $label;
                }
            }

            return [
                'labels' => $hourLabels,
                'datasets' => [
                    ['label' => 'Sales', 'data' => $hourRevenue],
                    ['label' => 'Transactions', 'data' => $hourTransactions],
                ],
                'weekday_labels' => $weekdayLabels,
                'weekday_revenue' => $weekdayRevenue,
                'weekday_transactions' => $weekdayTransactions,
                'peak_hour' => $peakHour,
                'peak_hour_revenue' => $peakHourRevenue,
                'peak_day' => $peakDay,
                'peak_day_revenue' => $peakDayRevenue,
                'value_format' => 'currency',
            ];
        });
    }

    /**
     * Top or slow-moving products for the selected range.
     *
     * @return array<string, mixed>
     */
    public function topProducts(array $range, string $metric = 'revenue', int $limit = 10, bool $slow = false): array
    {
        $metric = in_array($metric, ['revenue', 'profit', 'quantity'], true) ? $metric : 'revenue';
        $limit = max(1, min(20, $limit));

        if ($slow) {
            return $this->slowProducts($range, $limit);
        }

        return $this->remember('top_products', $range, ['metric' => $metric, 'limit' => $limit], function () use ($range, $metric, $limit) {
            $rows = $this->applySaleChannel(DB::table('sale_details')
                ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
                ->leftJoin('products', 'products.id', '=', 'sale_details.product_id')
                ->whereNull('sales.deleted_at')
                ->where('sales.status', 'Completed')
                ->whereBetween('sales.date', [$range['start_date'], $range['end_date']]), $range)
                ->whereNotNull('sale_details.product_id')
                ->selectRaw("products.id as product_id, COALESCE(NULLIF(products.product_name, ''), 'Product') as product_name, COALESCE(NULLIF(products.product_unit, ''), 'unit') as unit, SUM(sale_details.sub_total) as revenue_cents, SUM(" . $this->netCogsQtySql() . " * COALESCE(sale_details.unit_cost, products.product_cost, 0)) as cogs_cents, SUM(sale_details.quantity) as quantity, SUM(" . self::BASE_QTY_SQL . ') as base_quantity')
                ->groupBy('products.id', 'products.product_name', 'products.product_unit')
                ->get()
                ->map(function ($row) {
                    $revenue = $this->cents($row->revenue_cents);
                    $profit = round($revenue - $this->cents($row->cogs_cents), 2);

                    return [
                        'product_id' => (int) $row->product_id,
                        'product_name' => (string) $row->product_name,
                        'unit' => (string) $row->unit,
                        'revenue' => $revenue,
                        'profit' => $profit,
                        'quantity' => round((float) $row->quantity, 3),
                        'base_quantity' => round((float) $row->base_quantity, 3),
                    ];
                })
                ->sortByDesc(fn ($row) => $row[$metric])
                ->take($limit)
                ->values();

            return [
                'metric' => $metric,
                'labels' => $rows->pluck('product_name')->all(),
                'datasets' => [
                    ['label' => $metric === 'revenue' ? 'Sales' : ucfirst($metric), 'data' => $rows->pluck($metric)->all()],
                ],
                'rows' => $rows->all(),
                'value_format' => $metric === 'quantity' ? 'number' : 'currency',
            ];
        });
    }

    /**
     * Products with no completed sale in the 30 days ending at range end.
     * Never-sold products are included once they are older than 30 days.
     *
     * @return array<string, mixed>
     */
    public function slowProducts(array $range, int $limit = 15): array
    {
        $limit = max(1, min(20, $limit));

        return $this->remember('slow_products', $range, ['limit' => $limit], function () use ($range, $limit) {
            $end = CarbonImmutable::parse($range['end_date'])->startOfDay();
            $windowStart = $end->subDays(29);

            $lastSales = $this->applySaleChannel(DB::table('sale_details')
                ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
                ->whereNull('sales.deleted_at')
                ->where('sales.status', 'Completed'), $range)
                ->whereNotNull('sale_details.product_id')
                ->selectRaw('sale_details.product_id, MAX(sales.date) as last_sale_date')
                ->groupBy('sale_details.product_id')
                ->pluck('last_sale_date', 'product_id');

            $products = DB::table('products')
                ->whereNull('deleted_at')
                ->select('id', 'product_name', 'product_unit', 'product_quantity', 'product_cost', 'created_at')
                ->get();
            $unitCosts = $this->inventoryUnitCosts($products->pluck('id')->all());

            $rows = $products
                ->filter(function ($product) use ($lastSales, $windowStart, $end) {
                    $rawLastSale = $lastSales->get($product->id);
                    $lastSale = $rawLastSale ? CarbonImmutable::parse(substr((string) $rawLastSale, 0, 10)) : null;

                    if ($lastSale && $lastSale->greaterThanOrEqualTo($windowStart) && $lastSale->lessThanOrEqualTo($end)) {
                        return false;
                    }

                    if (!$lastSale) {
                        $created = $product->created_at ? CarbonImmutable::parse($product->created_at) : null;
                        if ($created && $created->greaterThan($windowStart)) {
                            return false;
                        }
                    }

                    return true;
                })
                ->map(function ($product) use ($lastSales, $end, $unitCosts) {
                    $rawLastSale = $lastSales->get($product->id);
                    $lastSaleDate = $rawLastSale ? CarbonImmutable::parse(substr((string) $rawLastSale, 0, 10)) : null;
                    $quantity = round((float) $product->product_quantity, 3);
                    $unitCost = (float) ($unitCosts[$product->id] ?? $this->cents($product->product_cost));
                    $stockValue = round($quantity * $unitCost, 2);
                    $name = (string) ($product->product_name ?: 'Product');

                    return [
                        'id' => (int) $product->id,
                        'name' => $name,
                        'product_name' => $name,
                        'unit' => (string) ($product->product_unit ?: 'unit'),
                        'stock_quantity' => $quantity,
                        'quantity' => $quantity,
                        'stock_value' => $stockValue,
                        'last_sale_date' => $lastSaleDate?->toDateString(),
                        'days_since_last_sale' => $lastSaleDate ? max(0, (int) $lastSaleDate->diffInDays($end)) : null,
                    ];
                })
                ->sortByDesc(fn ($row) => [$row['stock_value'], $row['days_since_last_sale'] ?? PHP_INT_MAX])
                ->take($limit)
                ->values();

            return [
                'metric' => 'quantity',
                'labels' => $rows->pluck('product_name')->all(),
                'datasets' => [
                    ['label' => 'Stock on hand', 'data' => $rows->pluck('stock_quantity')->all()],
                ],
                'rows' => $rows->all(),
                'value_format' => 'number',
            ];
        });
    }

    /**
     * Active products at or below their stock alert level.
     *
     * @return array<int, array<string, mixed>>
     */
    public function lowStockItems(int $limit = 10): array
    {
        $limit = max(1, min(100, $limit));

        $products = DB::table('products')
            ->whereNull('deleted_at')
            ->whereColumn('product_quantity', '<=', 'product_stock_alert')
            ->select('id', 'product_name', 'product_unit', 'product_quantity', 'product_stock_alert', 'product_cost')
            ->orderBy('product_quantity')
            ->limit($limit)
            ->get();
        $unitCosts = $this->inventoryUnitCosts($products->pluck('id')->all());

        return $products
            ->map(function ($row) use ($unitCosts) {
                $quantity = round((float) $row->product_quantity, 3);
                $unitCost = (float) ($unitCosts[$row->id] ?? $this->cents($row->product_cost));
                $stockValue = round($quantity * $unitCost, 2);
                $name = (string) ($row->product_name ?: 'Product');

                return [
                    'id' => (int) $row->id,
                    'name' => $name,
                    'product_name' => $name,
                    'unit' => (string) ($row->product_unit ?: 'unit'),
                    'quantity' => $quantity,
                    'stock_quantity' => $quantity,
                    'alert_quantity' => round((float) $row->product_stock_alert, 3),
                    'stock_value' => $stockValue,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Voids, returns, adjustments and discount exceptions.
     *
     * @return array<string, mixed>
     */
    public function exceptions(array $range): array
    {
        return $this->remember('exceptions', $range, [], function () use ($range) {
            $dateRange = [$range['start_date'], $range['end_date']];

            $voids = $this->applySaleChannel(DB::table('sales')
                ->whereNull('deleted_at')
                ->where('status', 'Void')
                ->whereBetween('date', $dateRange), $range)
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(total_amount), 0) as amount_cents')
                ->first();

            $saleReturns = $this->applySaleReturnChannel(DB::table('sale_returns')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->whereBetween('date', $dateRange), $range)
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(total_amount), 0) as amount_cents')
                ->first();

            $purchaseReturnRow = DB::table('purchase_returns')
                ->whereNull('deleted_at')
                ->whereIn('status', ['Shipped', 'Completed'])
                ->whereBetween('date', $dateRange)
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(total_amount), 0) as amount_cents')
                ->first();
            $shareState = $this->channelShareState($dateRange, (string) ($range['channel'] ?? 'all'));
            $purchaseReturnCount = $this->allocateSharedCount((int) ($purchaseReturnRow->count ?? 0), $shareState);
            $purchaseReturnAmount = $this->allocateSharedCents((float) ($purchaseReturnRow->amount_cents ?? 0), $shareState);

            $adjustmentCount = (int) DB::table('adjustments')
                ->whereNull('deleted_at')
                ->whereBetween('date', $dateRange)
                ->count();

            $adjusted = DB::table('adjusted_products')
                ->join('adjustments', 'adjustments.id', '=', 'adjusted_products.adjustment_id')
                ->whereNull('adjustments.deleted_at')
                ->whereBetween('adjustments.date', $dateRange)
                ->selectRaw("SUM(CASE WHEN adjusted_products.type = 'add' THEN (CASE WHEN adjusted_products.base_quantity > 0 THEN adjusted_products.base_quantity ELSE adjusted_products.quantity END) ELSE 0 END) as added_units, SUM(CASE WHEN adjusted_products.type = 'sub' THEN (CASE WHEN adjusted_products.base_quantity > 0 THEN adjusted_products.base_quantity ELSE adjusted_products.quantity END) ELSE 0 END) as removed_units, SUM(CASE WHEN adjusted_products.base_quantity > 0 THEN adjusted_products.base_quantity ELSE adjusted_products.quantity END) as total_units")
                ->first();

            $orderDiscountCents = (float) $this->applySaleChannel(DB::table('sales')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->whereBetween('date', $dateRange), $range)
                ->sum('discount_amount');

            $lineDiscountCents = (float) $this->applySaleChannel(DB::table('sale_details')
                ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
                ->whereNull('sales.deleted_at')
                ->where('sales.status', 'Completed')
                ->whereBetween('sales.date', $dateRange), $range)
                ->sum('sale_details.product_discount_amount');

            $discountedSaleCount = (int) $this->applySaleChannel(DB::table('sales')
                ->whereNull('sales.deleted_at')
                ->where('sales.status', 'Completed')
                ->whereBetween('sales.date', $dateRange), $range)
                ->where(function ($query) {
                    $query->where('sales.discount_amount', '>', 0)
                        ->orWhereExists(function ($subQuery) {
                            $subQuery->select(DB::raw(1))
                                ->from('sale_details')
                                ->whereColumn('sale_details.sale_id', 'sales.id')
                                ->where('sale_details.product_discount_amount', '>', 0);
                        });
                })
                ->count();

            $added = round((float) ($adjusted->added_units ?? 0), 3);
            $removed = round((float) ($adjusted->removed_units ?? 0), 3);
            $totalUnits = round((float) ($adjusted->total_units ?? 0), 3);

            return [
                'voids' => [
                    'count' => (int) ($voids->count ?? 0),
                    'amount' => $this->cents($voids->amount_cents ?? 0),
                ],
                'sale_returns' => [
                    'count' => (int) ($saleReturns->count ?? 0),
                    'amount' => $this->cents($saleReturns->amount_cents ?? 0),
                ],
                'purchase_returns' => [
                    'count' => $purchaseReturnCount,
                    'amount' => $this->cents($purchaseReturnAmount),
                ],
                'adjustments' => [
                    'count' => $adjustmentCount,
                    'added_units' => $added,
                    'removed_units' => $removed,
                    'units' => $totalUnits,
                    'net_units' => round($added - $removed, 3),
                ],
                'discounts' => [
                    'order_amount' => $this->cents($orderDiscountCents),
                    'line_amount' => $this->cents($lineDiscountCents),
                    'total_amount' => round($this->cents($orderDiscountCents + $lineDiscountCents), 2),
                    'discounted_sale_count' => $discountedSaleCount,
                ],
            ];
        });
    }

    /**
     * Cash in/out and completed sales/purchases/expenses comparison.
     *
     * @return array<string, mixed>
     */
    public function cashSummary(array $range): array
    {
        return $this->remember('cash_summary', $range, [], function () use ($range) {
            $dateRange = [$range['start_date'], $range['end_date']];

            $shareState = $this->channelShareState($dateRange, (string) ($range['channel'] ?? 'all'));

            $salePaymentQuery = DB::table('sale_payments')
                ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
                ->whereNull('sale_payments.deleted_at')
                ->whereNull('sales.deleted_at')
                ->whereBetween('sale_payments.date', $dateRange);
            $salePayments = (float) $this->applySaleChannel($salePaymentQuery, $range)->sum('sale_payments.amount');
            $purchaseReturnPaymentQuery = DB::table('purchase_return_payments')
                ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_payments.purchase_return_id')
                ->whereNull('purchase_return_payments.deleted_at')
                ->whereNull('purchase_returns.deleted_at')
                ->whereBetween('purchase_return_payments.date', $dateRange);
            $purchaseReturnPayments = $this->allocateSharedCents((float) $purchaseReturnPaymentQuery->sum('purchase_return_payments.amount'), $shareState);
            $purchasePaymentQuery = DB::table('purchase_payments')
                ->join('purchases', 'purchases.id', '=', 'purchase_payments.purchase_id')
                ->whereNull('purchase_payments.deleted_at')
                ->whereNull('purchases.deleted_at')
                ->whereBetween('purchase_payments.date', $dateRange);
            $purchasePayments = $this->allocateSharedCents((float) $purchasePaymentQuery->sum('purchase_payments.amount'), $shareState);
            $saleReturnPaymentQuery = DB::table('sale_return_payments')
                ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_payments.sale_return_id')
                ->whereNull('sale_return_payments.deleted_at')
                ->whereNull('sale_returns.deleted_at')
                ->whereBetween('sale_return_payments.date', $dateRange);
            $saleReturnPayments = (float) $this->applySaleReturnChannel($saleReturnPaymentQuery, $range)->sum('sale_return_payments.amount');
            $expenses = $this->allocateSharedCents((float) DB::table('expenses')->whereNull('deleted_at')->whereBetween('date', $dateRange)->sum('amount'), $shareState);

            $cashInCents = $salePayments + $purchaseReturnPayments;
            $cashOutCents = $purchasePayments + $saleReturnPayments + $expenses;

            $salesCents = (float) $this->applySaleChannel(DB::table('sales')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->whereBetween('date', $dateRange), $range)
                ->sum('total_amount');
            $purchasesCents = $this->allocateSharedCents((float) DB::table('purchases')
                ->whereNull('deleted_at')
                ->where('status', 'Completed')
                ->whereBetween('date', $dateRange)
                ->sum('total_amount'), $shareState);
            $purchaseReturnTotalCents = $this->allocateSharedCents((float) DB::table('purchase_returns')
                ->whereNull('deleted_at')
                ->whereIn('status', ['Shipped', 'Completed'])
                ->whereBetween('date', $dateRange)
                ->sum('total_amount'), $shareState);

            return [
                'cash_in' => $this->cents($cashInCents),
                'cash_out' => $this->cents($cashOutCents),
                'net_cash' => round($this->cents($cashInCents) - $this->cents($cashOutCents), 2),
                'sales' => $this->cents($salesCents),
                'purchases' => $this->cents($purchasesCents),
                'gross_purchases' => $this->cents($purchasesCents),
                'net_purchases' => $this->cents($purchasesCents - $purchaseReturnTotalCents),
                'expenses' => $this->cents($expenses),
                'components' => [
                    'sale_payments' => $this->cents($salePayments),
                    'purchase_return_payments' => $this->cents($purchaseReturnPayments),
                    'purchase_payments' => $this->cents($purchasePayments),
                    'sale_return_payments' => $this->cents($saleReturnPayments),
                    'expenses' => $this->cents($expenses),
                ],
            ];
        });
    }

    /**
     * Profit/Loss report totals used by the Livewire report.
     *
     * @return array<string, mixed>
     */
    public function profitLossSummary(array $range): array
    {
        return $this->remember('profit_loss_summary', $range, [], function () use ($range) {
            $dateRange = [$range['start_date'], $range['end_date']];
            $totals = $this->periodTotals($range['start_date'], $range['end_date'], $range);
            $cash = $this->cashSummary($range);

            $shareState = $this->channelShareState($dateRange, (string) ($range['channel'] ?? 'all'));
            $salesCount = (int) $this->applySaleChannel(DB::table('sales')->whereNull('deleted_at')->where('status', 'Completed')->whereBetween('date', $dateRange), $range)->count();
            $purchasesCount = $this->allocateSharedCount((int) DB::table('purchases')->whereNull('deleted_at')->where('status', 'Completed')->whereBetween('date', $dateRange)->count(), $shareState);
            $saleReturnsCount = (int) $this->applySaleReturnChannel(DB::table('sale_returns')->whereNull('deleted_at')->where('status', 'Completed')->whereBetween('date', $dateRange), $range)->count();
            $purchaseReturnsCount = $this->allocateSharedCount((int) DB::table('purchase_returns')->whereNull('deleted_at')->whereIn('status', ['Shipped', 'Completed'])->whereBetween('date', $dateRange)->count(), $shareState);

            return [
                'range' => $this->rangeForResponse($range),
                'total_sales' => $salesCount,
                'sales_amount' => $totals['sales'],
                'total_purchases' => $purchasesCount,
                'purchases_amount' => $totals['net_purchases'] ?? $totals['purchases'],
                'gross_purchases_amount' => $totals['gross_purchases'] ?? $totals['purchases'],
                'net_purchases_amount' => $totals['net_purchases'] ?? $totals['purchases'],
                'total_sale_returns' => $saleReturnsCount,
                'sale_returns_amount' => $totals['sale_returns'],
                'total_purchase_returns' => $purchaseReturnsCount,
                'purchase_returns_amount' => $totals['purchase_returns'],
                'expenses_amount' => $totals['expenses'],
                'revenue_amount' => $totals['revenue'],
                'cogs_amount' => $totals['cogs'],
                'gross_profit_amount' => $totals['gross_profit'],
                'net_profit_amount' => $totals['net_profit'],
                'profit_amount' => $totals['net_profit'],
                'transactions_count' => $totals['transactions'],
                'average_basket' => $totals['average_basket'],
                'payments_received_amount' => $cash['cash_in'],
                'payments_sent_amount' => $cash['cash_out'],
                'payments_net_amount' => $cash['net_cash'],
                'cash_summary' => $cash,
                'kpis' => $this->kpis($range),
            ];
        });
    }

    /**
     * Full dashboard/report payload.
     *
     * @param  array{group_by?: string, metric?: string}  $options
     * @return array<string, mixed>
     */
    public function overview(array $range, array $options = []): array
    {
        $groupBy = (string) ($options['group_by'] ?? 'auto');
        $metric = (string) ($options['metric'] ?? 'revenue');
        $metric = in_array($metric, ['revenue', 'profit', 'quantity'], true) ? $metric : 'revenue';

        return $this->remember('overview', $range, ['group_by' => $groupBy, 'metric' => $metric], function () use ($range, $groupBy, $metric) {
            $timeseries = $this->salesProfitTrend($range, $groupBy);
            $payments = $this->paymentMix($range);
            $peak = $this->peakHours($range);
            $top = $this->topProducts($range, $metric, 10);
            $slow = $this->slowProducts($range, 15);
            $exceptions = $this->exceptions($range);
            $cash = $this->cashSummary($range);
            $lowStock = $this->lowStockItems(10);

            return [
                'range' => $this->rangeForResponse($range),
                'kpis' => $this->kpis($range),
                'timeseries' => $timeseries,
                'breakdown' => $this->breakdown($range),
                'payments' => $payments,
                'peak' => $peak,
                'products' => [
                    'metric' => $metric,
                    'top' => $top,
                    'slow' => $slow['rows'],
                    'slow_chart' => $slow,
                ],
                'low_stock_items' => $lowStock,
                'exceptions' => $exceptions,
                'cash_summary' => $cash,
                'meta' => [
                    'generated_at' => now()->toIso8601String(),
                    'metric' => $metric,
                    'group_by' => $timeseries['group_by'] ?? $groupBy,
                    'cache_minutes' => self::CACHE_MINUTES,
                ],
            ];
        });
    }

    /**
     * @return array<string, float|int>
     */
    private function periodTotals(string $startDate, string $endDate, array $range = []): array
    {
        $dateRange = [$startDate, $endDate];

        $shareState = $this->channelShareState($dateRange, (string) ($range['channel'] ?? 'all'));

        $salesCents = (float) $this->applySaleChannel(DB::table('sales')->whereNull('deleted_at')->where('status', 'Completed')->whereBetween('date', $dateRange), $range)->sum('total_amount');
        $saleReturnCents = (float) $this->applySaleReturnChannel(DB::table('sale_returns')->whereNull('deleted_at')->where('status', 'Completed')->whereBetween('date', $dateRange), $range)->sum('total_amount');
        $purchasesCents = $this->allocateSharedCents((float) DB::table('purchases')->whereNull('deleted_at')->where('status', 'Completed')->whereBetween('date', $dateRange)->sum('total_amount'), $shareState);
        $purchaseReturnCents = $this->allocateSharedCents((float) DB::table('purchase_returns')->whereNull('deleted_at')->whereIn('status', ['Shipped', 'Completed'])->whereBetween('date', $dateRange)->sum('total_amount'), $shareState);
        $expensesCents = $this->allocateSharedCents((float) DB::table('expenses')->whereNull('deleted_at')->whereBetween('date', $dateRange)->sum('amount'), $shareState);
        $transactions = (int) $this->applySaleChannel(DB::table('sales')->whereNull('deleted_at')->where('status', 'Completed')->whereBetween('date', $dateRange), $range)->count();

        $grossCogsCents = (float) $this->applySaleChannel(DB::table('sale_details')
            ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_details.product_id')
            ->whereNull('sales.deleted_at')
            ->where('sales.status', 'Completed')
            ->whereBetween('sales.date', $dateRange), $range)
            ->selectRaw('COALESCE(SUM(' . self::BASE_QTY_SQL . ' * COALESCE(sale_details.unit_cost, products.product_cost, 0)), 0) as total')
            ->value('total');
        $cogsCents = $grossCogsCents - $this->completedSaleReturnCogsTotal($dateRange, $range);
        $netPurchasesCents = $purchasesCents - $purchaseReturnCents;

        $revenueCents = $salesCents - $saleReturnCents;
        $grossCents = $revenueCents - $cogsCents;
        $netCents = $grossCents - $expensesCents;
        $revenue = $this->cents($revenueCents);

        return [
            'sales' => $this->cents($salesCents),
            'sale_returns' => $this->cents($saleReturnCents),
            'revenue' => $revenue,
            'cogs' => $this->cents($cogsCents),
            'gross_profit' => $this->cents($grossCents),
            'expenses' => $this->cents($expensesCents),
            'net_profit' => $this->cents($netCents),
            'transactions' => $transactions,
            'average_basket' => $transactions > 0 ? round($revenue / $transactions, 2) : 0.0,
            'purchases' => $this->cents($netPurchasesCents),
            'gross_purchases' => $this->cents($purchasesCents),
            'net_purchases' => $this->cents($netPurchasesCents),
            'purchase_returns' => $this->cents($purchaseReturnCents),
        ];
    }

    private function netCogsQtySql(): string
    {
        return '(' . self::BASE_QTY_SQL . " - COALESCE((SELECT SUM(CASE WHEN srd.base_quantity > 0 THEN srd.base_quantity ELSE srd.quantity END) FROM sale_return_details srd INNER JOIN sale_returns sr ON sr.id = srd.sale_return_id WHERE srd.sale_detail_id = sale_details.id AND sr.deleted_at IS NULL AND sr.status = 'Completed'), 0))";
    }

    private function completedSaleReturnCogsQuery(array $dateRange, array $range)
    {
        $query = DB::table('sale_return_details')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_details.sale_return_id')
            ->leftJoin('sale_details as linked_sale_details', 'linked_sale_details.id', '=', 'sale_return_details.sale_detail_id')
            ->leftJoin('products as return_products', function ($join) {
                $join->on('return_products.id', '=', DB::raw('COALESCE(sale_return_details.product_id, linked_sale_details.product_id)'));
            })
            ->whereNull('sale_returns.deleted_at')
            ->where('sale_returns.status', 'Completed')
            ->whereBetween('sale_returns.date', $dateRange);

        return $this->applySaleReturnChannel(
            $query,
            $range,
            'COALESCE(sale_returns.sale_id, linked_sale_details.sale_id)'
        );
    }

    private function completedSaleReturnCogsTotal(array $dateRange, array $range): float
    {
        $expression = self::RETURN_QTY_SQL . ' * COALESCE(sale_return_details.unit_cost, linked_sale_details.unit_cost, return_products.product_cost, 0)';

        return (float) $this->completedSaleReturnCogsQuery($dateRange, $range)
            ->selectRaw('COALESCE(SUM(' . $expression . '), 0) as total')
            ->value('total');
    }

    private function completedSaleReturnCogsByDate(array $dateRange, array $range)
    {
        $expression = self::RETURN_QTY_SQL . ' * COALESCE(sale_return_details.unit_cost, linked_sale_details.unit_cost, return_products.product_cost, 0)';

        return $this->completedSaleReturnCogsQuery($dateRange, $range)
            ->selectRaw('sale_returns.date as bucket, COALESCE(SUM(' . $expression . '), 0) as value')
            ->groupBy('sale_returns.date')
            ->pluck('value', 'bucket');
    }

    /**
     * Weighted-average purchase cost per base unit, net of purchase returns.
     *
     * @param  array<int, int|string>  $productIds
     * @return array<int, float>
     */
    private function inventoryUnitCosts(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids === []) {
            return [];
        }

        $defaults = DB::table('products')
            ->whereIn('id', $ids)
            ->pluck('product_cost', 'id')
            ->mapWithKeys(fn ($value, $id) => [(int) $id => (float) $value / 100])
            ->all();

        // Cost basis comes from opening stock and purchase receipts only.
        // Sale and adjustment outflows change quantity, not the purchase unit cost.
        $ledger = DB::table('stock_movements')
            ->whereIn('product_id', $ids)
            ->whereIn('source_type', ['opening', 'purchase', 'purchase_return'])
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(base_quantity_delta) as quantity, SUM(base_quantity_delta * COALESCE(unit_cost, 0)) as value')
            ->get()
            ->keyBy('product_id');

        $result = [];
        $missingIds = [];
        foreach ($ids as $id) {
            $ledgerRow = $ledger->get($id);
            if ($ledgerRow && (float) $ledgerRow->quantity > 0.0001) {
                $result[$id] = (float) $ledgerRow->value / (float) $ledgerRow->quantity;
            } else {
                $missingIds[] = $id;
            }
        }

        if ($missingIds === []) {
            return $result;
        }

        $values = [];
        $quantities = [];

        $purchases = DB::table('purchase_details')
            ->join('purchases', 'purchases.id', '=', 'purchase_details.purchase_id')
            ->leftJoin('products', 'products.id', '=', 'purchase_details.product_id')
            ->whereNull('purchases.deleted_at')
            ->where('purchases.status', 'Completed')
            ->whereIn('purchase_details.product_id', $missingIds)
            ->select('purchase_details.*', 'products.product_cost as fallback_product_cost')
            ->get();

        foreach ($purchases as $row) {
            $productId = (int) $row->product_id;
            $quantity = (float) ($row->quantity ?? 0);
            $baseQuantity = (float) ($row->base_quantity ?? 0);
            if ($baseQuantity <= 0) {
                $baseQuantity = $quantity;
            }
            if ($baseQuantity <= 0) {
                continue;
            }

            if ($row->unit_cost !== null) {
                $unitCost = (float) $row->unit_cost / 100;
            } elseif ($quantity > 0) {
                $unitCost = ((float) $row->price * $quantity) / $baseQuantity / 100;
            } else {
                $unitCost = (float) ($row->fallback_product_cost ?? 0) / 100;
            }

            $values[$productId] = ($values[$productId] ?? 0.0) + ($baseQuantity * $unitCost);
            $quantities[$productId] = ($quantities[$productId] ?? 0.0) + $baseQuantity;
        }

        $returns = DB::table('purchase_return_details')
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_details.purchase_return_id')
            ->leftJoin('products', 'products.id', '=', 'purchase_return_details.product_id')
            ->whereNull('purchase_returns.deleted_at')
            ->whereIn('purchase_returns.status', ['Shipped', 'Completed'])
            ->whereIn('purchase_return_details.product_id', $missingIds)
            ->select('purchase_return_details.*', 'products.product_cost as fallback_product_cost')
            ->get();

        foreach ($returns as $row) {
            $productId = (int) $row->product_id;
            $quantity = (float) ($row->quantity ?? 0);
            $baseQuantity = (float) ($row->base_quantity ?? 0);
            if ($baseQuantity <= 0) {
                $baseQuantity = $quantity;
            }
            if ($baseQuantity <= 0) {
                continue;
            }

            if ($row->unit_cost !== null) {
                $unitCost = (float) $row->unit_cost / 100;
            } elseif ($quantity > 0) {
                $unitCost = ((float) $row->price * $quantity) / $baseQuantity / 100;
            } else {
                $unitCost = (float) ($row->fallback_product_cost ?? 0) / 100;
            }

            $values[$productId] = ($values[$productId] ?? 0.0) - ($baseQuantity * $unitCost);
            $quantities[$productId] = ($quantities[$productId] ?? 0.0) - $baseQuantity;
        }

        foreach ($missingIds as $id) {
            if (($quantities[$id] ?? 0.0) > 0.0001) {
                $result[$id] = $values[$id] / $quantities[$id];
            } else {
                $result[$id] = (float) ($defaults[$id] ?? 0.0);
            }
        }

        return $result;
    }

    /**
     * @return array{value: float, previous_value: float, delta_percent: float|null, direction: string, delta_available: bool}
     */
    private function kpiEntry(float|int $current, float|int $previous): array
    {
        $current = round((float) $current, 2);
        $previous = round((float) $previous, 2);

        if (abs($previous) < 0.00001) {
            $delta = abs($current) < 0.00001 ? 0.0 : null;
        } else {
            $delta = round((($current - $previous) / abs($previous)) * 100, 1);
        }

        return [
            'value' => $current,
            'previous_value' => $previous,
            'delta_percent' => $delta,
            'direction' => $current > $previous ? 'up' : ($current < $previous ? 'down' : 'flat'),
            'delta_available' => true,
        ];
    }

    private function lowStockCount(): int
    {
        return (int) DB::table('products')
            ->whereNull('deleted_at')
            ->whereColumn('product_quantity', '<=', 'product_stock_alert')
            ->count();
    }

    private function applySaleChannel($query, array $range)
    {
        $channel = Sale::normalizeChannel($range['channel'] ?? 'all');
        if (!in_array($channel, ['b2c', 'b2b'], true)) {
            return $query;
        }

        $b2b = Sale::b2bConditionSql();

        return $channel === 'b2b'
            ? $query->whereRaw($b2b)
            : $query->whereRaw("NOT {$b2b}");
    }

    private function applySaleReturnChannel($query, array $range, string $saleIdExpression = 'sale_returns.sale_id')
    {
        $channel = Sale::normalizeChannel($range['channel'] ?? 'all');
        if (!in_array($channel, ['b2c', 'b2b'], true)) {
            return $query;
        }

        $b2b = "EXISTS (SELECT 1 FROM sales AS channel_sales WHERE channel_sales.id = {$saleIdExpression} AND " . Sale::b2bConditionSql('channel_sales') . ')';

        return $channel === 'b2b'
            ? $query->whereRaw($b2b)
            : $query->whereRaw("NOT {$b2b}");
    }

    /**
     * @return array{channel: string, ratio: float}
     */
    private function channelShareState(array $dateRange, string $channel): array
    {
        $channel = Sale::normalizeChannel($channel);
        if ($channel === 'all') {
            return ['channel' => 'all', 'ratio' => 1.0];
        }

        $row = DB::table('sales')
            ->whereNull('deleted_at')
            ->where('status', 'Completed')
            ->whereBetween('date', $dateRange)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_cents, COALESCE(SUM(CASE WHEN ' . Sale::b2bConditionSql() . ' THEN total_amount ELSE 0 END), 0) as b2b_cents')
            ->first();

        $total = (float) ($row->total_cents ?? 0);
        $b2b = (float) ($row->b2b_cents ?? 0);
        $ratio = $total > 0 ? (($total - $b2b) / $total) : 0.5;

        return ['channel' => $channel, 'ratio' => $ratio];
    }

    private function allocateSharedCents(float $totalCents, array $state): float
    {
        if (($state['channel'] ?? 'all') === 'all' || abs($totalCents) < 0.00001) {
            return $totalCents;
        }

        $b2c = round($totalCents * (float) ($state['ratio'] ?? 0.5));

        return $state['channel'] === 'b2c' ? $b2c : $totalCents - $b2c;
    }

    private function allocateSharedCount(int $total, array $state): int
    {
        if (($state['channel'] ?? 'all') === 'all' || $total === 0) {
            return $total;
        }

        $b2c = (int) round($total * (float) ($state['ratio'] ?? 0.5));

        return $state['channel'] === 'b2c' ? $b2c : $total - $b2c;
    }

    /**
     * Daily gross-sales split used to allocate store-wide costs per trend bucket.
     *
     * @return array<string, array{total: float, b2b: float}>
     */
    private function dailyChannelShares(array $dateRange): array
    {
        $rows = DB::table('sales')
            ->whereNull('deleted_at')
            ->where('status', 'Completed')
            ->whereBetween('date', $dateRange)
            ->selectRaw('date as bucket, SUM(total_amount) as total_cents, SUM(CASE WHEN ' . Sale::b2bConditionSql() . ' THEN total_amount ELSE 0 END) as b2b_cents')
            ->groupBy('date')
            ->get();

        $shares = [];
        foreach ($rows as $row) {
            $key = substr((string) $row->bucket, 0, 10);
            $shares[$key] = [
                'total' => (float) ($row->total_cents ?? 0),
                'b2b' => (float) ($row->b2b_cents ?? 0),
            ];
        }

        return $shares;
    }

    private function allocateSharedForDay(float $totalCents, string $date, array $range, array $shares): float
    {
        $channel = Sale::normalizeChannel($range['channel'] ?? 'all');
        if ($channel === 'all' || abs($totalCents) < 0.00001) {
            return $totalCents;
        }

        $total = (float) ($shares[$date]['total'] ?? 0);
        $b2b = (float) ($shares[$date]['b2b'] ?? 0);
        $ratio = $total > 0 ? (($total - $b2b) / $total) : 0.5;
        $b2c = round($totalCents * $ratio);

        return $channel === 'b2c' ? $b2c : $totalCents - $b2c;
    }

    private function remember(string $key, array $range, array $extra, Closure $callback): array
    {
        $baseKey = 'analytics:' . $key . ':' . sha1((string) json_encode([
            'preset' => $range['preset'] ?? null,
            'label' => $range['label'] ?? null,
            'start' => $range['start_date'] ?? null,
            'end' => $range['end_date'] ?? null,
            'channel' => $range['channel'] ?? 'all',
            'extra' => $extra,
        ]));

        $invalidator = app(CacheInvalidator::class);
        $cacheKey = $invalidator->key($baseKey);
        $invalidator->track($cacheKey);

        return Cache::remember($cacheKey, now()->addMinutes(self::CACHE_MINUTES), $callback);
    }

    private function parseDate(string $value): CarbonImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new InvalidArgumentException('Dates must use YYYY-MM-DD format.');
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            throw new InvalidArgumentException('Invalid date supplied.');
        }

        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Invalid date supplied.');
        }

        return $date;
    }

    private function cents(float|int|string|null $cents): float
    {
        return round(((float) $cents) / 100, 2);
    }
}
