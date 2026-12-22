<?php

namespace Tests\Feature;

use App\Models\EJournalLog;
use App\Services\BirInvoiceNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Sale\Entities\Sale;
use Modules\Setting\Entities\Setting;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class BirInvoiceNumberServiceTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
    }

    private function makeSale(array $overrides = []): Sale
    {
        return Sale::create(array_merge([
            'date' => '2026-12-22',
            'reference' => 'SL-BIR',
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

    private function makeTerminal(string $code, array $overrides = []): Setting
    {
        $base = $this->settings();

        return Setting::create(array_merge([
            'company_name' => $base->company_name,
            'company_email' => $base->company_email,
            'company_phone' => $base->company_phone,
            'default_currency_id' => $base->default_currency_id,
            'default_currency_position' => $base->default_currency_position,
            'notification_email' => $base->notification_email,
            'footer_text' => $base->footer_text,
            'company_address' => $base->company_address,
            'terminal_code' => $code,
        ], $overrides));
    }

    public function test_sequential_numbering_on_same_terminal(): void
    {
        $terminal = $this->settings();
        $terminal->update(['terminal_code' => 'T1']);

        $service = app(BirInvoiceNumberService::class);
        $saleOne = $this->makeSale(['terminal_id' => $terminal->id]);
        $saleTwo = $this->makeSale(['terminal_id' => $terminal->id]);

        $first = $service->assignForSale($saleOne, 'TEMP-0001');
        $second = $service->assignForSale($saleTwo, 'TEMP-0002');

        $this->assertSame('T1-INV-000001', $first);
        $this->assertSame('T1-INV-000002', $second);
        $this->assertSame($first, $saleOne->fresh()->invoice_number);
        $this->assertSame($second, $saleTwo->fresh()->invoice_number);
        $this->assertSame(2, EJournalLog::where('event_type', 'sale')->count());

        $log = EJournalLog::where('reference_id', $saleOne->id)->firstOrFail();
        $this->assertSame('TEMP-0001', $log->payload_json['client_temp_ref']);
        $this->assertSame($first, $log->payload_json['invoice_number']);
        $this->assertSame($terminal->id, $log->terminal_id);
    }

    public function test_replay_with_same_client_temp_ref_returns_same_invoice_without_advancing_sequence(): void
    {
        $terminal = $this->settings();
        $terminal->update(['terminal_code' => 'T1']);

        $service = app(BirInvoiceNumberService::class);
        $saleOne = $this->makeSale(['terminal_id' => $terminal->id]);
        $first = $service->assignForSale($saleOne, 'OFFLINE-REF-1');

        $duplicateSale = $this->makeSale(['terminal_id' => $terminal->id]);
        $replay = $service->assignForSale($duplicateSale, 'OFFLINE-REF-1');

        $this->assertSame($first, $replay);
        $this->assertNull($duplicateSale->fresh()->invoice_number);
        $this->assertSame(1, EJournalLog::where('event_type', 'sale')->count());
        $this->assertSame(1, $terminal->fresh()->invoice_sequence);

        $nextSale = $this->makeSale(['terminal_id' => $terminal->id]);
        $next = $service->assignForSale($nextSale, 'OFFLINE-REF-2');

        $this->assertSame('T1-INV-000002', $next);
        $this->assertSame(2, $terminal->fresh()->invoice_sequence);
    }

    public function test_two_terminals_advance_independently(): void
    {
        $terminalOne = $this->settings();
        $terminalOne->update(['terminal_code' => 'T1']);
        $terminalTwo = $this->makeTerminal('T2');

        $service = app(BirInvoiceNumberService::class);

        $firstOne = $service->assignForSale($this->makeSale(['terminal_id' => $terminalOne->id]));
        $firstTwo = $service->assignForSale($this->makeSale(['terminal_id' => $terminalTwo->id]));
        $secondOne = $service->assignForSale($this->makeSale(['terminal_id' => $terminalOne->id]));
        $secondTwo = $service->assignForSale($this->makeSale(['terminal_id' => $terminalTwo->id]));

        $this->assertSame('T1-INV-000001', $firstOne);
        $this->assertSame('T1-INV-000002', $secondOne);
        $this->assertSame('T2-INV-000001', $firstTwo);
        $this->assertSame('T2-INV-000002', $secondTwo);
        $this->assertSame(2, $terminalOne->fresh()->invoice_sequence);
        $this->assertSame(2, $terminalTwo->fresh()->invoice_sequence);
    }

    public function test_missing_terminal_code_falls_back_to_clean_prefix(): void
    {
        $terminal = $this->settings();
        $terminal->update(['terminal_code' => null]);

        $service = app(BirInvoiceNumberService::class);
        $sale = $this->makeSale(['terminal_id' => $terminal->id]);

        $this->assertSame('INV-000001', $service->assignForSale($sale));
    }

    public function test_voiding_preserves_invoice_number_and_writes_e_journal_entry(): void
    {
        $terminal = $this->settings();
        $terminal->update(['terminal_code' => 'T1']);
        $admin = $this->adminUser();

        $service = app(BirInvoiceNumberService::class);
        $sale = $this->makeSale(['terminal_id' => $terminal->id]);
        $invoice = $service->assignForSale($sale, 'VOID-REF');
        $sale->refresh();

        $service->recordVoidAudit($sale, 'Customer cancelled before pickup', $admin->id);

        $voided = $sale->fresh();
        $this->assertSame('Void', $voided->status);
        $this->assertSame('Void', $voided->payment_status);
        $this->assertSame($invoice, $voided->invoice_number);
        $this->assertSame('Customer cancelled before pickup', $voided->void_reason);
        $this->assertNotNull($voided->voided_at);
        $this->assertSame($admin->id, $voided->voided_by);

        $voidLog = EJournalLog::where('event_type', 'void')
            ->where('reference_id', $sale->id)
            ->firstOrFail();

        $this->assertSame($invoice, $voidLog->payload_json['invoice_number']);
        $this->assertSame('Customer cancelled before pickup', $voidLog->payload_json['reason']);
        $this->assertSame($terminal->id, $voidLog->terminal_id);
        $this->assertSame($admin->id, $voidLog->user_id);

        $next = $service->assignForSale($this->makeSale(['terminal_id' => $terminal->id]));
        $this->assertSame('T1-INV-000002', $next);
    }
}
