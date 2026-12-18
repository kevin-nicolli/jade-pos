<?php

namespace Tests\Feature\Pos;

use App\Livewire\Pos\Checkout;
use App\Livewire\ProductCart;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PricingAndCartTest extends TestCase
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

    private function productCartComponent(string $instance)
    {
        return Livewire::test(ProductCart::class, [
            'cartInstance' => $instance,
        ]);
    }

    public function test_cart_library_subtotal_tax_and_discount_rounding_for_mixed_items(): void
    {
        $cart = Cart::instance('sale');

        $cart->add([
            'id' => 1,
            'name' => 'Item A',
            'qty' => 3,
            'price' => 9.99,
            'weight' => 1,
            'options' => [],
        ]);
        $cart->add([
            'id' => 2,
            'name' => 'Item B',
            'qty' => 1,
            'price' => 5.55,
            'weight' => 1,
            'options' => [],
        ]);

        // Cart facade totals are formatted strings with 2 decimals.
        $this->assertSame('35.52', $cart->subtotal());
        $this->assertSame('0.00', $cart->tax());
        $this->assertSame('35.52', $cart->total());
        $this->assertIsString($cart->subtotal());

        $cart->setGlobalTax(12);
        $this->assertSame('4.27', $cart->tax());
        $this->assertSame('39.79', $cart->total());

        $cart->setGlobalDiscount(10);
        $this->assertSame('3.56', $cart->discount());
        $this->assertSame('31.96', $cart->subtotal());
        $this->assertSame('3.84', $cart->tax());
        $this->assertSame('35.80', $cart->total());
    }

    public function test_checkout_calculate_regular_product_without_tax(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_minimum_purchase_as_wholesale' => 5,
            'product_wholesale_price' => 8,
            'product_order_tax' => 12,
            'product_tax_type' => 0,
        ]);

        $component = $this->checkoutComponent();
        $result = $component->instance()->calculate($product->toArray());

        $this->assertEquals(10.0, $result['price']);
        $this->assertEquals(10.0, $result['unit_price']);
        $this->assertEquals(0.0, $result['product_tax']);
        $this->assertEquals(10.0, $result['sub_total']);
        $this->assertEquals(10.0, $result['base_price']);
    }

    public function test_checkout_exclusive_product_tax_adds_tax_to_price(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_minimum_purchase_as_wholesale' => 5,
            'product_wholesale_price' => 80,
            'product_order_tax' => 12,
            'product_tax_type' => 1,
        ]);

        $component = $this->checkoutComponent();
        $result = $component->instance()->calculate($product->toArray());

        $this->assertEquals(112.0, $result['price']);
        $this->assertEquals(100.0, $result['unit_price']);
        $this->assertEquals(12.0, $result['product_tax']);
        $this->assertEquals(112.0, $result['sub_total']);
        $this->assertEquals(112.0, $result['base_price']);

        $component->call('productSelected', $product->toArray());
        $item = Cart::instance('sale')->content()->first();

        $this->assertEquals(112.0, $item->price);
        $this->assertEquals(1, $item->qty);
        $this->assertEquals(12.0, $item->options->product_tax);
        $this->assertEquals(100.0, $item->options->unit_price);
        $this->assertEquals(112.0, $item->options->base_price);
        $this->assertSame('112.00', Cart::instance('sale')->subtotal());
        $this->assertSame('0.00', Cart::instance('sale')->tax());
        $this->assertSame('112.00', Cart::instance('sale')->total());
    }

    public function test_checkout_inclusive_product_tax_keeps_gross_price_and_derives_net_unit_price(): void
    {
        $product = $this->createProduct([
            'product_price' => 112,
            'product_minimum_purchase_as_wholesale' => 5,
            'product_wholesale_price' => 80,
            'product_order_tax' => 12,
            'product_tax_type' => 2,
        ]);

        $component = $this->checkoutComponent();
        $result = $component->instance()->calculate($product->toArray());

        $this->assertEquals(112.0, $result['price']);
        $this->assertEquals(98.56, $result['unit_price']);
        $this->assertEquals(13.44, $result['product_tax']);
        $this->assertEquals(112.0, $result['sub_total']);
        $this->assertEquals(112.0, $result['base_price']);

        $component->call('productSelected', $product->toArray());
        $item = Cart::instance('sale')->content()->first();

        $this->assertEquals(112.0, $item->price);
        $this->assertEquals(13.44, $item->options->product_tax);
        $this->assertEquals(98.56, $item->options->unit_price);
        $this->assertSame('112.00', Cart::instance('sale')->total());
    }

    public function test_checkout_missing_tax_type_zeroes_product_tax_and_uses_regular_unit_price(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_minimum_purchase_as_wholesale' => 5,
            'product_wholesale_price' => 80,
            'product_order_tax' => 12,
            'product_tax_type' => null,
        ]);

        $component = $this->checkoutComponent();
        $result = $component->instance()->calculate($product->toArray());

        $this->assertEquals(100.0, $result['price']);
        $this->assertEquals(100.0, $result['unit_price']);
        $this->assertEquals(0.0, $result['product_tax']);
        $this->assertEquals(100.0, $result['sub_total']);
    }

    public function test_checkout_global_tax_applies_to_cart_subtotal_with_rounding_and_integer_cast(): void
    {
        $productA = $this->createProduct([
            'product_price' => 9.99,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);
        $productB = $this->createProduct([
            'product_price' => 5.55,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $productA->toArray());
        $component->call('productSelected', $productA->toArray());
        $component->call('productSelected', $productA->toArray());
        $component->call('productSelected', $productB->toArray());

        $this->assertSame('35.52', Cart::instance('sale')->subtotal());

        // 12.9 is cast to integer 12 before it is applied to the cart.
        $component->set('global_tax', 12.9);

        $this->assertSame('4.27', Cart::instance('sale')->tax());
        $this->assertSame('39.79', Cart::instance('sale')->total());
        $this->assertSame(12.9, $component->get('global_tax'));
    }

    public function test_checkout_global_discount_reduces_subtotal_before_global_tax(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->set('global_discount', 10.9);

        $this->assertSame('10.00', Cart::instance('sale')->discount());
        $this->assertSame('90.00', Cart::instance('sale')->subtotal());
        $this->assertSame('90.00', Cart::instance('sale')->total());

        $component->set('global_tax', 12);

        $this->assertSame('10.80', Cart::instance('sale')->tax());
        $this->assertSame('100.80', Cart::instance('sale')->total());
    }

    public function test_checkout_line_fixed_discount_changes_unit_price_and_keeps_unit_discount_in_options(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('discount_type.' . $product->id, 'fixed');
        $component->set('item_discount.' . $product->id, 5);
        $component->call('setProductDiscount', $rowId, $product->id);

        $item = Cart::instance('sale')->content()->first();

        $this->assertEquals(45.0, $item->price);
        $this->assertSame(2, $item->qty);
        // Shared calculator stores the line-total discount in options.product_discount.
        $this->assertEquals(10.0, $item->options->product_discount);
        $this->assertEquals(90.0, $item->options->sub_total);
        $this->assertSame('90.00', Cart::instance('sale')->subtotal());
        $this->assertSame('90.00', Cart::instance('sale')->total());
    }

    public function test_checkout_line_percentage_discount_is_computed_from_current_price(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('discount_type.' . $product->id, 'percentage');
        $component->set('item_discount.' . $product->id, 10);
        $component->call('setProductDiscount', $rowId, $product->id);

        $item = Cart::instance('sale')->content()->first();

        $this->assertEquals(45.0, $item->price);
        $this->assertEquals(10.0, $item->options->product_discount);
        $this->assertEquals(90.0, $item->options->sub_total);
        $this->assertSame('90.00', Cart::instance('sale')->subtotal());
    }

    public function test_checkout_rejects_negative_line_discount(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('item_discount.' . $product->id, -1);
        $component->call('setProductDiscount', $rowId, $product->id);

        $this->assertEquals(50.0, Cart::instance('sale')->content()->first()->price);
        $component->assertSee('Discount value should not be negative!');
    }

    public function test_checkout_shipping_is_added_after_cart_total(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->set('shipping', 15.5);

        $this->assertEquals(25.5, $component->instance()->calculateTotal());
    }

    public function test_checkout_wholesale_threshold_switches_price_at_threshold(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 2,
            'product_wholesale_price' => 8,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $item = Cart::instance('sale')->content()->first();
        $this->assertEquals(10.0, $item->price);
        $this->assertEquals(10.0, $item->options->base_price);

        $component->call('productSelected', $product->toArray());

        $item = Cart::instance('sale')->content()->first();
        $this->assertSame(2, $item->qty);
        $this->assertEquals(8.0, $item->price);
        // base_price stays at regular price; unit_price follows the effective price.
        $this->assertEquals(10.0, $item->options->base_price);
        $this->assertEquals(8.0, $item->options->unit_price);
        $this->assertEquals(2, $item->options->wholesale_min_qty);
        $this->assertEquals(8, $item->options->wholesale_price);
        $this->assertSame('16.00', Cart::instance('sale')->subtotal());
    }

    public function test_checkout_null_wholesale_threshold_uses_regular_price(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $component = $this->checkoutComponent();
        $result = $component->instance()->calculate($product->toArray());

        $this->assertEquals(10.0, $result['price']);
        $this->assertEquals(10.0, $result['unit_price']);
        $this->assertEquals(10.0, $result['sub_total']);

        $component->call('productSelected', $product->toArray());
        $this->assertEquals(10.0, Cart::instance('sale')->content()->first()->price);
        $this->assertSame('10.00', Cart::instance('sale')->total());
    }

    public function test_checkout_null_wholesale_price_falls_back_to_regular_price(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 2,
            'product_wholesale_price' => null,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->call('productSelected', $product->toArray());

        $item = Cart::instance('sale')->content()->first();
        $this->assertSame(2, $item->qty);
        $this->assertEquals(10.0, $item->price);
        $this->assertEquals(10.0, $item->options->unit_price);
        $this->assertSame('20.00', Cart::instance('sale')->subtotal());
    }

    public function test_checkout_blocks_zero_stock_and_flashes_message(): void
    {
        $product = $this->createProduct([
            'product_quantity' => 0,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $this->assertCount(0, Cart::instance('sale')->content());
        $component->assertSee('The requested quantity is not available in stock.');
    }

    public function test_checkout_allows_negative_stock_once_then_blocks_increment(): void
    {
        $product = $this->createProduct([
            'product_name' => 'Negative Stock Item',
            'product_quantity' => -1,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $this->assertCount(1, Cart::instance('sale')->content());
        $this->assertSame(1, Cart::instance('sale')->content()->first()->qty);

        $component->call('productSelected', $product->toArray());

        $this->assertSame(1, Cart::instance('sale')->content()->first()->qty);
        $component->assertSee('has reached its stock limit of -1');
    }

    public function test_checkout_increment_stops_at_stock_limit(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 2,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->call('productSelected', $product->toArray());
        $component->call('productSelected', $product->toArray());

        $this->assertSame(2, Cart::instance('sale')->content()->first()->qty);
        $this->assertSame('20.00', Cart::instance('sale')->total());
        $component->assertSee('has reached its stock limit of 2');
    }

    public function test_checkout_reset_cart_clears_cart_and_state(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->set('global_tax', 12);
        $component->set('global_discount', 5);
        $component->set('shipping', 3);

        $component->call('resetCart');

        $this->assertCount(0, Cart::instance('sale')->content());
        $this->assertSame(0, $component->get('global_tax'));
        $this->assertSame(0, $component->get('global_discount'));
        $this->assertEquals(0.0, $component->get('shipping'));
        $this->assertSame([], $component->get('quantity'));
        $this->assertSame([], $component->get('item_discount'));
    }

    public function test_checkout_remove_item_removes_line_from_cart(): void
    {
        $productA = $this->createProduct([
            'product_price' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);
        $productB = $this->createProduct([
            'product_price' => 20,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $productA->toArray());
        $component->call('productSelected', $productB->toArray());

        $rowId = Cart::instance('sale')->search(fn ($item) => $item->id == $productA->id)->first()->rowId;
        $component->call('removeItem', $rowId);

        $this->assertCount(1, Cart::instance('sale')->content());
        $this->assertSame($productB->id, Cart::instance('sale')->content()->first()->id);
        $this->assertSame('20.00', Cart::instance('sale')->total());
    }

    public function test_checkout_stores_unit_label_and_integer_quantity_on_cart_item(): void
    {
        $product = $this->createProduct([
            'product_unit' => 'case',
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());

        $item = Cart::instance('sale')->content()->first();

        $this->assertSame('case', $item->options->unit);
        $this->assertSame(1, $item->qty);
        $this->assertSame('case', $product->fresh()->product_unit);
    }

    public function test_checkout_settings_flags_do_not_gate_server_side_global_tax_or_discount(): void
    {
        $this->settings()->update([
            'enable_order_tax' => false,
            'enable_order_discount' => false,
            'enable_shipping' => false,
        ]);
        Cache::forget('settings');

        $product = $this->createProduct([
            'product_price' => 100,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->checkoutComponent();
        $component->call('productSelected', $product->toArray());
        $component->set('global_tax', 12);
        $component->set('global_discount', 10);

        $this->assertSame('90.00', Cart::instance('sale')->subtotal());
        $this->assertSame('10.80', Cart::instance('sale')->tax());
        $this->assertSame('100.80', Cart::instance('sale')->total());
    }

    public function test_product_cart_blocks_duplicate_product(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_unit' => 'pack',
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->productCartComponent('sale');
        $component->call('productSelected', $product->toArray());
        $component->call('productSelected', $product->toArray());

        $this->assertCount(1, Cart::instance('sale')->content());
        $this->assertSame(1, Cart::instance('sale')->content()->first()->qty);
        $this->assertSame('pack', Cart::instance('sale')->content()->first()->options->unit);
        $component->assertSee('Product exists in the cart!');
    }

    public function test_product_cart_uses_cost_price_for_purchase_and_purchase_return(): void
    {
        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        foreach (['purchase', 'purchase_return'] as $instance) {
            Cart::instance($instance)->destroy();

            $component = $this->productCartComponent($instance);
            $component->call('productSelected', $product->toArray());

            $item = Cart::instance($instance)->content()->first();

            $this->assertEquals(4.0, $item->price);
            $this->assertSame('4.00', Cart::instance($instance)->subtotal());
            $this->assertEquals(4.0, $item->options->unit_price);
        }
    }

    public function test_product_cart_switches_to_wholesale_price_at_threshold(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_minimum_purchase_as_wholesale' => 2,
            'product_wholesale_price' => 8,
        ]);

        $component = $this->productCartComponent('sale');
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('quantity.' . $product->id, 2);
        $component->call('updateQuantity', $rowId, $product->id);

        $item = Cart::instance('sale')->content()->first();

        $this->assertSame(2, $item->qty);
        $this->assertEquals(8.0, $item->price);
        $this->assertEquals(16.0, $item->options->sub_total);
        $this->assertEquals(8.0, $item->options->unit_price);
        $this->assertSame('16.00', Cart::instance('sale')->subtotal());
    }

    public function test_product_cart_enforces_stock_limit_for_sale_but_not_for_purchase(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 3,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $saleComponent = $this->productCartComponent('sale');
        $saleComponent->call('productSelected', $product->toArray());
        $saleRow = Cart::instance('sale')->content()->first()->rowId;
        $saleComponent->set('quantity.' . $product->id, 4);
        $saleComponent->call('updateQuantity', $saleRow, $product->id);

        $this->assertSame(1, Cart::instance('sale')->content()->first()->qty);
        $saleComponent->assertSee('The requested quantity is not available in stock.');

        $purchaseComponent = $this->productCartComponent('purchase');
        $purchaseComponent->call('productSelected', $product->toArray());
        $purchaseRow = Cart::instance('purchase')->content()->first()->rowId;
        $purchaseComponent->set('quantity.' . $product->id, 4);
        $purchaseComponent->call('updateQuantity', $purchaseRow, $product->id);

        $this->assertSame(4, Cart::instance('purchase')->content()->first()->qty);
    }

    public function test_product_cart_fixed_and_percentage_discounts_store_quantity_multiplied_option(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->productCartComponent('sale');
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('quantity.' . $product->id, 2);
        $component->call('updateQuantity', $rowId, $product->id);

        // Row IDs depend on item options, so refetch after each option update.
        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('discount_type.' . $product->id, 'fixed');
        $component->set('item_discount.' . $product->id, 5);
        $component->call('setProductDiscount', $rowId, $product->id);

        $item = Cart::instance('sale')->content()->first();
        $this->assertEquals(45.0, $item->price);
        $this->assertEquals(10.0, $item->options->product_discount);
        $this->assertEquals(90.0, $item->options->sub_total);
        $this->assertSame('90.00', Cart::instance('sale')->subtotal());

        // Shared calculator computes percentage discounts from the unit price.
        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('discount_type.' . $product->id, 'percentage');
        $component->set('item_discount.' . $product->id, 10);
        $component->call('setProductDiscount', $rowId, $product->id);

        $item = Cart::instance('sale')->content()->first();
        $this->assertEquals(45.0, $item->price);
        $this->assertEquals(10.0, $item->options->product_discount);
        $this->assertEquals(90.0, $item->options->sub_total);
        $this->assertSame('90.00', Cart::instance('sale')->subtotal());
    }

    public function test_product_cart_price_override_recalculates_subtotal(): void
    {
        $product = $this->createProduct([
            'product_price' => 50,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->productCartComponent('sale');
        $component->call('productSelected', $product->toArray());

        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('quantity.' . $product->id, 2);
        $component->call('updateQuantity', $rowId, $product->id);
        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->set('unit_price.' . $product->id, 55);
        $component->call('updatePrice', $rowId, $product->id);

        $item = Cart::instance('sale')->content()->first();
        $this->assertEquals(55.0, $item->price);
        $this->assertEquals(110.0, $item->options->sub_total);
        $this->assertSame('110.00', Cart::instance('sale')->subtotal());
        $this->assertEquals(55.0, $item->options->unit_price);
    }

    public function test_product_cart_global_tax_and_discount_cast_to_integer(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->productCartComponent('sale');
        $component->call('productSelected', $product->toArray());
        $component->set('global_tax', 12.9);
        $this->assertSame('12.00', Cart::instance('sale')->tax());
        $this->assertSame('112.00', Cart::instance('sale')->total());

        $component->set('global_discount', 10.5);
        $this->assertSame('10.00', Cart::instance('sale')->discount());
        $this->assertSame('90.00', Cart::instance('sale')->subtotal());
        $this->assertSame('10.80', Cart::instance('sale')->tax());
        $this->assertSame('100.80', Cart::instance('sale')->total());
    }

    public function test_product_cart_remove_item_clears_line(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);

        $component = $this->productCartComponent('sale');
        $component->call('productSelected', $product->toArray());
        $rowId = Cart::instance('sale')->content()->first()->rowId;
        $component->call('removeItem', $rowId);

        $this->assertCount(0, Cart::instance('sale')->content());
    }
}
