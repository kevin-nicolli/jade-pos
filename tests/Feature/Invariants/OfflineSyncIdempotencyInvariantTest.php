<?php

namespace Tests\Feature\Invariants;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class OfflineSyncIdempotencyInvariantTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    private string $token = 'sync-invariant-token';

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
            'paid_amount' => 20,
            'payment_method' => 'Cash',
            'items' => $items,
        ], $overrides);
    }

    public function test_replaying_the_same_client_uuid_creates_one_sale_payment_and_stock_movement(): void
    {
        $product = $this->createProduct([
            'product_price' => 10,
            'product_quantity' => 10,
            'product_unit' => 'pc',
            'product_minimum_purchase_as_wholesale' => null,
            'product_wholesale_price' => null,
        ]);

        $uuid = '22222222-2222-4222-8222-222222222222';
        $payload = $this->salePayload($uuid, [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        $first = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $payload);
        $first->assertStatus(201);
        $first->assertJsonPath('meta.duplicate', false);

        $saleId = (int) $first->json('data.id');

        $second = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $payload);
        $second->assertStatus(200);
        $second->assertJsonPath('meta.duplicate', true);
        $second->assertJsonPath('data.id', (string) $saleId);

        $this->assertSame(1, Sale::where('client_uuid', $uuid)->count());
        $this->assertSame(1, SaleDetails::where('sale_id', $saleId)->count());
        $this->assertSame(1, SalePayment::where('sale_id', $saleId)->count());
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);

        $saleMovements = DB::table('stock_movements')
            ->where('product_id', $product->id)
            ->where('source_type', 'sale')
            ->where('source_id', $saleId)
            ->get();
        $this->assertCount(1, $saleMovements);
        $this->assertEqualsWithDelta(-2.0, (float) $saleMovements->first()->base_quantity_delta, 0.0001);

        $ledgerDelta = (float) DB::table('stock_movements')
            ->where('product_id', $product->id)
            ->sum('base_quantity_delta');
        $this->assertEqualsWithDelta(8.0, $ledgerDelta, 0.0001);

        $rejected = $this->withHeaders($this->apiHeaders())
            ->postJson(route('api.sync.sales.store'), $this->salePayload(
                '55555555-5555-4555-8555-555555555555',
                [['product_id' => $product->id, 'quantity' => 9]],
                ['paid_amount' => 90]
            ));
        $rejected->assertStatus(422);
        $rejected->assertJsonPath('errors.0.title', 'Insufficient stock');

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, SalePayment::count());
        $this->assertEquals(8.0, (float) $product->fresh()->product_quantity);
        $this->assertSame(1, DB::table('stock_movements')
            ->where('product_id', $product->id)
            ->where('source_type', 'sale')
            ->where('source_id', $saleId)
            ->count());
    }

    public function test_duplicate_unit_short_names_and_offline_payment_dates_are_resolved_deterministically(): void
    {
        $this->markTestIncomplete(
            'Known gap from SYSTEM_E2E_AUDIT.md section 1 flow 11 (Offline sync): duplicate units.short_name rows are rejected, and synced payment date uses server time instead of the sale date. Target behavior is scheduled for Commit 7.'
        );
    }
}
