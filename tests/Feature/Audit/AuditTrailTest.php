<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Support\Audit\Auditable;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Adjustment\Entities\AdjustedProduct;
use Modules\Adjustment\Entities\Adjustment;
use Modules\Expense\Entities\Expense;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchaseDetail;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnDetail;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Quotation\Entities\Quotation;
use Modules\Quotation\Entities\QuotationDetails;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class AuditTrailTest extends TestCase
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

    private function assertLogShape(AuditLog $log, string $action): void
    {
        $this->assertSame($this->adminUser()->id, (int) $log->user_id);
        $this->assertNotEmpty($log->reason);
        $this->assertNotNull($log->created_at);

        if ($action === 'created') {
            $this->assertNull($log->before_json);
            $this->assertIsArray($log->after_json);
        } elseif ($action === 'deleted') {
            $this->assertIsArray($log->before_json);
            $this->assertIsArray($log->after_json);
        } else {
            $this->assertIsArray($log->before_json);
            $this->assertIsArray($log->after_json);
        }
    }

    public function test_required_models_use_the_auditable_observer(): void
    {
        $models = [
            Sale::class,
            SaleDetails::class,
            SalePayment::class,
            SaleReturn::class,
            SaleReturnDetail::class,
            SaleReturnPayment::class,
            Purchase::class,
            PurchaseDetail::class,
            PurchasePayment::class,
            PurchaseReturn::class,
            PurchaseReturnDetail::class,
            PurchaseReturnPayment::class,
            Expense::class,
            Adjustment::class,
            AdjustedProduct::class,
            Product::class,
            Quotation::class,
            QuotationDetails::class,
        ];

        foreach ($models as $model) {
            $this->assertContains(Auditable::class, class_uses_recursive($model), $model);
        }
    }

    public function test_sale_and_payment_mutations_write_actor_reason_timestamp_and_snapshots(): void
    {
        $admin = $this->adminUser();
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 50,
        ]);

        $this->addCartItem('sale', $product, 1);
        $this->post(route('sales.store'), [
            'customer_id' => null,
            'date' => '2026-12-20',
            'reference' => 'SALE-REQ',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 100,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
            'reason' => 'Manual sale entry',
        ])->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $payment = SalePayment::firstOrFail();
        $detail = SaleDetails::firstOrFail();

        $saleCreated = $this->latestLog(Sale::class, $sale->id, 'created');
        $this->assertLogShape($saleCreated, 'created');
        $this->assertSame('Manual sale entry', $saleCreated->reason);
        $this->assertSame(10000, (int) $saleCreated->after_json['total_amount']);

        $this->assertLogShape($this->latestLog(SaleDetails::class, $detail->id, 'created'), 'created');
        $this->assertLogShape($this->latestLog(SalePayment::class, $payment->id, 'created'), 'created');

        $this->addCartItem('sale', $product->fresh(), 2);
        $this->patch(route('sales.update', $sale), [
            'customer_id' => null,
            'date' => '2026-12-20',
            'reference' => $sale->reference,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 200,
            'paid_amount' => 200,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ])->assertRedirect(route('sales.index'));

        $saleUpdated = $this->latestLog(Sale::class, $sale->id, 'updated');
        $this->assertLogShape($saleUpdated, 'updated');
        $this->assertSame(10000, (int) $saleUpdated->before_json['total_amount']);
        $this->assertSame(20000, (int) $saleUpdated->after_json['total_amount']);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => SaleDetails::class,
            'auditable_id' => $detail->id,
            'action' => 'deleted',
        ]);

        $ledgerSale = Sale::create([
            'date' => '2026-12-20',
            'reference' => 'LEDGER-AUDIT',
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
            'created_by' => $admin->id,
        ]);

        $this->post(route('sale-payments.store'), [
            'date' => '2026-12-20',
            'reference' => 'PAY-AUDIT-1',
            'amount' => '40.00',
            'note' => null,
            'sale_id' => $ledgerSale->id,
            'payment_method' => 'Cash',
            'reason' => 'Initial collection',
        ])->assertRedirect(route('sales.index'));

        $ledgerPayment = SalePayment::where('reference', 'PAY-AUDIT-1')->firstOrFail();
        $paymentCreated = $this->latestLog(SalePayment::class, $ledgerPayment->id, 'created');
        $this->assertLogShape($paymentCreated, 'created');
        $this->assertSame('Initial collection', $paymentCreated->reason);
        $this->assertSame(4000, (int) $paymentCreated->after_json['amount']);

        $this->patch(route('sale-payments.update', $ledgerPayment), [
            'date' => '2026-12-20',
            'reference' => 'PAY-AUDIT-1',
            'amount' => '60.00',
            'note' => null,
            'sale_id' => $ledgerSale->id,
            'payment_method' => 'Cash',
        ])->assertRedirect(route('sales.index'));

        $paymentUpdated = $this->latestLog(SalePayment::class, $ledgerPayment->id, 'updated');
        $this->assertLogShape($paymentUpdated, 'updated');
        $this->assertSame(4000, (int) $paymentUpdated->before_json['amount']);
        $this->assertSame(6000, (int) $paymentUpdated->after_json['amount']);

        $this->delete(route('sale-payments.destroy', $ledgerPayment->fresh()))->assertRedirect(route('sales.index'));
        $paymentDeleted = $this->latestLog(SalePayment::class, $ledgerPayment->id, 'deleted');
        $this->assertLogShape($paymentDeleted, 'deleted');
        $this->assertSame(6000, (int) $paymentDeleted->before_json['amount']);

        $this->delete(route('sales.destroy', $sale->fresh()))->assertRedirect(route('sales.index'));
        $saleDeleted = $this->latestLog(Sale::class, $sale->id, 'deleted');
        $this->assertLogShape($saleDeleted, 'deleted');
        $this->assertSame(20000, (int) $saleDeleted->before_json['total_amount']);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => SalePayment::class,
            'auditable_id' => $payment->id,
            'action' => 'deleted',
        ]);
    }

    public function test_returns_purchases_expenses_adjustments_products_and_quotations_are_audited(): void
    {
        $customer = $this->createCustomer();
        $supplier = $this->createSupplier();
        $product = $this->createProduct([
            'product_price' => 50,
            'product_cost' => 4,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 40,
        ]);

        // Sale return create/delete.
        $this->addCartItem('sale_return', $product, 1);
        $this->post(route('sale-returns.store'), [
            'customer_id' => $customer->id,
            'date' => '2026-12-20',
            'reference' => 'SR-AUDIT',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 50,
            'paid_amount' => 20,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
            'reason' => 'Damaged item return',
        ])->assertRedirect(route('sale-returns.index'));

        $saleReturn = SaleReturn::firstOrFail();
        $saleReturnDetail = SaleReturnDetail::firstOrFail();
        $saleReturnPayment = SaleReturnPayment::firstOrFail();
        $saleReturnCreated = $this->latestLog(SaleReturn::class, $saleReturn->id, 'created');
        $this->assertLogShape($saleReturnCreated, 'created');
        $this->assertSame('Damaged item return', $saleReturnCreated->reason);
        $this->assertLogShape($this->latestLog(SaleReturnDetail::class, $saleReturnDetail->id, 'created'), 'created');
        $this->assertLogShape($this->latestLog(SaleReturnPayment::class, $saleReturnPayment->id, 'created'), 'created');
        $this->delete(route('sale-returns.destroy', $saleReturn))->assertRedirect(route('sale-returns.index'));
        $this->assertLogShape($this->latestLog(SaleReturn::class, $saleReturn->id, 'deleted'), 'deleted');

        // Purchase create/update/delete.
        $this->addCartItem('purchase', $product->fresh(), 2, 4.0);
        $this->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'date' => '2026-12-20',
            'reference' => 'PUR-AUDIT',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 8,
            'paid_amount' => 8,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect(route('purchases.index'));

        $purchase = Purchase::firstOrFail();
        $purchaseDetail = PurchaseDetail::firstOrFail();
        $purchasePayment = PurchasePayment::firstOrFail();
        $this->assertLogShape($this->latestLog(Purchase::class, $purchase->id, 'created'), 'created');
        $this->assertLogShape($this->latestLog(PurchaseDetail::class, $purchaseDetail->id, 'created'), 'created');
        $this->assertLogShape($this->latestLog(PurchasePayment::class, $purchasePayment->id, 'created'), 'created');
        $this->patch(route('purchases.update', $purchase), [
            'supplier_id' => $supplier->id,
            'date' => '2026-12-20',
            'reference' => $purchase->reference,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 4,
            'paid_amount' => 4,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect(route('purchases.index'));
        $purchaseUpdated = $this->latestLog(Purchase::class, $purchase->id, 'updated');
        $this->assertLogShape($purchaseUpdated, 'updated');
        $this->assertNotNull($purchaseUpdated->before_json);
        $this->delete(route('purchases.destroy', $purchase->fresh()))->assertRedirect(route('purchases.index'));
        $this->assertLogShape($this->latestLog(Purchase::class, $purchase->id, 'deleted'), 'deleted');

        // Purchase return create/delete.
        $this->addCartItem('purchase_return', $product->fresh(), 1, 4.0);
        $this->post(route('purchase-returns.store'), [
            'supplier_id' => $supplier->id,
            'date' => '2026-12-20',
            'reference' => 'PR-AUDIT',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 4,
            'paid_amount' => 4,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect(route('purchase-returns.index'));

        $purchaseReturn = PurchaseReturn::firstOrFail();
        $purchaseReturnDetail = PurchaseReturnDetail::firstOrFail();
        $purchaseReturnPayment = PurchaseReturnPayment::firstOrFail();
        $this->assertLogShape($this->latestLog(PurchaseReturn::class, $purchaseReturn->id, 'created'), 'created');
        $this->assertLogShape($this->latestLog(PurchaseReturnDetail::class, $purchaseReturnDetail->id, 'created'), 'created');
        $this->assertLogShape($this->latestLog(PurchaseReturnPayment::class, $purchaseReturnPayment->id, 'created'), 'created');
        $this->delete(route('purchase-returns.destroy', $purchaseReturn))->assertRedirect(route('purchase-returns.index'));
        $this->assertLogShape($this->latestLog(PurchaseReturn::class, $purchaseReturn->id, 'deleted'), 'deleted');

        // Adjustment create/update/delete with reason and line audits.
        $this->post(route('adjustments.store'), [
            'reference' => 'IGNORED',
            'date' => '2026-12-20',
            'note' => 'Add stock',
            'product_ids' => [$product->id],
            'quantities' => [2],
            'types' => ['add'],
            'reason' => 'Physical count correction',
        ])->assertRedirect(route('adjustments.index'));

        $adjustment = Adjustment::firstOrFail();
        $adjustedProduct = AdjustedProduct::firstOrFail();
        $adjustmentCreated = $this->latestLog(Adjustment::class, $adjustment->id, 'created');
        $this->assertLogShape($adjustmentCreated, 'created');
        $this->assertSame('Physical count correction', $adjustmentCreated->reason);
        $this->assertLogShape($this->latestLog(AdjustedProduct::class, $adjustedProduct->id, 'created'), 'created');

        $this->patch(route('adjustments.update', $adjustment), [
            'reference' => $adjustment->reference,
            'date' => '2026-12-20',
            'note' => 'Subtract stock',
            'product_ids' => [$product->id],
            'quantities' => [1],
            'types' => ['sub'],
        ])->assertRedirect(route('adjustments.index'));
        $this->assertLogShape($this->latestLog(Adjustment::class, $adjustment->id, 'updated'), 'updated');
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => AdjustedProduct::class,
            'auditable_id' => $adjustedProduct->id,
            'action' => 'deleted',
        ]);
        $this->delete(route('adjustments.destroy', $adjustment->fresh()))->assertRedirect(route('adjustments.index'));
        $this->assertLogShape($this->latestLog(Adjustment::class, $adjustment->id, 'deleted'), 'deleted');

        // Expense create/update/delete.
        $category = ExpenseCategory::create([
            'category_name' => 'Utilities',
            'category_description' => 'Monthly bills',
        ]);
        $this->post(route('expenses.store'), [
            'date' => '2026-12-20',
            'reference' => 'EXP-AUDIT',
            'category_id' => $category->id,
            'amount' => '1234.56',
            'details' => 'Electric bill',
            'reason' => 'Monthly utility bill',
        ])->assertRedirect(route('expenses.index'));
        $expense = Expense::firstOrFail();
        $expenseCreated = $this->latestLog(Expense::class, $expense->id, 'created');
        $this->assertLogShape($expenseCreated, 'created');
        $this->assertSame('Monthly utility bill', $expenseCreated->reason);
        $this->assertSame(123456, (int) $expenseCreated->after_json['amount']);

        $this->patch(route('expenses.update', $expense), [
            'date' => '2026-12-20',
            'reference' => 'EXP-AUDIT',
            'category_id' => $category->id,
            'amount' => '200',
            'details' => 'Adjusted bill',
        ])->assertRedirect(route('expenses.index'));
        $expenseUpdated = $this->latestLog(Expense::class, $expense->id, 'updated');
        $this->assertLogShape($expenseUpdated, 'updated');
        $this->assertSame(123456, (int) $expenseUpdated->before_json['amount']);
        $this->assertSame(20000, (int) $expenseUpdated->after_json['amount']);
        $this->delete(route('expenses.destroy', $expense->fresh()))->assertRedirect(route('expenses.index'));
        $this->assertLogShape($this->latestLog(Expense::class, $expense->id, 'deleted'), 'deleted');

        // Quotation create/update/delete.
        $this->addCartItem('quotation', $product->fresh(), 1, 50.0);
        $this->post(route('quotations.store'), [
            'customer_id' => $customer->id,
            'date' => '2026-12-20',
            'reference' => 'QT-AUDIT',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 50,
            'status' => 'Pending',
            'sale_channel' => 'b2c',
            'note' => null,
        ])->assertRedirect(route('quotations.index'));
        $quotation = Quotation::firstOrFail();
        $quotationDetail = QuotationDetails::firstOrFail();
        $this->assertLogShape($this->latestLog(Quotation::class, $quotation->id, 'created'), 'created');
        $this->assertLogShape($this->latestLog(QuotationDetails::class, $quotationDetail->id, 'created'), 'created');

        $this->addCartItem('quotation', $product->fresh(), 2, 50.0);
        $this->patch(route('quotations.update', $quotation), [
            'customer_id' => $customer->id,
            'date' => '2026-12-20',
            'reference' => $quotation->reference,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'status' => 'Sent',
            'sale_channel' => 'b2c',
            'note' => null,
        ])->assertRedirect(route('quotations.index'));
        $quotationUpdated = $this->latestLog(Quotation::class, $quotation->id, 'updated');
        $this->assertLogShape($quotationUpdated, 'updated');
        $this->assertSame(5000, (int) $quotationUpdated->before_json['total_amount']);
        $this->assertSame(10000, (int) $quotationUpdated->after_json['total_amount']);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => QuotationDetails::class,
            'auditable_id' => $quotationDetail->id,
            'action' => 'deleted',
        ]);
        $this->delete(route('quotations.destroy', $quotation->fresh()))->assertRedirect(route('quotations.index'));
        $this->assertLogShape($this->latestLog(Quotation::class, $quotation->id, 'deleted'), 'deleted');

        // Product price/alert edit and delete.
        $this->patch(route('products.quick-update', $product), [
            'product_price' => 15,
            'product_stock_alert' => 2,
            'reason' => 'Price review',
        ])->assertRedirect();
        $productUpdated = $this->latestLog(Product::class, $product->id, 'updated');
        $this->assertLogShape($productUpdated, 'updated');
        $this->assertSame('Price review', $productUpdated->reason);
        $this->assertSame(5000, (int) $productUpdated->before_json['product_price']);
        $this->assertSame(1500, (int) $productUpdated->after_json['product_price']);
        $this->delete(route('products.destroy', $product))->assertRedirect(route('products.index'));
        $this->assertLogShape($this->latestLog(Product::class, $product->id, 'deleted'), 'deleted');
    }

    public function test_offline_sync_sale_records_api_actor_and_snapshots(): void
    {
        $user = $this->adminUser();
        $user->forceFill(['api_token' => 'audit-sync-token'])->save();
        $product = $this->createProduct(['product_price' => 10, 'product_quantity' => 10]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer audit-sync-token',
            'Accept' => 'application/vnd.api+json',
        ])->postJson(route('api.sync.sales.store'), [
            'client_uuid' => '77777777-7777-4777-8777-777777777777',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 20,
            'payment_method' => 'Cash',
            'reason' => 'Offline terminal sync',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);

        $response->assertStatus(201);
        $sale = Sale::where('client_uuid', '77777777-7777-4777-8777-777777777777')->firstOrFail();
        $log = $this->latestLog(Sale::class, $sale->id, 'created');
        $this->assertSame($user->id, (int) $log->user_id);
        $this->assertSame('Offline terminal sync', $log->reason);
        $this->assertNotNull($log->created_at);
        $this->assertNull($log->before_json);
        $this->assertSame(2000, (int) $log->after_json['total_amount']);
    }
}
