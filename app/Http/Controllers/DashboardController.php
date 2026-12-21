<?php

namespace App\Http\Controllers;

use App\Services\Analytics\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $analytics = app(AnalyticsService::class);
        $channel = strtolower((string) $request->query('channel', 'all'));
        if (!in_array($channel, ['all', 'b2c', 'b2b'], true)) {
            $channel = 'all';
        }
        $range = $analytics->resolveRange('this_month', null, null, $channel);
        $summary = $analytics->profitLossSummary($range);
        $kpis = $summary['kpis'];

        $revenue = (float) $kpis['revenue']['value'];
        $prev_revenue = (float) ($kpis['revenue']['previous_value'] ?? 0);
        $profit = (float) $kpis['net_profit']['value'];
        $prev_profit = (float) ($kpis['net_profit']['previous_value'] ?? 0);
        $sale_returns = (float) $summary['sale_returns_amount'];
        $purchase_returns = (float) $summary['purchase_returns_amount'];

        $topProductsData = $analytics->topProducts($range, 'profit', 20);
        $top_products = collect($topProductsData['rows'])->map(fn ($row) => (object) [
            'id' => $row['product_id'],
            'product_name' => $row['product_name'],
            'product_unit' => $row['unit'],
            'total_sales' => round($row['revenue'] * 100, 2),
            'profit' => round($row['profit'] * 100, 2),
            'total_quantity' => $row['quantity'],
        ]);

        $categoryData = $analytics->categoryUnitBreakdown($range, 'category');
        $top_categories = collect($categoryData['rows'])->take(5)->map(fn ($row) => (object) [
            'category_name' => $row['bucket'],
            'total_sales' => round($row['revenue'] * 100, 2),
            'profit' => round($row['profit'] * 100, 2),
        ]);

        $lowStockProducts = Product::query()
            ->whereColumn('product_quantity', '<=', 'product_stock_alert')
            ->orderBy('product_quantity')
            ->limit(5)
            ->get();

        $recentSales = Sale::query()
            ->when($channel !== 'all', fn ($query) => $query->forChannel($channel))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $heldSalesCount = Sale::query()
            ->where('status', 'On Hold')
            ->count();

        return view('dashboard', [
            'channel' => $channel,
            'revenue' => $revenue,
            'prev_revenue' => $prev_revenue,
            'sale_returns' => $sale_returns,
            'purchase_returns' => $purchase_returns,
            'profit' => $profit,
            'prev_profit' => $prev_profit,
            'top_products' => $top_products,
            'top_categories' => $top_categories,
            'lowStockProducts' => $lowStockProducts,
            'recentSales' => $recentSales,
            'heldSalesCount' => $heldSalesCount,
            'pinnedCharts' => collect(session('analytics.pinned_charts', []))
                ->filter(fn ($pin) => is_array($pin) && isset($pin['chart_spec'], $pin['title']))
                ->take(4)
                ->values()
                ->all(),
        ]);
    }

    public function currentMonthChart()
    {
        abort_if(!request()->ajax(), 404);

        $analytics = app(AnalyticsService::class);
        $range = $analytics->resolveRange('this_month', null, null, $this->channelFromRequest());
        $summary = $analytics->profitLossSummary($range);

        return response()->json([
            'sales' => (float) $summary['sales_amount'],
            'purchases' => (float) $summary['gross_purchases_amount'],
            'expenses' => (float) $summary['expenses_amount'],
        ]);
    }

    public function currentTopProducts()
    {
        abort_if(!request()->ajax(), 404);

        $analytics = app(AnalyticsService::class);
        $range = $analytics->resolveRange('this_month', null, null, $this->channelFromRequest());
        $data = $analytics->topProducts($range, 'quantity', 10);

        $rows = collect($data['rows'])->map(fn ($row) => [
            'id' => $row['product_id'],
            'product_name' => $row['product_name'],
            'product_unit' => $row['unit'],
            'total_quantity' => $row['quantity'],
            'total_sales' => round($row['revenue'] * 100, 2),
        ])->values()->all();

        return response()->json(['data' => $rows]);
    }

    public function salesPurchasesChart()
    {
        abort_if(!request()->ajax(), 404);

        $trend = $this->sevenDayTrend();

        return response()->json([
            'sales' => $this->trendPayload($trend, 'revenue'),
            'purchases' => $this->trendPayload($trend, 'purchases'),
            'expenses' => $this->trendPayload($trend, 'expenses'),
        ]);
    }

    public function salesChartData()
    {
        return response()->json($this->trendPayload($this->sevenDayTrend(), 'revenue'));
    }

    public function purchasesChartData()
    {
        return response()->json($this->trendPayload($this->sevenDayTrend(), 'purchases'));
    }

    public function expensesChartData()
    {
        return response()->json($this->trendPayload($this->sevenDayTrend(), 'expenses'));
    }

    public function paymentChart()
    {
        abort_if(!request()->ajax(), 404);

        $analytics = app(AnalyticsService::class);
        $channel = $this->channelFromRequest();
        $receivedPayments = [];
        $sentPayments = [];
        $months = [];

        foreach (range(-11, 0) as $i) {
            $month = Carbon::now()->addMonths($i);
            $months[] = $month->format('m-Y');
            $range = $analytics->resolveRange(
                'custom',
                $month->copy()->startOfMonth()->toDateString(),
                $month->copy()->endOfMonth()->toDateString(),
                $channel
            );
            $cash = $analytics->cashSummary($range);
            $receivedPayments[] = (float) $cash['cash_in'];
            $sentPayments[] = (float) $cash['cash_out'];
        }

        return response()->json([
            'payment_sent' => $sentPayments,
            'payment_received' => $receivedPayments,
            'months' => $months,
        ]);
    }

    private function channelFromRequest(): string
    {
        return Sale::normalizeChannel(request()->query('channel'));
    }

    private function sevenDayTrend(): array
    {
        $analytics = app(AnalyticsService::class);
        $range = $analytics->resolveRange('7d', null, null, $this->channelFromRequest());

        return $analytics->salesProfitTrend($range, 'daily');
    }

    private function trendPayload(array $trend, string $key): array
    {
        $dataset = collect($trend['datasets'] ?? [])->firstWhere('key', $key);

        return [
            'data' => $dataset['data'] ?? [],
            'days' => $trend['labels'] ?? [],
        ];
    }

    private function dateBuckets(int $days, string $format)
    {
        $dates = collect();
        foreach (range(-($days - 1), 0) as $i) {
            $date = Carbon::today()->addDays($i)->format($format);
            $dates->put($date, 0);
        }

        return $dates;
    }

    private function dailyTotals(string $table, string $amountColumn, ?string $status, int $days): array
    {
        $start = Carbon::today()->subDays($days - 1)->toDateString();

        $query = DB::table($table)
            ->whereNull('deleted_at')
            ->where('date', '>=', $start);

        if ($status !== null) {
            $query->where('status', $status);
        }

        $totals = [];
        foreach ($query->get(['date', $amountColumn]) as $row) {
            $key = Carbon::parse($row->date)->format('d-m-y');
            $totals[$key] = ($totals[$key] ?? 0) + (int) $row->{$amountColumn};
        }

        return $totals;
    }

    private function monthlyTotals(string $table, string $amountColumn, string $dateRange, bool $softDeletes = false): array
    {
        $query = DB::table($table)->where('date', '>=', $dateRange);
        if ($softDeletes) {
            $query->whereNull('deleted_at');
        }

        $totals = [];
        foreach ($query->get(['date', $amountColumn]) as $row) {
            $key = Carbon::parse($row->date)->format('m-Y');
            $totals[$key] = ($totals[$key] ?? 0) + ((int) $row->{$amountColumn} / 100);
        }

        return $totals;
    }

    private function chartPayload($dates, array $totals): array
    {
        $merged = $dates->merge($totals);
        $data = [];
        $days = [];

        foreach ($merged as $key => $value) {
            $data[] = $value / 100;
            $days[] = $key;
        }

        return ['data' => $data, 'days' => $days];
    }
}
= $key;
        }

        return ['data' => $data, 'days' => $days];
    }
}
