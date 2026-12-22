<?php

namespace Tests\Feature;

use App\Ai\Agents\BusinessAdvisorAgent;
use App\Livewire\Reports\PaymentsReport;
use App\Livewire\Reports\ProfitLossReport;
use App\Livewire\Reports\SalesReport;
use App\Services\Analytics\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Adjustment\Entities\AdjustedProduct;
use Modules\Adjustment\Entities\Adjustment;
use Modules\Expense\Entities\Expense;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class ReportsBackendTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
        config(['ai.insights.enabled' => false]);
        Cache::flush();
    }

    private function makeSale(Product $product, array $overrides = []): Sale
    {
        $quantity = (float) ($overrides['quantity'] ?? 1);
        $baseQuantity = array_key_exists('base_quantity', $overrides) ? $overrides['base_quantity'] : $quantity;
        $subTotal = (int) ($overrides['sub_total'] ?? 10000);
        $date = $overrides['date'] ?? now()->toDateString();

        $sale = Sale::create([
            'date' => $date,
            'reference' => 'TEMP',
            'customer_id' => $overrides['customer_id'] ?? null,
            'customer_name' => $overrides['customer_name'] ?? 'Walk-in',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'discount_amount' => $overrides['discount_amount'] ?? 0,
            'shipping_amount' => 0,
            'paid_amount' => $overrides['paid_amount'] ?? $subTotal,
            'total_amount' => $subTotal,
            'due_amount' => $overrides['due_amount'] ?? 0,
            'status' => $overrides['status'] ?? 'Completed',
            'payment_status' => $overrides['payment_status'] ?? 'Paid',
            'payment_method' => $overrides['payment_method'] ?? 'Cash',
            'note' => $overrides['note'] ?? null,
            'created_by' => 1,
        ]);

        SaleDetails::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => $quantity,
            'unit_short_name' => $overrides['unit_short_name'] ?? 'pc',
            'conversion_factor' => 1,
            'base_quantity' => $baseQuantity,
            'price' => (int) ($overrides['price'] ?? 5000),
            'unit_price' => (int) ($overrides['price'] ?? 5000),
            'wholesale_price' => 0,
            'sub_total' => $subTotal,
            'product_discount_amount' => $overrides['product_discount_amount'] ?? 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
            'product_tax_type' => 'inclusive',
            'is_wholesale' => (bool) ($overrides['is_wholesale'] ?? false),
        ]);

        if (isset($overrides['created_at'])) {
            DB::table('sales')->where('id', $sale->id)->update(['created_at' => $overrides['created_at']]);
        }

        return $sale;
    }

    private function makeSaleReturn(string $date, int $totalCents): SaleReturn
    {
        return SaleReturn::create([
            'date' => $date,
            'reference' => 'TEMP',
            'customer_name' => 'Walk-in',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $totalCents,
            'total_amount' => $totalCents,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => 1,
        ]);
    }

    private function makePurchase(string $date, int $totalCents, string $status = 'Completed'): Purchase
    {
        return Purchase::create([
            'date' => $date,
            'reference' => 'TEMP',
            'supplier_name' => 'Supplier',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $totalCents,
            'total_amount' => $totalCents,
            'due_amount' => 0,
            'status' => $status,
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => 1,
        ]);
    }

    private function makePurchaseReturn(string $date, int $totalCents): PurchaseReturn
    {
        return PurchaseReturn::create([
            'date' => $date,
            'reference' => 'TEMP',
            'supplier_name' => 'Supplier',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $totalCents,
            'total_amount' => $totalCents,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => 1,
        ]);
    }

    private function makeExpense(string $date, float $pesos): Expense
    {
        $category = ExpenseCategory::firstOrCreate(
            ['category_name' => 'Utilities'],
            ['category_description' => 'Test category']
        );

        return Expense::create([
            'category_id' => $category->id,
            'date' => $date,
            'reference' => 'TEMP',
            'details' => 'Electric bill',
            'amount' => $pesos,
            'created_by' => 1,
        ]);
    }

    public function test_kpis_and_profit_loss_math_use_base_quantity_expenses_and_previous_period(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Rice Sack',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 2,
            'product_stock_alert' => 5,
        ]);

        $this->makeSale($product, [
            'date' => '2026-12-05',
            'sub_total' => 10000,
            'quantity' => 2,
            'base_quantity' => 2,
            'unit_short_name' => 'pc',
            'payment_method' => 'Cash',
        ]);
        $this->makeSale($product, [
            'date' => '2026-12-06',
            'sub_total' => 6000,
            'quantity' => 1,
            'base_quantity' => 0.5,
            'unit_short_name' => 'kg',
            'payment_method' => 'GCash',
        ]);
        $this->makeSaleReturn('2026-12-07', 1000);
        $this->makeExpense('2026-12-08', 3);

        // Previous equal-length period (Nov 16 - Nov 30): revenue 50, gross/net profit 10.
        $this->makeSale($product, [
            'date' => '2026-11-20',
            'sub_total' => 5000,
            'quantity' => 1,
            'base_quantity' => 1,
        ]);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-01', '2026-12-15');
        $this->assertSame('2026-11-16', $range['previous_start_date']);
        $this->assertSame('2026-11-30', $range['previous_end_date']);

        $kpis = $service->kpis($range);
        $this->assertEquals(150.0, $kpis['revenue']['value']);
        $this->assertEquals(50.0, $kpis['revenue']['previous_value']);
        $this->assertEquals(200.0, $kpis['revenue']['delta_percent']);
        $this->assertSame('up', $kpis['revenue']['direction']);

        $this->assertEquals(50.0, $kpis['gross_profit']['value']);
        $this->assertEquals(10.0, $kpis['gross_profit']['previous_value']);
        $this->assertEquals(3.0, $kpis['expenses']['value']);
        $this->assertEquals(0.0, $kpis['expenses']['previous_value']);
        $this->assertNull($kpis['expenses']['delta_percent']);
        $this->assertSame('up', $kpis['expenses']['direction']);

        $this->assertEquals(47.0, $kpis['net_profit']['value']);
        $this->assertEquals(10.0, $kpis['net_profit']['previous_value']);
        $this->assertEquals(370.0, $kpis['net_profit']['delta_percent']);

        $this->assertEquals(2, $kpis['transactions']['value']);
        $this->assertEquals(1, $kpis['transactions']['previous_value']);
        $this->assertEquals(75.0, $kpis['average_basket']['value']);
        $this->assertEquals(50.0, $kpis['average_basket']['previous_value']);
        $this->assertEquals(1, $kpis['low_stock_count']['value']);
        $this->assertNull($kpis['low_stock_count']['previous_value']);
        $this->assertNull($kpis['low_stock_count']['delta_percent']);
        $this->assertFalse($kpis['low_stock_count']['delta_available']);

        $summary = $service->profitLossSummary($range);
        $this->assertEquals(160.0, $summary['sales_amount']);
        $this->assertEquals(10.0, $summary['sale_returns_amount']);
        $this->assertEquals(150.0, $summary['revenue_amount']);
        $this->assertEquals(100.0, $summary['cogs_amount']);
        $this->assertEquals(50.0, $summary['gross_profit_amount']);
        $this->assertEquals(3.0, $summary['expenses_amount']);
        $this->assertEquals(47.0, $summary['net_profit_amount']);
        $this->assertEquals(47.0, $summary['profit_amount']);
        $this->assertEquals(2, $summary['transactions_count']);
        $this->assertEquals(75.0, $summary['average_basket']);

        $lowStock = $service->lowStockItems(10);
        $this->assertCount(1, $lowStock);
        $this->assertSame('Rice Sack', $lowStock[0]['name']);
        $this->assertEquals(2.0, $lowStock[0]['quantity']);
        $this->assertEquals(80.0, $lowStock[0]['stock_value']);
    }

    public function test_zero_sales_edge_returns_zero_kpis_without_division_errors(): void
    {
        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2025-01-01', '2025-01-07');
        $kpis = $service->kpis($range);

        $this->assertEquals(0.0, $kpis['revenue']['value']);
        $this->assertEquals(0.0, $kpis['revenue']['previous_value']);
        $this->assertEquals(0.0, $kpis['revenue']['delta_percent']);
        $this->assertSame('flat', $kpis['revenue']['direction']);
        $this->assertEquals(0.0, $kpis['average_basket']['value']);
        $this->assertEquals(0, $kpis['transactions']['value']);
        $this->assertEquals(0.0, $kpis['net_profit']['value']);
    }

    public function test_timeseries_payments_peak_and_breakdowns(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Coffee Pack',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 20,
        ]);

        $saleOne = $this->makeSale($product, [
            'date' => '2026-12-05',
            'sub_total' => 10000,
            'quantity' => 2,
            'base_quantity' => 2,
            'unit_short_name' => 'pc',
            'payment_method' => 'GCash',
            'is_wholesale' => false,
            'created_at' => '2026-12-05 14:30:00',
        ]);
        $this->makeSale($product, [
            'date' => '2026-12-05',
            'sub_total' => 6000,
            'quantity' => 1,
            'base_quantity' => 0.5,
            'unit_short_name' => 'kg',
            'payment_method' => 'Store Credit',
            'is_wholesale' => true,
            'due_amount' => 2000,
            'created_at' => '2026-12-05 14:45:00',
        ]);
        $this->makeSale($product, [
            'date' => '2026-12-06',
            'sub_total' => 3000,
            'quantity' => 1,
            'base_quantity' => 1,
            'payment_method' => 'Bank Transfer',
            'created_at' => '2026-12-06 09:15:00',
        ]);
        $this->makePurchase('2026-12-05', 5000);
        $this->makeExpense('2026-12-05', 2);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-01', '2026-12-15');

        $trend = $service->timeSeries($range, 'daily');
        $this->assertSame('daily', $trend['group_by']);
        $this->assertCount(15, $trend['labels']);
        $this->assertSame(['revenue', 'gross_profit', 'expenses', 'net_profit', 'purchases'], array_column($trend['datasets'], 'key'));
        $this->assertEquals(190.0, $trend['totals']['revenue']);
        $this->assertEquals(50.0, $trend['totals']['purchases']);
        $this->assertEquals(2.0, $trend['totals']['expenses']);
        $this->assertEquals(50.0, $trend['totals']['gross_profit']);
        $this->assertEquals(48.0, $trend['totals']['net_profit']);

        $payments = $service->paymentMix($range);
        $this->assertSame(['Cash', 'GCash', 'Maya', 'GrabPay', 'Store Credit / Utang', 'Other'], array_values(array_intersect(['Cash', 'GCash', 'Maya', 'GrabPay', 'Store Credit / Utang', 'Other'], $payments['labels'])));
        $this->assertCount(6, $payments['labels']);
        $byMethod = collect($payments['methods'])->keyBy('method');
        $this->assertEquals(100.0, $byMethod['GCash']['revenue']);
        $this->assertEquals(60.0, $byMethod['Store Credit / Utang']['revenue']);
        $this->assertEquals(30.0, $byMethod['Other']['revenue']);
        $this->assertEquals(0.0, $byMethod['Maya']['revenue']);
        $this->assertEquals(0.0, $byMethod['GrabPay']['revenue']);
        $this->assertEquals(20.0, $payments['open_credit_balance']);
        $this->assertEquals(20.0, $payments['open_credit']);
        $this->assertSame(1, $payments['open_credit_sales']);
        $this->assertEquals(190.0, array_sum($payments['datasets'][0]['data']));

        $peak = $service->peakHours($range);
        $this->assertCount(24, $peak['labels']);
        $this->assertCount(7, $peak['weekday_labels']);
        $this->assertSame('14:00', $peak['peak_hour']);
        $this->assertEquals(160.0, $peak['peak_hour_revenue']);
        $this->assertEquals(190.0, array_sum($peak['weekday_revenue']));

        $channel = $service->channelBreakdown($range);
        $rows = collect($channel['rows'])->keyBy('bucket');
        $this->assertEquals(130.0, $rows['B2C']['revenue']);
        $this->assertEquals(10.0, $rows['B2C']['profit']);
        $this->assertEquals(3.0, $rows['B2C']['quantity']);
        $this->assertEquals(60.0, $rows['B2B']['revenue']);
        $this->assertEquals(40.0, $rows['B2B']['profit']);
        $this->assertEquals(66.7, $rows['B2B']['margin_percent']);
        $this->assertEquals(0.5, $rows['B2B']['quantity']);
        $this->assertSame(['Revenue', 'Profit', 'Gross Margin %', 'Quantity'], array_column($channel['datasets'], 'label'));

        $units = $service->categoryUnitBreakdown($range, 'unit');
        $this->assertSame(['pc', 'kg'], $units['labels']);
        $unitRows = collect($units['rows'])->keyBy('bucket');
        $this->assertEquals(3.0, $unitRows['pc']['quantity']);
        $this->assertEquals(3.0, $unitRows['pc']['base_quantity']);
        $this->assertEquals(1.0, $unitRows['kg']['quantity']);
        $this->assertEquals(0.5, $unitRows['kg']['base_quantity']);
        $this->assertSame(['Revenue', 'Profit', 'Quantity'], array_column($units['datasets'], 'label'));
    }

    public function test_slow_stock_and_top_products_metric_sorting(): void
    {
        $oldNoSale = $this->createProduct([
            'product_name' => 'Old No Sale',
            'product_cost' => 10,
            'product_price' => 20,
            'product_quantity' => 10,
        ]);
        DB::table('products')->where('id', $oldNoSale->id)->update(['created_at' => '2026-10-01 08:00:00']);

        $newNoSale = $this->createProduct([
            'product_name' => 'New No Sale',
            'product_cost' => 10,
            'product_price' => 20,
            'product_quantity' => 10,
        ]);
        DB::table('products')->where('id', $newNoSale->id)->update(['created_at' => '2026-12-10 08:00:00']);

        $lastSoldOld = $this->createProduct([
            'product_name' => 'Last Sold Old',
            'product_cost' => 10,
            'product_price' => 20,
            'product_quantity' => 5,
        ]);
        DB::table('products')->where('id', $lastSoldOld->id)->update(['created_at' => '2026-09-01 08:00:00']);
        $this->makeSale($lastSoldOld, [
            'date' => '2026-10-01',
            'sub_total' => 4000,
            'quantity' => 2,
            'base_quantity' => 2,
        ]);

        $recentSold = $this->createProduct([
            'product_name' => 'Recent Sold',
            'product_cost' => 40,
            'product_price' => 60,
            'product_quantity' => 20,
        ]);
        $this->makeSale($recentSold, [
            'date' => '2026-12-10',
            'sub_total' => 9000,
            'quantity' => 3,
            'base_quantity' => 1.5,
        ]);

        $highVolume = $this->createProduct([
            'product_name' => 'High Volume',
            'product_cost' => 10,
            'product_price' => 15,
            'product_quantity' => 20,
        ]);
        $this->makeSale($highVolume, [
            'date' => '2026-12-11',
            'sub_total' => 7500,
            'quantity' => 5,
            'base_quantity' => 5,
        ]);

        $lowStock = $this->createProduct([
            'product_name' => 'Low Stock Item',
            'product_cost' => 10,
            'product_price' => 20,
            'product_quantity' => 2,
            'product_stock_alert' => 5,
        ]);
        DB::table('products')->where('id', $lowStock->id)->update(['created_at' => '2026-11-01 08:00:00']);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-01', '2026-12-15');

        $slow = $service->slowProducts($range, 15);
        $slowByName = collect($slow['rows'])->keyBy('name');
        $this->assertArrayHasKey('Old No Sale', $slowByName->all());
        $this->assertArrayHasKey('Last Sold Old', $slowByName->all());
        $this->assertArrayNotHasKey('New No Sale', $slowByName->all());
        $this->assertArrayNotHasKey('Recent Sold', $slowByName->all());
        $this->assertEquals(100.0, $slowByName['Old No Sale']['stock_value']);
        $this->assertNull($slowByName['Old No Sale']['last_sale_date']);
        $this->assertNull($slowByName['Old No Sale']['days_since_last_sale']);
        $this->assertSame('2026-10-01', $slowByName['Last Sold Old']['last_sale_date']);
        $this->assertSame(75, $slowByName['Last Sold Old']['days_since_last_sale']);
        $this->assertEquals(50.0, $slowByName['Last Sold Old']['stock_value']);
        $this->assertContains('Old No Sale', $slow['labels']);

        $topRevenue = $service->topProducts($range, 'revenue', 10);
        $this->assertSame(['Recent Sold', 'High Volume'], $topRevenue['labels']);
        $this->assertEquals(90.0, $topRevenue['rows'][0]['revenue']);
        $this->assertEquals(30.0, $topRevenue['rows'][0]['profit']);
        $this->assertEquals(3.0, $topRevenue['rows'][0]['quantity']);
        $this->assertEquals(1.5, $topRevenue['rows'][0]['base_quantity']);
        $this->assertSame('currency', $topRevenue['value_format']);

        $topProfit = $service->topProducts($range, 'profit', 10);
        $this->assertSame(['Recent Sold', 'High Volume'], $topProfit['labels']);
        $this->assertEquals(30.0, $topProfit['rows'][0]['profit']);
        $this->assertEquals(25.0, $topProfit['rows'][1]['profit']);

        $topQuantity = $service->topProducts($range, 'quantity', 10);
        $this->assertSame(['High Volume', 'Recent Sold'], $topQuantity['labels']);
        $this->assertEquals(5.0, $topQuantity['rows'][0]['quantity']);
        $this->assertEquals(5.0, $topQuantity['rows'][0]['base_quantity']);
        $this->assertSame('number', $topQuantity['value_format']);

        $lowStockItems = $service->lowStockItems(10);
        $this->assertContains('Low Stock Item', array_column($lowStockItems, 'name'));
    }

    public function test_exceptions_and_cash_summary(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Exception Item',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 20,
        ]);

        $completedSale = $this->makeSale($product, [
            'date' => '2026-12-05',
            'sub_total' => 10000,
            'discount_amount' => 500,
            'product_discount_amount' => 200,
            'quantity' => 2,
            'base_quantity' => 2,
        ]);
        $this->makeSale($product, [
            'date' => '2026-12-06',
            'sub_total' => 3000,
            'status' => 'Void',
            'quantity' => 1,
            'base_quantity' => 1,
        ]);
        $saleReturn = $this->makeSaleReturn('2026-12-07', 1000);
        $purchase = $this->makePurchase('2026-12-05', 6000);
        $purchaseReturn = $this->makePurchaseReturn('2026-12-08', 2500);
        $this->makeExpense('2026-12-08', 3);

        DB::table('sale_payments')->insert([
            'sale_id' => $completedSale->id,
            'amount' => 8000,
            'date' => '2026-12-05',
            'reference' => 'PAY-S',
            'payment_method' => 'Cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('purchase_return_payments')->insert([
            'purchase_return_id' => $purchaseReturn->id,
            'amount' => 2500,
            'date' => '2026-12-08',
            'reference' => 'PAY-PR',
            'payment_method' => 'Cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('purchase_payments')->insert([
            'purchase_id' => $purchase->id,
            'amount' => 6000,
            'date' => '2026-12-05',
            'reference' => 'PAY-P',
            'payment_method' => 'Cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sale_return_payments')->insert([
            'sale_return_id' => $saleReturn->id,
            'amount' => 1000,
            'date' => '2026-12-07',
            'reference' => 'PAY-SR',
            'payment_method' => 'Cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $adjustment = Adjustment::create([
            'date' => '2026-12-09',
            'reference' => 'TEMP',
            'note' => 'Stock count',
            'created_by' => 1,
        ]);
        AdjustedProduct::create([
            'adjustment_id' => $adjustment->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'conversion_factor' => 1,
            'base_quantity' => 2,
            'type' => 'add',
        ]);
        AdjustedProduct::create([
            'adjustment_id' => $adjustment->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'conversion_factor' => 1,
            'base_quantity' => 1,
            'type' => 'sub',
        ]);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-01', '2026-12-15');

        $exceptions = $service->exceptions($range);
        $this->assertSame(1, $exceptions['voids']['count']);
        $this->assertEquals(30.0, $exceptions['voids']['amount']);
        $this->assertSame(1, $exceptions['sale_returns']['count']);
        $this->assertEquals(10.0, $exceptions['sale_returns']['amount']);
        $this->assertSame(1, $exceptions['purchase_returns']['count']);
        $this->assertEquals(25.0, $exceptions['purchase_returns']['amount']);
        $this->assertSame(1, $exceptions['adjustments']['count']);
        $this->assertEquals(2.0, $exceptions['adjustments']['added_units']);
        $this->assertEquals(1.0, $exceptions['adjustments']['removed_units']);
        $this->assertEquals(3.0, $exceptions['adjustments']['units']);
        $this->assertEquals(1.0, $exceptions['adjustments']['net_units']);
        $this->assertEquals(5.0, $exceptions['discounts']['order_amount']);
        $this->assertEquals(2.0, $exceptions['discounts']['line_amount']);
        $this->assertEquals(7.0, $exceptions['discounts']['total_amount']);
        $this->assertSame(1, $exceptions['discounts']['discounted_sale_count']);

        $cash = $service->cashSummary($range);
        $this->assertEquals(105.0, $cash['cash_in']);
        $this->assertEquals(73.0, $cash['cash_out']);
        $this->assertEquals(32.0, $cash['net_cash']);
        $this->assertEquals(100.0, $cash['sales']);
        $this->assertEquals(60.0, $cash['purchases']);
        $this->assertEquals(3.0, $cash['expenses']);
        $this->assertEquals(80.0, $cash['components']['sale_payments']);
        $this->assertEquals(25.0, $cash['components']['purchase_return_payments']);
        $this->assertEquals(60.0, $cash['components']['purchase_payments']);
        $this->assertEquals(10.0, $cash['components']['sale_return_payments']);
    }

    public function test_analytics_json_endpoints_return_shapes_and_validate_ranges(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Endpoint Item',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 20,
        ]);
        $this->makeSale($product, [
            'date' => '2026-12-05',
            'sub_total' => 10000,
            'quantity' => 2,
            'base_quantity' => 2,
        ]);
        $this->makeExpense('2026-12-05', 2);

        $query = http_build_query([
            'preset' => 'custom',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
            'metric' => 'profit',
            'group_by' => 'daily',
        ]);

        $this->get(route('analytics.overview') . '?' . $query)
            ->assertOk()
            ->assertJsonStructure([
                'range' => ['preset', 'start_date', 'end_date', 'label', 'previous_start_date', 'previous_end_date', 'days'],
                'kpis' => [
                    'revenue' => ['value', 'previous_value', 'delta_percent', 'direction', 'delta_available'],
                    'gross_profit',
                    'expenses',
                    'net_profit',
                    'transactions',
                    'average_basket',
                    'low_stock_count',
                ],
                'timeseries' => [
                    'group_by',
                    'labels',
                    'datasets' => [['key', 'label', 'data']],
                    'totals' => ['revenue', 'gross_profit', 'expenses', 'net_profit', 'purchases'],
                    'value_format',
                ],
                'breakdown' => ['channel', 'units', 'categories'],
                'payments' => ['labels', 'datasets', 'methods', 'open_credit_balance', 'open_credit_sales'],
                'peak' => ['labels', 'weekday_labels', 'peak_hour', 'peak_day'],
                'products' => ['metric', 'top', 'slow', 'slow_chart'],
                'low_stock_items',
                'exceptions' => ['voids', 'sale_returns', 'purchase_returns', 'adjustments', 'discounts'],
                'cash_summary' => ['cash_in', 'cash_out', 'net_cash', 'sales', 'purchases', 'expenses'],
                'meta',
            ]);

        $this->get(route('analytics.kpis') . '?' . $query)
            ->assertOk()
            ->assertJsonStructure(['range', 'kpis' => ['revenue' => ['value']], 'meta']);

        $this->get(route('analytics.timeseries') . '?' . $query)
            ->assertOk()
            ->assertJsonPath('group_by', 'daily')
            ->assertJsonStructure(['labels', 'datasets', 'totals', 'range', 'meta']);

        $this->get(route('analytics.breakdown') . '?' . $query)
            ->assertOk()
            ->assertJsonStructure(['breakdown' => ['channel', 'units', 'categories'], 'range', 'meta']);

        $this->get(route('analytics.payments') . '?' . $query)
            ->assertOk()
            ->assertJsonStructure(['labels', 'datasets', 'methods', 'open_credit_balance', 'cash_summary', 'range', 'meta']);

        $this->get(route('analytics.peak') . '?' . $query)
            ->assertOk()
            ->assertJsonStructure(['labels', 'datasets', 'weekday_labels', 'weekday_revenue', 'peak_hour', 'peak_day', 'range', 'meta']);

        $this->get(route('analytics.products') . '?' . $query)
            ->assertOk()
            ->assertJsonPath('metric', 'profit')
            ->assertJsonStructure(['metric', 'top', 'slow', 'low_stock_items', 'range', 'meta']);

        $this->get(route('analytics.exceptions') . '?' . $query)
            ->assertOk()
            ->assertJsonStructure(['voids', 'sale_returns', 'purchase_returns', 'adjustments', 'discounts', 'cash_summary', 'range', 'meta']);

        // Same-day range is valid.
        $this->get(route('analytics.overview') . '?preset=custom&start_date=2026-12-05&end_date=2026-12-05')
            ->assertOk();

        // Inverted, oversized, and invalid filter values fail validation.
        $this->get(route('analytics.overview') . '?preset=custom&start_date=2026-12-15&end_date=2026-12-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('end_date');

        $this->get(route('analytics.overview') . '?preset=custom&start_date=2025-01-01&end_date=2026-12-31')
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_range');

        $this->get(route('analytics.kpis') . '?group_by=hourly')
            ->assertStatus(422)
            ->assertJsonValidationErrors('group_by');

        $this->get(route('analytics.products') . '?metric=orders')
            ->assertStatus(422)
            ->assertJsonValidationErrors('metric');
    }

    public function test_insights_fallback_when_disabled_does_not_prompt_ai(): void
    {
        config(['ai.insights.enabled' => false]);
        Cache::flush();
        BusinessAdvisorAgent::fake([json_encode(['summary' => 'Should not be used', 'recommendations' => ['Nope']])]);

        $first = $this->get(route('analytics.insights') . '?report_type=profit_loss&preset=30d');
        $first->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'disabled')
            ->assertJsonPath('enabled', false)
            ->assertJsonPath('cached', false)
            ->assertJsonStructure(['summary', 'recommendations', 'source', 'generated_at', 'range']);
        $this->assertStringNotContainsString('around 00:00', implode(' ', $first->json('recommendations')));

        $this->get(route('analytics.insights') . '?report_type=profit_loss&preset=30d')
            ->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('cached', true);

        $this->postJson(route('analytics.insights.regenerate'), [
            'report_type' => 'profit_loss',
            'preset' => '30d',
        ])->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('cached', false);

        BusinessAdvisorAgent::assertNeverPrompted();
    }

    public function test_insights_fallback_when_enabled_provider_has_no_api_key_does_not_prompt_ai(): void
    {
        config([
            'ai.insights.enabled' => true,
            'ai.insights.provider' => 'gemini',
            'ai.providers.openai.key' => 'test-openai-key',
            'ai.providers.gemini.key' => null,
        ]);
        Cache::flush();
        BusinessAdvisorAgent::fake([json_encode(['summary' => 'Should not be used', 'recommendations' => ['Nope']])]);

        $first = $this->get(route('analytics.insights') . '?report_type=profit_loss&preset=30d');
        $first->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'provider_error')
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('cached', false)
            ->assertJsonStructure(['summary', 'recommendations', 'source', 'generated_at', 'range']);

        $this->postJson(route('analytics.insights.regenerate'), [
            'report_type' => 'profit_loss',
            'preset' => '30d',
        ])->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'provider_error')
            ->assertJsonPath('cached', false);

        BusinessAdvisorAgent::assertNeverPrompted();
    }

    public function test_insights_ai_response_caching_regenerate_privacy_and_failure_fallback(): void
    {
        $customer = Customer::create([
            'customer_name' => 'Private Insights Customer',
            'customer_email' => 'private.insights@example.test',
            'customer_phone' => '+639171119999',
            'city' => 'PrivateCity',
            'country' => 'PH',
            'address' => 'Hidden Street 99',
            'created_by' => 1,
        ]);
        $product = $this->createProduct([
            'product_name' => 'Insight Coffee',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 2,
            'product_stock_alert' => 5,
        ]);
        $this->makeSale($product, [
            'date' => now()->toDateString(),
            'customer_id' => $customer->id,
            'customer_name' => 'Private Insights Customer',
            'note' => 'Private note 09178887777',
            'sub_total' => 10000,
            'quantity' => 2,
            'base_quantity' => 2,
            'payment_method' => 'GCash',
            'due_amount' => 2000,
        ]);

        config([
            'ai.insights.enabled' => true,
            'ai.insights.provider' => 'openai',
            'ai.providers.openai.key' => 'test-openai-key',
        ]);
        Cache::flush();

        $capturedPrompts = [];
        $aiPayload = json_encode([
            'summary' => 'AI summary based on aggregates.',
            'recommendations' => ['Restock Insight Coffee.', 'Follow up on open credit.'],
        ]);
        BusinessAdvisorAgent::fake(function ($prompt) use (&$capturedPrompts, $aiPayload) {
            $capturedPrompts[] = (string) $prompt;

            return $aiPayload;
        });

        $first = $this->get(route('analytics.insights') . '?report_type=sales&preset=30d');
        $first->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false)
            ->assertJsonPath('summary', 'AI summary based on aggregates.')
            ->assertJsonPath('recommendations.0', 'Restock Insight Coffee.');

        $second = $this->get(route('analytics.insights') . '?report_type=sales&preset=30d');
        $second->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', true);

        $this->assertCount(1, $capturedPrompts);
        BusinessAdvisorAgent::assertPromptedTimes(1);

        $prompt = $capturedPrompts[0];
        $this->assertStringContainsString('Aggregated store metrics', $prompt);
        $this->assertStringContainsString('Insight Coffee', $prompt);
        foreach ([
            'Private Insights Customer',
            'private.insights@example.test',
            '+639171119999',
            '09178887777',
            'Hidden Street 99',
            'Private note',
        ] as $pii) {
            $this->assertStringNotContainsString($pii, $prompt);
        }

        $this->postJson(route('analytics.insights.regenerate'), [
            'report_type' => 'sales',
            'preset' => '30d',
        ])->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false);

        $this->assertCount(2, $capturedPrompts);
        BusinessAdvisorAgent::assertPromptedTimes(2);

        Cache::flush();
        BusinessAdvisorAgent::fake(['this is not json']);
        $this->get(route('analytics.insights') . '?report_type=purchases&preset=30d')
            ->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'invalid_output')
            ->assertJsonStructure(['summary', 'recommendations']);

        Cache::flush();
        BusinessAdvisorAgent::fake(function () {
            throw new \RuntimeException('Provider is offline.');
        });
        $this->get(route('analytics.insights') . '?report_type=payments&preset=30d')
            ->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'provider_error')
            ->assertJsonStructure(['summary', 'recommendations']);

        BusinessAdvisorAgent::fake([$aiPayload]);
        $this->get(route('analytics.insights') . '?report_type=payments&preset=30d')
            ->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false);
    }

    public function test_insights_rejects_blank_ai_text_and_retries_after_invalid_output(): void
    {
        config([
            'ai.insights.enabled' => true,
            'ai.insights.provider' => 'openai',
            'ai.providers.openai.key' => 'test-openai-key',
        ]);
        Cache::flush();
        BusinessAdvisorAgent::fake([
            json_encode(['summary' => '   ', 'recommendations' => ['   ']]),
        ]);

        $this->get(route('analytics.insights') . '?report_type=sales&preset=30d')
            ->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('fallback_reason', 'invalid_output')
            ->assertJsonPath('cached', false)
            ->assertJsonStructure(['summary', 'recommendations']);

        BusinessAdvisorAgent::fake([
            json_encode(['summary' => 'Valid summary.', 'recommendations' => ['One action.']]),
        ]);

        $this->get(route('analytics.insights') . '?report_type=sales&preset=30d')
            ->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('cached', false)
            ->assertJsonPath('summary', 'Valid summary.');
    }

    public function test_overview_cache_keeps_preset_metadata_for_same_dates(): void
    {
        Cache::flush();
        $analytics = app(AnalyticsService::class);
        $preset = $analytics->resolveRange('30d');
        $custom = $analytics->resolveRange('custom', $preset['start_date'], $preset['end_date']);

        $first = $analytics->overview($preset);
        $second = $analytics->overview($custom);

        $this->assertSame('30d', $first['range']['preset']);
        $this->assertSame('custom', $second['range']['preset']);
        $this->assertSame($custom['label'], $second['range']['label']);
    }

    public function test_profit_loss_livewire_calculates_net_profit_with_unit_conversion_and_accepts_same_day(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Livewire Rice',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 20,
        ]);
        $this->makeSale($product, [
            'date' => '2026-12-10',
            'sub_total' => 10000,
            'quantity' => 2,
            'base_quantity' => 2,
        ]);
        $this->makeSale($product, [
            'date' => '2026-12-10',
            'sub_total' => 6000,
            'quantity' => 1,
            'base_quantity' => 0.5,
            'unit_short_name' => 'kg',
        ]);
        $this->makeExpense('2026-12-10', 3);

        Livewire::test(ProfitLossReport::class)
            ->set('start_date', '2026-12-10')
            ->set('end_date', '2026-12-10')
            ->call('generateReport')
            ->assertHasNoErrors()
            ->assertSet('total_sales', 2)
            ->assertSet('sales_amount', 160.0)
            ->assertSet('revenue_amount', 160.0)
            ->assertSet('cogs_amount', 100.0)
            ->assertSet('gross_profit_amount', 60.0)
            ->assertSet('expenses_amount', 3.0)
            ->assertSet('net_profit_amount', 57.0)
            ->assertSet('profit_amount', 57.0)
            ->assertSet('transactions_count', 2)
            ->assertSet('average_basket', 80.0)
            ->assertSee('Export CSV');

        Livewire::test(ProfitLossReport::class)
            ->set('start_date', '2026-12-15')
            ->set('end_date', '2026-12-10')
            ->call('generateReport')
            ->assertHasErrors(['start_date', 'end_date']);

        Livewire::test(ProfitLossReport::class)
            ->set('start_date', '2025-01-01')
            ->set('end_date', '2026-12-31')
            ->call('generateReport')
            ->assertHasErrors(['end_date']);
    }

    private function seedReportSaleAndPayments(): Sale
    {
        $product = $this->createProduct([
            'product_name' => 'Report Item',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 20,
        ]);
        $sale = $this->makeSale($product, [
            'date' => '2026-12-10',
            'sub_total' => 10000,
            'quantity' => 2,
            'base_quantity' => 2,
            'payment_method' => 'GCash',
        ]);

        DB::table('sale_payments')->insert([
            [
                'sale_id' => $sale->id,
                'amount' => 10000,
                'date' => '2026-12-10',
                'reference' => 'PAY-GCASH',
                'payment_method' => 'GCash',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'sale_id' => $sale->id,
                'amount' => 1000,
                'date' => '2026-12-10',
                'reference' => 'PAY-CASH',
                'payment_method' => 'Cash',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        return $sale;
    }

    public function test_sales_livewire_report_accepts_same_day_and_lists_sale(): void
    {
        $sale = $this->seedReportSaleAndPayments();
        $reference = $sale->fresh()->reference;

        Livewire::test(SalesReport::class, ['customers' => collect()])
            ->set('start_date', '2026-12-10')
            ->set('end_date', '2026-12-10')
            ->call('generateReport')
            ->assertHasNoErrors()
            ->assertSee($reference);
    }

    public function test_payments_livewire_report_lists_all_methods(): void
    {
        Livewire::test(PaymentsReport::class)
            ->assertSee('GrabPay')
            ->assertSee('Maya')
            ->assertSee('Store Credit');
    }

    public function test_payments_livewire_report_filters_by_method(): void
    {
        $this->seedReportSaleAndPayments();

        Livewire::test(PaymentsReport::class)
            ->set('payments', 'sale')
            ->set('start_date', '2026-12-10')
            ->set('end_date', '2026-12-10')
            ->set('payment_method', 'GCash')
            ->call('generateReport')
            ->assertHasNoErrors()
            ->assertSee('PAY-GCASH')
            ->assertDontSee('PAY-CASH');
    }

    public function test_payments_livewire_report_rejects_invalid_method_and_inverted_range(): void
    {
        Livewire::test(PaymentsReport::class)
            ->set('payments', 'sale')
            ->set('payment_method', 'Bitcoin')
            ->call('generateReport')
            ->assertHasErrors('payment_method');

        Livewire::test(PaymentsReport::class)
            ->set('payments', 'sale')
            ->set('start_date', '2026-12-15')
            ->set('end_date', '2026-12-10')
            ->call('generateReport')
            ->assertHasErrors(['start_date', 'end_date']);
    }
}
