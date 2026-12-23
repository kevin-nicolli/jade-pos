<?php

namespace Tests\Feature\Pos;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PosUtangCustomerTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private string $token = 'pos-utang-customer-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        $user = $this->adminUser();
        $user->forceFill(['api_token' => $this->token])->save();
    }

    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/vnd.api+json',
        ];
    }

    private function payload(string $uuid, int $productId, array $overrides = []): array
    {
        return array_merge([
            'client_uuid' => $uuid,
            'date' => '2026-12-23',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'pricing_mode' => 'b2c',
            'sale_channel' => 'b2c',
            'items' => [
                ['product_id' => $productId, 'quantity' => 1],
            ],
        ], $overrides);
    }

    private function product(): \Modules\Product\Entities\Product
    {
        return $this->createProduct([
            'product_name' => 'Instant Noodles',
            'product_price' => 15,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);
    }

    public function test_customer_linked_pos_utang_sale_appears_on_customer_utang_page(): void
    {
        $customer = $this->createCustomer('Aling Nena');
        $product = $this->product();

        $response = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '20000000-0000-4000-8000-000000000001',
            $product->id,
            [
                'customer_id' => $customer->id,
                'payments' => [
                    ['method' => 'Store Credit', 'amount' => '15.00'],
                ],
            ]
        ));

        $response->assertStatus(201);
        $response->assertJsonPath('data.attributes.customer_id', $customer->id);
        $response->assertJsonPath('data.attributes.customer_name', 'Aling Nena');

        $sale = Sale::firstOrFail();
        $this->assertSame($customer->id, (int) $sale->customer_id);
        $this->assertSame('Aling Nena', $sale->customer_name);
        $this->assertSame('Completed', $sale->status);
        $this->assertSame(1500, (int) DB::table('sales')->where('id', $sale->id)->value('total_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(1500, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame('Unpaid', $sale->payment_status);
        $this->assertSame('Store Credit', $sale->payment_method);
        $this->assertSame(0, SalePayment::where('sale_id', $sale->id)->count());

        $this->get(route('utang.index'))
            ->assertOk()
            ->assertSee('Aling Nena');

        $statement = $this->get(route('utang.show', $customer))->assertOk();
        $statement->assertSee('Utang sale');
        $statement->assertSee('15.00');

        $summary = $statement->viewData('summary');
        $this->assertSame(1500, $summary['balance_cents']);
        $this->assertSame(1, $summary['open_sales_count']);
        $this->assertSame(1500, $summary['open_sales_due_cents']);
    }

    public function test_mixed_cash_and_utang_pos_sale_keeps_customer_and_paid_ledger(): void
    {
        $customer = $this->createCustomer('Mang Ben');
        $product = $this->product();

        $response = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '20000000-0000-4000-8000-000000000002',
            $product->id,
            [
                'customer_id' => $customer->id,
                'payments' => [
                    ['method' => 'Cash', 'amount' => '5.00'],
                    ['method' => 'Store Credit', 'amount' => '10.00'],
                ],
            ]
        ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertSame($customer->id, (int) $sale->customer_id);
        $this->assertSame(500, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(1000, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame('Partial', $sale->payment_status);

        $payments = SalePayment::where('sale_id', $sale->id)->get();
        $this->assertCount(1, $payments);
        $this->assertSame('Cash', $payments->first()->payment_method);
        $this->assertSame(500, (int) DB::table('sale_payments')->where('sale_id', $sale->id)->value('amount'));

        $summary = $this->get(route('utang.show', $customer))->assertOk()->viewData('summary');
        $this->assertSame(1000, $summary['balance_cents']);
        $this->assertSame(1, $summary['open_sales_count']);
    }

    public function test_unknown_customer_on_credit_sale_is_rejected_without_writes(): void
    {
        $product = $this->product();

        $response = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '20000000-0000-4000-8000-000000000003',
            $product->id,
            [
                'customer_id' => 999999,
                'payments' => [
                    ['method' => 'Store Credit', 'amount' => '15.00'],
                ],
            ]
        ));

        $response->assertStatus(422);
        $response->assertJsonPath('errors.0.title', 'Customer not found');
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, SalePayment::count());
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
    }
}
