<?php

namespace Tests\Feature;

use App\Models\EJournalLog;
use App\Models\ZReading;
use App\Services\BirZReadingService;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Product\Entities\Product;
use Modules\Sale\Entities\Sale;
use Modules\Setting\Entities\Setting;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class DigitalTenderReconciliationTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();

        foreach (['sale', 'sale_return', 'purchase', 'purchase_return'] as $instance) {
            Cart::instance($instance)->destroy();
        }

        $this->actingAs($this->adminUser());
    }

    private function salePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => null,
            'date' => '2026-12-23',
            'reference' => 'DIGITAL-REF',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100,
            'paid_amount' => 100,
            'status' => 'Completed',
            'payment_method' => 'Cash',
            'sale_channel' => 'b2c',
            'note' => null,
        ], $overrides);
    }

    private function sellProduct(Product $product, float $price, array $overrides): void
    {
        $this->addCartItem('sale', $product->fresh(), 1, $price);
        $this->post(route('sales.store'), $this->salePayload($overrides))
            ->assertRedirect(route('sales.index'));
        Cart::instance('sale')->destroy();
    }

    public function test_gcash_sale_persists_channel_and_reference_and_logs_them(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 50,
        ]);

        $this->sellProduct($product, 100.0, [
            'payment_method' => 'GCash',
            'payment_channel' => 'gcash',
            'payment_reference_no' => '123456',
        ]);

        $sale = Sale::firstOrFail();
        $this->assertSame('gcash', $sale->payment_channel);
        $this->assertSame('123456', $sale->payment_reference_no);

        $log = EJournalLog::where('event_type', 'sale')->where('reference_id', $sale->id)->firstOrFail();
        $this->assertSame('gcash', $log->payload_json['payment_channel']);
        $this->assertSame('123456', $log->payload_json['payment_reference_no']);
    }

    public function test_legacy_sale_without_tender_fields_still_succeeds(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 50,
        ]);

        $this->sellProduct($product, 100.0, [
            'payment_method' => 'Cash',
        ]);

        $sale = Sale::firstOrFail();
        $this->assertSame('cash', $sale->payment_channel);
        $this->assertNull($sale->payment_reference_no);
        $this->assertSame(1, EJournalLog::where('event_type', 'sale')->count());
    }

    public function test_x_and_z_readings_separate_cash_and_ewallet_tenders(): void
    {
        $product = $this->createProduct([
            'product_price' => 100,
            'product_quantity' => 100,
            'product_minimum_purchase_as_wholesale' => 999,
            'product_wholesale_price' => 50,
        ]);

        $this->sellProduct($product, 100.0, [
            'payment_method' => 'Cash',
            'total_amount' => 100,
            'paid_amount' => 100,
        ]);
        $this->sellProduct($product, 50.0, [
            'payment_method' => 'GCash',
            'payment_channel' => 'gcash',
            'payment_reference_no' => 'GC-123456',
            'total_amount' => 50,
            'paid_amount' => 50,
        ]);
        $this->sellProduct($product, 25.0, [
            'payment_method' => 'Maya',
            'payment_channel' => 'maya',
            'payment_reference_no' => 'MY-654321',
            'total_amount' => 25,
            'paid_amount' => 25,
        ]);
        $this->sellProduct($product, 75.0, [
            'payment_method' => 'Other',
            'payment_channel' => 'qr_ph',
            'payment_reference_no' => 'QR-998877',
            'total_amount' => 75,
            'paid_amount' => 75,
        ]);
        $this->sellProduct($product, 40.0, [
            'payment_method' => 'Credit Card',
            'payment_channel' => 'card',
            'payment_reference_no' => 'CARD-4455',
            'total_amount' => 40,
            'paid_amount' => 40,
        ]);

        $terminalId = (int) $this->settings()->id;
        $service = app(BirZReadingService::class);

        $xReading = $service->generateXReading($terminalId, '2026-12-23');

        $this->assertSame(100.0, $xReading['expected_cash']);
        $this->assertSame(150.0, $xReading['ewallet_expected_total']);
        $this->assertSame([
            'cash' => 100.0,
            'gcash' => 50.0,
            'maya' => 25.0,
            'qr_ph' => 75.0,
            'card' => 40.0,
            'credit' => 0.0,
        ], $xReading['tender_breakdown']);

        $zReading = $service->closeZReading($terminalId, '2026-12-23', 90.0, 160.0);

        $this->assertEquals(100.0, (float) $zReading->expected_cash);
        $this->assertEquals(90.0, (float) $zReading->actual_cash);
        $this->assertEquals(-10.0, (float) $zReading->cash_variance);
        $this->assertEquals(150.0, (float) $zReading->ewallet_expected_total);
        $this->assertEquals(160.0, (float) $zReading->ewallet_actual_total);
        $this->assertEquals(10.0, (float) $zReading->ewallet_variance);
        $this->assertEquals($xReading['tender_breakdown'], $zReading->tender_breakdown_json);

        $log = EJournalLog::where('event_type', 'z_read')->where('reference_id', $zReading->id)->firstOrFail();
        $this->assertEquals($xReading['tender_breakdown'], $log->payload_json['tender_breakdown']);
        $this->assertEquals(10.0, (float) $log->payload_json['ewallet_variance']);
    }

    private function makeReadingSale(array $overrides = []): Sale
    {
        return Sale::create(array_merge([
            'date' => '2026-12-23',
            'reference' => 'SL-READING',
            'customer_name' => 'Walk-in',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 10000,
            'total_amount' => 10000,
            'due_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ], $overrides));
    }

    public function test_x_and_z_readings_exclude_legacy_rows_without_terminal_when_terminal_is_selected(): void
    {
        $terminalId = (int) $this->settings()->id;

        $this->makeReadingSale([
            'terminal_id' => null,
            'reference' => 'SL-LEGACY',
            'invoice_number' => 'LEGACY-0001',
            'total_amount' => 5000,
            'paid_amount' => 5000,
        ]);
        $this->makeReadingSale([
            'terminal_id' => $terminalId,
            'reference' => 'SL-TERMINAL',
            'invoice_number' => 'TERM-0001',
            'total_amount' => 10000,
            'paid_amount' => 10000,
        ]);

        $service = app(BirZReadingService::class);
        $xReading = $service->generateXReading($terminalId, '2026-12-23');

        $this->assertSame(1, $xReading['sale_count']);
        $this->assertSame(100.0, $xReading['gross_sales']);
        $this->assertSame(100.0, $xReading['expected_cash']);
        $this->assertSame('TERM-0001', $xReading['beg_invoice_no']);
        $this->assertSame('TERM-0001', $xReading['end_invoice_no']);

        $zReading = $service->closeZReading($terminalId, '2026-12-23', 100.0, 0.0);

        $this->assertEquals(100.0, (float) $zReading->gross_sales);
        $this->assertEquals(0.0, (float) $zReading->actual_cash - (float) $zReading->expected_cash);
        $this->assertSame('TERM-0001', $zReading->beg_invoice_no);
        $this->assertSame('TERM-0001', $zReading->end_invoice_no);
    }

    public function test_x_and_z_reading_views_render_digital_tender_fields(): void
    {
        $terminalId = (int) $this->settings()->id;
        $query = ['terminal_id' => $terminalId, 'date' => '2026-12-23'];

        $this->get(route('x-reading.index', $query))
            ->assertOk()
            ->assertSee('Digital Tenders Breakdown')
            ->assertSee('GCash')
            ->assertSee('Maya')
            ->assertSee('QR Ph');

        $zReadingUrl = route('z-reading.index', $query);

        $this->get($zReadingUrl)
            ->assertOk()
            ->assertSee('Actual E-Wallet Total (Merchant App)')
            ->assertSee('No Z-readings yet')
            ->assertSee('Closed Z-readings for this terminal will appear here.');

        app(BirZReadingService::class)->closeZReading($terminalId, '2026-12-23');

        $this->get($zReadingUrl)
            ->assertOk()
            ->assertSee('E-Wallet Variance');
    }

    public function test_report_inputs_reject_invalid_date_and_terminal(): void
    {
        $this->get(route('x-reading.index', ['date' => 'not-a-date']))
            ->assertRedirect()
            ->assertSessionHasErrors('date');

        $this->get(route('x-reading.index', ['terminal_id' => 999999]))
            ->assertRedirect()
            ->assertSessionHasErrors('terminal_id');

        $this->get(route('z-reading.index', ['date' => '2026-13-99']))
            ->assertRedirect()
            ->assertSessionHasErrors('date');

        $this->get(route('z-reading.index', ['terminal_id' => 'abc']))
            ->assertRedirect()
            ->assertSessionHasErrors('terminal_id');

        $this->post(route('z-reading.close'), ['terminal_id' => 999999, 'reading_date' => 'bad'])
            ->assertSessionHasErrors(['terminal_id', 'reading_date']);
    }

    public function test_z_reading_history_is_scoped_to_selected_terminal(): void
    {
        $terminalId = (int) $this->settings()->id;
        $secondTerminal = $this->settings()->replicate([
            'company_name' => 'Second Terminal',
            'terminal_code' => 'TERM-2',
        ]);
        $secondTerminal->save();

        ZReading::create([
            'z_counter' => 101,
            'terminal_id' => $terminalId,
            'reading_date' => '2026-12-23',
            'gross_sales' => 0,
            'discounts_total' => 0,
            'vat_amount' => 0,
            'prev_grand_total' => 0,
            'new_grand_total' => 0,
            'expected_cash' => 0,
            'actual_cash' => 0,
            'cash_variance' => 0,
            'ewallet_expected_total' => 0,
            'ewallet_actual_total' => 0,
            'ewallet_variance' => 0,
            'closed_by' => auth()->id(),
        ]);
        ZReading::create([
            'z_counter' => 202,
            'terminal_id' => $secondTerminal->id,
            'reading_date' => '2026-12-23',
            'gross_sales' => 0,
            'discounts_total' => 0,
            'vat_amount' => 0,
            'prev_grand_total' => 0,
            'new_grand_total' => 0,
            'expected_cash' => 0,
            'actual_cash' => 0,
            'cash_variance' => 0,
            'ewallet_expected_total' => 0,
            'ewallet_actual_total' => 0,
            'ewallet_variance' => 0,
            'closed_by' => auth()->id(),
        ]);

        $this->get(route('z-reading.index', ['terminal_id' => $terminalId, 'date' => '2026-12-23']))
            ->assertOk()
            ->assertSee('#101')
            ->assertDontSee('#202');
    }

    public function test_report_views_escape_untrusted_terminal_code(): void
    {
        $payload = '<script>alert("x")</script>';
        Setting::query()->update(['terminal_code' => $payload]);

        $this->get(route('x-reading.index'))
            ->assertOk()
            ->assertDontSee($payload, false)
            ->assertSee(e($payload), false);

        $this->get(route('z-reading.index'))
            ->assertOk()
            ->assertDontSee($payload, false)
            ->assertSee(e($payload), false);
    }
}
