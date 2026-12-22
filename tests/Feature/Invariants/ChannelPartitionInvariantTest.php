<?php

namespace Tests\Feature\Invariants;

use App\Livewire\Reports\PaymentsReport;
use App\Livewire\Reports\PurchasesReport;
use App\Livewire\Reports\SalesReturnReport;
use App\Services\Analytics\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Expense\Entities\Expense;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class ChannelPartitionInvariantTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
        Cache::flush();
    }

    private function makeSale(string $channel, int $totalCents, ?string $date = null): Sale
    {
        return Sale::create([
            'date' => $date ?? CarbonImmutable::today()->toDateString(),
            'reference' => 'TEMP',
            'sale_channel' => $channel,
            'customer_name' => 'Walk-in',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $totalCents,
            'total_amount' => $totalCents,
            'due_amount' => 0,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);
    }

    /**
     * @param  array<int, array{quantity: int, sub_total: int, is_wholesale: bool}>  $lines
     */
    private function makeDetailedSale(Product $product, string $channel, array $lines, string $date, string $customerName): Sale
    {
        $total = array_sum(array_column($lines, 'sub_total'));
        $sale = $this->makeSale($channel, $total, $date);
        $sale->update(['customer_name' => $customerName]);
        $unitCost = (int) DB::table('products')->where('id', $product->id)->value('product_cost');

        foreach ($lines as $line) {
            SaleDetails::create([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'product_name' => $product->product_name,
                'product_code' => $product->product_code,
                'quantity' => $line['quantity'],
                'unit_short_name' => 'pc',
                'conversion_factor' => 1,
                'base_quantity' => $line['quantity'],
                'price' => (int) round($line['sub_total'] / $line['quantity']),
                'unit_price' => (int) round($line['sub_total'] / $line['quantity']),
                'wholesale_price' => 0,
                'sub_total' => $line['sub_total'],
                'product_discount_amount' => 0,
                'product_discount_type' => 'fixed',
                'product_tax_amount' => 0,
                'product_tax_type' => 'inclusive',
                'is_wholesale' => $line['is_wholesale'],
                'unit_cost' => $unitCost,
            ]);
        }

        return $sale;
    }

    private function makeLinkedReturn(Sale $sale, SaleDetails $saleDetail, int $totalCents, string $date): SaleReturn
    {
        $saleReturn = SaleReturn::create([
            'date' => $date,
            'reference' => 'TEMP',
            'sale_id' => $sale->id,
            'customer_name' => $sale->customer_name,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $totalCents,
            'total_amount' => $totalCents,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'return_condition' => 'resellable',
            'restock' => true,
            'created_by' => $this->adminUser()->id,
        ]);

        SaleReturnDetail::create([
            'sale_return_id' => $saleReturn->id,
            'sale_detail_id' => $saleDetail->id,
            'product_id' => $saleDetail->product_id,
            'product_name' => $saleDetail->product_name,
            'product_code' => $saleDetail->product_code,
            'quantity' => 1,
            'unit_short_name' => 'pc',
            'conversion_factor' => 1,
            'base_quantity' => 1,
            'price' => $totalCents,
            'unit_price' => $totalCents,
            'sub_total' => $totalCents,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
            'unit_cost' => (int) DB::table('sale_details')->where('id', $saleDetail->id)->value('unit_cost'),
            'return_condition' => 'resellable',
            'restock' => true,
        ]);

        return $saleReturn;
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
            'created_by' => $this->adminUser()->id,
        ]);
    }

    private function makePurchase(string $date, int $totalCents): Purchase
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
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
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
            'created_by' => $this->adminUser()->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function seedChannelFixture(): array
    {
        $product = $this->createProduct([
            'product_name' => 'Channel Rice',
            'product_cost' => 40,
            'product_price' => 50,
            'product_quantity' => 100,
        ]);
        $today = CarbonImmutable::today()->toDateString();

        // B2C: 100 sales, 20 return -> revenue 80, COGS 80 - 40 = 40.
        $b2cSale = $this->makeDetailedSale($product, 'b2c', [
            ['quantity' => 2, 'sub_total' => 10000, 'is_wholesale' => false],
        ], $today, 'Retail Buyer');

        // Mixed cart on a b2c header: sale-level rule puts the whole sale in B2B.
        $mixedSale = $this->makeDetailedSale($product, 'b2c', [
            ['quantity' => 1, 'sub_total' => 6000, 'is_wholesale' => true],
            ['quantity' => 1, 'sub_total' => 4000, 'is_wholesale' => false],
        ], $today, 'Mixed Buyer');

        // B2B: 150 sales, 10 return -> revenue 240 for B2B including mixed cart.
        $b2bSale = $this->makeDetailedSale($product, 'b2b', [
            ['quantity' => 3, 'sub_total' => 15000, 'is_wholesale' => true],
        ], $today, 'Wholesale Buyer');

        $b2cDetail = SaleDetails::where('sale_id', $b2cSale->id)->firstOrFail();
        $mixedWholesaleDetail = SaleDetails::where('sale_id', $mixedSale->id)->where('is_wholesale', 1)->firstOrFail();
        $b2cReturn = $this->makeLinkedReturn($b2cSale, $b2cDetail, 2000, $today);
        $b2bReturn = $this->makeLinkedReturn($mixedSale, $mixedWholesaleDetail, 1000, $today);

        $this->makeExpense($today, 30.0);
        $purchase = $this->makePurchase($today, 5000);
        $purchaseReturn = $this->makePurchaseReturn($today, 1000);

        DB::table('sale_payments')->insert([
            [
                'sale_id' => $b2cSale->id,
                'amount' => 10000,
                'date' => $today,
                'reference' => 'PAY-B2C',
                'payment_method' => 'Cash',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'sale_id' => $b2bSale->id,
                'amount' => 15000,
                'date' => $today,
                'reference' => 'PAY-B2B',
                'payment_method' => 'Cash',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        return compact(
            'product',
            'today',
            'b2cSale',
            'mixedSale',
            'b2bSale',
            'b2cReturn',
            'b2bReturn',
            'purchase',
            'purchaseReturn'
        );
    }

    public function test_b2c_plus_b2b_equals_all_for_completed_sales_without_returns_or_expenses(): void
    {
        $today = CarbonImmutable::today()->toDateString();
        $this->makeSale('b2c', 10000, $today);
        $this->makeSale('b2b', 25000, $today);

        $service = app(AnalyticsService::class);
        $summaries = [];

        foreach (['all', 'b2c', 'b2b'] as $channel) {
            $range = $service->resolveRange('custom', $today, $today, $channel);
            $summaries[$channel] = $service->profitLossSummary($range);
        }

        foreach (['revenue_amount', 'cogs_amount', 'gross_profit_amount', 'net_profit_amount'] as $key) {
            $this->assertEqualsWithDelta(
                (float) $summaries['all'][$key],
                (float) $summaries['b2c'][$key] + (float) $summaries['b2b'][$key],
                0.0001,
                "B2C + B2B must equal All for {$key}."
            );
        }
    }

    public function test_b2c_plus_b2b_equals_all_with_sale_returns_expenses_and_mixed_wholesale_cart(): void
    {
        $fixture = $this->seedChannelFixture();
        $today = $fixture['today'];
        $service = app(AnalyticsService::class);
        $summaries = [];
        $cashSummaries = [];

        foreach (['all', 'b2c', 'b2b'] as $channel) {
            $range = $service->resolveRange('custom', $today, $today, $channel);
            $summaries[$channel] = $service->profitLossSummary($range);
            $cashSummaries[$channel] = $service->cashSummary($range);
        }

        $keys = [
            'sales_amount',
            'sale_returns_amount',
            'revenue_amount',
            'cogs_amount',
            'gross_profit_amount',
            'expenses_amount',
            'net_profit_amount',
            'purchases_amount',
            'gross_purchases_amount',
            'net_purchases_amount',
            'purchase_returns_amount',
        ];
        foreach ($keys as $key) {
            $this->assertEqualsWithDelta(
                (float) $summaries['all'][$key],
                (float) $summaries['b2c'][$key] + (float) $summaries['b2b'][$key],
                0.0001,
                "B2C + B2B must equal All for {$key}."
            );
        }

        foreach (['cash_in', 'cash_out', 'net_cash'] as $key) {
            $this->assertEqualsWithDelta(
                (float) $cashSummaries['all'][$key],
                (float) $cashSummaries['b2c'][$key] + (float) $cashSummaries['b2b'][$key],
                0.0001,
                "B2C + B2B must equal All for cash summary {$key}."
            );
        }

        // Canonical sale-level rule: the mixed cart belongs entirely to B2B.
        $this->assertEquals(100.0, $summaries['b2c']['sales_amount']);
        $this->assertEquals(250.0, $summaries['b2b']['sales_amount']);
        $this->assertEquals(20.0, $summaries['b2c']['sale_returns_amount']);
        $this->assertEquals(10.0, $summaries['b2b']['sale_returns_amount']);
        $this->assertEquals(40.0, $summaries['b2c']['cogs_amount']);
        $this->assertEquals(160.0, $summaries['b2b']['cogs_amount']);

        $breakdown = $service->channelBreakdown($service->resolveRange('custom', $today, $today));
        $rows = collect($breakdown['rows'])->keyBy('bucket');
        $this->assertEquals(100.0, $rows['B2C']['revenue']);
        $this->assertEquals(250.0, $rows['B2B']['revenue']);

        $category = $service->categoryUnitBreakdown($service->resolveRange('custom', $today, $today, 'b2b'));
        $this->assertEquals(250.0, $category['rows'][0]['revenue']);
    }

    public function test_channel_filters_reach_reports_dashboard_charts_and_ai_ask(): void
    {
        $fixture = $this->seedChannelFixture();
        $today = $fixture['today'];
        $b2bReturn = $fixture['b2bReturn'];
        $b2cReturn = $fixture['b2cReturn'];
        $purchase = $fixture['purchase'];

        Livewire::test(SalesReturnReport::class, ['customers' => collect()])
            ->set('start_date', $today)
            ->set('end_date', $today)
            ->set('channel', 'b2b')
            ->assertSee($b2bReturn->reference)
            ->assertDontSee($b2cReturn->reference);

        Livewire::test(PaymentsReport::class)
            ->set('payments', 'sale')
            ->set('start_date', $today)
            ->set('end_date', $today)
            ->set('channel', 'b2b')
            ->assertSee('PAY-B2B')
            ->assertDontSee('PAY-B2C');

        Livewire::test(PurchasesReport::class, ['suppliers' => collect()])
            ->set('start_date', $today)
            ->set('end_date', $today)
            ->set('channel', 'b2b')
            ->assertSee('Purchases are store-wide')
            ->assertDontSee($purchase->reference);

        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('current-month.chart', ['channel' => 'b2b']))
            ->assertOk()
            ->assertJsonPath('sales', 250);

        $chart = $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('sales-purchases.chart', ['channel' => 'b2b']))
            ->assertOk();
        $salesSeries = $chart->json('sales.data');
        $this->assertEquals(240.0, (float) end($salesSeries));

        config(['ai.insights.enabled' => false]);
        Cache::flush();

        $b2bAsk = $this->postJson(route('analytics.ask'), [
            'question' => 'Profit vs Expenses',
            'date_range' => 'custom',
            'start_date' => $today,
            'end_date' => $today,
            'channel' => 'b2b',
        ])->assertOk()
            ->assertJsonPath('source', 'rule_based')
            ->assertJsonPath('cached', false)
            ->assertJsonPath('range.channel', 'b2b');
        $this->assertEquals(240.0, (float) $b2bAsk->json('chart_spec.datasets.0.data.0'));

        $b2cAsk = $this->postJson(route('analytics.ask'), [
            'question' => 'Profit vs Expenses',
            'date_range' => 'custom',
            'start_date' => $today,
            'end_date' => $today,
            'channel' => 'b2c',
        ])->assertOk()
            ->assertJsonPath('cached', false)
            ->assertJsonPath('range.channel', 'b2c');
        $this->assertEquals(80.0, (float) $b2cAsk->json('chart_spec.datasets.0.data.0'));
    }
}
