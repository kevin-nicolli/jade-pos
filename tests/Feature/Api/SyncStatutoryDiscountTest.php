<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Entities\Sale;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class SyncStatutoryDiscountTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private string $token = 'sync-statutory-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        $user = $this->adminUser();
        $user->forceFill(['api_token' => $this->token])->save();
    }

    private function apiHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/vnd.api+json',
        ];
    }

    private function salePayload(string $uuid, array $items, array $overrides = []): array
    {
        return array_merge([
            'client_uuid' => $uuid,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 80,
            'payment_method' => 'Cash',
            'items' => $items,
        ], $overrides);
    }

    public function test_sync_sale_applies_senior_discount_and_persists_bir_breakdown(): void
    {
        $product = $this->createProduct([
            'product_price' => 112,
            'product_quantity' => 5,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '77777777-7777-4777-8777-777777777777',
                [['product_id' => $product->id, 'quantity' => 1]],
                [
                    'paid_amount' => 80,
                    'discount_type' => 'sc',
                    'beneficiary_name' => 'Maria Santos',
                    'beneficiary_id_no' => 'SC-123456',
                ]
            ));

        $response->assertStatus(201);
        $response->assertJsonPath('data.attributes.discount_type', 'sc');
        $response->assertJsonPath('data.attributes.beneficiary_name', 'Maria Santos');
        $response->assertJsonPath('data.attributes.beneficiary_id_no', 'SC-123456');
        $response->assertJsonPath('data.attributes.total_amount', 80);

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
        $this->assertSame(0, (int) $raw->discount_percentage);
        $this->assertSame(0, (int) $raw->tax_percentage);
    }

    public function test_sync_sale_applies_bnpc_discount_for_basic_necessity(): void
    {
        $product = $this->createProduct([
            'product_price' => 112,
            'product_quantity' => 5,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
            'is_basic_necessity' => true,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '88888888-8888-4888-8888-888888888888',
                [['product_id' => $product->id, 'quantity' => 1]],
                [
                    'paid_amount' => 106.40,
                    'discount_type' => 'pwd',
                    'beneficiary_name' => 'Juan Dela Cruz',
                    'beneficiary_id_no' => 'PWD-778899',
                ]
            ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $raw = DB::table('sales')->where('id', $sale->id)->first();

        $this->assertSame('100.00', $sale->vatable_sales);
        $this->assertSame('0.00', $sale->vat_exempt_sales);
        $this->assertSame('12.00', $sale->vat_amount);
        $this->assertSame('pwd', $sale->discount_type);
        $this->assertSame('Juan Dela Cruz', $sale->beneficiary_name);
        $this->assertSame(560, (int) $raw->discount_amount);
        $this->assertSame(10640, (int) $raw->total_amount);
        $this->assertSame(10640, (int) $raw->paid_amount);
    }

    public function test_sync_statutory_discount_requires_beneficiary_details(): void
    {
        $product = $this->createProduct([
            'product_price' => 112,
            'product_quantity' => 5,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '99999999-9999-4999-8999-999999999999',
                [['product_id' => $product->id, 'quantity' => 1]],
                ['discount_type' => 'sc']
            ));

        $response->assertStatus(422);
        $response->assertJsonPath('errors.0.status', '422');
        $this->assertSame(0, Sale::count());
    }

    public function test_synced_senior_sale_shows_beneficiary_and_bir_discount_lines_on_receipt_and_prints(): void
    {
        $this->settings()->update([
            'company_name' => 'jade STORE',
            'branch_address' => '123 Rizal Street, Antique',
            'tin' => '123-456-789-000',
            'tax_type' => 'vat',
            'min' => 'MIN-0001',
            'serial_number' => 'SN-0001',
            'ptu_ac_number' => 'PTU-0001',
            'ptu_issued_at' => '2026-12-01',
            'terminal_code' => 'T1',
        ]);

        $product = $this->createProduct([
            'product_name' => 'Senior Sale Product',
            'product_price' => 112,
            'product_quantity' => 5,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                [['product_id' => $product->id, 'quantity' => 1]],
                [
                    'paid_amount' => 80,
                    'discount_type' => 'sc',
                    'beneficiary_name' => 'Maria Santos',
                    'beneficiary_id_no' => 'SC-123456',
                ]
            ))->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->actingAs($this->adminUser());

        $this->get(route('sales.receipt', ['sale' => $sale, 'width' => 58]))
            ->assertOk()
            ->assertSee('SC/PWD Beneficiary')
            ->assertSee('Maria Santos')
            ->assertSee('SC-123456')
            ->assertSee('OSCA/PWD ID:')
            ->assertSee('LESS: SC/PWD DISCOUNT')
            ->assertSee('20.00')
            ->assertSee('VAT-Exempt Sales')
            ->assertSee('100.00')
            ->assertSee('VAT Amount (12%)')
            ->assertSee('80.00')
            ->assertSee('Signature: ____________________');

        $customer = (object) [
            'customer_name' => '-', 'address' => '-', 'customer_email' => '-', 'customer_phone' => '-',
        ];

        $a4 = view('sale::print', ['sale' => $sale->fresh(), 'customer' => $customer])->render();
        foreach (['SC/PWD Beneficiary', 'Maria Santos', 'SC-123456', 'OSCA/PWD ID:', 'SC/PWD Discount', '20.00', 'VAT-Exempt Sales', '100.00', 'VAT Amount (12%)', '80.00', 'Signature: ____________________'] as $expected) {
            $this->assertStringContainsString($expected, $a4, "A4 print is missing {$expected}.");
        }

        $thermal = view('sale::print-pos', ['sale' => $sale->fresh()])->render();
        foreach (['SC/PWD Beneficiary', 'Maria Santos', 'SC-123456', 'OSCA/PWD ID:', 'SC/PWD Discount', '20.00', 'VAT-Exempt Sales', '100.00', 'VAT Amount (12%)', '80.00', 'Signature: ____________________'] as $expected) {
            $this->assertStringContainsString($expected, $thermal, "Thermal print is missing {$expected}.");
        }

        $this->get(route('sales.pdf', $sale->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('sales.pos.pdf', $sale->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_sync_regular_sale_keeps_existing_totals_without_discount_type(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 5,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                [['product_id' => $product->id, 'quantity' => 2]],
                ['paid_amount' => 20]
            ));

        $response->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertSame(2000, (int) DB::table('sales')->where('id', $sale->id)->value('total_amount'));
        $this->assertNull($sale->discount_type);
        $this->assertNull($sale->beneficiary_name);
    }
}
