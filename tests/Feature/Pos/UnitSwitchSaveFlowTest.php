<?php

namespace Tests\Feature\Pos;

use App\Livewire\Pos\Checkout;
use App\Livewire\ProductCart;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchaseDetail;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnDetail;
use Modules\Quotation\Entities\Quotation;
use Modules\Quotation\Entities\QuotationDetails;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\Setting\Entities\Unit;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class UnitSwitchSaveFlowTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'quotation', 'sale_return', 'purchase', 'purchase_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }
    }

    public function test_switching_units_then_saving_each_order_type_keeps_saved_values_and_stock(): void
    {
        $this->actingAs($this->adminUser());

        $pack = Unit::where('short_name', 'pack')->firstOrFail();
        $customer = $this->createCustomer();
        $supplier = $this->createSupplier();

        $cases = [
            [
                'type' => 'sale',
                'instance' => 'sale',
                'component' => 'checkout',
                'order_model' => Sale::class,
                'detail_model' => SaleDetails::class,
                'foreign_key' => 'sale_id',
                'route' => 'app.pos.store',
                'expected_price' => 118.0,
                'expected_delta' => -12.0,
                'movement_source' => 'sale',
            ],
            [
                'type' => 'quotation',
                'instance' => 'quotation',
                'component' => 'product_cart',
                'order_model' => Quotation::class,
                'detail_model' => QuotationDetails::class,
                'foreign_key' => 'quotation_id',
                'route' => 'quotations.store',
                'expected_price' => 118.0,
                'expected_delta' => 0.0,
                'movement_source' => null,
            ],
            [
                'type' => 'purchase',
                'instance' => 'purchase',
                'component' => 'product_cart',
                'order_model' => Purchase::class,
                'detail_model' => PurchaseDetail::class,
                'foreign_key' => 'purchase_id',
                'route' => 'purchases.store',
                'expected_price' => 48.0,
                'expected_delta' => 12.0,
                'movement_source' => 'purchase',
            ],
            [
                'type' => 'sale_return',
                'instance' => 'sale_return',
                'component' => 'product_cart',
                'order_model' => SaleReturn::class,
                'detail_model' => SaleReturnDetail::class,
                'foreign_key' => 'sale_return_id',
                'route' => 'sale-returns.store',
                'expected_price' => 118.0,
                'expected_delta' => 12.0,
                'movement_source' => 'sale_return',
            ],
            [
                'type' => 'purchase_return',
                'instance' => 'purchase_return',
                'component' => 'product_cart',
                'order_model' => PurchaseReturn::class,
                'detail_model' => PurchaseReturnDetail::class,
                'foreign_key' => 'purchase_return_id',
                'route' => 'purchase-returns.store',
                'expected_price' => 48.0,
                'expected_delta' => -12.0,
                'movement_source' => 'purchase_return',
            ],
        ];

        foreach ($cases as $case) {
            $type = $case['type'];
            $instance = $case['instance'];
            $product = $this->createProduct([
                'product_name' => 'Unit Switch ' . $type,
                'product_unit' => 'pc',
                'product_cost' => 5,
                'product_price' => 10,
                'product_quantity' => 100,
                'product_minimum_purchase_as_wholesale' => null,
                'product_wholesale_price' => null,
            ]);

            ProductUnit::create([
                'product_id' => $product->id,
                'unit_id' => $pack->id,
                'conversion_factor' => 12,
                'b2c_price' => 13000,
                'b2b_price' => null,
                'b2b_min_qty' => null,
                'is_default' => false,
            ]);

            $component = $case['component'] === 'checkout'
                ? Livewire::test(Checkout::class, ['cartInstance' => $instance, 'customers' => collect()])
                : Livewire::test(ProductCart::class, ['cartInstance' => $instance]);

            $component->call('productSelected', $product->toArray());
            $rowId = Cart::instance($instance)->content()->first()->rowId;
            $component->set('quantity.' . $product->id, 12);
            $component->call('updateQuantity', $rowId, $product->id);
            $rowId = Cart::instance($instance)->content()->first()->rowId;
            $component->set('discount_type.' . $product->id, 'fixed');
            $component->set('item_discount.' . $product->id, 1);
            $component->call('setProductDiscount', $rowId, $product->id);
            $rowId = Cart::instance($instance)->content()->first()->rowId;
            $component->call('changeUnit', $rowId, $product->id, $pack->id);

            $cartItem = Cart::instance($instance)->content()->first();
            $this->assertSame('pack', $cartItem->options->unit_short_name, "{$type}: cart did not switch to pack.");
            $this->assertEquals(1.0, (float) $cartItem->qty, "{$type}: cart quantity did not convert.");
            $this->assertEquals(12.0, (float) $cartItem->options->base_quantity, "{$type}: cart base quantity changed.");
            $this->assertEquals(12.0, (float) $cartItem->options->product_discount, "{$type}: cart discount total changed.");

            $basePayload = [
                'date' => '2026-12-20',
                'reference' => 'UNIT-SWITCH-' . strtoupper($type),
                'tax_percentage' => 0,
                'discount_percentage' => 0,
                'shipping_amount' => 0,
                'total_amount' => $case['expected_price'],
                'paid_amount' => 0,
                'status' => 'Completed',
                'payment_method' => 'Cash',
                'note' => null,
            ];

            $payload = match ($type) {
                'sale' => [
                    'customer_id' => null,
                    'tax_percentage' => 0,
                    'discount_percentage' => 0,
                    'shipping_amount' => 0,
                    'total_amount' => $case['expected_price'],
                    'paid_amount' => $case['expected_price'],
                    'payment_method' => 'Cash',
                    'note' => null,
                ],
                'quotation' => array_merge($basePayload, [
                    'customer_id' => $customer->id,
                    'status' => 'Pending',
                    'sale_channel' => 'b2c',
                ]),
                'sale_return' => array_merge($basePayload, [
                    'customer_id' => $customer->id,
                ]),
                default => array_merge($basePayload, [
                    'supplier_id' => $supplier->id,
                ]),
            };

            $this->post(route($case['route']), $payload)
                ->assertSessionHasNoErrors()
                ->assertRedirect();

            $order = $case['order_model']::query()->latest('id')->firstOrFail();
            $detail = $case['detail_model']::query()
                ->where($case['foreign_key'], $order->id)
                ->firstOrFail();

            $this->assertEquals($pack->id, (int) $detail->unit_id, "{$type}: saved unit id changed.");
            $this->assertSame('pack', $detail->unit_short_name, "{$type}: saved unit short name changed.");
            $this->assertEquals(1.0, (float) $detail->quantity, "{$type}: saved quantity changed.");
            $this->assertEquals(12.0, (float) $detail->conversion_factor, "{$type}: saved conversion factor changed.");
            $this->assertEquals(12.0, (float) $detail->base_quantity, "{$type}: saved base quantity changed.");
            $this->assertEqualsWithDelta($case['expected_price'], (float) $detail->price, 0.0001, "{$type}: saved price changed.");
            $this->assertEqualsWithDelta($case['expected_price'], (float) $detail->unit_price, 0.0001, "{$type}: saved unit price changed.");
            $this->assertEqualsWithDelta($case['expected_price'], (float) $detail->sub_total, 0.0001, "{$type}: saved subtotal changed.");
            $this->assertEqualsWithDelta(12.0, (float) $detail->product_discount_amount, 0.0001, "{$type}: saved discount changed.");
            $this->assertSame('fixed', $detail->product_discount_type, "{$type}: saved discount type changed.");

            $product->refresh();
            $expectedStock = 100.0 + $case['expected_delta'];
            $this->assertEqualsWithDelta($expectedStock, (float) $product->product_quantity, 0.0001, "{$type}: stock balance changed.");
            $ledgerDelta = (float) DB::table('stock_movements')->where('product_id', $product->id)->sum('base_quantity_delta');
            $this->assertEqualsWithDelta((float) $product->product_quantity, $ledgerDelta, 0.0001, "{$type}: stock ledger does not match stock.");

            if ($case['movement_source'] !== null) {
                $movement = DB::table('stock_movements')
                    ->where('product_id', $product->id)
                    ->where('source_type', $case['movement_source'])
                    ->where('source_id', $order->id)
                    ->latest('id')
                    ->first();

                $this->assertNotNull($movement, "{$type}: missing stock movement.");
                $this->assertEqualsWithDelta($case['expected_delta'], (float) $movement->base_quantity_delta, 0.0001, "{$type}: stock movement delta changed.");
            } else {
                $movementCount = DB::table('stock_movements')
                    ->where('product_id', $product->id)
                    ->whereNotIn('source_type', ['opening', 'product_edit'])
                    ->count();
                $this->assertSame(0, $movementCount, "{$type}: quotation must not move stock.");
            }
        }
    }
}
