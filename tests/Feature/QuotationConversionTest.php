<?php

namespace Tests\Feature;

use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Quotation\Entities\Quotation;
use Modules\Quotation\Entities\QuotationDetails;
use Modules\Sale\Entities\Sale;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class QuotationConversionTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        Cart::instance('sale')->destroy();
        Cart::instance('quotation')->destroy();
        $this->actingAs($this->adminUser());
    }

    private function salePayload(Quotation $quotation, array $overrides = []): array
    {
        return array_merge([
            'quotation_id' => $quotation->id,
            'customer_id' => $quotation->customer_id,
            'date' => now()->toDateString(),
            'reference' => 'SL',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 12,
            'paid_amount' => 12,
            'status' => 'Completed',
            'payment_method' => 'GCash',
            'note' => null,
        ], $overrides);
    }

    public function test_quotation_converts_once_marks_converted_and_keeps_reference_and_quoted_prices(): void
    {
        $customer = $this->createCustomer('Wholesale Buyer');
        $customer->update([
            'customer_type' => 'b2b',
            'business_name' => 'Wholesale Buyer Inc.',
            'tin' => '123-456-789-000',
        ]);

        $product = $this->createProduct([
            'product_price' => 10,
            'product_cost' => 5,
            'product_wholesale_price' => 8,
            'product_minimum_purchase_as_wholesale' => null,
            'product_quantity' => 100,
            'product_unit' => 'pc',
        ]);

        $quotation = Quotation::create([
            'date' => now()->toDateString(),
            'reference' => 'QT-QUOTED',
            'sale_channel' => 'b2b',
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 1200,
            'status' => 'Sent',
            'note' => null,
            'created_by' => 1,
        ]);

        QuotationDetails::create([
            'quotation_id' => $quotation->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 2,
            'price' => 600,
            'unit_price' => 600,
            'sub_total' => 1200,
            'product_discount_amount' => 200,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 100,
        ]);

        // Catalog price changes after the quotation was issued.
        $product->update(['product_price' => 20, 'product_wholesale_price' => 15]);

        $this->get(route('quotation-sales.create', $quotation))
            ->assertOk()
            ->assertSee('GCash')
            ->assertSee('Maya')
            ->assertSee('GrabPay')
            ->assertSee('Store Credit');

        $cartItem = Cart::instance('sale')->content()->first();
        $this->assertNotNull($cartItem);
        $this->assertEquals(6.0, (float) $cartItem->price);
        $this->assertEquals(12.0, (float) $cartItem->options->sub_total);

        $this->post(route('sales.store'), $this->salePayload($quotation))
            ->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertSame($quotation->id, (int) $sale->quotation_id);
        $this->assertSame($quotation->reference, $sale->quotation_reference);
        $this->assertSame($quotation->reference, $sale->quotation->reference);
        $this->assertSame($quotation->reference, $sale->quotation_number);
        $this->assertSame('b2b', $sale->sale_channel->value);
        $this->assertEquals(12.0, $sale->total_amount);

        $detail = $sale->saleDetails()->firstOrFail();
        $this->assertEquals(6.0, $detail->price);
        $this->assertEquals(6.0, $detail->unit_price);
        $this->assertEquals(12.0, $detail->sub_total);
        $this->assertEquals(2.0, $detail->product_discount_amount);
        $this->assertEquals(1.0, $detail->product_tax_amount);
        $this->assertTrue((bool) $detail->is_wholesale);

        $quotation->refresh();
        $this->assertSame('Converted', $quotation->status);
        $this->assertTrue($quotation->isConverted());
        $this->assertEquals(98.0, (float) $product->fresh()->product_quantity);

        // A converted quotation cannot be opened for conversion again.
        $this->get(route('quotation-sales.create', $quotation))
            ->assertRedirect(route('quotations.show', $quotation));

        // A repeated POST is rejected and does not create a duplicate sale or deduct stock twice.
        $this->post(route('sales.store'), $this->salePayload($quotation))
            ->assertSessionHasErrors('quotation_id');

        $this->assertSame(1, Sale::count());
        $this->assertEquals(98.0, (float) $product->fresh()->product_quantity);

        $this->get(route('quotations.show', $quotation))
            ->assertOk()
            ->assertSee('Converted')
            ->assertSee('View Sale')
            ->assertDontSee('Make Sale');

        $this->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee($quotation->reference);
    }

    public function test_converted_quotation_cannot_be_edited(): void
    {
        $customer = $this->createCustomer('Converted Customer');
        $product = $this->createProduct(['product_price' => 10, 'product_quantity' => 10]);

        $quotation = Quotation::create([
            'date' => now()->toDateString(),
            'reference' => 'QT-LOCKED',
            'sale_channel' => 'b2c',
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 1000,
            'status' => 'Converted',
            'note' => null,
            'created_by' => 1,
        ]);

        $this->get(route('quotations.edit', $quotation))
            ->assertRedirect(route('quotations.show', $quotation));

        $this->patch(route('quotations.update', $quotation), [
            'customer_id' => $customer->id,
            'date' => now()->toDateString(),
            'reference' => $quotation->reference,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 10,
            'status' => 'Pending',
            'note' => 'Changed',
        ])->assertRedirect(route('quotations.show', $quotation));

        $quotation->refresh();
        $this->assertSame('Converted', $quotation->status);
        $this->assertNull($quotation->note);
    }
}
