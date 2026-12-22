<?php

namespace Tests\Feature\Pos;

use App\Models\User;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleAudit;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class VoidReversalAndReturnGuardTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'sale_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }
    }

    private function salePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 100,
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ], $overrides);
    }

    private function makePaidSale(array $productOverrides = [], array $payloadOverrides = []): array
    {
        $product = $this->createProduct(array_merge([
            'product_price' => 100,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ], $productOverrides));

        $this->addCartItem('sale', $product, 1, (float) $product->product_price);
        $this->post(route('app.pos.store'), $this->salePayload($payloadOverrides))->assertRedirect();

        return [$product, Sale::firstOrFail()];
    }

    public function test_void_reverses_paid_payment_and_receivable_balances(): void
    {
        $this->actingAs($this->adminUser());
        [$product, $sale] = $this->makePaidSale();

        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertEquals(9.0, (float) $product->fresh()->product_quantity);

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Customer cancellation'])
            ->assertRedirect(route('sales.index'));

        $sale->refresh();
        $this->assertSame('Void', $sale->status);
        $this->assertSame('Void', $sale->payment_status);
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
        $this->assertSame(0, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(1, SalePayment::withTrashed()->where('sale_id', $sale->id)->count());
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);

        $audit = SaleAudit::where('sale_id', $sale->id)->where('action', 'voided')->firstOrFail();
        $this->assertSame(1, (int) ($audit->metadata['reversed_payment_count'] ?? 0));
        $this->assertSame(10000, (int) ($audit->metadata['reversed_payment_cents'] ?? 0));
    }

    public function test_void_clears_utang_for_store_credit_sale(): void
    {
        $this->actingAs($this->adminUser());
        [$product, $sale] = $this->makePaidSale([], [
            'total_amount' => 100,
            'paid_amount' => 0,
            'payment_method' => 'Store Credit',
        ]);

        $this->assertSame('Unpaid', $sale->payment_status);
        $this->assertSame(10000, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame(0, SalePayment::where('sale_id', $sale->id)->count());

        $this->post(route('app.pos.void', $sale->id), ['reason' => 'Voided utang entry']);

        $sale->refresh();
        $this->assertSame('Void', $sale->status);
        $this->assertSame('Void', $sale->payment_status);
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
    }

    public function test_void_is_blocked_when_linked_sale_return_exists(): void
    {
        $this->actingAs($this->adminUser());
        $customer = $this->createCustomer('Return Guard Customer');
        [$product, $sale] = $this->makePaidSale([
            'product_quantity' => 10,
        ], [
            'customer_id' => $customer->id,
            'total_amount' => 100,
            'paid_amount' => 100,
        ]);
        $this->assertEquals(9.0, (float) $product->fresh()->product_quantity);

        $this->addCartItem('sale_return', $product->fresh(), 1, 100.0);
        $this->post(route('sale-returns.store'), [
            'customer_id' => $customer->id,
            'sale_id' => $sale->id,
            'date' => now()->format('Y-m-d'),
            'reference' => 'SR-1',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect(route('sale-returns.index'));

        $saleReturn = SaleReturn::firstOrFail();
        $this->assertSame($sale->id, (int) $saleReturn->sale_id);
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Mistake'])
            ->assertRedirect(route('sales.index'))
            ->assertSessionHasErrors('sale');

        $sale->refresh();
        $this->assertSame('Completed', $sale->status);
        $this->assertNull($sale->voided_at);
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
        $this->assertSame(1, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(0, SaleAudit::where('sale_id', $sale->id)->where('action', 'voided')->count());
    }

    public function test_void_requires_reason_and_delete_sales_permission(): void
    {
        $this->actingAs($this->adminUser());
        [, $sale] = $this->makePaidSale();

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), [])
            ->assertSessionHasErrors('reason');
        $this->assertSame('Completed', $sale->fresh()->status);

        $cashier = User::create([
            'name' => 'Cashier User',
            'email' => 'cashier@example.test',
            'password' => Hash::make('password'),
            'is_active' => 1,
        ]);
        $cashier->givePermissionTo('create_pos_sales');

        $this->actingAs($cashier)
            ->getJson(route('app.pos.session'))
            ->assertOk()
            ->assertJsonPath('canVoidSales', false);

        $this->actingAs($cashier)
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Not allowed'])
            ->assertStatus(403);
        $this->assertSame('Completed', $sale->fresh()->status);
    }

    public function test_void_legacy_guard_matches_customer_and_rejects_void_sale_links(): void
    {
        $this->actingAs($this->adminUser());
        $customer = $this->createCustomer('Named Return Customer');
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $this->addCartItem('sale', $product, 1, 100.0);
        $this->post(route('app.pos.store'), $this->salePayload([
            'total_amount' => 100,
            'paid_amount' => 100,
        ]))->assertRedirect();
        $sale = Sale::firstOrFail();
        $this->assertNull($sale->customer_id);

        // An unlinked return for another customer must not block a walk-in sale.
        $this->addCartItem('sale_return', $product->fresh(), 1, 100.0);
        $this->post(route('sale-returns.store'), [
            'customer_id' => $customer->id,
            'date' => now()->format('Y-m-d'),
            'reference' => 'SR-LEGACY',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 0,
            'status' => 'Pending',
            'payment_method' => 'Cash',
            'note' => null,
        ])->assertRedirect(route('sale-returns.index'));

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Other customer return'])
            ->assertRedirect(route('sales.index'));
        $this->assertSame('Void', $sale->fresh()->status);

        // A return cannot be linked to an already voided sale.
        $this->addCartItem('sale_return', $product->fresh(), 1, 100.0);
        $this->from(route('sale-returns.create'))
            ->post(route('sale-returns.store'), [
                'customer_id' => $customer->id,
                'sale_id' => $sale->id,
                'date' => now()->format('Y-m-d'),
                'reference' => 'SR-VOID',
                'tax_percentage' => 0,
                'discount_percentage' => 0,
                'shipping_amount' => 0,
                'total_amount' => 100,
                'paid_amount' => 0,
                'status' => 'Pending',
                'payment_method' => 'Cash',
                'note' => null,
            ])->assertSessionHasErrors('sale_id');

        // A return cannot link to a sale that belongs to another customer.
        $saleCustomer = $this->createCustomer('Sale Owner Customer');
        $otherCustomer = $this->createCustomer('Other Return Customer');
        $this->addCartItem('sale', $product->fresh(), 1, 100.0);
        $this->post(route('app.pos.store'), $this->salePayload([
            'customer_id' => $saleCustomer->id,
            'total_amount' => 100,
            'paid_amount' => 100,
        ]))->assertRedirect();
        $ownedSale = Sale::orderByDesc('id')->firstOrFail();

        $this->addCartItem('sale_return', $product->fresh(), 1, 100.0);
        $this->from(route('sale-returns.create'))
            ->post(route('sale-returns.store'), [
                'customer_id' => $otherCustomer->id,
                'sale_id' => $ownedSale->id,
                'date' => now()->format('Y-m-d'),
                'reference' => 'SR-OTHER',
                'tax_percentage' => 0,
                'discount_percentage' => 0,
                'shipping_amount' => 0,
                'total_amount' => 100,
                'paid_amount' => 0,
                'status' => 'Pending',
                'payment_method' => 'Cash',
                'note' => null,
            ])->assertSessionHasErrors('sale_id');
    }

    public function test_hold_saves_channel_and_resume_preserves_stored_price_with_reprice_warning(): void
    {
        $this->actingAs($this->adminUser());
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $this->addCartItem('sale', $product, 2, 10.0);
        $this->post(route('app.pos.hold'), [
            'customer_id' => null,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'payment_method' => 'Cash',
            'sale_channel' => 'b2b',
            'note' => 'Customer will return',
        ])->assertRedirect(route('app.pos.held'));

        $sale = Sale::firstOrFail();
        $this->assertSame('b2b', $sale->sale_channel->value);

        $product->update(['product_price' => 99]);
        $this->post(route('app.pos.resume', $sale->id))->assertRedirect(route('app.pos.index'));

        $item = Cart::instance('sale')->content()->first();
        $this->assertEquals(10.0, $item->price);

        $payload = session('pos_resume_payload');
        $this->assertNotNull($payload);
        $this->assertSame('B2B', $payload['mode']);
        $this->assertTrue($payload['reprice_warning']);
        $this->assertCount(1, $payload['items']);
        $this->assertEquals(2, $payload['items'][0]['quantity']);
    }
}
