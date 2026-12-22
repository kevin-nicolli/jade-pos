<?php

namespace Tests\Feature;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Entities\Sale;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class BirCheckoutPersistenceTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        Cart::instance('sale')->destroy();
    }

    private function salePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'date' => '2026-12-22',
            'reference' => 'REQUEST-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 112,
            'paid_amount' => 112,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function posPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 112,
            'paid_amount' => 112,
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ], $overrides);
    }

    public function test_pos_checkout_persists_vatable_tax_breakdown_for_regular_sale(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 112,
            'product_quantity' => 5,
            'product_unit' => 'pc',
        ]);

        $this->addCartItem('sale', $product, 1, 112);

        $this->post(route('app.pos.store'), $this->posPayload())->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('100.00', $sale->vatable_sales);
        $this->assertSame('0.00', $sale->vat_exempt_sales);
        $this->assertSame('0.00', $sale->zero_rated_sales);
        $this->assertSame('12.00', $sale->vat_amount);
        $this->assertSame('none', $sale->discount_type);
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('discount_amount'));
        $this->assertNull($sale->beneficiary_name);
        $this->assertNull($sale->beneficiary_id_no);
    }

    public function test_sale_checkout_persists_sc_discount_and_beneficiary_fields(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 112,
            'product_quantity' => 5,
            'product_unit' => 'pc',
        ]);

        $this->addCartItem('sale', $product, 1, 112);

        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 80,
            'paid_amount' => 80,
            'discount_type' => 'sc',
            'beneficiary_name' => 'Maria Santos',
            'beneficiary_id_no' => 'SC-123456',
        ]))->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $raw = DB::table('sales')->where('id', $sale->id)->first();

        $this->assertSame('0.00', $sale->vatable_sales);
        $this->assertSame('100.00', $sale->vat_exempt_sales);
        $this->assertSame('0.00', $sale->zero_rated_sales);
        $this->assertSame('0.00', $sale->vat_amount);
        $this->assertSame('sc', $sale->discount_type);
        $this->assertSame('Maria Santos', $sale->beneficiary_name);
        $this->assertSame('SC-123456', $sale->beneficiary_id_no);
        $this->assertSame(2000, (int) $raw->discount_amount);
        $this->assertSame(8000, (int) $raw->total_amount);
        $this->assertSame(8000, (int) $raw->paid_amount);
    }

    public function test_pos_checkout_persists_bnpc_discount_for_basic_necessity(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 112,
            'product_quantity' => 5,
            'product_unit' => 'pc',
            'is_basic_necessity' => true,
        ]);

        $this->addCartItem('sale', $product, 1, 112);

        $this->post(route('app.pos.store'), $this->posPayload([
            'total_amount' => 106.40,
            'paid_amount' => 106.40,
            'discount_type' => 'pwd',
            'beneficiary_name' => 'Juan Dela Cruz',
            'beneficiary_id_no' => 'PWD-778899',
        ]))->assertRedirect();

        $sale = Sale::firstOrFail();
        $raw = DB::table('sales')->where('id', $sale->id)->first();

        $this->assertSame('100.00', $sale->vatable_sales);
        $this->assertSame('0.00', $sale->vat_exempt_sales);
        $this->assertSame('12.00', $sale->vat_amount);
        $this->assertSame('pwd', $sale->discount_type);
        $this->assertSame('Juan Dela Cruz', $sale->beneficiary_name);
        $this->assertSame('PWD-778899', $sale->beneficiary_id_no);
        $this->assertSame(560, (int) $raw->discount_amount);
        $this->assertSame(10640, (int) $raw->total_amount);
    }

    public function test_non_vat_checkout_persists_all_tax_class_buckets(): void
    {
        $this->actingAs($this->adminUser());
        $this->settings()->update(['tax_type' => 'non_vat']);

        $vatable = $this->createProduct(['product_price' => 100, 'product_quantity' => 5]);
        $exempt = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 5,
            'tax_class' => 'vat_exempt',
        ]);
        $zeroRated = $this->createProduct([
            'product_price' => 30,
            'product_quantity' => 5,
            'tax_class' => 'zero_rated',
        ]);

        $this->addCartItem('sale', $vatable, 1, 100);
        $this->addCartItem('sale', $exempt, 1, 50);
        $this->addCartItem('sale', $zeroRated, 1, 30);

        $this->post(route('sales.store'), $this->salePayload([
            'total_amount' => 180,
            'paid_amount' => 180,
        ]))->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertSame('100.00', $sale->vatable_sales);
        $this->assertSame('50.00', $sale->vat_exempt_sales);
        $this->assertSame('30.00', $sale->zero_rated_sales);
        $this->assertSame('0.00', $sale->vat_amount);
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('discount_amount'));
    }

    public function test_sale_update_recalculates_bir_fields_from_cart(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 112,
            'product_quantity' => 5,
            'product_unit' => 'pc',
        ]);

        $this->addCartItem('sale', $product, 1, 112);
        $this->post(route('sales.store'), $this->salePayload())->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertSame('none', $sale->discount_type);

        $this->get(route('sales.edit', $sale))->assertOk();

        $this->patch(route('sales.update', $sale), $this->salePayload([
            'reference' => $sale->reference,
            'total_amount' => 80,
            'paid_amount' => 80,
            'status' => $sale->status,
            'discount_type' => 'sc',
            'beneficiary_name' => 'Ana Reyes',
            'beneficiary_id_no' => 'SC-654321',
        ]))->assertRedirect(route('sales.index'));

        $sale->refresh();
        $raw = DB::table('sales')->where('id', $sale->id)->first();

        $this->assertSame('0.00', $sale->vatable_sales);
        $this->assertSame('100.00', $sale->vat_exempt_sales);
        $this->assertSame('0.00', $sale->vat_amount);
        $this->assertSame('sc', $sale->discount_type);
        $this->assertSame('Ana Reyes', $sale->beneficiary_name);
        $this->assertSame('SC-654321', $sale->beneficiary_id_no);
        $this->assertSame(2000, (int) $raw->discount_amount);
        $this->assertSame(8000, (int) $raw->total_amount);
    }
}
