<?php

namespace Tests\Feature;

use App\Models\EJournalLog;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Sale\Entities\Sale;
use Modules\SalesReturn\Entities\SaleReturn;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class BirInvoiceNumberIntegrationTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private string $token = 'bir-integration-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'sale_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }

        $this->settings()->update(['terminal_code' => 'T1']);

        $user = $this->adminUser();
        $user->forceFill(['api_token' => $this->token])->save();
        $this->actingAs($user);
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
            'total_amount' => 100,
            'paid_amount' => 100,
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
            'total_amount' => 100,
            'paid_amount' => 100,
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ], $overrides);
    }

    private function returnPayload(int $saleId, int $customerId, array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $customerId,
            'sale_id' => $saleId,
            'date' => '2026-12-22',
            'reference' => 'SR-1',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 0,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    private function syncPayload(string $uuid, int $productId, array $overrides = []): array
    {
        return array_merge([
            'client_uuid' => $uuid,
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 20,
            'payment_method' => 'Cash',
            'items' => [['product_id' => $productId, 'quantity' => 2]],
        ], $overrides);
    }

    private function apiHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/vnd.api+json',
        ];
    }

    public function test_web_and_pos_sale_creation_use_sequential_invoice_numbers(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $this->addCartItem('sale', $product, 1, 100.0);
        $this->post(route('sales.store'), $this->salePayload())->assertRedirect(route('sales.index'));

        $webSale = Sale::firstOrFail();
        $this->assertSame('T1-INV-000001', $webSale->invoice_number);
        $this->assertSame(1, EJournalLog::where('event_type', 'sale')->count());
        $this->assertSame(1, (int) $this->settings()->fresh()->invoice_sequence);

        $this->addCartItem('sale', $product->fresh(), 1, 100.0);
        $this->post(route('app.pos.store'), $this->posPayload())->assertRedirect();

        $posSale = Sale::whereKeyNot($webSale->id)->firstOrFail();
        $this->assertSame('T1-INV-000002', $posSale->invoice_number);
        $this->assertSame('T1-INV-000001', $webSale->fresh()->invoice_number);
        $this->assertSame(2, EJournalLog::where('event_type', 'sale')->count());
        $this->assertSame(2, (int) $this->settings()->fresh()->invoice_sequence);
    }

    public function test_offline_sync_sale_assigns_invoice_and_replays_without_advancing_sequence(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $uuid = '22222222-2222-4222-8222-222222222222';
        $payload = $this->syncPayload($uuid, $product->id);

        $first = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $payload);

        $first->assertStatus(201);
        $first->assertJsonPath('data.attributes.invoice_number', 'T1-INV-000001');
        $first->assertJsonPath('meta.duplicate', false);

        $saleId = $first->json('data.id');
        $this->assertSame('T1-INV-000001', Sale::findOrFail($saleId)->invoice_number);
        $this->assertSame(1, EJournalLog::where('event_type', 'sale')->count());
        $this->assertSame(1, (int) $this->settings()->fresh()->invoice_sequence);
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);

        $second = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $payload);

        $second->assertStatus(200);
        $second->assertJsonPath('data.id', (string) $saleId);
        $second->assertJsonPath('data.attributes.invoice_number', 'T1-INV-000001');
        $second->assertJsonPath('meta.duplicate', true);

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, EJournalLog::where('event_type', 'sale')->count());
        $this->assertSame(1, (int) $this->settings()->fresh()->invoice_sequence);
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
    }

    public function test_offline_sync_replays_by_client_temp_ref_without_duplicate_sale(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $first = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->syncPayload(
                '44444444-4444-4444-8444-444444444444',
                $product->id,
                ['client_temp_ref' => 'TEMP-REPLAY-1']
            ));

        $first->assertStatus(201);
        $first->assertJsonPath('data.attributes.invoice_number', 'T1-INV-000001');

        $saleId = $first->json('data.id');

        $second = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->syncPayload(
                '55555555-5555-4555-8555-555555555555',
                $product->id,
                ['client_temp_ref' => 'TEMP-REPLAY-1']
            ));

        $second->assertStatus(200);
        $second->assertJsonPath('data.id', (string) $saleId);
        $second->assertJsonPath('data.attributes.invoice_number', 'T1-INV-000001');
        $second->assertJsonPath('meta.duplicate', true);

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, EJournalLog::where('event_type', 'sale')->count());
        $this->assertSame(1, (int) $this->settings()->fresh()->invoice_sequence);
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
    }

    public function test_sale_return_records_original_invoice_without_advancing_sequence(): void
    {
        $customer = $this->createCustomer('BIR Return Customer');
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $this->addCartItem('sale', $product, 1, 100.0);
        $this->post(route('sales.store'), $this->salePayload([
            'customer_id' => $customer->id,
        ]))->assertRedirect(route('sales.index'));

        $sale = Sale::firstOrFail();
        $this->assertSame('T1-INV-000001', $sale->invoice_number);

        $this->addCartItem('sale_return', $product->fresh(), 1, 100.0);
        $this->post(route('sale-returns.store'), $this->returnPayload($sale->id, $customer->id))
            ->assertRedirect(route('sale-returns.index'));

        $saleReturn = SaleReturn::firstOrFail();
        $log = EJournalLog::where('event_type', 'sale_return')
            ->where('reference_id', $saleReturn->id)
            ->firstOrFail();

        $this->assertSame($sale->id, (int) $log->payload_json['sale_id']);
        $this->assertSame('T1-INV-000001', $log->payload_json['invoice_number']);
        $this->assertSame('T1-INV-000001', $sale->fresh()->invoice_number);
        $this->assertSame(1, EJournalLog::where('event_type', 'sale')->count());
        $this->assertSame(1, (int) $this->settings()->fresh()->invoice_sequence);
    }

    public function test_void_preserves_invoice_number_and_next_sale_uses_next_sequence(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $this->addCartItem('sale', $product, 1, 100.0);
        $this->post(route('app.pos.store'), $this->posPayload())->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('T1-INV-000001', $sale->invoice_number);

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Customer cancellation'])
            ->assertRedirect(route('sales.index'));

        $sale->refresh();
        $this->assertSame('Void', $sale->status);
        $this->assertSame('T1-INV-000001', $sale->invoice_number);

        $voidLog = EJournalLog::where('event_type', 'void')
            ->where('reference_id', $sale->id)
            ->firstOrFail();
        $this->assertSame('T1-INV-000001', $voidLog->payload_json['invoice_number']);
        $this->assertSame('Customer cancellation', $voidLog->payload_json['reason']);

        $this->from(route('sales.index'))
            ->post(route('app.pos.void', $sale->id), ['reason' => 'Duplicate void'])
            ->assertRedirect(route('sales.index'));
        $this->assertSame(1, EJournalLog::where('event_type', 'void')->count());

        $this->addCartItem('sale', $product->fresh(), 1, 100.0);
        $this->post(route('app.pos.store'), $this->posPayload())->assertRedirect();

        $nextSale = Sale::whereKeyNot($sale->id)->firstOrFail();
        $this->assertSame('T1-INV-000002', $nextSale->invoice_number);
        $this->assertSame('T1-INV-000001', $sale->fresh()->invoice_number);
        $this->assertSame(2, (int) $this->settings()->fresh()->invoice_sequence);
    }
}
