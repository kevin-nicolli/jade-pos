<?php

namespace Tests\Feature\Invariants;

use App\Services\Analytics\AnalyticsService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Modules\Setting\Entities\Unit;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class ReconciliationInvariantsTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'purchase', 'purchase_return'] as $instance) {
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
            'reference' => 'SALE-RECON',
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

    private function purchasePayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->createSupplier()->id,
            'date' => '2026-12-20',
            'reference' => 'PUR-RECON',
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
            'reference' => 'PR-RECON',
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

    private function saleReturnPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->createCustomer()->id,
            'date' => '2026-12-20',
            'reference' => 'SR-RECON',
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

    private function assertPaymentLedgerMatchesParent(
        string $parentTable,
        string $paymentTable,
        string $foreignKey,
        int $parentId,
        int $paidCents,
        int $totalCents,
        string $paymentStatus,
        int $activeRows
    ): void {
        $parent = DB::table($parentTable)->where('id', $parentId)->first();
        $activePaymentCents = (int) DB::table($paymentTable)
            ->where($foreignKey, $parentId)
            ->whereNull('deleted_at')
            ->sum('amount');
        $activePaymentRows = DB::table($paymentTable)
            ->where($foreignKey, $parentId)
            ->whereNull('deleted_at')
            ->count();

        $this->assertNotNull($parent);
        $this->assertSame($paidCents, (int) $parent->paid_amount);
        $this->assertSame($activePaymentCents, (int) $parent->paid_amount);
        $this->assertSame(max(0, $totalCents - $paidCents), (int) $parent->due_amount);
        $this->assertSame($paymentStatus, $parent->payment_status);
        $this->assertSame($activeRows, $activePaymentRows);
    }

    private function cashComponent(string $component): float
    {
        Cache::flush();
        $range = app(AnalyticsService::class)->resolveRange('custom', '2026-12-20', '2026-12-20');

        return (float) app(AnalyticsService::class)->cashSummary($range)['components'][$component];
    }

    public function test_split_payments_are_bucketed_from_sale_payments_not_parent_method(): void
    {
        $sale = Sale::create([
            'date' => '2026-12-20',
            'reference' => 'SPLIT-MIX',
            'customer_name' => 'Walk-in',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 6000,
            'total_amount' => 10000,
            'due_amount' => 4000,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Partial',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);

        SalePayment::create([
            'sale_id' => $sale->id,
            'date' => '2026-12-20',
            'reference' => 'SPLIT-CASH',
            'amount' => 40,
            'payment_method' => 'Cash',
        ]);
        SalePayment::create([
            'sale_id' => $sale->id,
            'date' => '2026-12-20',
            'reference' => 'SPLIT-UTANG',
            'amount' => 20,
            'payment_method' => 'Store Credit',
        ]);

        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-20', '2026-12-20');
        $mix = $service->paymentMix($range);
        $methods = collect($mix['methods'])->keyBy('method');

        $this->assertEquals(40.0, (float) $methods['Cash']['revenue']);
        $this->assertEquals(20.0, (float) $methods['Store Credit / Utang']['revenue']);
        $this->assertEquals(40.0, (float) $mix['open_credit_balance']);
    }

    public function test_shipped_and_completed_purchase_returns_are_treated_identically_in_stock_and_reports(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 8,
        ]);

        $this->addCartItem('purchase', $product, 10, 4.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 40,
        ]))->assertRedirect(route('purchases.index'));
        $this->assertEqualsWithDelta(20.0, (float) $product->fresh()->product_quantity, 0.0001);

        $this->addCartItem('purchase_return', $product->fresh(), 2, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 8,
            'status' => 'Shipped',
        ]))->assertRedirect(route('purchase-returns.index'));

        $this->addCartItem('purchase_return', $product->fresh(), 1, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 4,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchase-returns.index'));
        $this->assertEqualsWithDelta(17.0, (float) $product->fresh()->product_quantity, 0.0001);

        Cache::flush();
        $service = app(AnalyticsService::class);
        $range = $service->resolveRange('custom', '2026-12-20', '2026-12-20');
        $summary = $service->profitLossSummary($range);

        $this->assertEquals(40.0, (float) $summary['gross_purchases_amount']);
        $this->assertEquals(12.0, (float) $summary['purchase_returns_amount']);
        $this->assertEquals(28.0, (float) $summary['net_purchases_amount']);
    }

    public function test_sale_return_update_reconciles_payment_ledger_through_partial_unpaid_and_paid_states(): void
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
            'reference' => 'SALE-SR-RECON',
            'total_amount' => 100,
            'paid_amount' => 100,
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();

        $this->addCartItem('sale_return', $product->fresh(), 1);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => 'SR-RECON-1',
            'total_amount' => 50,
            'paid_amount' => 50,
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('sale-returns.index'));
        $saleReturn = SaleReturn::firstOrFail();
        $initialPayment = SaleReturnPayment::firstOrFail();
        $this->assertPaymentLedgerMatchesParent('sale_returns', 'sale_return_payments', 'sale_return_id', $saleReturn->id, 5000, 5000, 'Paid', 1);

        $this->addCartItem('sale_return', $product->fresh(), 1);
        $this->patch(route('sale-returns.update', $saleReturn), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => $saleReturn->reference,
            'total_amount' => 50,
            'paid_amount' => 20,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('sale-returns.index'));

        $this->assertSoftDeleted('sale_return_payments', ['id' => $initialPayment->id]);
        $this->assertPaymentLedgerMatchesParent('sale_returns', 'sale_return_payments', 'sale_return_id', $saleReturn->id, 2000, 5000, 'Partial', 1);
        $partialPayment = SaleReturnPayment::where('sale_return_id', $saleReturn->id)->firstOrFail();
        $this->assertEquals(20.0, $partialPayment->amount);
        $this->assertSame('GCash', $partialPayment->payment_method);
        $this->assertEquals(20.0, $this->cashComponent('sale_return_payments'));

        $this->addCartItem('sale_return', $product->fresh(), 1);
        $this->patch(route('sale-returns.update', $saleReturn->fresh()), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => $saleReturn->reference,
            'total_amount' => 50,
            'paid_amount' => 0,
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('sale-returns.index'));

        $this->assertSoftDeleted('sale_return_payments', ['id' => $partialPayment->id]);
        $this->assertPaymentLedgerMatchesParent('sale_returns', 'sale_return_payments', 'sale_return_id', $saleReturn->id, 0, 5000, 'Unpaid', 0);
        $this->assertEquals(0.0, $this->cashComponent('sale_return_payments'));

        $this->addCartItem('sale_return', $product->fresh(), 1);
        $this->patch(route('sale-returns.update', $saleReturn->fresh()), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => $saleReturn->reference,
            'total_amount' => 50,
            'paid_amount' => 50,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('sale-returns.index'));

        $this->assertPaymentLedgerMatchesParent('sale_returns', 'sale_return_payments', 'sale_return_id', $saleReturn->id, 5000, 5000, 'Paid', 1);
        $fullPayment = SaleReturnPayment::where('sale_return_id', $saleReturn->id)->firstOrFail();
        $this->assertEquals(50.0, $fullPayment->amount);
        $this->assertSame('GCash', $fullPayment->payment_method);
        $this->assertSame(2, SaleReturnPayment::onlyTrashed()->where('sale_return_id', $saleReturn->id)->count());
        $this->assertEquals(50.0, $this->cashComponent('sale_return_payments'));
    }

    public function test_purchase_update_reconciles_payments_and_preserves_multi_unit_math(): void
    {
        $supplier = $this->createSupplier();
        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        $product = $this->createProduct([
            'product_cost' => 2,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);
        $packOptions = [
            'unit_id' => $pack->id,
            'unit' => 'pack',
            'unit_short_name' => 'pack',
            'conversion_factor' => 12,
            'base_quantity' => 12,
        ];

        $this->addCartItem('purchase', $product, 1, 40.0, $packOptions);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'reference' => 'PUR-RECON-MU',
            'total_amount' => 40,
            'paid_amount' => 40,
        ]))->assertRedirect(route('purchases.index'));

        $purchase = Purchase::firstOrFail();
        $initialPayment = PurchasePayment::firstOrFail();
        $this->assertEqualsWithDelta(22.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEqualsWithDelta(12.0, (float) DB::table('purchase_details')->where('purchase_id', $purchase->id)->value('base_quantity'), 0.0001);
        $this->assertPaymentLedgerMatchesParent('purchases', 'purchase_payments', 'purchase_id', $purchase->id, 4000, 4000, 'Paid', 1);

        $this->addCartItem('purchase', $product->fresh(), 1, 40.0, $packOptions);
        $this->patch(route('purchases.update', $purchase), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchase->reference,
            'total_amount' => 40,
            'paid_amount' => 15,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('purchases.index'));

        $this->assertSoftDeleted('purchase_payments', ['id' => $initialPayment->id]);
        $this->assertPaymentLedgerMatchesParent('purchases', 'purchase_payments', 'purchase_id', $purchase->id, 1500, 4000, 'Partial', 1);
        $partialPayment = PurchasePayment::where('purchase_id', $purchase->id)->firstOrFail();
        $this->assertEquals(15.0, $partialPayment->amount);
        $this->assertSame('GCash', $partialPayment->payment_method);
        $this->assertEqualsWithDelta(22.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEqualsWithDelta(12.0, (float) DB::table('purchase_details')->where('purchase_id', $purchase->id)->value('base_quantity'), 0.0001);
        $this->assertEqualsWithDelta(12.0, (float) DB::table('purchase_details')->where('purchase_id', $purchase->id)->value('conversion_factor'), 0.0001);
        $this->assertEquals(15.0, $this->cashComponent('purchase_payments'));

        $this->addCartItem('purchase', $product->fresh(), 1, 40.0, $packOptions);
        $this->patch(route('purchases.update', $purchase->fresh()), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchase->reference,
            'total_amount' => 40,
            'paid_amount' => 0,
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('purchases.index'));

        $this->assertSoftDeleted('purchase_payments', ['id' => $partialPayment->id]);
        $this->assertPaymentLedgerMatchesParent('purchases', 'purchase_payments', 'purchase_id', $purchase->id, 0, 4000, 'Unpaid', 0);
        $this->assertEqualsWithDelta(22.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEquals(0.0, $this->cashComponent('purchase_payments'));
    }

    public function test_purchase_return_update_reconciles_payment_ledger_through_partial_unpaid_and_paid_states(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->addCartItem('purchase_return', $product, 2, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'reference' => 'PR-RECON-1',
            'total_amount' => 8,
            'paid_amount' => 8,
        ]))->assertRedirect(route('purchase-returns.index'));

        $purchaseReturn = PurchaseReturn::firstOrFail();
        $initialPayment = PurchaseReturnPayment::firstOrFail();
        $this->assertEqualsWithDelta(8.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertPaymentLedgerMatchesParent('purchase_returns', 'purchase_return_payments', 'purchase_return_id', $purchaseReturn->id, 800, 800, 'Paid', 1);

        $this->addCartItem('purchase_return', $product->fresh(), 1, 4.0);
        $this->patch(route('purchase-returns.update', $purchaseReturn), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchaseReturn->reference,
            'total_amount' => 4,
            'paid_amount' => 1,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('purchase-returns.index'));

        $this->assertSoftDeleted('purchase_return_payments', ['id' => $initialPayment->id]);
        $this->assertPaymentLedgerMatchesParent('purchase_returns', 'purchase_return_payments', 'purchase_return_id', $purchaseReturn->id, 100, 400, 'Partial', 1);
        $partialPayment = PurchaseReturnPayment::where('purchase_return_id', $purchaseReturn->id)->firstOrFail();
        $this->assertEquals(1.0, $partialPayment->amount);
        $this->assertSame('GCash', $partialPayment->payment_method);
        $this->assertEqualsWithDelta(9.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEquals(1.0, $this->cashComponent('purchase_return_payments'));

        $this->addCartItem('purchase_return', $product->fresh(), 1, 4.0);
        $this->patch(route('purchase-returns.update', $purchaseReturn->fresh()), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchaseReturn->reference,
            'total_amount' => 4,
            'paid_amount' => 0,
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('purchase-returns.index'));

        $this->assertSoftDeleted('purchase_return_payments', ['id' => $partialPayment->id]);
        $this->assertPaymentLedgerMatchesParent('purchase_returns', 'purchase_return_payments', 'purchase_return_id', $purchaseReturn->id, 0, 400, 'Unpaid', 0);
        $this->assertEquals(0.0, $this->cashComponent('purchase_return_payments'));

        $this->addCartItem('purchase_return', $product->fresh(), 1, 4.0);
        $this->patch(route('purchase-returns.update', $purchaseReturn->fresh()), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchaseReturn->reference,
            'total_amount' => 4,
            'paid_amount' => 4,
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('purchase-returns.index'));

        $this->assertPaymentLedgerMatchesParent('purchase_returns', 'purchase_return_payments', 'purchase_return_id', $purchaseReturn->id, 400, 400, 'Paid', 1);
        $fullPayment = PurchaseReturnPayment::where('purchase_return_id', $purchaseReturn->id)->firstOrFail();
        $this->assertEquals(4.0, $fullPayment->amount);
        $this->assertSame('GCash', $fullPayment->payment_method);
        $this->assertEqualsWithDelta(9.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEquals(4.0, $this->cashComponent('purchase_return_payments'));
    }

    public function test_sale_return_quantity_cap_handles_decimal_base_quantities(): void
    {
        $customer = $this->createCustomer();
        $product = $this->createProduct([
            'product_name' => 'Decimal Return Flour',
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_unit' => 'kg',
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 8,
        ]);

        $this->addCartItem('sale', $product, 1.5, 10.0);
        $this->post(route('sales.store'), $this->salePayload([
            'customer_id' => $customer->id,
            'reference' => 'SALE-DECIMAL-RETURN',
            'total_amount' => 15,
            'paid_amount' => 15,
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $this->assertEqualsWithDelta(8.5, (float) $product->fresh()->product_quantity, 0.0001);

        $this->addCartItem('sale_return', $product->fresh(), 1.25, 10.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => 'SR-DECIMAL-1',
            'total_amount' => 12.5,
            'paid_amount' => 0,
        ]))->assertRedirect(route('sale-returns.index'));
        $this->assertEqualsWithDelta(9.75, (float) $product->fresh()->product_quantity, 0.0001);
        $decimalDetail = SaleReturnDetail::firstOrFail();
        $this->assertEqualsWithDelta(1.25, (float) $decimalDetail->base_quantity, 0.0001);

        Cart::instance('sale_return')->destroy();
        $this->addCartItem('sale_return', $product->fresh(), 0.251, 10.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => 'SR-DECIMAL-2',
            'total_amount' => 2.51,
            'paid_amount' => 0,
        ]))->assertSessionHasErrors('quantities');
        $this->assertSame(1, SaleReturn::count());
        $this->assertEqualsWithDelta(9.75, (float) $product->fresh()->product_quantity, 0.0001);

        Cart::instance('sale_return')->destroy();
        $this->addCartItem('sale_return', $product->fresh(), 0.25, 10.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => 'SR-DECIMAL-2',
            'total_amount' => 2.5,
            'paid_amount' => 0,
        ]))->assertRedirect(route('sale-returns.index'));
        $this->assertSame(2, SaleReturn::count());
        $this->assertEqualsWithDelta(10.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEqualsWithDelta(
            10.0,
            (float) DB::table('stock_movements')->where('product_id', $product->id)->sum('base_quantity_delta'),
            0.0001
        );

        Cart::instance('sale_return')->destroy();
        $this->addCartItem('sale_return', $product->fresh(), 0.001, 10.0);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'reference' => 'SR-DECIMAL-3',
            'total_amount' => 0.01,
            'paid_amount' => 0,
        ]))->assertSessionHasErrors('quantities');
        $this->assertSame(2, SaleReturn::count());
    }

    public function test_overpaid_cash_sale_payment_update_and_delete_reconcile_applied_ledger(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 5,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 80,
        ]);

        $this->addCartItem('sale', $product, 1);
        $this->post(route('sales.store'), $this->salePayload([
            'reference' => 'SALE-OVERPAID-LEDGER',
            'total_amount' => 100,
            'paid_amount' => 150,
            'payment_method' => 'Cash',
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $payment = SalePayment::where('sale_id', $sale->id)->firstOrFail();

        $this->assertSame(15000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(5000, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
        $this->assertSame(10000, (int) DB::table('sale_payments')->where('id', $payment->id)->value('amount'));

        $this->patch(route('sale-payments.update', $payment), [
            'date' => '2026-12-20',
            'reference' => $payment->reference,
            'amount' => '80.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ])->assertRedirect(route('sales.index'));

        $this->assertSame(8000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(2000, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
        $this->assertSame('Partial', $sale->fresh()->payment_status);
        $this->assertSame(8000, (int) DB::table('sale_payments')->where('id', $payment->id)->value('amount'));
        $this->assertEquals(80.0, $this->cashComponent('sale_payments'));

        $this->delete(route('sale-payments.destroy', $payment->fresh()))->assertRedirect(route('sales.index'));

        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(10000, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
        $this->assertSame('Unpaid', $sale->fresh()->payment_status);
        $this->assertSame(0, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertEquals(0.0, $this->cashComponent('sale_payments'));
    }

    public function test_inventory_unit_cost_uses_purchase_basis_not_sale_outflows(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct([
            'product_name' => 'Cost Basis Item',
            'product_cost' => 5,
            'product_price' => 20,
            'product_quantity' => 10,
            'product_stock_alert' => 20,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 15,
        ]);

        $this->addCartItem('purchase', $product, 10, 8.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 80,
        ]))->assertRedirect(route('purchases.index'));

        $this->addCartItem('sale', $product->fresh(), 5, 20.0);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
        ]))->assertRedirect(route('sales.index'));

        // Opening 10 @ 5 + purchase 10 @ 8 = 130 value over 20 units = 6.50.
        // The sale removes 5 units but must not change the purchase-basis unit cost.
        $this->assertEqualsWithDelta(15.0, (float) $product->fresh()->product_quantity, 0.0001);
        $this->assertEqualsWithDelta(
            130.0,
            (float) DB::table('stock_movements')->where('product_id', $product->id)->where('base_quantity_delta', '>', 0)->sum(DB::raw('base_quantity_delta * unit_cost')),
            0.0001
        );

        Cache::flush();
        $service = app(AnalyticsService::class);
        $lowStock = collect($service->lowStockItems(10))->keyBy('name');
        $this->assertArrayHasKey('Cost Basis Item', $lowStock->all());
        $this->assertEqualsWithDelta(97.5, (float) $lowStock['Cost Basis Item']['stock_value'], 0.0001);
    }
}
