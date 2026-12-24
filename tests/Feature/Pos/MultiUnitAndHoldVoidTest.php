<?php

namespace Tests\Feature\Pos;

use App\Livewire\Pos\Checkout;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Product\Entities\ProductUnit;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleAudit;
use Modules\Sale\Entities\SaleDetails;
use Modules\Setting\Entities\Unit;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class MultiUnitAndHoldVoidTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'sale_return', 'purchase', 'purchase_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }
    }

    private function checkoutComponent()
    {
        return Livewire::test(Checkout::class, [
            'cartInstance' => 'sale',
            'customers' => collect(),
        ]);
    }

    private function storePayload(float $total = 10.0): array
    {
        return [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => $total,
            'paid_amount' => $total,
            'payment_method' => 'Cash',
            'note' => null,
        ];
    }

    private function assertUnitSelectReset($component, string $rowId, Unit $unit, int $version): void
    {
        $html = $component->html();
        $this->assertStringNotContainsString('wire:key="cart-unit-' . $rowId . '-' . ($version - 1) . '"', $html);
        $pattern = '/<select[^>]*wire:key="cart-unit-' . preg_quote($rowId, '/') . '-' . $version . '"[^>]*>.*?<\/select>/s';
        $this->assertSame(1, preg_match($pattern, $html, $matches), 'Unit select was not replaced after rejection.');
        $this->assertMatchesRegularExpression(
            '/<option value="' . preg_quote((string) $unit->id, '/') . '"[^>]*selected[^>]*>/',
            $matches[0],
            'Unit select does not show the old unit after rejection.'
        );
    }

    public function test_mixed_unit_basket_prices_each_line_and_deducts_base_stock(): void
    {
        $this->actingAs($this->adminUser());
        $pc = Unit::where('short_name', 'pc')->firstOrFail();
        $pack = Unit::where('short_name', 'pack')->firstOrFail();

        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 100,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $pack->id,
            'conversion_factor' => 12,
            'b2c_price' => 10000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray(), $pc->id);
        $component->call('productSelected', $product->toArray(), $pc->id);
        $component->call('productSelected', $product->toArray(), $pack->id);

        $this->assertCount(2, Cart::instance('sale')->content());
        $this->assertSame('120.00', Cart::instance('sale')->total());

        $packLine = Cart::instance('sale')->content()->first(fn ($item) => $item->options->unit_short_name === 'pack');
        $this->assertEquals(100.0, $packLine->price);
        $this->assertEquals(12.0, $packLine->options->conversion_factor);
        $this->assertEquals(12.0, $packLine->options->base_quantity);

        $this->post(route('app.pos.store'), $this->storePayload(120))->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame(2, $sale->saleDetails()->count());

        $packDetail = SaleDetails::where('unit_short_name', 'pack')->firstOrFail();
        $this->assertSame(1, (int) DB::table('sale_details')->where('id', $packDetail->id)->value('quantity'));
        $this->assertEquals(12.0, (float) $packDetail->conversion_factor);
        $this->assertEquals(12.0, (float) $packDetail->base_quantity);
        $this->assertSame(10000, (int) DB::table('sale_details')->where('id', $packDetail->id)->value('price'));

        $pcDetail = SaleDetails::where('unit_short_name', 'pc')->firstOrFail();
        $this->assertSame(2, (int) DB::table('sale_details')->where('id', $pcDetail->id)->value('base_quantity'));

        // 2 pc + 1 pack (12 pc) = 14 base units deducted.
        $this->assertEquals(86.0, (float) $product->fresh()->product_quantity);
    }

    public function test_fractional_kg_quantity_rounds_to_three_decimals_and_deducts_decimal_stock(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_name' => 'Rice',
            'product_unit' => 'kg',
            'product_price' => 100,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('quantity.' . $product->id, 1.2345);
        $component->call('updateQuantity', $rowId, $product->id);

        $item = Cart::instance('sale')->content()->first();
        $this->assertEquals(1.235, (float) $item->qty);
        $this->assertSame('123.50', Cart::instance('sale')->total());

        $this->post(route('app.pos.store'), $this->storePayload(123.50))->assertRedirect();

        $detail = SaleDetails::firstOrFail();
        $this->assertSame('1.235', (string) $detail->quantity);
        $this->assertSame('1.235', (string) $detail->base_quantity);
        $this->assertSame('kg', $detail->unit_short_name);
        $this->assertEquals(1.0, (float) $detail->conversion_factor);
        $this->assertEquals(8.765, (float) $product->fresh()->product_quantity);
    }

    public function test_fractional_quantity_is_rejected_for_discrete_units(): void
    {
        $product = $this->createProduct([
            'product_unit' => 'pc',
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('quantity.' . $product->id, 1.5);
        $component->call('updateQuantity', $rowId, $product->id);

        $component->assertSee('Fractional quantities are not allowed for this unit.');
        $this->assertSame(1, Cart::instance('sale')->content()->first()->qty);
    }

    public function test_switching_units_mid_cart_recalculates_price_and_base_quantity(): void
    {
        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        $product = $this->createProduct([
            'product_unit' => 'pc',
            'product_price' => 10,
            'product_quantity' => 60,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $pack->id,
            'conversion_factor' => 12,
            'b2c_price' => 10000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('quantity.' . $product->id, 12);
        $component->call('updateQuantity', $rowId, $product->id);
        $this->assertSame('120.00', Cart::instance('sale')->total());
        $rowId = Cart::instance('sale')->content()->first()->rowId;

        $component->call('changeUnit', $rowId, $product->id, $pack->id);

        $this->assertCount(1, Cart::instance('sale')->content());
        $item = Cart::instance('sale')->content()->first();
        $this->assertEquals(100.0, $item->price);
        $this->assertSame('pack', $item->options->unit_short_name);
        $this->assertEquals(12.0, $item->options->conversion_factor);
        $this->assertEquals(1, (float) $item->qty);
        $this->assertEquals(12.0, $item->options->base_quantity);
        $this->assertSame('100.00', Cart::instance('sale')->total());

        $newRowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('quantity.' . $product->id . ':' . $pack->id, 2);
        $component->call('updateQuantity', $newRowId, $product->id);

        $item = Cart::instance('sale')->content()->first();
        $this->assertEquals(2, (float) $item->qty);
        $this->assertEquals(24.0, $item->options->base_quantity);
        $this->assertSame('200.00', Cart::instance('sale')->total());
    }

    public function test_switching_units_rejects_conversion_that_needs_a_fraction(): void
    {
        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        $product = $this->createProduct([
            'product_unit' => 'pc',
            'product_price' => 10,
            'product_quantity' => 60,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $pack->id,
            'conversion_factor' => 12,
            'b2c_price' => 10000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $rowId = Cart::instance('sale')->content()->first()->rowId;

        $component->call('changeUnit', $rowId, $product->id, $pack->id);

        $item = Cart::instance('sale')->content()->first();
        $this->assertSame('pc', $item->options->unit_short_name);
        $this->assertEquals(1, (float) $item->qty);
        $this->assertEquals(10.0, $item->price);
        $this->assertSame('10.00', Cart::instance('sale')->total());
        $component->assertSee('Cannot switch to pack: Fractional quantities are not allowed for this unit.');
    }

    public function test_switching_units_rejects_stock_limit_and_resets_select_without_cart_change(): void
    {
        $pc = Unit::where('short_name', 'pc')->firstOrFail();
        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        $product = $this->createProduct([
            'product_unit' => 'pc',
            'product_price' => 10,
            'product_quantity' => 100,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $pack->id,
            'conversion_factor' => 12,
            'b2c_price' => 10000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('quantity.' . $product->id, 12);
        $component->call('updateQuantity', $rowId, $product->id);
        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $this->assertSame('120.00', Cart::instance('sale')->total());

        DB::table('products')->where('id', $product->id)->update(['product_quantity' => 10]);

        $component->call('changeUnit', $rowId, $product->id, $pack->id);

        $component->assertSee('The requested quantity is not available in stock.');
        $this->assertSame(1, (int) $component->get('unitSwitchVersion'));
        $this->assertUnitSelectReset($component, $rowId, $pc, 1);
        $this->assertSame(12, $component->get('quantity.' . $product->id));

        $item = Cart::instance('sale')->content()->first();
        $this->assertCount(1, Cart::instance('sale')->content());
        $this->assertSame($rowId, $item->rowId);
        $this->assertSame('pc', $item->options->unit_short_name);
        $this->assertEquals(12, (float) $item->qty);
        $this->assertEquals(12.0, $item->options->base_quantity);
        $this->assertEquals(10.0, $item->price);
        $this->assertSame('120.00', Cart::instance('sale')->total());
    }

    public function test_switching_units_rejects_duplicate_unit_line_and_resets_select_without_cart_change(): void
    {
        $pc = Unit::where('short_name', 'pc')->firstOrFail();
        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        $product = $this->createProduct([
            'product_unit' => 'pc',
            'product_price' => 10,
            'product_quantity' => 100,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        ProductUnit::create([
            'product_id' => $product->id,
            'unit_id' => $pack->id,
            'conversion_factor' => 12,
            'b2c_price' => 10000,
            'b2b_price' => null,
            'b2b_min_qty' => null,
            'is_default' => false,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray(), $pack->id);
        $component->call('productSelected', $product->toArray(), $pc->id);
        $this->assertCount(2, Cart::instance('sale')->content());

        $pcRowId = Cart::instance('sale')->content()->first(fn ($item) => $item->options->unit_short_name === 'pc')->rowId;
        $component->set('quantity.' . $product->id, 12);
        $component->call('updateQuantity', $pcRowId, $product->id);
        $pcRowId = Cart::instance('sale')->content()->first(fn ($item) => $item->options->unit_short_name === 'pc')->rowId;
        $this->assertSame('220.00', Cart::instance('sale')->total());

        $component->call('changeUnit', $pcRowId, $product->id, $pack->id);

        $component->assertSee('Product exists in the cart!');
        $this->assertSame(1, (int) $component->get('unitSwitchVersion'));
        $this->assertUnitSelectReset($component, $pcRowId, $pc, 1);
        $this->assertSame(12, $component->get('quantity.' . $product->id));

        $cart = Cart::instance('sale')->content();
        $this->assertCount(2, $cart);
        $pcItem = $cart->first(fn ($item) => $item->options->unit_short_name === 'pc');
        $packItem = $cart->first(fn ($item) => $item->options->unit_short_name === 'pack');
        $this->assertSame($pcRowId, $pcItem->rowId);
        $this->assertEquals(12, (float) $pcItem->qty);
        $this->assertEquals(12.0, $pcItem->options->base_quantity);
        $this->assertEquals(10.0, $pcItem->price);
        $this->assertEquals(1, (float) $packItem->qty);
        $this->assertEquals(12.0, $packItem->options->base_quantity);
        $this->assertEquals(100.0, $packItem->price);
        $this->assertSame('220.00', Cart::instance('sale')->total());
    }

    public function test_hold_creates_on_hold_sale_without_stock_deduction_and_resume_restores_cart(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->call('productSelected', $product->toArray());

        $this->post(route('app.pos.hold'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'payment_method' => 'Cash',
            'note' => 'Customer stepped out',
        ])->assertRedirect(route('app.pos.held'));

        $sale = Sale::firstOrFail();
        $this->assertSame('On Hold', $sale->status);
        $this->assertNotNull($sale->held_at);
        $this->assertSame('Pending', $sale->payment_status);
        $this->assertEquals(20.0, $sale->total_amount);
        $this->assertEquals(20.0, $sale->due_amount);
        $this->assertCount(0, Cart::instance('sale')->content());
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);

        $detail = SaleDetails::firstOrFail();
        $this->assertSame(2, (int) DB::table('sale_details')->where('id', $detail->id)->value('quantity'));
        $this->assertSame(2, (int) DB::table('sale_details')->where('id', $detail->id)->value('base_quantity'));
        $this->assertDatabaseHas('sale_audits', [
            'sale_id' => $sale->id,
            'action' => 'held',
            'from_status' => null,
            'to_status' => 'On Hold',
        ]);

        $this->post(route('app.pos.resume', $sale->id))->assertRedirect(route('app.pos.index'));

        $sale->refresh();
        $this->assertSame('Resumed', $sale->status);
        $this->assertNotNull($sale->resumed_at);
        $this->assertDatabaseHas('sale_audits', [
            'sale_id' => $sale->id,
            'action' => 'resumed',
            'from_status' => 'On Hold',
            'to_status' => 'Resumed',
        ]);

        $this->assertCount(1, Cart::instance('sale')->content());
        $item = Cart::instance('sale')->content()->first();
        $this->assertSame($product->id, $item->id);
        $this->assertSame(2, $item->qty);
        $this->assertEquals(10.0, $item->price);
        $this->assertSame('pc', $item->options->unit_short_name);

        // The POS index preserves the resumed cart instead of destroying it.
        $this->get(route('app.pos.index'))->assertOk();
        $this->assertCount(1, Cart::instance('sale')->content());
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
    }

    public function test_void_restores_stock_once_and_records_audit_with_double_void_safe(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $this->post(route('app.pos.store'), $this->storePayload(10))->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('Completed', $sale->status);
        $this->assertEquals(9.0, (float) $product->fresh()->product_quantity);

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Damaged item'])
            ->assertRedirect(route('sales.index'));

        $sale->refresh();
        $this->assertSame('Void', $sale->status);
        $this->assertNotNull($sale->voided_at);
        $this->assertSame($this->adminUser()->id, (int) $sale->voided_by);
        $this->assertSame('Damaged item', $sale->void_reason);
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);

        $this->assertSame(1, SaleAudit::where('sale_id', $sale->id)->where('action', 'voided')->count());
        $audit = SaleAudit::where('sale_id', $sale->id)->where('action', 'voided')->firstOrFail();
        $this->assertSame('Completed', $audit->from_status);
        $this->assertSame('Void', $audit->to_status);
        $this->assertSame('Damaged item', $audit->reason);

        // Second void is a no-op for stock and audit.
        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Second attempt'])
            ->assertRedirect(route('sales.index'));

        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertSame(1, SaleAudit::where('sale_id', $sale->id)->where('action', 'voided')->count());
        $this->assertSame('Damaged item', $sale->fresh()->void_reason);
    }

    public function test_voiding_a_held_sale_does_not_restore_stock_that_was_never_deducted(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $this->post(route('app.pos.hold'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect(route('app.pos.held'));

        $sale = Sale::firstOrFail();
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);

        $this->from(route('app.pos.held'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Cancelled hold'])
            ->assertRedirect(route('app.pos.held'));

        $this->assertSame('Void', $sale->fresh()->status);
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertDatabaseHas('sale_audits', [
            'sale_id' => $sale->id,
            'action' => 'held',
            'to_status' => 'On Hold',
        ]);
        $this->assertDatabaseHas('sale_audits', [
            'sale_id' => $sale->id,
            'action' => 'voided',
            'from_status' => 'On Hold',
            'to_status' => 'Void',
        ]);
    }
}
