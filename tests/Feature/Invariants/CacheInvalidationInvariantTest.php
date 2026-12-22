<?php

namespace Tests\Feature\Invariants;

use App\Services\Analytics\AnalyticsAskService;
use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\BusinessInsightsService;
use App\Services\Pos\SyncCacheService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Expense\Entities\Expense;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class CacheInvalidationInvariantTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private const POS_KEYS = [
        SyncCacheService::PRODUCTS_KEY,
        SyncCacheService::UNITS_KEY,
        SyncCacheService::SETTINGS_KEY,
        SyncCacheService::CUSTOMERS_KEY,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'sale_return', 'purchase', 'purchase_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }

        $this->actingAs($this->adminUser());
        config(['ai.insights.enabled' => false]);
        Cache::flush();
    }

    private function salePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'date' => '2026-12-20',
            'reference' => 'SALE-CACHE',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 20,
            'paid_amount' => 20,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ], $overrides);
    }

    private function returnPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->createCustomer()->id,
            'date' => '2026-12-20',
            'reference' => 'SR-CACHE',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
            'return_condition' => 'resellable',
            'restock' => '1',
        ], $overrides);
    }

    private function purchasePayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->createSupplier()->id,
            'date' => '2026-12-20',
            'reference' => 'PUR-CACHE',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 40,
            'paid_amount' => 40,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function purchaseReturnPayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->createSupplier()->id,
            'date' => '2026-12-20',
            'reference' => 'PR-CACHE',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 8,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function warmBusinessCaches(array $range): array
    {
        $analytics = app(AnalyticsService::class);
        $analytics->kpis($range);
        $analytics->cashSummary($range);
        $analytics->profitLossSummary($range);

        $insights = app(BusinessInsightsService::class);
        $insights->summary('sales', [
            'preset' => 'custom',
            'start_date' => $range['start_date'],
            'end_date' => $range['end_date'],
        ]);
        $insightsKey = $insights->cacheKey('sales', $range, 'revenue', 'auto');

        $ask = app(AnalyticsAskService::class);
        $ask->ask('Profit vs Expenses', 'custom', $range['start_date'], $range['end_date']);
        $askKey = $ask->cacheKey('Profit vs Expenses', $range, 'dashboard');

        app(SyncCacheService::class)->warm();

        $this->assertTrue(Cache::has($insightsKey));
        $this->assertTrue(Cache::has($askKey));
        foreach (self::POS_KEYS as $key) {
            $this->assertTrue(Cache::has($key));
        }

        return [
            'insights_key' => $insightsKey,
            'ask_key' => $askKey,
        ];
    }

    private function assertBusinessCachesCleared(array $keys): void
    {
        $this->assertFalse(Cache::has($keys['insights_key']));
        $this->assertFalse(Cache::has($keys['ask_key']));

        foreach (self::POS_KEYS as $key) {
            $this->assertFalse(Cache::has($key), "POS cache key {$key} must be cleared.");
        }
    }

    public function test_sale_and_payment_mutations_clear_analytics_ai_and_pos_cache_keys(): void
    {
        config(['pos.payments.allow_partial' => true]);
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 8,
        ]);
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');

        $keys = $this->warmBusinessCaches($range);

        $this->addCartItem('sale', $product, 2, 10.0);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 20,
            'paid_amount' => 10,
        ]))->assertRedirect(route('sales.index'));

        $this->assertBusinessCachesCleared($keys);

        $analytics = app(AnalyticsService::class);
        $this->assertEquals(20.0, (float) $analytics->profitLossSummary($range)['revenue_amount']);
        $this->assertEquals(10.0, (float) $analytics->cashSummary($range)['components']['sale_payments']);
        $this->assertFalse((bool) app(BusinessInsightsService::class)->summary('sales', [
            'preset' => 'custom',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-20',
        ])['cached']);
        $this->assertFalse((bool) app(AnalyticsAskService::class)->ask(
            'Profit vs Expenses',
            'custom',
            '2026-12-20',
            '2026-12-20'
        )['cached']);

        $sale = Sale::firstOrFail();
        $keys = $this->warmBusinessCaches($range);

        $this->post(route('sale-payments.store'), [
            'date' => '2026-12-20',
            'reference' => 'CACHE-PAY-1',
            'amount' => '10.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ])->assertRedirect(route('sales.index'));

        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(20.0, (float) app(AnalyticsService::class)->cashSummary($range)['components']['sale_payments']);

        $payment = SalePayment::where('reference', 'CACHE-PAY-1')->firstOrFail();
        $keys = $this->warmBusinessCaches($range);
        $payment->update(['amount' => 5]);
        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(15.0, (float) app(AnalyticsService::class)->cashSummary($range)['components']['sale_payments']);

        $keys = $this->warmBusinessCaches($range);
        $payment->fresh()->delete();
        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(10.0, (float) app(AnalyticsService::class)->cashSummary($range)['components']['sale_payments']);
    }

    public function test_sale_return_mutations_clear_cache_keys_and_refresh_reports(): void
    {
        $customer = $this->createCustomer();
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 8,
        ]);

        $this->addCartItem('sale', $product, 2, 10.0);
        $this->post(route('sales.store'), $this->salePayload([
            'customer_id' => $customer->id,
            'total_amount' => 20,
            'paid_amount' => 20,
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');

        $keys = $this->warmBusinessCaches($range);

        $this->addCartItem('sale_return', $product->fresh(), 1, 10.0);
        $this->post(route('sale-returns.store'), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'paid_amount' => 0,
        ]))->assertRedirect(route('sale-returns.index'));
        $saleReturn = SaleReturn::firstOrFail();

        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(10.0, (float) app(AnalyticsService::class)->profitLossSummary($range)['revenue_amount']);

        $keys = $this->warmBusinessCaches($range);

        Cart::instance('sale_return')->destroy();
        $this->addCartItem('sale_return', $product->fresh(), 1, 10.0);
        $this->patch(route('sale-returns.update', $saleReturn), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => $saleReturn->reference,
            'paid_amount' => 5,
        ]))->assertRedirect(route('sale-returns.index'));

        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(5.0, (float) app(AnalyticsService::class)->cashSummary($range)['components']['sale_return_payments']);

        $keys = $this->warmBusinessCaches($range);
        $this->delete(route('sale-returns.destroy', $saleReturn->fresh()))->assertRedirect(route('sale-returns.index'));

        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(20.0, (float) app(AnalyticsService::class)->profitLossSummary($range)['revenue_amount']);
        $this->assertEquals(0.0, (float) app(AnalyticsService::class)->cashSummary($range)['components']['sale_return_payments']);
    }

    public function test_purchase_purchase_return_and_expense_mutations_clear_cache_keys_and_refresh_reports(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 8,
        ]);
        $category = ExpenseCategory::create([
            'category_name' => 'Cache Utilities',
            'category_description' => 'Monthly bills',
        ]);
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');

        $keys = $this->warmBusinessCaches($range);

        $this->addCartItem('purchase', $product, 10, 4.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 40,
            'paid_amount' => 40,
        ]))->assertRedirect(route('purchases.index'));

        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(40.0, (float) app(AnalyticsService::class)->profitLossSummary($range)['purchases_amount']);
        app(SyncCacheService::class)->warm();
        $cachedProduct = collect(Cache::get(SyncCacheService::PRODUCTS_KEY))
            ->firstWhere('id', $product->id);
        $this->assertEqualsWithDelta(20.0, (float) $cachedProduct['product_quantity'], 0.0001);

        $keys = $this->warmBusinessCaches($range);

        $this->addCartItem('purchase_return', $product->fresh(), 2, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 8,
        ]))->assertRedirect(route('purchase-returns.index'));

        $this->assertBusinessCachesCleared($keys);
        $summary = app(AnalyticsService::class)->profitLossSummary($range);
        $this->assertEquals(8.0, (float) $summary['purchase_returns_amount']);
        $this->assertEquals(32.0, (float) $summary['net_purchases_amount']);

        $keys = $this->warmBusinessCaches($range);

        $this->post(route('expenses.store'), [
            'date' => '2026-12-20',
            'reference' => 'EXP-CACHE',
            'category_id' => $category->id,
            'amount' => '25.00',
            'details' => 'Electric bill',
        ])->assertRedirect(route('expenses.index'));
        $expense = Expense::firstOrFail();

        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(25.0, (float) app(AnalyticsService::class)->profitLossSummary($range)['expenses_amount']);

        $keys = $this->warmBusinessCaches($range);
        $expense->update(['amount' => '30.00']);
        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(30.0, (float) app(AnalyticsService::class)->profitLossSummary($range)['expenses_amount']);

        $keys = $this->warmBusinessCaches($range);
        $expense->fresh()->delete();
        $this->assertBusinessCachesCleared($keys);
        $this->assertEquals(0.0, (float) app(AnalyticsService::class)->profitLossSummary($range)['expenses_amount']);
    }
}
