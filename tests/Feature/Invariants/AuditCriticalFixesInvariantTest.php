<?php

namespace Tests\Feature\Invariants;

use App\Services\Analytics\AnalyticsService;
use App\Services\Pos\StockService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Product\Entities\Product;
use Modules\Product\Http\Controllers\ProductController;
use Modules\Product\Http\Requests\UpdateProductRequest;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleAudit;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class AuditCriticalFixesInvariantTest extends TestCase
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
    }

    private function salePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'date' => '2026-12-20',
            'reference' => 'SALE-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 100,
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
            'reference' => 'SR-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 50,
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
            'reference' => 'PUR-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 20,
            'paid_amount' => 20,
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
            'total_amount' => 12,
            'paid_amount' => 8,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function ledgerSum(Product $product): float
    {
        return (float) DB::table('stock_movements')->where('product_id', $product->id)->sum('base_quantity_delta');
    }

    private function makeSaleRecord(int $totalCents = 10000): Sale
    {
        return Sale::create([
            'date' => '2026-12-20',
            'reference' => 'SALE-TEMP',
            'customer_name' => 'N/A',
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

    private function makePurchaseRecord(int $totalCents = 4000): Purchase
    {
        return Purchase::create([
            'date' => '2026-12-20',
            'reference' => 'PUR-TEMP',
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
            'note' => null,
            'created_by' => $this->adminUser()->id,
        ]);
    }

    private function makePurchaseReturnRecord(int $totalCents = 1000): PurchaseReturn
    {
        return PurchaseReturn::create([
            'date' => '2026-12-20',
            'reference' => 'PR-TEMP',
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
            'note' => null,
            'created_by' => $this->adminUser()->id,
        ]);
    }

    private function makeSaleReturnRecord(int $totalCents = 1000): SaleReturn
    {
        return SaleReturn::create([
            'date' => '2026-12-20',
            'reference' => 'SR-TEMP',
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
            'note' => null,
            'created_by' => $this->adminUser()->id,
        ]);
    }

    public function test_sale_update_reconciles_sale_payments_and_reflects_in_cash_summary(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertSame(10000, (int) DB::table('sale_payments')->where('sale_id', $sale->id)->whereNull('deleted_at')->sum('amount'));

        $this->addCartItem('sale', $product->fresh(), 3);
        $this->patch(route('sales.update', $sale), $this->salePayload([
            'reference' => $sale->reference,
            'total_amount' => 150,
            'paid_amount' => 150,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('sales.index'));

        $sale->refresh();
        $this->assertSame(15000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(15000, (int) DB::table('sale_payments')->where('sale_id', $sale->id)->whereNull('deleted_at')->sum('amount'));
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame('GCash', SalePayment::where('sale_id', $sale->id)->firstOrFail()->payment_method);

        Cache::flush();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');
        $this->assertEquals(150.0, app(AnalyticsService::class)->cashSummary($range)['components']['sale_payments']);
    }

    public function test_void_and_returned_sales_cannot_be_edited_or_deleted(): void
    {
        $customer = $this->createCustomer();
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->salePayload([
            'customer_id' => $customer->id,
            'total_amount' => 100,
            'paid_amount' => 100,
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $this->addCartItem('sale_return', $product->fresh(), 1);
        $this->post(route('sale-returns.store'), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 50,
            'paid_amount' => 0,
        ]))->assertRedirect(route('sale-returns.index'));
        $this->assertSame(1, SaleReturn::count());
        $this->assertSame(9, (int) $product->fresh()->product_quantity);

        $this->addCartItem('sale', $product->fresh(), 2);
        $this->patch(route('sales.update', $sale), $this->salePayload([
            'customer_id' => $customer->id,
            'reference' => $sale->reference,
            'total_amount' => 100,
            'paid_amount' => 100,
        ]))->assertSessionHasErrors('sale');

        $this->delete(route('sales.destroy', $sale))->assertSessionHasErrors('sale');
        $this->assertNotNull(Sale::find($sale->id));
        $this->assertSame(9, (int) $product->fresh()->product_quantity);
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());

        // Void sales cannot be edited.
        Cart::instance('sale')->destroy();
        $voidProduct = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);
        $this->addCartItem('sale', $voidProduct, 1);
        $this->post(route('sales.store'), $this->salePayload([
            'customer_id' => $customer->id,
            'total_amount' => 50,
            'paid_amount' => 50,
        ]))->assertRedirect(route('sales.index'));
        $voidSale = Sale::orderByDesc('id')->firstOrFail();
        $voidSale->update(['status' => 'Void', 'voided_at' => now()]);

        $this->addCartItem('sale', $voidProduct->fresh(), 1);
        $this->patch(route('sales.update', $voidSale), $this->salePayload([
            'customer_id' => $customer->id,
            'reference' => $voidSale->reference,
            'total_amount' => 50,
            'paid_amount' => 50,
        ]))->assertSessionHasErrors('sale');
        $this->assertSame('Void', $voidSale->fresh()->status);
    }

    public function test_cash_summary_excludes_soft_deleted_and_parent_deleted_payment_rows(): void
    {
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');
        $service = app(AnalyticsService::class);

        // Parent sale soft-deleted while its payment row is still active.
        $sale = $this->makeSaleRecord();
        SalePayment::create([
            'sale_id' => $sale->id,
            'amount' => 100,
            'date' => '2026-12-20',
            'reference' => 'PAY-S-PARENT',
            'payment_method' => 'Cash',
        ]);
        $sale->delete();
        Cache::flush();
        $this->assertEquals(0.0, $service->cashSummary($range)['components']['sale_payments']);

        // Parent sale active, but its payment is soft-deleted.
        $sale2 = $this->makeSaleRecord(5000);
        $salePayment = SalePayment::create([
            'sale_id' => $sale2->id,
            'amount' => 50,
            'date' => '2026-12-20',
            'reference' => 'PAY-S-SOFT',
            'payment_method' => 'Cash',
        ]);
        $salePayment->delete();
        $this->assertSoftDeleted('sale_payments', ['id' => $salePayment->id]);
        Cache::flush();
        $this->assertEquals(0.0, $service->cashSummary($range)['components']['sale_payments']);
        $mix = $service->paymentMix($range);
        $this->assertEquals(0.0, (float) collect($mix['methods'])->sum('revenue'));

        // Parent purchase soft-deleted while its payment row is still active.
        $purchase = $this->makePurchaseRecord(4000);
        PurchasePayment::create([
            'purchase_id' => $purchase->id,
            'amount' => 40,
            'date' => '2026-12-20',
            'reference' => 'PAY-P-PARENT',
            'payment_method' => 'Cash',
        ]);
        $purchase->delete();
        Cache::flush();
        $this->assertEquals(0.0, $service->cashSummary($range)['components']['purchase_payments']);

        // Parent purchase active, but its payment is soft-deleted.
        $purchase2 = $this->makePurchaseRecord(4000);
        $purchasePayment = PurchasePayment::create([
            'purchase_id' => $purchase2->id,
            'amount' => 40,
            'date' => '2026-12-20',
            'reference' => 'PAY-P-SOFT',
            'payment_method' => 'Cash',
        ]);
        $purchasePayment->delete();
        $this->assertSoftDeleted('purchase_payments', ['id' => $purchasePayment->id]);
        Cache::flush();
        $this->assertEquals(0.0, $service->cashSummary($range)['components']['purchase_payments']);

        // Parent purchase return soft-deleted while its payment row is still active.
        $purchaseReturn = $this->makePurchaseReturnRecord(1000);
        PurchaseReturnPayment::create([
            'purchase_return_id' => $purchaseReturn->id,
            'amount' => 10,
            'date' => '2026-12-20',
            'reference' => 'PAY-PR-PARENT',
            'payment_method' => 'Cash',
        ]);
        $purchaseReturn->delete();
        Cache::flush();
        $this->assertEquals(0.0, $service->cashSummary($range)['components']['purchase_return_payments']);

        // Parent purchase return active, but its payment is soft-deleted.
        $purchaseReturn2 = $this->makePurchaseReturnRecord(1000);
        $purchaseReturnPayment = PurchaseReturnPayment::create([
            'purchase_return_id' => $purchaseReturn2->id,
            'amount' => 10,
            'date' => '2026-12-20',
            'reference' => 'PAY-PR-SOFT',
            'payment_method' => 'Cash',
        ]);
        $purchaseReturnPayment->delete();
        $this->assertSoftDeleted('purchase_return_payments', ['id' => $purchaseReturnPayment->id]);
        Cache::flush();
        $this->assertEquals(0.0, $service->cashSummary($range)['components']['purchase_return_payments']);

        // Parent sale return soft-deleted while its payment row is still active.
        $saleReturn = $this->makeSaleReturnRecord(1000);
        SaleReturnPayment::create([
            'sale_return_id' => $saleReturn->id,
            'amount' => 10,
            'date' => '2026-12-20',
            'reference' => 'PAY-SR-PARENT',
            'payment_method' => 'Cash',
        ]);
        $saleReturn->delete();
        Cache::flush();
        $this->assertEquals(0.0, $service->cashSummary($range)['components']['sale_return_payments']);

        // Parent sale return active, but its payment is soft-deleted.
        $saleReturn2 = $this->makeSaleReturnRecord(1000);
        $saleReturnPayment = SaleReturnPayment::create([
            'sale_return_id' => $saleReturn2->id,
            'amount' => 10,
            'date' => '2026-12-20',
            'reference' => 'PAY-SR-SOFT',
            'payment_method' => 'Cash',
        ]);
        $saleReturnPayment->delete();
        $this->assertSoftDeleted('sale_return_payments', ['id' => $saleReturnPayment->id]);
        Cache::flush();
        $this->assertEquals(0.0, $service->cashSummary($range)['components']['sale_return_payments']);
    }

    public function test_sale_return_quantity_cannot_exceed_sold_base_quantity_across_partial_returns(): void
    {
        $customer = $this->createCustomer();
        $product = $this->createProduct([
            'product_name' => 'Return Cap Flour',
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_unit' => 'kg',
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
        $this->assertEqualsWithDelta(8.0, (float) $product->fresh()->product_quantity, 0.0001);

        $this->addCartItem('sale_return', $product->fresh(), 1, 10.0);
        $this->post(route('sale-returns.store'), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 10,
            'paid_amount' => 0,
        ]))->assertRedirect(route('sale-returns.index'));
        $saleReturn = SaleReturn::firstOrFail();
        $this->assertSame(1, SaleReturn::count());
        $this->assertEqualsWithDelta(9.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEqualsWithDelta(9.0, $this->ledgerSum($product), 0.0001);

        // A second return that exceeds the remaining sold quantity must fail.
        $this->addCartItem('sale_return', $product->fresh(), 2, 10.0);
        $this->post(route('sale-returns.store'), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 20,
            'paid_amount' => 0,
        ]))->assertSessionHasErrors('quantities');
        $this->assertSame(1, SaleReturn::count());
        $this->assertEqualsWithDelta(9.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEqualsWithDelta(9.0, $this->ledgerSum($product), 0.0001);

        // Updating the existing return to exceed the sold quantity must fail and keep the old row.
        Cart::instance('sale_return')->destroy();
        $this->addCartItem('sale_return', $product->fresh(), 3, 10.0);
        $this->patch(route('sale-returns.update', $saleReturn), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => $saleReturn->reference,
            'total_amount' => 30,
            'paid_amount' => 0,
        ]))->assertSessionHasErrors('quantities');
        $this->assertSame(1, SaleReturnDetail::where('sale_return_id', $saleReturn->id)->count());
        $this->assertEqualsWithDelta(1.0, (float) SaleReturnDetail::where('sale_return_id', $saleReturn->id)->firstOrFail()->base_quantity, 0.0001);
        $this->assertEqualsWithDelta(9.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEqualsWithDelta(9.0, $this->ledgerSum($product), 0.0001);

        // A product that is not on the linked sale cannot be returned against that sale.
        Cart::instance('sale_return')->destroy();
        $other = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'kg',
        ]);
        $this->addCartItem('sale_return', $other, 1.0, 10.0);
        $this->post(route('sale-returns.store'), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 10,
            'paid_amount' => 0,
        ]))->assertSessionHasErrors('quantities');
        $this->assertSame(1, SaleReturn::count());

        Cache::flush();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');
        $summary = app(AnalyticsService::class)->profitLossSummary($range);
        $this->assertEqualsWithDelta(10.0, (float) $summary['revenue_amount'], 0.0001);
        $this->assertEqualsWithDelta(5.0, (float) $summary['cogs_amount'], 0.0001);
    }

    public function test_sale_update_with_split_payments_reconciles_ledger_and_writes_audit_snapshot(): void
    {
        config(['pos.payments.allow_partial' => true]);
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 100,
            'paid_amount' => 60,
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();

        $this->post(route('sale-payments.store'), [
            'date' => '2026-12-20',
            'reference' => 'SPLIT-GCASH',
            'amount' => '40.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'GCash',
        ])->assertRedirect(route('sales.index'));
        $this->assertSame(2, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(10000, (int) DB::table('sale_payments')->where('sale_id', $sale->id)->whereNull('deleted_at')->sum('amount'));

        $this->addCartItem('sale', $product->fresh(), 3);
        $this->patch(route('sales.update', $sale), $this->salePayload([
            'reference' => $sale->reference,
            'total_amount' => 150,
            'paid_amount' => 150,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('sales.index'));

        $sale->refresh();
        $activePaymentCents = (int) DB::table('sale_payments')->where('sale_id', $sale->id)->whereNull('deleted_at')->sum('amount');
        $this->assertSame(15000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(15000, $activePaymentCents);
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(3, SalePayment::withTrashed()->where('sale_id', $sale->id)->count());

        $audit = SaleAudit::where('sale_id', $sale->id)->where('action', 'updated')->latest('id')->firstOrFail();
        $this->assertSame($this->adminUser()->id, (int) $audit->user_id);
        $this->assertSame(10000, (int) $audit->metadata['before']['total_amount']);
        $this->assertSame(15000, (int) $audit->metadata['after']['total_amount']);
        $this->assertSame(10000, (int) $audit->metadata['before']['payment_total']);
        $this->assertSame(15000, (int) $audit->metadata['after']['payment_total']);

        Cache::flush();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');
        $this->assertEquals(150.0, app(AnalyticsService::class)->cashSummary($range)['components']['sale_payments']);
    }

    public function test_sale_delete_soft_deletes_payments_restores_stock_and_excludes_cash_summary(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $payment = SalePayment::firstOrFail();
        $this->assertSame(8, (int) $product->fresh()->product_quantity);

        $this->delete(route('sales.destroy', $sale))->assertRedirect(route('sales.index'));

        $this->assertSoftDeleted('sales', ['id' => $sale->id]);
        $this->assertSoftDeleted('sale_payments', ['id' => $payment->id]);
        $this->assertSame(0, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
        $this->assertEqualsWithDelta(10.0, $this->ledgerSum($product), 0.0001);

        $audit = SaleAudit::where('sale_id', $sale->id)->where('action', 'deleted')->latest('id')->firstOrFail();
        $this->assertSame($this->adminUser()->id, (int) $audit->user_id);
        $this->assertSame(10000, (int) $audit->metadata['before']['total_amount']);
        $this->assertSame(1, (int) $audit->metadata['reversed_payment_count']);
        $this->assertSame(10000, (int) $audit->metadata['reversed_payment_cents']);

        Cache::flush();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');
        $this->assertEquals(0.0, app(AnalyticsService::class)->cashSummary($range)['components']['sale_payments']);
    }

    public function test_sale_return_update_reconciles_payment_rows_condition_and_restock(): void
    {
        $customer = $this->createCustomer();
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->salePayload([
            'customer_id' => $customer->id,
            'total_amount' => 100,
            'paid_amount' => 100,
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $this->assertSame(8, (int) $product->fresh()->product_quantity);

        $this->addCartItem('sale_return', $product->fresh(), 1);
        $this->post(route('sale-returns.store'), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'total_amount' => 50,
            'paid_amount' => 20,
            'status' => 'Completed',
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('sale-returns.index'));
        $saleReturn = SaleReturn::firstOrFail();
        $oldPayment = SaleReturnPayment::firstOrFail();
        $this->assertSame(9, (int) $product->fresh()->product_quantity);
        $this->assertEquals(20.0, $oldPayment->amount);

        $this->addCartItem('sale_return', $product->fresh(), 1);
        $this->patch(route('sale-returns.update', $saleReturn), $this->returnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => $saleReturn->reference,
            'total_amount' => 50,
            'paid_amount' => 35,
            'status' => 'Completed',
            'payment_method' => 'GCash',
            'return_condition' => 'damaged',
            'restock' => '0',
        ]))->assertRedirect(route('sale-returns.index'));

        $saleReturn->refresh();
        $this->assertSame(8, (int) $product->fresh()->product_quantity);
        $this->assertSame(3500, (int) DB::table('sale_returns')->where('id', $saleReturn->id)->value('paid_amount'));
        $this->assertSame(1500, (int) DB::table('sale_returns')->where('id', $saleReturn->id)->value('due_amount'));
        $this->assertSame('Partial', $saleReturn->payment_status);
        $this->assertSoftDeleted('sale_return_payments', ['id' => $oldPayment->id]);

        $activePayments = SaleReturnPayment::where('sale_return_id', $saleReturn->id)->get();
        $this->assertCount(1, $activePayments);
        $this->assertEquals(35.0, $activePayments->first()->amount);
        $this->assertSame('GCash', $activePayments->first()->payment_method);
        $this->assertSame(3500, (int) DB::table('sale_return_payments')->where('sale_return_id', $saleReturn->id)->whereNull('deleted_at')->sum('amount'));

        Cache::flush();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');
        $this->assertEquals(35.0, app(AnalyticsService::class)->cashSummary($range)['components']['sale_return_payments']);

        $this->delete(route('sale-returns.destroy', $saleReturn->fresh()))->assertRedirect(route('sale-returns.index'));
        $this->assertSoftDeleted('sale_returns', ['id' => $saleReturn->id]);
        $this->assertSame(0, SaleReturnPayment::where('sale_return_id', $saleReturn->id)->count());
        $this->assertSame(2, SaleReturnPayment::withTrashed()->where('sale_return_id', $saleReturn->id)->count());
        $this->assertSame(8, (int) $product->fresh()->product_quantity);

        Cache::flush();
        $this->assertEquals(0.0, app(AnalyticsService::class)->cashSummary($range)['components']['sale_return_payments']);
    }

    public function test_purchase_update_and_delete_reconcile_payments_stock_and_cash_summary(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->addCartItem('purchase', $product, 5, 4.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 20,
            'paid_amount' => 20,
        ]))->assertRedirect(route('purchases.index'));

        $purchase = Purchase::firstOrFail();
        $oldPayment = PurchasePayment::firstOrFail();
        $this->assertEquals(20.0, $oldPayment->amount);
        $this->assertSame(15, (int) $product->fresh()->product_quantity);

        $this->addCartItem('purchase', $product->fresh(), 2, 4.0);
        $this->patch(route('purchases.update', $purchase), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchase->reference,
            'total_amount' => 8,
            'paid_amount' => 5,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('purchases.index'));

        $purchase->refresh();
        $this->assertSame(12, (int) $product->fresh()->product_quantity);
        $this->assertSame(500, (int) DB::table('purchases')->where('id', $purchase->id)->value('paid_amount'));
        $this->assertSame(300, (int) DB::table('purchases')->where('id', $purchase->id)->value('due_amount'));
        $this->assertSame('Partial', $purchase->payment_status);
        $this->assertSoftDeleted('purchase_payments', ['id' => $oldPayment->id]);

        $activePayments = PurchasePayment::where('purchase_id', $purchase->id)->get();
        $this->assertCount(1, $activePayments);
        $this->assertEquals(5.0, $activePayments->first()->amount);
        $this->assertSame('GCash', $activePayments->first()->payment_method);
        $this->assertSame(500, (int) DB::table('purchase_payments')->where('purchase_id', $purchase->id)->whereNull('deleted_at')->sum('amount'));

        Cache::flush();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');
        $this->assertEquals(5.0, app(AnalyticsService::class)->cashSummary($range)['components']['purchase_payments']);

        $this->delete(route('purchases.destroy', $purchase->fresh()))->assertRedirect(route('purchases.index'));
        $this->assertSoftDeleted('purchases', ['id' => $purchase->id]);
        $this->assertSame(0, PurchasePayment::where('purchase_id', $purchase->id)->count());
        $this->assertSame(10, (int) $product->fresh()->product_quantity);

        Cache::flush();
        $this->assertEquals(0.0, app(AnalyticsService::class)->cashSummary($range)['components']['purchase_payments']);
    }

    public function test_purchase_return_update_and_delete_reconcile_payments_stock_and_cash_summary(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->addCartItem('purchase_return', $product, 3, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 12,
            'paid_amount' => 8,
        ]))->assertRedirect(route('purchase-returns.index'));

        $purchaseReturn = PurchaseReturn::firstOrFail();
        $oldPayment = PurchaseReturnPayment::firstOrFail();
        $this->assertEquals(8.0, $oldPayment->amount);
        $this->assertSame(7, (int) $product->fresh()->product_quantity);

        $this->addCartItem('purchase_return', $product->fresh(), 1, 4.0);
        $this->patch(route('purchase-returns.update', $purchaseReturn), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchaseReturn->reference,
            'total_amount' => 4,
            'paid_amount' => 4,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('purchase-returns.index'));

        $purchaseReturn->refresh();
        $this->assertSame(9, (int) $product->fresh()->product_quantity);
        $this->assertSame(400, (int) DB::table('purchase_returns')->where('id', $purchaseReturn->id)->value('paid_amount'));
        $this->assertSame(0, (int) DB::table('purchase_returns')->where('id', $purchaseReturn->id)->value('due_amount'));
        $this->assertSame('Paid', $purchaseReturn->payment_status);
        $this->assertSoftDeleted('purchase_return_payments', ['id' => $oldPayment->id]);

        $activePayments = PurchaseReturnPayment::where('purchase_return_id', $purchaseReturn->id)->get();
        $this->assertCount(1, $activePayments);
        $this->assertEquals(4.0, $activePayments->first()->amount);
        $this->assertSame('GCash', $activePayments->first()->payment_method);
        $this->assertSame(400, (int) DB::table('purchase_return_payments')->where('purchase_return_id', $purchaseReturn->id)->whereNull('deleted_at')->sum('amount'));

        Cache::flush();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');
        $this->assertEquals(4.0, app(AnalyticsService::class)->cashSummary($range)['components']['purchase_return_payments']);

        $this->delete(route('purchase-returns.destroy', $purchaseReturn->fresh()))->assertRedirect(route('purchase-returns.index'));
        $this->assertSoftDeleted('purchase_returns', ['id' => $purchaseReturn->id]);
        $this->assertSame(0, PurchaseReturnPayment::where('purchase_return_id', $purchaseReturn->id)->count());
        $this->assertSame(10, (int) $product->fresh()->product_quantity);

        Cache::flush();
        $this->assertEquals(0.0, app(AnalyticsService::class)->cashSummary($range)['components']['purchase_return_payments']);
    }

    public function test_product_update_locks_current_stock_and_records_ledger_delta_from_locked_value(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);
        $staleProduct = Product::findOrFail($product->id);

        // Simulate a sale completing after the edit form loaded its stale product quantity.
        $this->addCartItem('sale', $product->fresh(), 1);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 50,
            'paid_amount' => 50,
        ]))->assertRedirect(route('sales.index'));
        $this->assertEqualsWithDelta(9.0, (float) $product->fresh()->product_quantity, 0.0001);

        $payload = [
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'category_id' => $product->category_id,
            'product_barcode_symbology' => $product->product_barcode_symbology,
            'product_cost' => (float) $product->product_cost,
            'product_price' => (float) $product->product_price,
            'product_quantity' => 12,
            'product_stock_alert' => (int) $product->product_stock_alert,
            'product_minimum_purchase_as_wholesale' => $product->product_minimum_purchase_as_wholesale,
            'product_wholesale_price' => $product->product_wholesale_price,
            'product_order_tax' => 0,
            'product_tax_type' => 0,
            'product_unit' => $product->product_unit,
            'product_note' => null,
        ];

        $request = UpdateProductRequest::create(route('products.update', $staleProduct), 'PATCH', $payload);
        $request->setContainer(app());
        $request->setRedirector(app(\Illuminate\Routing\Redirector::class));
        app()->instance('request', $request);

        app(ProductController::class)->update($request, $staleProduct);

        $fresh = $product->fresh();
        $this->assertEqualsWithDelta(12.0, (float) $fresh->product_quantity, 0.0001);
        $this->assertEqualsWithDelta(12.0, $this->ledgerSum($product), 0.0001);

        $editMovement = DB::table('stock_movements')
            ->where('product_id', $product->id)
            ->where('source_type', 'product_edit')
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($editMovement);
        $this->assertEqualsWithDelta(3.0, (float) $editMovement->base_quantity_delta, 0.0001);
    }

    public function test_stock_apply_rejects_missing_product_instead_of_silently_skipping(): void
    {
        $product = $this->createProduct(['product_quantity' => 5]);
        $before = DB::table('stock_movements')->count();

        try {
            app(StockService::class)->applyDeltas([999999 => -1], 'sale', null);
            $this->fail('Expected missing product stock delta to throw validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }

        $this->assertSame($before, DB::table('stock_movements')->count());
        $this->assertEqualsWithDelta(5.0, (float) $product->fresh()->product_quantity, 0.0001);
    }
}
