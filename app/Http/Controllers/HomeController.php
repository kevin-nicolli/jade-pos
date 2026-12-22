<?php

namespace App\Http\Controllers;

use App\Services\Analytics\AnalyticsService;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Throwable;

class HomeController extends Controller
{
    public function index()
    {
        $currentHour = (int) date('H');

        if ($currentHour >= 5 && $currentHour < 12) {
            $greeting = 'Good Morning';
        } elseif ($currentHour >= 12 && $currentHour < 18) {
            $greeting = 'Good Afternoon';
        } else {
            $greeting = 'Good Evening';
        }

        $snapshot = null;
        try {
            $analytics = app(AnalyticsService::class);
            $today = $analytics->profitLossSummary($analytics->resolveRange('today', null, null, 'all'));
            $month = $analytics->profitLossSummary($analytics->resolveRange('this_month', null, null, 'all'));

            $snapshot = [
                'today_revenue' => (float) ($today['kpis']['revenue']['value'] ?? 0),
                'today_transactions' => (int) ($today['transactions_count'] ?? 0),
                'today_net_profit' => (float) ($today['kpis']['net_profit']['value'] ?? 0),
                'month_revenue' => (float) ($month['kpis']['revenue']['value'] ?? 0),
                'month_net_profit' => (float) ($month['kpis']['net_profit']['value'] ?? 0),
                'low_stock_count' => Product::query()
                    ->whereColumn('product_quantity', '<=', 'product_stock_alert')
                    ->count(),
                'held_sales_count' => Sale::query()->where('status', 'On Hold')->count(),
            ];
        } catch (Throwable $exception) {
            $snapshot = null;
        }

        $posEnabled = false;
        try {
            $posEnabled = (bool) settings()->enable_pos;
        } catch (Throwable $exception) {
            $posEnabled = false;
        }

        return view('home', [
            'greeting' => $greeting,
            'snapshot' => $snapshot,
            'posEnabled' => $posEnabled,
        ]);
    }
}
