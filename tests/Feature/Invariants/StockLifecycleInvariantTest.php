<?php

namespace Tests\Feature\Invariants;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class StockLifecycleInvariantTest extends TestCase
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
            'reference' => 'INV-REF',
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

    private function saleReturnPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->createCustomer()->id,
            'date' => '2026-12-20',
            'reference' => 'SR-REF',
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
            'date' => '2026-12-20',
            'reference' => 'PO-REF',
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
            'date' => '2026-12-20',
            'reference' => 'PR-REF',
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

    private function assertLedgerMatchesStock(Product $product): void
    {
        $ledgerDelta = (float) DB::table('stock_movements')
            ->where('product_id', $product->id)
            ->sum('base_quantity_delta');

        $this->assertEqualsWithDelta(
            (float) $product->fresh()->product_quantity,
            $ledgerDelta,
            0.0001,
            'SUM(stock_movements.base_quantity_delta) must equal products.product_quantity.'
        );
    }

    private function assertMovement(Product $product, string $sourceType, ?int $sourceId, float $delta): void
    {
        $query = DB::table('stock_movements')
            ->where('product_id', $product->id)
            ->where('source_type', $sourceType);

        if ($sourceId !== null) {
            $query->where('source_id', $sourceId);
        }

        $movement = $query->orderByDesc('id')->first();

        $this->assertNotNull($movement, "Missing stock movement {$sourceType}.");
        $this->assertEqualsWithDelta($delta, (float) $movement->base_quantity_delta, 0.0001);
        $this->assertNotNull($movement->occurred_at);
    }

    public function test_admin_sale_records_ledger_and_blocks_insufficient_stock(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $product, 2);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
            'status' => 'Completed',
        ]))->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
        $this->assertMovement($product, 'sale', $sale->id, -2.0);
        $this->assertLedgerMatchesStock($product);

        $smallProduct = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 1,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        $this->addCartItem('sale', $smallProduct, 2);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
            'status' => 'Completed',
        ]))->assertSessionHasErrors();

        $this->assertSame(1, Sale::count());
        $this->assertEquals(1.0, (float) $smallProduct->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($smallProduct);
    }

    public function test_admin_sale_update_and_delete_reverse_stock_through_ledger(): void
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
            'status' => 'Completed',
        ]))->assertRedirect(route('sales.index'));
        $sale = Sale::firstOrFail();
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);

        $this->addCartItem('sale', $product->fresh(), 3);
        $this->patch(route('sales.update', $sale), $this->salePayload([
            'reference' => $sale->reference,
            'total_amount' => 150,
            'paid_amount' => 150,
            'status' => 'Completed',
        ]))->assertRedirect(route('sales.index'));

        $this->assertEquals(7.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->delete(route('sales.destroy', $sale))->assertRedirect(route('sales.index'));

        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);
        $this->assertNull(Sale::find($sale->id));
    }

    public function test_sale_return_create_update_and_delete_reverse_stock_through_ledger(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);
        $customer = $this->createCustomer();

        $this->addCartItem('sale_return', $product, 2);
        $this->post(route('sale-returns.store'), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'total_amount' => 100,
            'status' => 'Completed',
        ]))->assertRedirect(route('sale-returns.index'));
        $saleReturn = SaleReturn::firstOrFail();

        $this->assertEquals(12.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->addCartItem('sale_return', $product->fresh(), 3);
        $this->patch(route('sale-returns.update', $saleReturn), $this->saleReturnPayload([
            'customer_id' => $customer->id,
            'reference' => $saleReturn->reference,
            'total_amount' => 150,
            'status' => 'Completed',
        ]))->assertRedirect(route('sale-returns.index'));

        $this->assertEquals(13.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->delete(route('sale-returns.destroy', $saleReturn))->assertRedirect(route('sale-returns.index'));

        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);
        $this->assertNull(SaleReturn::find($saleReturn->id));
    }

    public function test_purchase_create_update_and_delete_reverse_stock_and_block_negative_delete(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 4,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);
        $supplier = $this->createSupplier();

        $this->addCartItem('purchase', $product, 5, 4.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 20,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchases.index'));
        $purchase = Purchase::firstOrFail();

        $this->assertEquals(15.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->addCartItem('purchase', $product->fresh(), 2, 4.0);
        $this->patch(route('purchases.update', $purchase), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchase->reference,
            'total_amount' => 8,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchases.index'));

        $this->assertEquals(12.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->delete(route('purchases.destroy', $purchase))->assertRedirect(route('purchases.index'));

        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);
        $this->assertNull(Purchase::find($purchase->id));

        $secondProduct = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 4,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);
        $this->addCartItem('purchase', $secondProduct, 5, 4.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 20,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchases.index'));
        $secondPurchase = Purchase::orderByDesc('id')->firstOrFail();

        $this->addCartItem('sale', $secondProduct->fresh(), 12);
        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 120,
            'paid_amount' => 120,
            'status' => 'Completed',
        ]))->assertRedirect(route('sales.index'));
        $this->assertEquals(3.0, (float) $secondProduct->fresh()->product_quantity);

        $this->delete(route('purchases.destroy', $secondPurchase))->assertSessionHasErrors();

        $this->assertNotNull(Purchase::find($secondPurchase->id));
        $this->assertEquals(3.0, (float) $secondProduct->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($secondProduct);
    }

    public function test_purchase_return_enforces_available_stock_and_reverses_on_update_delete(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 4,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);
        $supplier = $this->createSupplier();

        $this->addCartItem('purchase_return', $product, 3, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 12,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchase-returns.index'));
        $purchaseReturn = PurchaseReturn::firstOrFail();

        $this->assertEquals(7.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->addCartItem('purchase_return', $product->fresh(), 2, 4.0);
        $this->patch(route('purchase-returns.update', $purchaseReturn), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'reference' => $purchaseReturn->reference,
            'total_amount' => 8,
            'status' => 'Completed',
        ]))->assertRedirect(route('purchase-returns.index'));

        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->delete(route('purchase-returns.destroy', $purchaseReturn))->assertRedirect(route('purchase-returns.index'));

        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);
        $this->assertNull(PurchaseReturn::find($purchaseReturn->id));

        $this->addCartItem('purchase_return', $product->fresh(), 11, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 44,
            'status' => 'Completed',
        ]))->assertSessionHasErrors();

        $this->assertSame(0, PurchaseReturn::count());
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);
    }

    public function test_adjustment_reverses_on_update_and_delete_and_blocks_over_subtraction(): void
    {
        $product = $this->createProduct([
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $this->post(route('adjustments.store'), [
            'reference' => 'IGNORED',
            'date' => '2026-12-20',
            'note' => 'Add stock',
            'product_ids' => [$product->id],
            'quantities' => [5],
            'types' => ['add'],
        ])->assertRedirect(route('adjustments.index'));
        $adjustment = \Modules\Adjustment\Entities\Adjustment::firstOrFail();

        $this->assertEquals(15.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->patch(route('adjustments.update', $adjustment), [
            'reference' => $adjustment->reference,
            'date' => '2026-12-20',
            'note' => 'Subtract stock',
            'product_ids' => [$product->id],
            'quantities' => [2],
            'types' => ['sub'],
        ])->assertRedirect(route('adjustments.index'));

        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->delete(route('adjustments.destroy', $adjustment))->assertRedirect(route('adjustments.index'));

        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);
        $this->assertNull(\Modules\Adjustment\Entities\Adjustment::find($adjustment->id));

        $this->post(route('adjustments.store'), [
            'reference' => 'IGNORED',
            'date' => '2026-12-20',
            'note' => null,
            'product_ids' => [$product->id],
            'quantities' => [11],
            'types' => ['sub'],
        ])->assertSessionHasErrors();

        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);
    }

    public function test_pos_void_restores_stock_once_through_ledger(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $this->addCartItem('sale', $product, 1);

        $this->post(route('app.pos.store'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 10,
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertEquals(9.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Damaged item'])
            ->assertRedirect(route('sales.index'));
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertMovement($product, 'sale', $sale->id, 1.0);
        $this->assertLedgerMatchesStock($product);

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Second attempt'])
            ->assertRedirect(route('sales.index'));
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertLedgerMatchesStock($product);
    }
}
