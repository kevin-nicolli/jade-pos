<?php

namespace App\Http\Controllers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Expense\Entities\Expense;
use Modules\Purchase\Entities\Purchase;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\SalesReturn\Entities\SaleReturn;

class DashboardController extends Controller
{
    public function index()
    {
        $sales = Sale::completed()->sum('total_amount');
        $sale_returns = SaleReturn::completed()->sum('total_amount');
        $prev_sales = Sale::completed()->whereMonth('date', date('m', strtotime('-1 months')))
            ->whereYear('date', date('Y', strtotime('-1 months')))->sum('total_amount');
        $prev_sale_returns = SaleReturn::completed()->whereMonth('date', date('m', strtotime('-1 months')))
            ->whereYear('date', date('Y', strtotime('-1 months')))->sum('total_amount');
        $purchase_returns = \Modules\PurchasesReturn\Entities\PurchaseReturn::completed()->sum('total_amount');
        $product_costs = 0;
        $prev_product_costs = 0;

        foreach (Sale::completed()->with('saleDetails')->get() as $sale) {
            foreach ($sale->saleDetails as $saleDetail) {
                if (!is_null($saleDetail->product)) {
                    $product_costs += $saleDetail->product->product_cost * $saleDetail->quantity;
                }
            }
        }

        foreach (Sale::completed()->whereMonth('date', date('m', strtotime('-1 months')))
                     ->whereYear('date', date('Y', strtotime('-1 months')))->with('saleDetails')->get() as $prev_sale) {
            foreach ($prev_sale->saleDetails as $saleDetail) {
                if (!is_null($saleDetail->product)) {
                    $prev_product_costs += $saleDetail->product->product_cost * $saleDetail->quantity;
                }
            }
        }

        $revenue = ($sales - $sale_returns) / 100;
        $prev_revenue = ($prev_sales - $prev_sale_returns) / 100;
        $profit = $revenue - $product_costs;
        $prev_profit = $prev_revenue - $prev_product_costs;

        $top_products = DB::table('sale_details')
            ->join('sales', 'sale_details.sale_id', '=', 'sales.id')
            ->join('products', 'sale_details.product_id', '=', 'products.id')
            ->whereNull('sales.deleted_at')
            ->where('sales.status', 'Completed')
            ->whereMonth('sales.date', date('m'))
            ->whereYear('sales.date', date('Y'))
            ->select([
                'products.id',
                'products.product_name',
                'products.product_unit',
                DB::raw('SUM(sale_details.sub_total) AS total_sales'),
                DB::raw('SUM((sale_details.price - products.product_cost) * sale_details.quantity) AS profit'),
                DB::raw('SUM(sale_details.quantity) AS total_quantity'),
            ])
            ->groupBy('products.id', 'products.product_name', 'products.product_unit')
            ->orderByDesc('profit')
            ->limit(25)
            ->get();

        $top_categories = DB::table('sale_details')
            ->join('sales', 'sale_details.sale_id', '=', 'sales.id')
            ->join('products', 'sale_details.product_id', '=', 'products.id')
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->whereNull('sales.deleted_at')
            ->where('sales.status', 'Completed')
            ->whereMonth('sales.date', date('m'))
            ->whereYear('sales.date', date('Y'))
            ->select([
                'categories.category_name',
                DB::raw('SUM(sale_details.sub_total) AS total_sales'),
                DB::raw('SUM((sale_details.price - products.product_cost) * sale_details.quantity) AS profit'),
            ])
            ->groupBy('categories.category_name')
            ->orderByDesc('profit')
            ->limit(5)
            ->get();

        $lowStockProducts = \Modules\Product\Entities\Product::query()
            ->whereColumn('product_quantity', '<=', 'product_stock_alert')
            ->orderBy('product_quantity')
            ->limit(5)
            ->get();

        $recentSales = Sale::query()
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $heldSalesCount = Sale::query()
            ->where('status', 'On Hold')
            ->count();

        return view('dashboard', [
            'revenue' => $revenue,
            'prev_revenue' => $prev_revenue,
            'sale_returns' => $sale_returns / 100,
            'purchase_returns' => $purchase_returns / 100,
            'profit' => $profit,
            'prev_profit' => $prev_profit,
            'top_products' => $top_products,
            'top_categories' => $top_categories,
            'lowStockProducts' => $lowStockProducts,
            'recentSales' => $recentSales,
            'heldSalesCount' => $heldSalesCount,
        ]);
    }

