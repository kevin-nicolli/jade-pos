<?php

namespace Tests\Feature\Pos;

use App\Livewire\Pos\Checkout;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Modules\Adjustment\Entities\AdjustedProduct;
use Modules\Adjustment\Entities\Adjustment;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchaseDetail;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnDetail;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Modules\Setting\Entities\Unit;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class SalesAndStockTest extends TestCase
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

    private function regularSalePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'date' => '2026-12-17',
            'reference' => 'REQUEST-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 0,
            'status' => 'Pending',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function saleReturnPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->createCustomer()->id,
            'date' => '2026-12-17',
            'reference' => 'REQUEST-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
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
            'date' => '2026-12-17',
            'reference' => 'REQUEST-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 20,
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
            'date' => '2026-12-17',
            'reference' => 'REQUEST-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 12,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    public function test_regular_sale_pending_does_not_change_stock_and_stores_sale_details(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
            'product_unit' => 'pc',
        ]);

        $this->addCartItem('sale', $product, 2);

        $this->post(route('sales.store'), $this->regularSalePayload([
            'total_amount' => 100,
            'paid_amount' => 0,
            'status' => 'Pending',
        ]))->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertSame('SL-00001', $sale->reference);
        $this->assertSame('Pending', $sale->status);
        $this->assertSame('Unpaid', $sale->payment_status);
        $this->assertEquals(100.0, $sale->total_amount);
        $this->assertEquals(0.0, $sale->paid_amount);
        $this->assertEquals(100.0, $sale->due_amount);
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
        $this->assertSame(0, SalePayment::count());

        $detail = SaleDetails::firstOrFail();
        $this->assertSame(2, (int) $detail->quantity);
        $this->assertSame(5000, (int) DB::table('sale_details')->where('id', $detail->id)->value('price'));
        $this->assertSame(10000, (int) DB::table('sale_details')->where('id', $detail->id)->value('sub_total'));
        $this->assertSame(0, (int) $detail->is_wholesale);
        $this->assertCount(0, Cart::instance('sale')->content());
    }

    public function test_regular_sale_shipped_and_completed_deduct_stock_and_create_payments(): void
    {
        config(['pos.payments.allow_partial' => true]);
        $shippedProduct = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $shippedProduct, 2);
        $this->post(route('sales.store'), $this->regularSalePayload([
            'total_amount' => 100,
            'paid_amount' => 40,
            'status' => 'Shipped',
            'payment_method' => 'GCash',
        ]))->assertRedirect(route('sales.index'));

        $shippedSale = Sale::orderBy('id')->firstOrFail();
        $this->assertSame('Partial', $shippedSale->payment_status);
        $this->assertEquals(60.0, $shippedSale->due_amount);
        $this->assertSame(8, (int) $shippedProduct->fresh()->product_quantity);
        $this->assertEquals(40.0, SalePayment::firstOrFail()->amount);

        $completedProduct = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $completedProduct, 1);
        $this->post(route('sales.store'), $this->regularSalePayload([
            'total_amount' => 50,
            'paid_amount' => 50,
            'status' => 'Completed',
        ]))->assertRedirect(route('sales.index'));

        $completedSale = Sale::orderBy('id', 'desc')->firstOrFail();
        $this->assertSame('SL-00002', $completedSale->reference);
        $this->assertSame('Paid', $completedSale->payment_status);
        $this->assertEquals(0.0, $completedSale->due_amount);
        $this->assertSame(9, (int) $completedProduct->fresh()->product_quantity);
        $this->assertSame(2, SalePayment::count());
    }

    public function test_regular_sale_update_restores_old_stock_then_deducts_new_stock(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->regularSalePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
            'status' => 'Completed',
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $this->assertSame(8, (int) $product->fresh()->product_quantity);

        $this->addCartItem('sale', $product->fresh(), 3);
        $this->patch(route('sales.update', $sale), $this->regularSalePayload([
            'reference' => $sale->reference,
            'total_amount' => 150,
            'paid_amount' => 150,
            'status' => 'Completed',
        ]))->assertRedirect(route('sales.index'));

        $this->assertSame(7, (int) $product->fresh()->product_quantity);
        $this->assertSame(1, $sale->saleDetails()->count());
        $this->assertSame(3, (int) $sale->saleDetails()->first()->quantity);
        // SaleController@update reconciles the sale payment to the new applied amount.
        $this->assertEquals(150.0, SalePayment::firstOrFail()->amount);
    }

    public function test_regular_sale_update_to_pending_restores_old_stock_and_skips_new_deduction(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->regularSalePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
            'status' => 'Completed',
        ]))->assertRedirect();
        $sale = Sale::firstOrFail();
        $this->assertSame(8, (int) $product->fresh()->product_quantity);

        $this->addCartItem('sale', $product->fresh(), 3);
        $this->patch(route('sales.update', $sale), $this->regularSalePayload([
            'reference' => $sale->reference,
            'total_amount' => 150,
            'paid_amount' => 0,
            'status' => 'Pending',
        ]))->assertRedirect();

        $this->assertSame(10, (int) $product->fresh()->product_quantity);
        $this->assertSame(1, $sale->saleDetails()->count());
        $this->assertSame(3, (int) $sale->saleDetails()->first()->quantity);
        $this->assertSame('Pending', $sale->fresh()->status);
        $this->assertSame('Unpaid', $sale->fresh()->payment_status);
    }

    public function test_regular_sale_update_accepts_overpayment_and_stores_change_amount(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 1);
        $this->post(route('sales.store'), $this->regularSalePayload([
            'total_amount' => 50,
            'paid_amount' => 50,
            'status' => 'Completed',
        ]))->assertRedirect();
        $sale = Sale::firstOrFail();

        $this->addCartItem('sale', $product->fresh(), 1);
        $this->patch(route('sales.update', $sale), $this->regularSalePayload([
            'reference' => $sale->reference,
            'total_amount' => 50,
            'paid_amount' => 60,
            'status' => 'Completed',
        ]))->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertEquals(50.0, $sale->total_amount);
        $this->assertEquals(60.0, $sale->paid_amount);
        $this->assertEquals(0.0, $sale->due_amount);
        $this->assertEquals(10.0, $sale->change_amount);
        $this->assertSame(1000, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
    }

    public function test_regular_sale_destroy_soft_deletes_and_restores_stock(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->regularSalePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
            'status' => 'Completed',
        ]))->assertRedirect();
        $sale = Sale::firstOrFail();
        $paymentId = SalePayment::firstOrFail()->id;

        $this->delete(route('sales.destroy', $sale))->assertRedirect(route('sales.index'));

        $this->assertNull(Sale::find($sale->id));
        $this->assertNotNull(Sale::withTrashed()->find($sale->id));
        $this->assertNull(SalePayment::find($paymentId));
        $this->assertNotNull(SalePayment::withTrashed()->find($paymentId));
        $this->assertSame(1, SalePayment::withTrashed()->count());
        $this->assertSame(10, (int) $product->fresh()->product_quantity);
        $this->assertSame(1, SaleDetails::where('sale_id', $sale->id)->count());
    }

    public function test_sale_return_completed_adds_stock_and_pending_does_not(): void
    {
        $customer = $this->createCustomer();
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale_return', $product, 2);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'total_amount' => 100,
            'paid_amount' => 40,
            'status' => 'Completed',
        ]))->assertRedirect(route('sale-returns.index'));

        $saleReturn = SaleReturn::firstOrFail();
        $this->assertSame('SLRN-00001', $saleReturn->reference);
        $this->assertSame('Partial', $saleReturn->payment_status);
        $this->assertSame(12, (int) $product->fresh()->product_quantity);
        $this->assertSame(2, (int) SaleReturnDetail::firstOrFail()->quantity);
        $this->assertEquals(40.0, SaleReturnPayment::firstOrFail()->amount);

        $pendingProduct = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale_return', $pendingProduct, 3);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'total_amount' => 150,
            'paid_amount' => 0,
            'status' => 'Pending',
        ]))->assertRedirect(route('sale-returns.index'));

        $secondReturn = SaleReturn::orderBy('id', 'desc')->firstOrFail();
        $this->assertSame('SLRN-00002', $secondReturn->reference);
        $this->assertSame('Unpaid', $secondReturn->payment_status);
        $this->assertSame(10, (int) $pendingProduct->fresh()->product_quantity);
        $this->assertSame(1, SaleReturnPayment::count());
    }

    public function test_sale_return_update_reverses_old_completed_stock_and_applies_new_stock(): void
    {
        $customer = $this->createCustomer();
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale_return', $product, 2);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'total_amount' => 100,
            'paid_amount' => 0,
            'status' => 'Completed',
        ]))->assertRedirect();
        $saleReturn = SaleReturn::firstOrFail();
        $this->assertSame(12, (int) $product->fresh()->product_quantity);

        $this->addCartItem('sale_return', $product->fresh(), 3);
        $this->patch(route('sale-returns.update', $saleReturn), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'reference' => $saleReturn->reference,
            'total_amount' => 150,
            'paid_amount' => 0,
            'status' => 'Completed',
        ]))->assertRedirect(route('sale-returns.index'));

        // 12 - 2 (old) + 3 (new) = 13.
        $this->assertSame(13, (int) $product->fresh()->product_quantity);
        $this->assertSame(1, $saleReturn->saleReturnDetails()->count());
        $this->assertSame(3, (int) $saleReturn->saleReturnDetails()->first()->quantity);
    }

    public function test_purchase_completed_adds_stock_and_pending_does_not(): void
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
            'status' => 'Completed',
        ]))->assertRedirect(route('purchases.index'));

        $purchase = Purchase::firstOrFail();
        $this->assertSame('PR-00001', $purchase->reference);
        $this->assertSame('Paid', $purchase->payment_status);
        $this->assertSame(15, (int) $product->fresh()->product_quantity);
        $this->assertSame(5, (int) PurchaseDetail::firstOrFail()->quantity);
        $this->assertEquals(20.0, PurchasePayment::firstOrFail()->amount);

        $pendingProduct = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->addCartItem('purchase', $pendingProduct, 5, 4.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 20,
            'paid_amount' => 0,
            'status' => 'Pending',
        ]))->assertRedirect(route('purchases.index'));

        $secondPurchase = Purchase::orderBy('id', 'desc')->firstOrFail();
        $this->assertSame('PR-00002', $secondPurchase->reference);
        $this->assertSame('Unpaid', $secondPurchase->payment_status);
        $this->assertSame(10, (int) $pendingProduct->fresh()->product_quantity);
        $this->assertSame(1, PurchasePayment::count());
    }

    public function test_purchase_update_reverses_old_completed_stock_and_applies_new_stock(): void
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
            'status' => 'Completed',
        ]))->assertRedirect();
        $purchase = Purchase::firstOrFail();
        $this->assertSame(15, (int) $product->fresh()->product_quantity);

        $this->addCartItem('purchase', $product->fresh(), 2, 4.0);
        $this->patch(route('purchases.update', $purchase), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchase->reference,
            'total_amount' => 8,
            'paid_amount' => 8,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchases.index'));

        // 15 - 5 (old) + 2 (new) = 12.
        $this->assertSame(12, (int) $product->fresh()->product_quantity);
        $this->assertSame(1, $purchase->purchaseDetails()->count());
        $this->assertSame(2, (int) $purchase->purchaseDetails()->first()->quantity);
    }

    public function test_purchase_return_shipped_or_completed_subtracts_stock_and_pending_does_not(): void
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
            'paid_amount' => 0,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchase-returns.index'));
        $this->assertSame(7, (int) $product->fresh()->product_quantity);

        $this->addCartItem('purchase_return', $product->fresh(), 2, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 8,
            'paid_amount' => 0,
            'status' => 'Shipped',
        ]))->assertRedirect(route('purchase-returns.index'));
        $this->assertSame(5, (int) $product->fresh()->product_quantity);

        $this->addCartItem('purchase_return', $product->fresh(), 4, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 16,
            'paid_amount' => 0,
            'status' => 'Pending',
        ]))->assertRedirect(route('purchase-returns.index'));

        $this->assertSame(5, (int) $product->fresh()->product_quantity);
        $this->assertSame(
            ['PRRN-00001', 'PRRN-00002', 'PRRN-00003'],
            PurchaseReturn::orderBy('id')->pluck('reference')->all()
        );
        $this->assertSame(3, PurchaseReturnDetail::count());
    }

    public function test_adjustment_add_sub_and_update_reverses_previous_adjustment(): void
    {
        $product = $this->createProduct([
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->post(route('adjustments.store'), [
            'reference' => 'IGNORED',
            'date' => '2026-12-17',
            'note' => 'Add stock',
            'product_ids' => [$product->id],
            'quantities' => [5],
            'types' => ['add'],
        ])->assertRedirect(route('adjustments.index'));

        $adjustment = Adjustment::firstOrFail();
        $this->assertSame('ADJ-00001', $adjustment->reference);
        $this->assertSame(15, (int) $product->fresh()->product_quantity);
        $this->assertSame(5, (int) AdjustedProduct::firstOrFail()->quantity);
        $this->assertSame('add', AdjustedProduct::firstOrFail()->type);

        $this->patch(route('adjustments.update', $adjustment), [
            'reference' => $adjustment->reference,
            'date' => '2026-12-17',
            'note' => 'Subtract stock',
            'product_ids' => [$product->id],
            'quantities' => [2],
            'types' => ['sub'],
        ])->assertRedirect(route('adjustments.index'));

        // 15 - 5 (reverse old add) - 2 (new sub) = 8.
        $this->assertSame(8, (int) $product->fresh()->product_quantity);
        $this->assertSame(1, $adjustment->adjustedProducts()->count());
        $this->assertSame('sub', $adjustment->adjustedProducts()->first()->type);

        $this->post(route('adjustments.store'), [
            'reference' => 'IGNORED',
            'date' => '2026-12-17',
            'note' => null,
            'product_ids' => [$product->id],
            'quantities' => [1],
            'types' => ['sub'],
        ])->assertRedirect(route('adjustments.index'));

        $this->assertSame(7, (int) $product->fresh()->product_quantity);
        $this->assertSame('ADJ-00002', Adjustment::orderBy('id', 'desc')->firstOrFail()->reference);
    }

    public function test_product_store_accepts_unit_label_and_integer_quantity_and_converts_money_to_cents(): void
    {
        $category = $this->createCategory();

        $this->post(route('products.store'), [
            'product_name' => 'Cooking Oil',
            'product_code' => 'OIL-1L',
            'category_id' => $category->id,
            'product_barcode_symbology' => 'C128',
            'product_unit' => 'case',
            'product_quantity' => 7,
            'product_cost' => 5.5,
            'product_price' => 12.25,
            'product_stock_alert' => 1,
            'product_minimum_purchase_as_wholesale' => 3,
            'product_wholesale_price' => 10,
            'product_order_tax' => 12,
            'product_tax_type' => 1,
            'product_note' => null,
        ])->assertRedirect(route('products.index'));

        $product = Product::firstOrFail();
        $raw = DB::table('products')->where('id', $product->id)->first();

        $this->assertSame('case', $product->product_unit);
        $this->assertSame(7, (int) $product->product_quantity);
        $this->assertSame(550, (int) $raw->product_cost);
        $this->assertSame(1225, (int) $raw->product_price);
        $this->assertEquals(5.5, $product->product_cost);
        $this->assertEquals(12.25, $product->product_price);
        $this->assertSame(3, (int) $raw->product_minimum_purchase_as_wholesale);
        // Current behavior: product_wholesale_price has no cents mutator.
        $this->assertSame(10, (int) $raw->product_wholesale_price);
        $this->assertSame(10, (int) $product->product_wholesale_price);
        $this->assertSame(12, (int) $raw->product_order_tax);
        $this->assertSame(1, (int) $raw->product_tax_type);
    }

    public function test_product_validation_allows_decimal_kg_and_rejects_decimal_discrete_units(): void
    {
        $category = $this->createCategory();

        $base = [
            'product_name' => 'Flour',
            'product_code' => 'FLOUR-1',
            'category_id' => $category->id,
            'product_barcode_symbology' => 'C128',
            'product_unit' => 'kg',
            'product_quantity' => 5,
            'product_cost' => 5,
            'product_price' => 8,
            'product_stock_alert' => 1,
        ];

        // Decimal quantities are allowed for kg units.
        $this->post(route('products.store'), array_merge($base, [
            'product_quantity' => '2.5',
        ]))->assertRedirect(route('products.index'));

        $created = Product::where('product_code', 'FLOUR-1')->firstOrFail();
        $this->assertEquals(2.5, (float) $created->product_quantity);

        // Fractional quantities remain invalid for discrete units such as pc.
        $this->post(route('products.store'), array_merge($base, [
            'product_code' => 'FLOUR-2',
            'product_unit' => 'pc',
            'product_quantity' => 2.5,
        ]))->assertSessionHasErrors('product_quantity');

        $this->post(route('products.store'), array_merge($base, [
            'product_code' => 'FLOUR-3',
            'product_unit' => 'pc',
            'product_quantity' => '2.5',
        ]))->assertSessionHasErrors('product_quantity');

        $this->post(route('products.store'), array_merge($base, [
            'product_code' => 'FLOUR-4',
            'product_unit' => '',
        ]))->assertSessionHasErrors('product_unit');

        $this->post(route('products.store'), array_merge($base, [
            'product_code' => 'FLOUR-5',
            'product_unit' => 123,
        ]))->assertSessionHasErrors('product_unit');

        $this->assertSame(1, Product::count());
    }

    public function test_unit_metadata_applies_explicit_conversion_factor_to_pricing_and_stock(): void
    {
        $pc = Unit::where('short_name', 'pc')->firstOrFail();
        $case = Unit::where('short_name', 'case')->firstOrFail();
        $case->update(['conversion_factor' => 12]);

        $category = $this->createCategory();
        $product = $this->createProduct([
            'category_id' => $category->id,
            'product_name' => 'Unit Test Product',
            'product_code' => 'UNIT-1',
            'product_unit' => 'pc',
            'product_cost' => 5,
            'product_price' => 10,
            'product_quantity' => 60,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        \Modules\Product\Entities\ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $case->id,
            'conversion_factor' => 12,
            'b2c_price' => 12000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $component = Livewire::test(Checkout::class, [
            'cartInstance' => 'sale',
            'customers' => collect(),
        ]);
        $component->call('productSelected', $product->toArray(), $case->id);

        $item = Cart::instance('sale')->content()->first();
        $this->assertSame('case', $item->options->unit);
        $this->assertEquals(120.0, $item->price);
        $this->assertSame(1, $item->qty);
        $this->assertEquals(12.0, $item->options->conversion_factor);
        $this->assertSame('120.00', Cart::instance('sale')->total());

        $this->post(route('app.pos.store'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 120,
            'paid_amount' => 120,
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect();

        $detail = SaleDetails::firstOrFail();
        $this->assertSame(1, (int) DB::table('sale_details')->where('id', $detail->id)->value('quantity'));
        $this->assertSame(12, (int) DB::table('sale_details')->where('id', $detail->id)->value('base_quantity'));
        $this->assertSame(12000, (int) DB::table('sale_details')->where('id', $detail->id)->value('price'));
        // Stock is deducted in base units: 1 case = 12 pieces.
        $this->assertSame(48, (int) $product->fresh()->product_quantity);
    }

    public function test_hold_and_void_routes_exist_and_pos_store_still_creates_completed_sale(): void
    {
        $this->assertTrue(Route::has('app.pos.hold'));
        $this->assertTrue(Route::has('app.pos.held'));
        $this->assertTrue(Route::has('app.pos.resume'));
        $this->assertTrue(Route::has('app.pos.void'));
        $this->assertFalse(Route::has('pos.hold'));
        $this->assertFalse(Route::has('pos.void'));

        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 5,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = Livewire::test(Checkout::class, [
            'cartInstance' => 'sale',
            'customers' => collect(),
        ]);
        $component->call('productSelected', $product->toArray());

        $this->post(route('app.pos.store'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 10,
            'payment_method' => 'Cash',
            'note' => null,
            'status' => 'On Hold',
        ])->assertRedirect();

        $this->assertSame('Completed', Sale::firstOrFail()->status);
    }
}
