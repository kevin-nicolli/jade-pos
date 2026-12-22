<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Expense\Entities\Expense;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class DashboardReportingTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
    }

    private function createCompletedSale(Product $product, int $quantity, int $priceCents, int $totalCents): Sale
    {
        $sale = Sale::create([
            'date' => now()->toDateString(),
            'reference' => 'TEMP',
            'customer_name' => 'N/A',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $totalCents,
            'total_amount' => $totalCents,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => 1,
        ]);

        SaleDetails::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => $quantity,
            'price' => $priceCents,
            'unit_price' => $priceCents,
            'wholesale_price' => 0,
            'sub_total' => $totalCents,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
            'product_tax_type' => 'inclusive',
            'is_wholesale' => false,
        ]);

        return $sale;
    }

    public function test_dashboard_index_and_top_products_use_portable_queries(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Dashboard Rice',
            'product_price' => 50,
            'product_cost' => 40,
            'product_quantity' => 20,
        ]);

        $this->createCompletedSale($product, 2, 5000, 10000);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Analytics workspace')
            ->assertSee('Business brief')
            ->assertSee('data-analytics-workspace', false)
            ->assertSee('data-insights-root', false)
            ->assertSee('Dashboard Rice');

        $response = $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('current-top-products.chart'));

        $response->assertOk();
        $this->assertSame('Dashboard Rice', $response->json('data.0.product_name'));
        // MySQL returns SQL SUM() values as strings; SQLite returns integers.
        $this->assertEquals(2, $response->json('data.0.total_quantity'));
    }

    public function test_dashboard_chart_endpoints_return_portable_json(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Chart Product',
            'product_price' => 10,
            'product_cost' => 5,
            'product_quantity' => 20,
        ]);

        $sale = $this->createCompletedSale($product, 1, 1000, 1000);

        SalePayment::create([
            'sale_id' => $sale->id,
            'date' => now()->toDateString(),
            'reference' => 'INV/TEST',
            'amount' => 10,
            'payment_method' => 'Cash',
        ]);

        Purchase::create([
            'date' => now()->toDateString(),
            'reference' => 'TEMP',
            'supplier_name' => 'Supplier',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 500,
            'total_amount' => 500,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => 1,
        ]);

        $category = ExpenseCategory::create([
            'category_name' => 'Utilities',
            'category_description' => 'Test category',
        ]);

        Expense::create([
            'category_id' => $category->id,
            'date' => now()->toDateString(),
            'reference' => 'TEMP',
            'details' => 'Test expense',
            'amount' => 3,
            'created_by' => 1,
        ]);

        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('current-month.chart'))
            ->assertOk()
            ->assertJsonStructure(['sales', 'purchases', 'expenses']);

        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('sales-purchases.chart'))
            ->assertOk()
            ->assertJsonStructure([
                'sales' => ['data', 'days'],
                'purchases' => ['data', 'days'],
                'expenses' => ['data', 'days'],
            ]);

        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('payment-flow.chart'))
            ->assertOk()
            ->assertJsonStructure(['payment_sent', 'payment_received', 'months']);
    }

    public function test_money_columns_are_widened_and_reporting_indexes_exist(): void
    {
        $allowedTypes = DB::connection()->getDriverName() === 'mysql' ? ['bigint'] : ['integer', 'bigint'];
        $this->assertContains(strtolower(DB::getSchemaBuilder()->getColumnType('sales', 'total_amount')), $allowedTypes);
        $this->assertContains(strtolower(DB::getSchemaBuilder()->getColumnType('sale_details', 'sub_total')), $allowedTypes);
        $this->assertContains(strtolower(DB::getSchemaBuilder()->getColumnType('products', 'product_price')), $allowedTypes);

        $indexes = collect(DB::getSchemaBuilder()->getIndexes('sales'))->pluck('name');
        $this->assertTrue($indexes->contains('sales_status_date_idx'));
    }
}
