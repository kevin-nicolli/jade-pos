<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ZReading;
use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\BusinessInsightsService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Entities\Sale;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PosClearTransactionsTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private const TRANSACTION_TABLES = [
        'sale_audits',
        'sale_return_payments',
        'sale_return_details',
        'sale_returns',
        'sale_payments',
        'sale_details',
        'sales',
        'e_journal_logs',
        'purchase_return_payments',
        'purchase_return_details',
        'purchase_returns',
        'purchase_payments',
        'purchase_details',
        'purchases',
        'expenses',
        'adjusted_products',
        'adjustments',
        'stock_movements',
        'z_readings',
        'quotation_details',
        'quotations',
        'audit_logs',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'sale_return', 'purchase', 'purchase_return', 'quotation'] as $instance) {
            Cart::instance($instance)->destroy();
        }

        $this->actingAs($this->adminUser());
    }

    private function salePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'date' => '2026-12-22',
            'reference' => 'SALE-SWEEP',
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

    private function purchasePayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->createSupplier()->id,
            'date' => '2026-12-22',
            'reference' => 'PUR-SWEEP',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 16,
            'paid_amount' => 16,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function purchaseReturnPayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->createSupplier()->id,
            'date' => '2026-12-22',
            'reference' => 'PR-SWEEP',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 4,
            'paid_amount' => 4,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function seedTransactions(): array
    {
        $user = $this->adminUser();
        $setting = $this->settings();

        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 25,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
            'product_unit' => 'pc',
        ]);
        DB::table('products')->where('id', $product->id)->update([
            'stock' => 25,
            'stock_quantity' => 25,
        ]);

        $customer = $this->createCustomer('Sweep Customer');
        DB::table('customers')->where('id', $customer->id)->update(['credit_balance' => 250]);

        $b2bCustomer = $this->createCustomer('Sweep B2B Customer');
        DB::table('customers')->where('id', $b2bCustomer->id)->update([
            'customer_type' => 'b2b',
            'credit_balance' => 100,
        ]);

        $supplier = $this->createSupplier('Sweep Supplier');

        $expenseCategoryId = DB::table('expense_categories')->insertGetId([
            'category_name' => 'Drawer Expenses',
            'category_description' => 'Sweep seed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // B2C completed sale with payment.
        $this->addCartItem('sale', $product, 2, 10.0);
        $this->post(route('sales.store'), $this->salePayload([
            'customer_id' => $customer->id,
            'total_amount' => 20,
            'paid_amount' => 20,
        ]))->assertRedirect(route('sales.index'));
        $b2cSale = Sale::orderByDesc('id')->firstOrFail();

        // B2B partial sale with Store Credit (utang) payment row.
        $this->addCartItem('sale', $product->fresh(), 3, 10.0);
        $this->post(route('sales.store'), $this->salePayload([
            'customer_id' => $b2bCustomer->id,
            'sale_channel' => 'b2b',
            'total_amount' => 30,
            'paid_amount' => 10,
            'payment_method' => 'Store Credit',
        ]))->assertRedirect(route('sales.index'));
        $b2bSale = Sale::orderByDesc('id')->firstOrFail();

        // Held sale row.
        Sale::create([
            'date' => '2026-12-22',
            'reference' => 'HOLD-SWEEP',
            'sale_channel' => 'b2c',
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 0,
            'total_amount' => 1000,
            'due_amount' => 1000,
            'change_amount' => 0,
            'status' => 'On Hold',
            'payment_status' => 'Pending',
            'payment_method' => 'Cash',
            'held_at' => now(),
            'created_by' => $user->id,
        ]);

        // Voided sale with sale audit row.
        $this->addCartItem('sale', $product->fresh(), 1, 10.0);
        $this->post(route('app.pos.store'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 10,
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ])->assertRedirect();
        $voidSale = Sale::orderByDesc('id')->firstOrFail();
        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $voidSale->id), ['reason' => 'Sweep void'])
            ->assertRedirect(route('sales.index'));

        // Sale return with payment.
        $this->addCartItem('sale_return', $product->fresh(), 1, 10.0);
        $this->post(route('sale-returns.store'), [
            'customer_id' => $customer->id,
            'sale_id' => $b2cSale->id,
            'date' => '2026-12-22',
            'reference' => 'SR-SWEEP',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 5,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
            'return_condition' => 'resellable',
            'restock' => '1',
        ])->assertRedirect(route('sale-returns.index'));

        // Received purchase with cash-out payment.
        $this->addCartItem('purchase', $product->fresh(), 4, 4.0);
        $this->post(route('purchases.store'), $this->purchasePayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 16,
            'paid_amount' => 16,
        ]))->assertRedirect(route('purchases.index'));

        // Purchase return with payment.
        $this->addCartItem('purchase_return', $product->fresh(), 1, 4.0);
        $this->post(route('purchase-returns.store'), $this->purchaseReturnPayload([
            'supplier_id' => $supplier->id,
            'total_amount' => 4,
            'paid_amount' => 4,
        ]))->assertRedirect(route('purchase-returns.index'));

        // Drawer expense.
        DB::table('expenses')->insert([
            'category_id' => $expenseCategoryId,
            'date' => '2026-12-22',
            'reference' => 'EXP-SWEEP',
            'details' => 'Drawer expense',
            'amount' => 5000,
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Stock adjustment and adjusted product.
        $adjustmentId = DB::table('adjustments')->insertGetId([
            'date' => '2026-12-22',
            'reference' => 'ADJ-SWEEP',
            'note' => 'Sweep adjustment',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('adjusted_products')->insert([
            'adjustment_id' => $adjustmentId,
            'product_id' => $product->id,
            'quantity' => 1,
            'type' => 'add',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Quotation with detail.
        $this->addCartItem('quotation', $product->fresh(), 2, 10.0);
        $this->post(route('quotations.store'), [
            'customer_id' => $customer->id,
            'date' => '2026-12-22',
            'reference' => 'QT-SWEEP',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 20,
            'status' => 'Pending',
            'sale_channel' => 'b2c',
            'note' => null,
        ])->assertRedirect(route('quotations.index'));

        // Shift / Z-reading.
        ZReading::create([
            'z_counter' => 1,
            'terminal_id' => $setting->id,
            'reading_date' => '2026-12-22',
            'gross_sales' => 100,
            'discounts_total' => 0,
            'vat_amount' => 0,
            'prev_grand_total' => 0,
            'new_grand_total' => 100,
            'expected_cash' => 100,
            'actual_cash' => 100,
            'cash_variance' => 0,
            'closed_by' => $user->id,
        ]);

        // Explicit audit log row.
        AuditLog::create([
            'user_id' => $user->id,
            'auditable_type' => Sale::class,
            'auditable_id' => $b2cSale->id,
            'action' => 'created',
            'reason' => 'Sweep audit seed',
            'before_json' => [],
            'after_json' => ['seed' => true],
        ]);

        return compact('user', 'setting', 'product', 'customer', 'b2bCustomer', 'supplier', 'b2cSale', 'b2bSale');
    }

    private function assertAllTransactionTablesSeeded(): void
    {
        foreach (self::TRANSACTION_TABLES as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), $table . ' must have seeded rows');
        }
    }

    private function transactionCounts(): array
    {
        $counts = [];
        foreach (self::TRANSACTION_TABLES as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    public function test_clear_transactions_removes_all_transaction_tables_preserves_master_and_flushes_dashboard_kpis(): void
    {
        $seed = $this->seedTransactions();
        $this->assertAllTransactionTablesSeeded();

        $analytics = app(AnalyticsService::class);
        $insights = app(BusinessInsightsService::class);
        $range = $analytics->resolveRange('custom', '2026-12-22', '2026-12-22');

        $beforeKpis = $analytics->kpis($range);
        $beforeCash = $analytics->cashSummary($range);
        $beforePayments = $analytics->paymentMix($range);
        $beforeInsightsKey = $insights->cacheKey('dashboard', $range);

        $this->assertGreaterThan(0.0, (float) $beforeKpis['revenue']['value']);
        $this->assertGreaterThan(0.0, (float) $beforeKpis['expenses']['value']);
        $this->assertGreaterThan(0.0, (float) $beforeCash['cash_out']);
        $this->assertGreaterThan(0.0, (float) $beforePayments['open_credit_balance']);
        $insights->summary('dashboard', [
            'preset' => 'custom',
            'start_date' => '2026-12-22',
            'end_date' => '2026-12-22',
        ]);

        $this->artisan('pos:clear-transactions', [
            '--reset-stock' => true,
            '--force' => true,
        ])->assertExitCode(0);

        foreach (self::TRANSACTION_TABLES as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table . ' must be empty after sweep');
        }

        $this->assertDatabaseHas('users', ['id' => $seed['user']->id]);
        $this->assertDatabaseHas('settings', ['id' => $seed['setting']->id]);
        $this->assertDatabaseHas('products', ['id' => $seed['product']->id]);
        $this->assertDatabaseHas('customers', ['id' => $seed['customer']->id]);
        $this->assertDatabaseHas('suppliers', ['id' => $seed['supplier']->id]);
        $this->assertGreaterThan(0, DB::table('categories')->count());
        $this->assertGreaterThan(0, DB::table('units')->count());
        $this->assertGreaterThan(0, DB::table('product_units')->count());
        $this->assertGreaterThan(0, DB::table('expense_categories')->count());

        $this->assertEquals(0.0, (float) DB::table('customers')->where('id', $seed['customer']->id)->value('credit_balance'));
        $this->assertEquals(0.0, (float) DB::table('customers')->where('id', $seed['b2bCustomer']->id)->value('credit_balance'));
        $this->assertEquals(0.0, (float) DB::table('products')->where('id', $seed['product']->id)->value('stock'));
        $this->assertEquals(0.0, (float) DB::table('products')->where('id', $seed['product']->id)->value('product_quantity'));
        $this->assertEquals(0.0, (float) DB::table('products')->where('id', $seed['product']->id)->value('stock_quantity'));

        // No Cache::flush() here: the command must clear report caches itself.
        $afterKpis = $analytics->kpis($range);
        $afterCash = $analytics->cashSummary($range);
        $afterPayments = $analytics->paymentMix($range);

        $this->assertEquals(0.0, (float) $afterKpis['revenue']['value']);
        $this->assertEquals(0.0, (float) $afterKpis['expenses']['value']);
        $this->assertEquals(0.0, (float) $afterKpis['net_profit']['value']);
        $this->assertEquals(0.0, (float) $afterKpis['gross_profit']['value']);
        $this->assertEquals(0.0, (float) $afterCash['cash_out']);
        $this->assertEquals(0.0, (float) $afterCash['expenses']);
        $this->assertEquals(0.0, (float) $afterPayments['open_credit_balance']);

        $afterInsightsKey = $insights->cacheKey('dashboard', $range);
        $this->assertNotSame($beforeInsightsKey, $afterInsightsKey);
    }

    public function test_dry_run_prints_tables_and_counts_without_changing_data(): void
    {
        $this->seedTransactions();
        $this->assertAllTransactionTablesSeeded();

        $beforeTransactions = $this->transactionCounts();
        $beforeProducts = DB::table('products')->count();
        $beforeCustomers = DB::table('customers')->count();
        $beforeSuppliers = DB::table('suppliers')->count();
        $beforeStock = (float) DB::table('products')->value('stock');
        $beforeCredit = (float) DB::table('customers')->value('credit_balance');

        $this->artisan('pos:clear-transactions', [
            '--dry-run' => true,
            '--reset-stock' => true,
            '--include-master' => true,
        ])
            ->expectsOutputToContain('sales')
            ->expectsOutputToContain('Rows to clear')
            ->assertExitCode(0);

        $this->assertSame($beforeTransactions, $this->transactionCounts());
        $this->assertSame($beforeProducts, DB::table('products')->count());
        $this->assertSame($beforeCustomers, DB::table('customers')->count());
        $this->assertSame($beforeSuppliers, DB::table('suppliers')->count());
        $this->assertEquals($beforeStock, (float) DB::table('products')->value('stock'));
        $this->assertEquals($beforeCredit, (float) DB::table('customers')->value('credit_balance'));
    }

    public function test_production_without_force_refuses_with_nonzero_exit_code(): void
    {
        $this->seedTransactions();
        $this->assertAllTransactionTablesSeeded();

        $salesBefore = DB::table('sales')->count();
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('pos:clear-transactions')->assertExitCode(1);

        $this->assertSame($salesBefore, DB::table('sales')->count());
        $this->assertGreaterThan(0, DB::table('products')->where('stock', '>', 0)->count());
    }

    public function test_include_master_clears_products_customers_and_suppliers_only_after_transactions(): void
    {
        $seed = $this->seedTransactions();
        $this->assertAllTransactionTablesSeeded();

        $this->artisan('pos:clear-transactions', [
            '--include-master' => true,
            '--reset-stock' => true,
            '--force' => true,
        ])->assertExitCode(0);

        foreach (self::TRANSACTION_TABLES as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table . ' must be empty after sweep');
        }

        $this->assertSame(0, DB::table('products')->count());
        $this->assertSame(0, DB::table('product_units')->count());
        $this->assertSame(0, DB::table('customers')->count());
        $this->assertSame(0, DB::table('suppliers')->count());

        $this->assertDatabaseHas('users', ['id' => $seed['user']->id]);
        $this->assertDatabaseHas('settings', ['id' => $seed['setting']->id]);
        $this->assertGreaterThan(0, DB::table('categories')->count());
        $this->assertGreaterThan(0, DB::table('units')->count());
        $this->assertGreaterThan(0, DB::table('expense_categories')->count());
    }
}
