<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Adjustment\Entities\Adjustment;
use Modules\Product\Entities\Product;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class AuditReasonFieldTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'sale_return', 'purchase', 'purchase_return', 'quotation'] as $instance) {
            Cart::instance($instance)->destroy();
        }

        $this->actingAs($this->adminUser());
    }

    private function latestLog(string $modelClass, int $id, string $action): AuditLog
    {
        return AuditLog::query()
            ->where('auditable_type', $modelClass)
            ->where('auditable_id', $id)
            ->where('action', $action)
            ->latest('id')
            ->firstOrFail();
    }

    private function productPayload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'product_barcode_symbology' => $product->product_barcode_symbology,
            'product_unit' => $product->product_unit,
            'product_quantity' => $product->product_quantity,
            'product_cost' => (float) $product->product_cost,
            'product_price' => 18,
            'product_stock_alert' => (int) $product->product_stock_alert,
            'product_minimum_purchase_as_wholesale' => (int) $product->product_minimum_purchase_as_wholesale,
            'product_wholesale_price' => (float) $product->product_wholesale_price,
            'product_order_tax' => 0,
            'product_tax_type' => $product->product_tax_type,
            'category_id' => $product->category_id,
            'product_note' => null,
        ], $overrides);
    }

    public function test_sensitive_edit_and_delete_forms_include_reason_fields(): void
    {
        $product = $this->createProduct();
        $sale = Sale::create([
            'date' => '2026-12-20',
            'reference' => 'SALE-REASON',
            'customer_name' => 'N/A',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 0,
            'total_amount' => 10000,
            'due_amount' => 10000,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);
        $payment = SalePayment::create([
            'date' => '2026-12-20',
            'reference' => 'PAY-REASON',
            'amount' => 40,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ]);

        $this->get(route('products.edit', $product))
            ->assertOk()
            ->assertSee('Reason for product change')
            ->assertSee('name="reason"', false);

        $this->get(route('products.index'))
            ->assertOk()
            ->assertSee('Reason for price change')
            ->assertSee('data-confirm-reason-input', false);

        $this->get(route('sale-payments.edit', [$sale->id, $payment->id]))
            ->assertOk()
            ->assertSee('Reason for payment change')
            ->assertSee('name="reason"', false);

        $adjustment = Adjustment::create([
            'date' => '2026-12-20',
            'note' => 'Count',
            'created_by' => $this->adminUser()->id,
        ]);
        $this->get(route('adjustments.edit', $adjustment))
            ->assertOk()
            ->assertSee('Reason for adjustment change')
            ->assertSee('name="reason"', false);

        $customer = $this->createCustomer();
        $this->addCartItem('sale_return', $product->fresh(), 1, 10.0);
        $this->post(route('sale-returns.store'), [
            'customer_id' => $customer->id,
            'date' => '2026-12-20',
            'reference' => 'SR-REASON',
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
        ])->assertRedirect(route('sale-returns.index'));
        $saleReturn = SaleReturn::firstOrFail();

        $this->get(route('sale-returns.edit', $saleReturn))
            ->assertOk()
            ->assertSee('Reason for return change')
            ->assertSee('name="reason"', false);

        $purchaseReturn = PurchaseReturn::create([
            'date' => '2026-12-20',
            'reference' => 'PR-REASON',
            'supplier_name' => 'Supplier',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 0,
            'total_amount' => 1000,
            'due_amount' => 1000,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Cash',
            'note' => null,
            'created_by' => $this->adminUser()->id,
        ]);
        $this->get(route('purchase-returns.edit', $purchaseReturn))
            ->assertOk()
            ->assertSee('Reason for return change')
            ->assertSee('name="reason"', false);

        foreach ([
            ['product::products.partials.actions', ['data' => $product]],
            ['sale::payments.partials.actions', ['data' => $payment]],
            ['adjustment::partials.actions', ['data' => $adjustment]],
            ['salesreturn::partials.actions', ['data' => $saleReturn]],
        ] as [$view, $data]) {
            $html = view($view, $data)->render();
            $this->assertStringContainsString('data-confirm-reason=', $html);
            $this->assertStringContainsString('name="reason"', $html);
        }
    }

    public function test_reason_field_values_are_stored_in_audit_logs(): void
    {
        $sale = Sale::create([
            'date' => '2026-12-20',
            'reference' => 'SALE-REASON',
            'customer_name' => 'N/A',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 0,
            'total_amount' => 10000,
            'due_amount' => 10000,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);

        $this->post(route('sale-payments.store'), [
            'date' => '2026-12-20',
            'reference' => 'PAY-REASON',
            'amount' => '40.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
            'reason' => 'Initial collection',
        ])->assertRedirect(route('sales.index'));
        $payment = SalePayment::where('reference', 'PAY-REASON')->firstOrFail();

        $this->patch(route('sale-payments.update', $payment), [
            'date' => '2026-12-20',
            'reference' => 'PAY-REASON',
            'amount' => '60.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
            'reason' => 'Corrected payment entry',
        ])->assertRedirect(route('sales.index'));
        $this->assertSame('Corrected payment entry', $this->latestLog(SalePayment::class, $payment->id, 'updated')->reason);

        $this->delete(route('sale-payments.destroy', $payment), ['reason' => 'Entered twice'])
            ->assertRedirect(route('sales.index'));
        $this->assertSame('Entered twice', $this->latestLog(SalePayment::class, $payment->id, 'deleted')->reason);

        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 8,
        ]);
        $this->patch(route('products.update', $product), $this->productPayload($product, [
            'reason' => 'Price increase for new stock',
        ]))->assertRedirect(route('products.index'));
        $this->assertSame('Price increase for new stock', $this->latestLog(Product::class, $product->id, 'updated')->reason);

        $this->delete(route('products.destroy', $product), ['reason' => 'Product discontinued'])
            ->assertRedirect(route('products.index'));
        $this->assertSame('Product discontinued', $this->latestLog(Product::class, $product->id, 'deleted')->reason);

        $customer = $this->createCustomer();
        $returnProduct = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 8,
        ]);
        $this->addCartItem('sale', $returnProduct, 2, 10.0);
        $this->post(route('sales.store'), [
            'customer_id' => $customer->id,
            'date' => '2026-12-20',
            'reference' => 'SALE-RETURN-REASON',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 20,
            'paid_amount' => 20,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ])->assertRedirect(route('sales.index'));
        $saleForReturn = Sale::orderByDesc('id')->firstOrFail();

        $this->addCartItem('sale_return', $returnProduct->fresh(), 1, 10.0);
        $this->post(route('sale-returns.store'), [
            'customer_id' => $customer->id,
            'sale_id' => $saleForReturn->id,
            'date' => '2026-12-20',
            'reference' => 'SR-REASON',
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
            'reason' => 'Customer return',
        ])->assertRedirect(route('sale-returns.index'));
        $saleReturn = SaleReturn::firstOrFail();

        $this->addCartItem('sale_return', $returnProduct->fresh(), 1, 10.0);
        $this->patch(route('sale-returns.update', $saleReturn), [
            'customer_id' => $customer->id,
            'sale_id' => $saleForReturn->id,
            'date' => '2026-12-20',
            'reference' => $saleReturn->reference,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
            'return_condition' => 'damaged',
            'restock' => '0',
            'reason' => 'Item condition changed after inspection',
        ])->assertRedirect(route('sale-returns.index'));
        $this->assertSame(
            'Item condition changed after inspection',
            $this->latestLog(SaleReturn::class, $saleReturn->id, 'updated')->reason
        );

        $this->delete(route('sale-returns.destroy', $saleReturn), ['reason' => 'Return cancelled'])
            ->assertRedirect(route('sale-returns.index'));
        $this->assertSame('Return cancelled', $this->latestLog(SaleReturn::class, $saleReturn->id, 'deleted')->reason);

        $adjustProduct = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 8,
        ]);
        $this->post(route('adjustments.store'), [
            'reference' => 'ADJ',
            'date' => '2026-12-20',
            'note' => 'Count',
            'product_ids' => [$adjustProduct->id],
            'quantities' => [2],
            'types' => ['add'],
            'reason' => 'Physical count correction',
        ])->assertRedirect(route('adjustments.index'));
        $adjustment = Adjustment::firstOrFail();

        $this->patch(route('adjustments.update', $adjustment), [
            'reference' => $adjustment->reference,
            'date' => '2026-12-20',
            'note' => 'Corrected count',
            'product_ids' => [$adjustProduct->id],
            'quantities' => [1],
            'types' => ['sub'],
            'reason' => 'Recount found one extra item',
        ])->assertRedirect(route('adjustments.index'));
        $this->assertSame(
            'Recount found one extra item',
            $this->latestLog(Adjustment::class, $adjustment->id, 'updated')->reason
        );

        $this->delete(route('adjustments.destroy', $adjustment), ['reason' => 'Wrong adjustment entry'])
            ->assertRedirect(route('adjustments.index'));
        $this->assertSame('Wrong adjustment entry', $this->latestLog(Adjustment::class, $adjustment->id, 'deleted')->reason);
    }
}
