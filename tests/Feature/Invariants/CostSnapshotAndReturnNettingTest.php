<?php

namespace Tests\Feature\Invariants;

use App\Services\Analytics\AnalyticsService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Purchase\Entities\Purchase;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class CostSnapshotAndReturnNettingTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'sale_return', 'purchase', 'purchase_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }

        $this->actingAs($this->adminUser());
        Cache::flush();
    }

    private function salePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'date' => '2026-12-20',
            'reference' => 'INV-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 60,
            'paid_amount' => 60,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ], $overrides);
    }

    private function saleReturnPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->createCustomer()->id,
            'date' => '2026-12-20',
            'reference' => 'SR-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 40,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function purchasePayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->createSupplier()->id,
            'date' => '2026-12-20',
            'reference' => 'PO-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 80,
            'paid_amount' => 0,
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
            'reference' => 'PR-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 16,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    public function test_sale_detail_snapshots_cost_and_historical_cogs_ignores_later_cost_changes(): void
    {
        $product = $this->createProduct([
            'product_price' => 20,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 15,
        ]);

        $this->addCartItem('sale', $product, 3, 20.0);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 60,
            'paid_amount' => 60,
        ]))->assertRedirect(route('sales.index'));

        $detail = SaleDetails::firstOrFail();
        $this->assertSame(500, (int) DB::table('sale_details')->where('id', $detail->id)->value('unit_cost'));
        $this->assertEquals(5.0, (float) $detail->unit_cost);

        $product->update(['product_cost' => 9]);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-20', '2026-12-20');
        $summary = $service->profitLossSummary($range);

        $this->assertEquals(60.0, $summary['revenue_amount']);
        $this->assertEquals(15.0, $summary['cogs_amount']);
        $this->assertEquals(45.0, $summary['gross_profit_amount']);
    }

    public function test_completed_sale_return_links_line_and_subtracts_cogs_while_condition_controls_restock(): void
    {
        $product = $this->createProduct([
            'product_price' => 20,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 15,
        ]);
        $customer = $this->createCustomer();
        $supplier = $this->createSupplier();

        $this->addCartItem('sale', $product, 4, 20.0);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 80,
            'paid_amount' => 80,
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $saleDetail = SaleDetails::firstOrFail();
        $this->assertEquals(6.0, (float) $product->fresh()->product_quantity);

        // Completed resellable return restores stock and links to the original sale line.
        $this->addCartItem('sale_return', $product->fresh(), 2, 20.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 40,
            'return_condition' => 'resellable',
            'restock' => '1',
        ]))->assertRedirect(route('sale-returns.index'));

        $resellable = SaleReturn::firstOrFail();
        $resellableDetail = SaleReturnDetail::firstOrFail();
        $this->assertSame($saleDetail->id, (int) $resellableDetail->sale_detail_id);
        $this->assertSame(500, (int) DB::table('sale_return_details')->where('id', $resellableDetail->id)->value('unit_cost'));
        $this->assertSame('resellable', $resellableDetail->return_condition);
        $this->assertTrue((bool) $resellableDetail->restock);
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-20', '2026-12-20');
        $summary = $service->profitLossSummary($range);
        $this->assertEquals(40.0, $summary['revenue_amount']);
        $this->assertEquals(10.0, $summary['cogs_amount']);
        $this->assertEquals(30.0, $summary['gross_profit_amount']);

        // Pending returns do not restock and do not reduce COGS yet.
        $this->addCartItem('sale_return', $product->fresh(), 1, 20.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'status' => 'Pending',
            'total_amount' => 20,
            'return_condition' => 'resellable',
            'restock' => '1',
        ]))->assertRedirect(route('sale-returns.index'));
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
        Cache::flush();
        $this->assertEquals(10.0, app(AnalyticsService::class)->profitLossSummary($range)['cogs_amount']);

        // Damaged return reverses line COGS but does not add stock to sellable inventory.
        $this->addCartItem('sale_return', $product->fresh(), 1, 20.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 20,
            'return_condition' => 'damaged',
            'restock' => '1',
        ]))->assertRedirect(route('sale-returns.index'));
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
        Cache::flush();
        $this->assertEquals(5.0, app(AnalyticsService::class)->profitLossSummary($range)['cogs_amount']);

        // Resellable return with restock disabled also leaves stock unchanged.
        // It uses a second sale because the original sale's 4 units are fully returned above.
        $restockProduct = $this->createProduct([
            'product_price' => 20,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 15,
        ]);
        $this->addCartItem('sale', $restockProduct, 1, 20.0);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 20,
            'paid_amount' => 20,
        ]))->assertRedirect(route('sales.index'));
        $restockSale = Sale::orderByDesc('id')->firstOrFail();
        $this->assertEquals(9.0, (float) $restockProduct->fresh()->product_quantity);

        $this->addCartItem('sale_return', $restockProduct->fresh(), 1, 20.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $restockSale->id,
            'total_amount' => 20,
            'return_condition' => 'resellable',
            'restock' => '0',
        ]))->assertRedirect(route('sale-returns.index'));
        $this->assertEquals(9.0, (float) $restockProduct->fresh()->product_quantity);
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);

        // Deleting the resellable return reverses only the stock it restored.
        $this->delete(route('sale-returns.destroy', $resellable))->assertRedirect(route('sale-returns.index'));
        $this->assertEquals(6.0, (float) $product->fresh()->product_quantity);
    }

    public function test_editing_completed_return_applies_new_condition_and_restock(): void
    {
        $product = $this->createProduct([
            'product_price' => 20,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 15,
        ]);
        $customer = $this->createCustomer();

        $this->addCartItem('sale', $product, 4, 20.0);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 80,
            'paid_amount' => 80,
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $saleDetail = SaleDetails::firstOrFail();

        $this->addCartItem('sale_return', $product->fresh(), 2, 20.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 40,
            'return_condition' => 'resellable',
            'restock' => '1',
        ]))->assertRedirect(route('sale-returns.index'));
        $saleReturn = SaleReturn::firstOrFail();
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);

        // Simulate the edit form cart carrying the old line options.
        $this->addCartItem('sale_return', $product->fresh(), 2, 20.0, [
            'sale_detail_id' => $saleDetail->id,
            'return_condition' => 'resellable',
            'restock' => true,
        ]);
        $this->patch(route('sale-returns.update', $saleReturn), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 40,
            'return_condition' => 'damaged',
            'restock' => '0',
        ]))->assertRedirect(route('sale-returns.index'));

        $detail = SaleReturnDetail::firstOrFail();
        $this->assertSame($saleDetail->id, (int) $detail->sale_detail_id);
        $this->assertSame('damaged', $detail->return_condition);
        $this->assertFalse((bool) $detail->restock);
        $this->assertEquals(6.0, (float) $product->fresh()->product_quantity);

        Cache::flush();
        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-20', '2026-12-20');
        $this->assertEquals(10.0, $service->profitLossSummary($range)['cogs_amount']);
    }

    public function test_purchase_receipt_and_return_snapshots_net_purchases_and_inventory_value(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Costed Stock',
            'product_price' => 20,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_stock_alert' => 20,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 15,
        ]);
        $supplier = $this->createSupplier();

        $this->addCartItem('purchase', $product, 10, 8.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 80,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchases.index'));

        $purchase = Purchase::firstOrFail();
        $purchaseDetail = $purchase->purchaseDetails()->firstOrFail();
        $this->assertSame(800, (int) DB::table('purchase_details')->where('id', $purchaseDetail->id)->value('unit_cost'));
        $this->assertEquals(8.0, (float) $purchaseDetail->unit_cost);
        $this->assertEquals(20.0, (float) $product->fresh()->product_quantity);

        $this->addCartItem('purchase_return', $product->fresh(), 2, 8.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 16,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchase-returns.index'));

        $purchaseReturn = PurchaseReturn::firstOrFail();
        $returnDetail = $purchaseReturn->purchaseReturnDetails()->firstOrFail();
        $this->assertSame(800, (int) DB::table('purchase_return_details')->where('id', $returnDetail->id)->value('unit_cost'));
        $this->assertEquals(18.0, (float) $product->fresh()->product_quantity);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-20', '2026-12-20');
        $summary = $service->profitLossSummary($range);

        $this->assertEquals(64.0, $summary['purchases_amount']);
        $this->assertEquals(80.0, $summary['gross_purchases_amount']);
        $this->assertEquals(16.0, $summary['purchase_returns_amount']);
        $this->assertEquals(64.0, $summary['net_purchases_amount']);

        $trend = $service->salesProfitTrend($range, 'daily');
        $this->assertEquals(64.0, $trend['totals']['purchases']);

        $lowStock = collect($service->lowStockItems(10))->keyBy('name');
        $this->assertArrayHasKey('Costed Stock', $lowStock->all());
        // Opening 10 @ 5 + purchase 10 @ 8 - purchase return 2 @ 8 = 114.
        $this->assertEquals(114.0, $lowStock['Costed Stock']['stock_value']);
    }
}