    public function currentMonthChart()
    {
        abort_if(!request()->ajax(), 404);

        $currentMonthSales = Sale::where('status', 'Completed')->whereMonth('date', date('m'))
                ->whereYear('date', date('Y'))
                ->sum('total_amount') / 100;
        $currentMonthPurchases = Purchase::where('status', 'Completed')->whereMonth('date', date('m'))
                ->whereYear('date', date('Y'))
                ->sum('total_amount') / 100;
        $currentMonthExpenses = Expense::whereMonth('date', date('m'))
                ->whereYear('date', date('Y'))
                ->sum('amount') / 100;

        return response()->json([
            'sales' => $currentMonthSales,
            'purchases' => $currentMonthPurchases,
            'expenses' => $currentMonthExpenses,
        ]);
    }

    public function currentTopProducts()
    {
        abort_if(!request()->ajax(), 404);

        $currentMonthTopProducts = DB::table('sale_details')
            ->join('sales', 'sale_details.sale_id', '=', 'sales.id')
            ->join('products', 'sale_details.product_id', '=', 'products.id')
            ->whereNull('sales.deleted_at')
            ->where('sales.status', 'Completed')
            ->whereMonth('sales.date', date('m'))
            ->whereYear('sales.date', date('Y'))
            ->select([
                'products.id',
                'products.product_name',
                'products.product_unit',
                DB::raw('SUM(sale_details.quantity) AS total_quantity'),
                DB::raw('SUM(sale_details.sub_total) AS total_sales'),
            ])
            ->groupBy('products.id', 'products.product_name', 'products.product_unit')
            ->orderByDesc('total_quantity')
            ->limit(10)
            ->get();

        return response()->json(['data' => $currentMonthTopProducts]);
    }

    public function salesPurchasesChart()
    {
        abort_if(!request()->ajax(), 404);

        $sales = $this->salesChartData();
        $purchases = $this->purchasesChartData();
        $expenses = $this->expensesChartData();

        return response()->json([
            'sales' => $sales->getData(true),
            'purchases' => $purchases->getData(true),
            'expenses' => $expenses->getData(true),
        ]);
    }

    public function salesChartData()
    {
        $dates = $this->dateBuckets(7, 'd-m-y');
        $sales = $this->dailyTotals('sales', 'total_amount', 'Completed', 7);

        return response()->json($this->chartPayload($dates, $sales));
    }

    public function purchasesChartData()
    {
        $dates = $this->dateBuckets(7, 'd-m-y');
        $purchases = $this->dailyTotals('purchases', 'total_amount', 'Completed', 7);

        return response()->json($this->chartPayload($dates, $purchases));
    }

    public function expensesChartData()
    {
        $dates = $this->dateBuckets(6, 'd-m-y');
        $expenses = $this->dailyTotals('expenses', 'amount', null, 6);

        return response()->json($this->chartPayload($dates, $expenses));
    }

    public function paymentChart()
    {
        abort_if(!request()->ajax(), 404);

        $dates = collect();
        foreach (range(-11, 0) as $i) {
            $date = Carbon::now()->addMonths($i)->format('m-Y');
            $dates->put($date, 0);
        }

        $date_range = Carbon::today()->subYear()->toDateString();

        $sale_payments = $this->monthlyTotals('sale_payments', 'amount', $date_range, true);
        $sale_return_payments = $this->monthlyTotals('sale_return_payments', 'amount', $date_range);
        $purchase_payments = $this->monthlyTotals('purchase_payments', 'amount', $date_range);
        $purchase_return_payments = $this->monthlyTotals('purchase_return_payments', 'amount', $date_range);
        $expenses = $this->monthlyTotals('expenses', 'amount', $date_range, true);

        $payment_received = array_merge_numeric_values($sale_payments, $purchase_return_payments);
        $payment_sent = array_merge_numeric_values($purchase_payments, $sale_return_payments, $expenses);

        $dates_received = $dates->merge($payment_received);
        $dates_sent = $dates->merge($payment_sent);

        $received_payments = [];
        $sent_payments = [];
        $months = [];

        foreach ($dates_received as $key => $value) {
            $received_payments[] = $value;
            $months[] = $key;
        }

        foreach ($dates_sent as $key => $value) {
            $sent_payments[] = $value;
        }

        return response()->json([
            'payment_sent' => $sent_payments,
            'payment_received' => $received_payments,
            'months' => $months,
        ]);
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
