<?php

namespace Tests\Feature\Pos;

use App\Livewire\Pos\Checkout;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Currency\Entities\Currency;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PosCheckoutTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        Cart::instance('sale')->destroy();
    }

    private function addToPosCart(array $product, int $times = 1): void
    {
        $component = Livewire::test(Checkout::class, ['cartInstance' => 'sale', 'customers' => collect()]);

        for ($i = 0; $i < $times; $i++) {
            $component->call('productSelected', $product);
        }
    }

    private function checkoutPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 100,
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    public function test_pos_checkout_creates_completed_sale_details_payment_and_deducts_stock(): void
    {
        $this->actingAs($this->adminUser());
        $customer = $this->createCustomer('Jane Doe');
        $product = $this->createProduct([
            'product_name' => 'Rice 5kg',
            'product_code' => 'RICE5',
            'product_price' => 50,
            'product_cost' => 40,
            'product_quantity' => 10,
            'product_unit' => 'pack',
        ]);

        $this->addToPosCart($product->toArray(), 2);

        $response = $this->post(route('app.pos.store'), $this->checkoutPayload([
            'customer_id' => $customer->id,
            'total_amount' => 100,
            'paid_amount' => 150,
            'payment_method' => 'Cash',
            'note' => 'POS test',
        ]));

        $sale = Sale::firstOrFail();

        $response->assertRedirect(route('sales.show', $sale->id));

        $this->assertSame('SL-00001', $sale->reference);
        $this->assertSame('Completed', $sale->status);
        $this->assertSame('Paid', $sale->payment_status);
        $this->assertSame('Cash', $sale->payment_method);
        $this->assertSame($customer->id, (int) $sale->customer_id);
        $this->assertSame('Jane Doe', $sale->customer_name);
        $this->assertSame('POS test', $sale->note);

        // Stored money columns are integer cents.
        $raw = DB::table('sales')->where('id', $sale->id)->first();
        $this->assertSame(15000, (int) $raw->paid_amount);
        $this->assertSame(10000, (int) $raw->total_amount);
        $this->assertSame(0, (int) $raw->due_amount);
        $this->assertSame(5000, (int) $raw->change_amount);
        $this->assertSame(0, (int) $raw->tax_amount);
        $this->assertSame(0, (int) $raw->discount_amount);
        $this->assertSame(0, (int) $raw->shipping_amount);

        // Entity accessors expose currency units.
        $this->assertEquals(150.0, $sale->paid_amount);
        $this->assertEquals(100.0, $sale->total_amount);
        $this->assertEquals(0.0, $sale->due_amount);
        $this->assertEquals(50.0, $sale->change_amount);

        $detail = SaleDetails::firstOrFail();
        $this->assertSame($sale->id, (int) $detail->sale_id);
        $this->assertSame($product->id, (int) $detail->product_id);
        $this->assertSame('Rice 5kg', $detail->product_name);
        $this->assertSame('RICE5', $detail->product_code);
        $this->assertSame(2, (int) $detail->quantity);
        $this->assertSame(5000, (int) DB::table('sale_details')->where('id', $detail->id)->value('price'));
        // Shared calculator stores the line total (2 x 50.00) in sub_total.
        $this->assertSame(10000, (int) DB::table('sale_details')->where('id', $detail->id)->value('sub_total'));
        $this->assertSame(0, (int) $detail->is_wholesale);

        // Stock is deducted inside the transaction.
        $this->assertSame(8, (int) $product->fresh()->product_quantity);

        // Payment record is created for paid_amount > 0.
        $payment = SalePayment::firstOrFail();
        $this->assertSame($sale->id, (int) $payment->sale_id);
        $this->assertSame('INV/SL-00001', $payment->reference);
        $this->assertSame(10000, (int) DB::table('sale_payments')->where('id', $payment->id)->value('amount'));
        $this->assertSame('Cash', $payment->payment_method);
        $this->assertEquals(100.0, $payment->amount);

        // Cart is destroyed after checkout.
        $this->assertCount(0, Cart::instance('sale')->content());
    }

    public function test_pos_checkout_rejects_partial_payment_without_partial_or_credit_configuration(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct(['product_price' => 25, 'product_quantity' => 5]);

        $this->addToPosCart($product->toArray(), 2);

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => 50,
            'paid_amount' => 20,
            'payment_method' => 'GCash',
        ]))->assertSessionHasErrors('paid_amount');

        $this->assertSame(0, Sale::count());
        $this->assertSame(5, (int) $product->fresh()->product_quantity);
    }

    public function test_pos_checkout_allows_partial_payment_when_explicitly_configured(): void
    {
        $this->actingAs($this->adminUser());
        config(['pos.payments.allow_partial' => true]);
        $product = $this->createProduct(['product_price' => 25, 'product_quantity' => 5]);

        $this->addToPosCart($product->toArray(), 2);

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => 50,
            'paid_amount' => 20,
            'payment_method' => 'GCash',
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();

        $this->assertSame('N/A', $sale->customer_name);
        $this->assertNull($sale->customer_id);
        $this->assertSame('Partial', $sale->payment_status);
        $this->assertEquals(20.0, $sale->paid_amount);
        $this->assertEquals(50.0, $sale->total_amount);
        $this->assertEquals(30.0, $sale->due_amount);
        $this->assertEquals(0.0, $sale->change_amount);

        $payment = SalePayment::firstOrFail();
        $this->assertEquals(20.0, $payment->amount);
        $this->assertSame('GCash', $payment->payment_method);
        $this->assertSame(3, (int) $product->fresh()->product_quantity);
    }

    public function test_pos_checkout_store_credit_creates_unpaid_sale_without_payment_record(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct(['product_price' => 10, 'product_quantity' => 5]);

        $this->addToPosCart($product->toArray());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => 10,
            'paid_amount' => 0,
            'payment_method' => 'Store Credit',
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();

        $this->assertSame('Unpaid', $sale->payment_status);
        $this->assertSame('Store Credit', $sale->payment_method);
        $this->assertEquals(0.0, $sale->paid_amount);
        $this->assertEquals(10.0, $sale->due_amount);
        $this->assertSame(0, SalePayment::count());
    }

    public function test_pos_checkout_exact_payment_is_paid_with_zero_due(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct(['product_price' => 12.5, 'product_quantity' => 5]);

        $this->addToPosCart($product->toArray());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => '12.50',
            'paid_amount' => '12.50',
            'payment_method' => 'Cash',
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();

        $this->assertSame('Paid', $sale->payment_status);
        $this->assertEquals(12.5, $sale->total_amount);
        $this->assertEquals(12.5, $sale->paid_amount);
        $this->assertEquals(0.0, $sale->due_amount);
        $this->assertSame(1, SalePayment::count());
        $this->assertEquals(12.5, SalePayment::first()->amount);
    }

    public function test_pos_checkout_reference_uses_five_digit_sequence(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct(['product_price' => 10, 'product_quantity' => 10]);

        $this->addToPosCart($product->toArray());
        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => 10,
            'paid_amount' => 10,
        ]))->assertRedirect();

        $this->addToPosCart($product->fresh()->toArray());
        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => 10,
            'paid_amount' => 10,
        ]))->assertRedirect();

        $this->assertSame(['SL-00001', 'SL-00002'], Sale::orderBy('id')->pluck('reference')->all());
    }

    public function test_pos_checkout_strips_commas_in_total_and_paid_amounts(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct(['product_price' => 1200, 'product_quantity' => 5]);

        $this->addToPosCart($product->toArray());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => '1,200.00',
            'paid_amount' => '1,200.00',
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertEquals(1200.0, $sale->total_amount);
        $this->assertEquals(1200.0, $sale->paid_amount);
    }

    public function test_pos_checkout_validation_requires_integer_percentages_and_numeric_amounts(): void
    {
        $this->actingAs($this->adminUser());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'tax_percentage' => 12.5,
            'discount_percentage' => 'abc',
            'total_amount' => 'not-a-number',
            'paid_amount' => '10',
        ]))->assertSessionHasErrors(['tax_percentage', 'discount_percentage', 'total_amount']);

        // paid_amount below total_amount is rejected unless partial/credit is configured.
        $product = $this->createProduct(['product_price' => 100, 'product_quantity' => 5]);
        $this->addToPosCart($product->toArray());
        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => 100,
            'paid_amount' => 10,
        ]))->assertSessionHasErrors('paid_amount');
        $this->assertSame(0, Sale::count());
    }

    public function test_pos_checkout_rejects_percentages_above_100(): void
    {
        $this->actingAs($this->adminUser());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'tax_percentage' => 101,
            'discount_percentage' => -1,
        ]))->assertSessionHasErrors(['tax_percentage', 'discount_percentage']);
    }

    public function test_pos_checkout_redirect_follows_working_pos_redirect_route_settings(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct(['product_price' => 10, 'product_quantity' => 20]);

        $cases = [
            'sale_index' => 'sales.index',
            'sale_invoice' => 'sales.pos.pdf',
            'sale_invoice_full' => 'sales.pdf',
        ];

        foreach ($cases as $setting => $routeName) {
            $this->settings()->update(['pos_redirect_route' => $setting]);
            Cache::forget('settings');

            $this->addToPosCart($product->fresh()->toArray());
            $saleId = Sale::max('id') + 1;

            $this->post(route('app.pos.store'), $this->checkoutPayload([
                'total_amount' => 10,
                'paid_amount' => 10,
            ]))->assertRedirect(route($routeName, $saleId));
        }
    }

    public function test_pos_checkout_redirect_pos_index_setting_redirects_to_pos_index(): void
    {
        $this->actingAs($this->adminUser());
        $this->settings()->update(['pos_redirect_route' => 'pos_index']);
        Cache::forget('settings');

        $product = $this->createProduct(['product_price' => 10, 'product_quantity' => 5]);
        $this->addToPosCart($product->toArray());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => 10,
            'paid_amount' => 10,
        ]))->assertRedirect(route('app.pos.index'));
    }

    public function test_pos_checkout_saves_global_tax_and_discount_from_cart(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 5,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = Livewire::test(Checkout::class, [
            'cartInstance' => 'sale',
            'customers' => collect(),
        ]);
        $component->call('productSelected', $product->toArray());
        $component->set('global_tax', 12);
        $component->set('global_discount', 10);

        $this->assertSame('90.00', Cart::instance('sale')->subtotal());
        $this->assertSame('10.80', Cart::instance('sale')->tax());
        $this->assertSame('100.80', Cart::instance('sale')->total());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'tax_percentage' => 12,
            'discount_percentage' => 10,
            'total_amount' => '100.80',
            'paid_amount' => '100.80',
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();
        $raw = DB::table('sales')->where('id', $sale->id)->first();

        $this->assertSame(12, (int) $raw->tax_percentage);
        $this->assertSame(10, (int) $raw->discount_percentage);
        $this->assertSame(1080, (int) $raw->tax_amount);
        $this->assertSame(1000, (int) $raw->discount_amount);
        $this->assertSame(10080, (int) $raw->total_amount);
        $this->assertSame(0, (int) $raw->due_amount);
        $this->assertSame('Paid', $sale->payment_status);

        $detail = SaleDetails::firstOrFail();
        $rawDetail = DB::table('sale_details')->where('id', $detail->id)->first();
        $this->assertSame(10000, (int) $rawDetail->price);
        $this->assertSame(10000, (int) $rawDetail->unit_price);
        $this->assertSame(10000, (int) $rawDetail->sub_total);
        // Global discount/tax live on the sale, not on the line-item columns.
        $this->assertSame(0, (int) $rawDetail->product_discount_amount);
        $this->assertSame(0, (int) $rawDetail->product_tax_amount);
    }

    public function test_pos_checkout_stores_exclusive_product_tax_and_global_tax_separately(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 5,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
            'product_order_tax' => 12,
            'product_tax_type' => 1,
        ]);

        $component = Livewire::test(Checkout::class, [
            'cartInstance' => 'sale',
            'customers' => collect(),
        ]);
        $component->call('productSelected', $product->toArray());
        $component->set('global_tax', 12);

        $this->assertSame('112.00', Cart::instance('sale')->subtotal());
        $this->assertSame('13.44', Cart::instance('sale')->tax());
        $this->assertSame('125.44', Cart::instance('sale')->total());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'tax_percentage' => 12,
            'total_amount' => '125.44',
            'paid_amount' => '125.44',
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();
        $raw = DB::table('sales')->where('id', $sale->id)->first();
        $detail = DB::table('sale_details')->where('sale_id', $sale->id)->first();

        $this->assertSame(1344, (int) $raw->tax_amount);
        $this->assertSame(12544, (int) $raw->total_amount);
        $this->assertSame(11200, (int) $detail->price);
        $this->assertSame(10000, (int) $detail->unit_price);
        $this->assertSame(11200, (int) $detail->sub_total);
        $this->assertSame(1200, (int) $detail->product_tax_amount);
    }

    public function test_pos_checkout_stores_wholesale_flags_and_amounts_on_sale_detail(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 5,
            'product_minimum_purchase_as_wholesale' => 2,
            'product_wholesale_price' => 8,
        ]);

        $this->addToPosCart($product->toArray(), 2);

        $this->assertSame('16.00', Cart::instance('sale')->total());

        $this->post(route('app.pos.store'), $this->checkoutPayload([
            'total_amount' => 16,
            'paid_amount' => 16,
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();
        $detail = DB::table('sale_details')->where('sale_id', $sale->id)->first();

        $this->assertSame(2, (int) $detail->quantity);
        $this->assertSame(800, (int) $detail->price);
        // Shared calculator stores effective wholesale unit price and line total.
        $this->assertSame(800, (int) $detail->unit_price);
        $this->assertSame(800, (int) $detail->wholesale_price);
        $this->assertSame(1600, (int) $detail->sub_total);
        $this->assertSame(1, (int) $detail->is_wholesale);
        $this->assertSame(3, (int) $product->fresh()->product_quantity);
    }

    public function test_pos_receipt_view_shows_change_and_totals(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Bottled Water',
            'product_price' => 15,
            'product_quantity' => 5,
            'product_unit' => 'pc',
        ]);

        $sale = Sale::create([
            'date' => '2026-12-17',
            'reference' => 'SL-00001',
            'customer_name' => 'N/A',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 5000,
            'total_amount' => 3000,
            'due_amount' => 0,
            'change_amount' => 2000,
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
            'quantity' => 2,
            'price' => 3000,
            'unit_price' => 3000,
            'wholesale_price' => 0,
            'sub_total' => 6000,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
            'is_wholesale' => false,
        ]);

        $html = view('sale::print-pos', ['sale' => $sale->fresh()])->render();

        $this->assertStringContainsString('Reference: SL-00001', $html);
        $this->assertStringContainsString('Bottled Water', $html);
        $this->assertStringContainsString('(2 x', $html);
        $this->assertStringContainsString('Grand Total', $html);
        $this->assertStringContainsString('Change', $html);
        $this->assertStringContainsString('20.00', $html);
    }
}
