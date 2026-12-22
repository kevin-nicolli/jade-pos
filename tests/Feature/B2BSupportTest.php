<?php

namespace Tests\Feature;

use App\Livewire\Reports\ProfitLossReport;
use App\Livewire\Reports\SalesReport;
use App\Services\Analytics\AnalyticsService;
use App\Services\Pos\PosPricingCalculator;
use App\Services\Pos\UnitConversionService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Quotation\Entities\Quotation;
use Modules\Quotation\Entities\QuotationDetails;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Setting\Entities\Unit;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class B2BSupportTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private string $token = 'b2b-sync-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'quotation', 'purchase', 'purchase_return', 'sale_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }

        $user = $this->adminUser();
        $user->forceFill(['api_token' => $this->token])->save();
        $this->actingAs($user);
        Cache::flush();
    }

    private function apiHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/vnd.api+json',
        ];
    }

    private function makeReportSale(Product $product, string $channel, int $quantity, int $subTotalCents, string $reference): Sale
    {
        $sale = Sale::create([
            'date' => now()->toDateString(),
            'reference' => $reference,
            'sale_channel' => $channel,
            'customer_id' => null,
            'customer_name' => $channel === 'b2b' ? 'Wholesale Buyer' : 'Retail Buyer',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $subTotalCents,
            'total_amount' => $subTotalCents,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'note' => null,
            'created_by' => 1,
        ]);

        SaleDetails::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => $quantity,
            'unit_short_name' => 'pc',
            'conversion_factor' => 1,
            'base_quantity' => $quantity,
            'price' => (int) round(($subTotalCents / $quantity)),
            'unit_price' => (int) round(($subTotalCents / $quantity)),
            'wholesale_price' => 0,
            'sub_total' => $subTotalCents,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
            'product_tax_type' => 'inclusive',
            'is_wholesale' => $channel === 'b2b',
        ]);

        return $sale;
    }

    public function test_b2b_price_falls_back_to_b2c_when_wholesale_price_is_null(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_wholesale_price' => null,
            'product_minimum_purchase_as_wholesale' => null,
            'product_quantity' => 20,
            'product_unit' => 'pc',
        ]);

        $unitInfo = app(UnitConversionService::class)->resolveProductUnit($product);
        $calc = app(PosPricingCalculator::class)->calculate(
            $product,
            'sale',
            2,
            0,
            'fixed',
            null,
            $unitInfo,
            'b2b'
        );

        $this->assertNull($product->product_wholesale_price);
        $this->assertEquals(10.0, $product->wholesale_price);
        $this->assertEquals(10.0, $calc['price']);
        $this->assertEquals(20.0, $calc['sub_total']);
        $this->assertNull($calc['wholesale_price']);

        $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/products')
            ->assertOk()
            ->assertJsonPath('data.0.attributes.price', 10)
            ->assertJsonPath('data.0.attributes.wholesale_price', 10);
    }

    public function test_quotation_to_sale_preserves_b2b_channel_and_wholesale_unit_prices(): void
    {
        $customer = $this->createCustomer('Wholesale Corp');
        $customer->update([
            'customer_type' => 'b2b',
            'business_name' => 'Wholesale Corp Inc.',
            'tin' => '123-456-789-000',
            'credit_terms_days' => 30,
        ]);

        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_wholesale_price' => 8,
            'product_minimum_purchase_as_wholesale' => null,
            'product_quantity' => 100,
            'product_unit' => 'pc',
        ]);

        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $pack->id,
            'conversion_factor' => 12,
            'b2c_price' => 12000,
            'b2b_price' => 9600,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $quotation = Quotation::create([
            'date' => now()->toDateString(),
            'reference' => 'QT-B2B-001',
            'sale_channel' => 'b2b',
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 9600,
            'status' => 'Pending',
            'note' => null,
            'created_by' => 1,
        ]);

        QuotationDetails::create([
            'quotation_id' => $quotation->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 1,
            'unit_id' => $pack->id,
            'unit_short_name' => 'pack',
            'conversion_factor' => 12,
            'base_quantity' => 12,
            'price' => 9600,
            'unit_price' => 9600,
            'sub_total' => 9600,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 0,
        ]);

        $this->get(route('quotation-sales.create', $quotation))
            ->assertOk()
            ->assertSee('B2B Wholesale');

        $cartItem = Cart::instance('sale')->content()->first();
        $this->assertNotNull($cartItem);
        $this->assertEquals(96.0, (float) $cartItem->price);
        $this->assertSame('pack', $cartItem->options->unit_short_name);
        $this->assertTrue((bool) $cartItem->options->is_wholesale);

        $this->post(route('sales.store'), [
            'quotation_id' => $quotation->id,
            'sale_channel' => 'b2b',
            'customer_id' => $customer->id,
            'date' => now()->toDateString(),
            'reference' => 'SL-B2B-001',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 96,
            'paid_amount' => 96,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertSame('b2b', $sale->sale_channel->value);
        $this->assertEquals(96.0, $sale->total_amount);

        $detail = $sale->saleDetails()->firstOrFail();
        $this->assertSame('pack', $detail->unit_short_name);
        $this->assertEquals(12.0, (float) $detail->conversion_factor);
        $this->assertEquals(12.0, (float) $detail->base_quantity);
        $this->assertEquals(96.0, $detail->price);
        $this->assertEquals(96.0, $detail->unit_price);
        $this->assertSame(9600, (int) DB::table('sale_details')->where('id', $detail->id)->value('price'));
        $this->assertSame(1, (int) DB::table('sale_details')->where('id', $detail->id)->value('is_wholesale'));
    }

    public function test_sale_channel_defaults_to_b2c_when_omitted_in_sync_and_pos_payloads(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_wholesale_price' => 8,
            'product_minimum_purchase_as_wholesale' => null,
            'product_quantity' => 20,
            'product_unit' => 'pc',
        ]);
        $pc = Unit::where('short_name', 'pc')->firstOrFail();

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), [
                'client_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'tax_percentage' => 0,
                'discount_percentage' => 0,
                'shipping_amount' => 0,
                'paid_amount' => 10,
                'payment_method' => 'Cash',
                'items' => [[
                    'product_id' => $product->id,
                    'unit_id' => $pc->id,
                    'unit_short_name' => 'pc',
                    'quantity' => 1,
                ]],
            ]);

        $response->assertStatus(201);
        $syncSale = Sale::firstOrFail();
        $this->assertSame('b2c', $syncSale->sale_channel->value);
        $this->assertEquals(10.0, $syncSale->total_amount);
        $this->assertSame(0, (int) DB::table('sale_details')->where('sale_id', $syncSale->id)->value('is_wholesale'));

        // Legacy POS (Livewire cart) checkout without sale_channel.
        $product->update(['product_quantity' => 20]);
        Cart::instance('sale')->destroy();
        $this->addCartItem('sale', $product, 1, 10.0, [
            'unit_id' => $pc->id,
            'unit_short_name' => 'pc',
            'unit' => 'pc',
            'conversion_factor' => 1,
            'base_quantity' => 1,
            'allow_decimal' => false,
        ]);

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

        $posSale = Sale::where('id', '!=', $syncSale->id)->firstOrFail();
        $this->assertSame('b2c', $posSale->sale_channel->value);
    }

    public function test_reports_filter_by_b2c_b2b_and_all_with_accurate_gross_margins(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_wholesale_price' => 8,
            'product_minimum_purchase_as_wholesale' => null,
            'product_quantity' => 50,
            'product_unit' => 'pc',
        ]);

        $this->makeReportSale($product, 'b2c', 2, 2000, 'SL-RETAIL-FILTER');
        $this->makeReportSale($product, 'b2b', 5, 4000, 'SL-WHOLESALE-FILTER');

        $analytics = app(AnalyticsService::class);

        $b2c = $analytics->profitLossSummary($analytics->resolveRange('today', null, null, 'b2c'));
        $this->assertSame('b2c', $b2c['range']['channel']);
        $this->assertEquals(20.0, $b2c['sales_amount']);
        $this->assertEquals(10.0, $b2c['cogs_amount']);
        $this->assertEquals(10.0, $b2c['gross_profit_amount']);

        $b2b = $analytics->profitLossSummary($analytics->resolveRange('today', null, null, 'b2b'));
        $this->assertSame('b2b', $b2b['range']['channel']);
        $this->assertEquals(40.0, $b2b['sales_amount']);
        $this->assertEquals(25.0, $b2b['cogs_amount']);
        $this->assertEquals(15.0, $b2b['gross_profit_amount']);

        $all = $analytics->profitLossSummary($analytics->resolveRange('today', null, null, 'all'));
        $this->assertSame('all', $all['range']['channel']);
        $this->assertEquals(60.0, $all['sales_amount']);
        $this->assertEquals(35.0, $all['cogs_amount']);
        $this->assertEquals(25.0, $all['gross_profit_amount']);

        $breakdown = $analytics->channelBreakdown($analytics->resolveRange('today'));
        $rows = collect($breakdown['rows'])->keyBy('bucket');
        $this->assertEquals(20.0, $rows['B2C']['revenue']);
        $this->assertEquals(10.0, $rows['B2C']['profit']);
        $this->assertEquals(50.0, $rows['B2C']['margin_percent']);
        $this->assertEquals(40.0, $rows['B2B']['revenue']);
        $this->assertEquals(15.0, $rows['B2B']['profit']);
        $this->assertEquals(37.5, $rows['B2B']['margin_percent']);

        Livewire::test(SalesReport::class, ['customers' => collect()])
            ->set('start_date', now()->toDateString())
            ->set('end_date', now()->toDateString())
            ->set('channel', 'b2b')
            ->assertSee('Wholesale Buyer')
            ->assertDontSee('Retail Buyer');

        Livewire::test(ProfitLossReport::class)
            ->set('start_date', now()->toDateString())
            ->set('end_date', now()->toDateString())
            ->set('channel', 'b2b')
            ->assertSet('revenue_amount', 40.0)
            ->assertSet('gross_profit_amount', 15.0);
    }

    public function test_customers_and_settings_expose_b2b_fields_for_sync(): void
    {
        $customer = $this->createCustomer('Business Buyer');
        $customer->update([
            'customer_type' => 'b2b',
            'business_name' => 'Buyer Trading',
            'tin' => '999-888-777-000',
            'credit_terms_days' => 15,
        ]);

        $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/customers')
            ->assertOk()
            ->assertJsonPath('data.0.attributes.customer_type', 'b2b')
            ->assertJsonPath('data.0.attributes.business_name', 'Buyer Trading')
            ->assertJsonPath('data.0.attributes.tin', '999-888-777-000')
            ->assertJsonPath('data.0.attributes.credit_terms_days', 15);

        $this->withHeaders($this->apiHeaders())
            ->get('/api/v1/sync/settings')
            ->assertOk()
            ->assertJsonPath('data.0.attributes.enable_b2b', true)
            ->assertJsonPath('data.0.attributes.default_sale_channel', 'b2c');
    }
}
