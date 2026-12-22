<?php

namespace Tests\Feature\Pos;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PosCheckoutPolishTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private string $token = 'pos-polish-sync-token';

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

    private function payload(string $uuid, array $items, array $overrides = []): array
    {
        return array_merge([
            'client_uuid' => $uuid,
            'date' => '2026-12-20',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'items' => $items,
        ], $overrides);
    }

    private function saleProduct(array $overrides = []): \Modules\Product\Entities\Product
    {
        return $this->createProduct(array_merge([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ], $overrides));
    }

    public function test_split_payment_stores_exact_ledger_amounts_and_no_rounding_drift(): void
    {
        $product = $this->saleProduct(['product_price' => 41.15, 'product_quantity' => 10]);

        $response = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000001',
            [['product_id' => $product->id, 'quantity' => 3]],
            [
                // Tampered header values must not override the payments ledger.
                'paid_amount' => 999.99,
                'payment_method' => 'GCash',
                'payments' => [
                    ['method' => 'Cash', 'amount' => '50.20'],
                    ['method' => 'GCash', 'amount' => '73.25'],
                ],
            ]
        ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertSame(12345, (int) DB::table('sales')->where('id', $sale->id)->value('total_amount'));
        $this->assertSame(12345, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
        $this->assertSame('Paid', $sale->payment_status);

        $payments = SalePayment::where('sale_id', $sale->id)->orderBy('id')->get();
        $this->assertCount(2, $payments);
        $this->assertSame(['Cash', 'GCash'], $payments->pluck('payment_method')->all());

        $rawAmounts = DB::table('sale_payments')
            ->where('sale_id', $sale->id)
            ->orderBy('id')
            ->pluck('amount')
            ->map(fn ($value) => (int) $value)
            ->all();
        $this->assertSame([5020, 7325], $rawAmounts);
        $this->assertSame(12345, array_sum($rawAmounts));
        $this->assertEquals(7.0, (float) $product->fresh()->product_quantity);
    }

    public function test_split_payment_with_utang_records_due_and_only_paid_ledger_rows(): void
    {
        $product = $this->saleProduct(['product_price' => 100, 'product_quantity' => 5]);

        $response = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000002',
            [['product_id' => $product->id, 'quantity' => 1]],
            [
                'payments' => [
                    ['method' => 'Cash', 'amount' => '40.00'],
                    ['method' => 'Store Credit', 'amount' => '60.00'],
                ],
            ]
        ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertSame(10000, (int) DB::table('sales')->where('id', $sale->id)->value('total_amount'));
        $this->assertSame(4000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(6000, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
        $this->assertSame('Partial', $sale->payment_status);
        $this->assertSame('Cash', $sale->payment_method);

        $payments = SalePayment::where('sale_id', $sale->id)->get();
        $this->assertCount(1, $payments);
        $this->assertSame('Cash', $payments->first()->payment_method);
        $this->assertSame(4000, (int) DB::table('sale_payments')->where('sale_id', $sale->id)->value('amount'));
        $this->assertEquals(4.0, (float) $product->fresh()->product_quantity);
    }

    public function test_split_payment_rejects_amounts_that_do_not_equal_total_without_writes(): void
    {
        $product = $this->saleProduct(['product_price' => 100, 'product_quantity' => 5]);

        $under = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000003',
            [['product_id' => $product->id, 'quantity' => 1]],
            [
                'payments' => [
                    ['method' => 'Cash', 'amount' => '40.00'],
                    ['method' => 'GCash', 'amount' => '59.99'],
                ],
            ]
        ));

        $under->assertStatus(422);
        $under->assertJsonPath('errors.0.title', 'Invalid payment');
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, SalePayment::count());
        $this->assertEquals(5.0, (float) $product->fresh()->product_quantity);

        $over = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000004',
            [['product_id' => $product->id, 'quantity' => 1]],
            [
                'payments' => [
                    ['method' => 'Cash', 'amount' => '40.00'],
                    ['method' => 'GCash', 'amount' => '60.01'],
                ],
            ]
        ));

        $over->assertStatus(422);
        $over->assertJsonPath('errors.0.title', 'Invalid payment');
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, SalePayment::count());
        $this->assertEquals(5.0, (float) $product->fresh()->product_quantity);
    }

    public function test_split_cash_overpayment_still_returns_change_through_ledger(): void
    {
        $product = $this->saleProduct(['product_price' => 100, 'product_quantity' => 5]);

        $response = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000005',
            [['product_id' => $product->id, 'quantity' => 1]],
            [
                'payments' => [
                    ['method' => 'Cash', 'amount' => '150.00'],
                ],
            ]
        ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertSame(15000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(5000, (int) DB::table('sales')->where('id', $sale->id)->value('change_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame(10000, (int) DB::table('sale_payments')->where('sale_id', $sale->id)->value('amount'));
        $this->assertSame('Paid', $sale->payment_status);
    }

    public function test_misc_item_is_flagged_and_deducts_zero_stock(): void
    {
        $product = $this->saleProduct(['product_price' => 15, 'product_quantity' => 10]);

        $response = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000006',
            [
                ['product_id' => $product->id, 'quantity' => 2],
                ['is_misc' => true, 'quantity' => 1, 'amount' => '25.50', 'note' => 'Repack service'],
            ],
            [
                'paid_amount' => '55.50',
                'payment_method' => 'Cash',
            ]
        ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertSame(5550, (int) DB::table('sales')->where('id', $sale->id)->value('total_amount'));
        $this->assertSame(5550, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));

        // Only the regular product line reduces stock: 10 - 2 = 8, not 7.
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);

        $details = SaleDetails::where('sale_id', $sale->id)->orderBy('id')->get();
        $this->assertCount(2, $details);

        $regular = $details->first(fn (SaleDetails $line) => !$line->is_misc);
        $misc = $details->first(fn (SaleDetails $line) => $line->is_misc);
        $this->assertNotNull($regular);
        $this->assertNotNull($misc);
        $this->assertSame($product->id, (int) $regular->product_id);
        $this->assertSame(0, (int) DB::table('sale_details')->where('id', $regular->id)->value('is_misc'));

        $rawMisc = DB::table('sale_details')->where('id', $misc->id)->first();
        $this->assertSame(1, (int) $rawMisc->is_misc);
        $this->assertNull($rawMisc->product_id);
        $this->assertSame('Repack service', $rawMisc->product_name);
        $this->assertSame('MISC', $rawMisc->product_code);
        $this->assertSame(1, (int) DB::table('sale_details')->where('id', $misc->id)->value('quantity'));
        $this->assertEquals(0.0, (float) DB::table('sale_details')->where('id', $misc->id)->value('base_quantity'));
        $this->assertSame(2550, (int) DB::table('sale_details')->where('id', $misc->id)->value('price'));
        $this->assertSame(2550, (int) DB::table('sale_details')->where('id', $misc->id)->value('sub_total'));
    }

    public function test_misc_only_sale_succeeds_without_touching_any_stock(): void
    {
        $product = $this->saleProduct(['product_price' => 10, 'product_quantity' => 5]);

        $response = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000007',
            [['is_misc' => true, 'quantity' => 1, 'amount' => '12.50', 'note' => 'Delivery fee']],
            [
                'paid_amount' => '12.50',
                'payment_method' => 'Cash',
            ]
        ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertSame(1250, (int) DB::table('sales')->where('id', $sale->id)->value('total_amount'));
        $this->assertEquals(5.0, (float) $product->fresh()->product_quantity);
        $this->assertSame(1, SaleDetails::where('sale_id', $sale->id)->where('is_misc', true)->count());
    }

    public function test_offline_style_split_misc_sale_replays_idempotently(): void
    {
        $product = $this->saleProduct(['product_price' => 20, 'product_quantity' => 6]);
        $uuid = '10000000-0000-4000-8000-000000000008';
        $payload = $this->payload(
            $uuid,
            [
                ['product_id' => $product->id, 'quantity' => 1],
                ['is_misc' => true, 'quantity' => 1, 'amount' => '15.00', 'note' => 'Loose item'],
            ],
            [
                'payments' => [
                    ['method' => 'Cash', 'amount' => '20.00'],
                    ['method' => 'GCash', 'amount' => '15.00'],
                ],
            ]
        );

        $first = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $payload);
        $first->assertStatus(201);
        $first->assertJsonPath('meta.duplicate', false);
        $saleId = $first->json('data.id');

        $second = $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $payload);
        $second->assertStatus(200);
        $second->assertJsonPath('meta.duplicate', true);
        $second->assertJsonPath('data.id', $saleId);

        $this->assertSame(1, Sale::count());
        $this->assertSame(2, SaleDetails::count());
        $this->assertSame(1, SaleDetails::where('is_misc', true)->count());
        $this->assertSame(2, SalePayment::count());
        $this->assertSame([2000, 1500], DB::table('sale_payments')->orderBy('id')->pluck('amount')->map(fn ($v) => (int) $v)->all());
        $this->assertEquals(5.0, (float) $product->fresh()->product_quantity);
        $this->assertSame(3500, (int) DB::table('sales')->where('id', $saleId)->value('total_amount'));
    }

    public function test_sync_validation_requires_misc_note_amount_and_regular_product(): void
    {
        $product = $this->saleProduct();

        $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000009',
            [['is_misc' => true, 'quantity' => 1, 'amount' => '10.00']],
            ['paid_amount' => '10.00']
        ))->assertStatus(422)->assertJsonPath('errors.0.title', 'Validation failed');

        $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000010',
            [['is_misc' => true, 'quantity' => 1, 'amount' => '0', 'note' => 'Zero amount']],
            ['paid_amount' => '0']
        ))->assertStatus(422);

        $this->withHeaders($this->headers())->postJson(route('api.sync.sales.store'), $this->payload(
            '10000000-0000-4000-8000-000000000011',
            [['quantity' => 1]]
        ))->assertStatus(422);

        $this->assertSame(0, Sale::count());
        $this->assertEquals(10.0, (float) $product->fresh()->product_quantity);
    }

    public function test_pos_bootstrap_exposes_scanner_cooldown_and_payment_methods(): void
    {
        config([
            'pos.scanner.cooldown_ms' => 900,
            'pos.payments.methods' => ['Cash', 'GCash', 'Maya', 'Store Credit'],
        ]);

        $response = $this->actingAs($this->adminUser())->get(route('app.pos.index'));

        $response->assertOk();
        $response->assertSee('"scan_cooldown_ms":900', false);
        $response->assertSee('"payment_methods":["Cash","GCash","Maya","Store Credit"]', false);
    }
}
