<?php

namespace Tests\Feature;

use App\Models\EJournalLog;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class BirReceiptPrintTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        Cart::instance('sale')->destroy();
        $this->actingAs($this->adminUser());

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
    }

    private function makeSale(array $overrides = [], array $detailOverrides = []): Sale
    {
        $sale = Sale::create(array_merge([
            'date' => '2026-12-22',
            'reference' => 'SL-RECEIPT-001',
            'customer_name' => 'Walk-in',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 11200,
            'total_amount' => 11200,
            'due_amount' => 0,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'invoice_number' => 'T1-INV-000001',
            'terminal_id' => $this->settings()->id,
            'vatable_sales' => '100.00',
            'vat_exempt_sales' => '0.00',
            'zero_rated_sales' => '0.00',
            'vat_amount' => '12.00',
            'discount_type' => 'none',
            'created_by' => $this->adminUser()->id,
        ], $overrides));

        $product = $this->createProduct(array_merge([
            'product_name' => 'Receipt Test Product',
            'product_code' => 'RCPT-001',
            'product_price' => 112,
            'product_unit' => 'pc',
            'tax_class' => 'vatable',
            'is_basic_necessity' => false,
        ], $detailOverrides['product'] ?? []));

        SaleDetails::create(array_merge([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->product_name,
            'product_code' => $product->product_code,
            'quantity' => 1,
            'unit_short_name' => 'pc',
            'price' => 11200,
            'unit_price' => 11200,
            'sub_total' => 11200,
            'product_discount_amount' => 0,
            'product_discount_type' => 'fixed',
            'product_tax_amount' => 1200,
            'product_tax_type' => 'inclusive',
            'is_wholesale' => false,
        ], array_diff_key($detailOverrides, ['product' => true])));

        return $sale;
    }

    public function test_58mm_and_80mm_receipts_render_invoice_vat_breakdown_and_width_rules(): void
    {
        $sale = $this->makeSale();

        $default = $this->get(route('sales.receipt', $sale));
        $default->assertOk()
            ->assertSee('SALES INVOICE')
            ->assertSee('@page { size: 58mm auto; margin: 0; }', false)
            ->assertSee('width: 48mm;', false);

        $this->get(route('sales.receipt', ['sale' => $sale, 'width' => 58]))
            ->assertOk()
            ->assertSee('SALES INVOICE')
            ->assertSee('BIR VAT Breakdown')
            ->assertSee('VATable Sales')
            ->assertSee('VAT-Exempt Sales')
            ->assertSee('Zero-Rated Sales')
            ->assertSee('VAT Amount (12%)')
            ->assertSee('100.00')
            ->assertSee('12.00')
            ->assertSee('@page { size: 58mm auto; margin: 0; }', false)
            ->assertSee('width: 48mm;', false)
            ->assertSee('font-size: 10px;', false)
            ->assertSee('line-height: 1.25;', false)
            ->assertSee('padding: 2mm;', false)
            ->assertSee('58mm')
            ->assertSee('80mm')
            ->assertSee('window.print()', false)
            ->assertSee('Back')
            ->assertSee('TIN: 123-456-789-000 VAT REG')
            ->assertSee('MIN: MIN-0001')
            ->assertSee('SN: SN-0001')
            ->assertSee('PTU/AC No.: PTU-0001')
            ->assertSee('Issued: 2026-12-01')
            ->assertSee('V 112.00')
            ->assertSee('@media print', false)
            ->assertSee('color: #000 !important;', false)
            ->assertSee('background: #fff !important;', false);

        $this->get(route('sales.receipt', ['sale' => $sale, 'width' => 80]))
            ->assertOk()
            ->assertSee('SALES INVOICE')
            ->assertSee('VATable Sales')
            ->assertSee('VAT Amount (12%)')
            ->assertSee('@page { size: 80mm auto; margin: 0; }', false)
            ->assertSee('width: 72mm;', false)
            ->assertSee('font-size: 11px;', false)
            ->assertSee('line-height: 1.3;', false)
            ->assertSee('padding: 3mm;', false);
    }

    public function test_offline_draft_renders_pending_slip_and_does_not_mark_reprint(): void
    {
        $sale = $this->makeSale([
            'invoice_number' => null,
            'reference' => 'OFFLINE-DRAFT-1',
            'client_temp_ref' => 'CLIENT-TEMP-123',
        ]);

        $this->get(route('sales.receipt', ['sale' => $sale, 'mark_reprint' => 1]))
            ->assertOk()
            ->assertSee('PENDING SLIP - NOT AN INVOICE')
            ->assertDontSee('SALES INVOICE')
            ->assertSee('Ref')
            ->assertSee('CLIENT-TEMP-123');

        $sale->refresh();
        $this->assertSame(0, (int) $sale->reprint_count);
        $this->assertSame(0, EJournalLog::where('event_type', 'reprint')->where('reference_id', $sale->id)->count());
    }

    public function test_sc_pwd_sale_renders_beneficiary_and_signature(): void
    {
        $sale = $this->makeSale([
            'discount_type' => 'sc',
            'beneficiary_name' => 'Maria Santos',
            'beneficiary_id_no' => 'SC-123456',
            'discount_amount' => 2000,
            'total_amount' => 8000,
            'paid_amount' => 8000,
            'vatable_sales' => '0.00',
            'vat_exempt_sales' => '100.00',
            'vat_amount' => '0.00',
        ]);

        $this->get(route('sales.receipt', ['sale' => $sale, 'width' => 58]))
            ->assertOk()
            ->assertSee('SC/PWD Beneficiary')
            ->assertSee('Maria Santos')
            ->assertSee('SC-123456')
            ->assertSee('Name:')
            ->assertSee('OSCA/PWD ID:')
            ->assertSee('Signature: ____________________');
    }

    public function test_sc_pwd_sale_details_show_beneficiary_discount_and_bir_breakdown(): void
    {
        $sale = $this->makeSale([
            'discount_type' => 'sc',
            'beneficiary_name' => 'Maria Santos',
            'beneficiary_id_no' => 'SC-123456',
            'discount_amount' => 2000,
            'total_amount' => 8000,
            'paid_amount' => 8000,
            'vatable_sales' => '0.00',
            'vat_exempt_sales' => '100.00',
            'vat_amount' => '0.00',
        ]);

        $this->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('SC/PWD Beneficiary')
            ->assertSee('Maria Santos')
            ->assertSee('SC-123456')
            ->assertSee('Name:')
            ->assertSee('OSCA/PWD ID:')
            ->assertSee('Signature: ____________________')
            ->assertSee('SC/PWD Discount')
            ->assertSee('20.00')
            ->assertSee('BIR VAT Breakdown')
            ->assertSee('VATable Sales')
            ->assertSee('VAT-Exempt Sales')
            ->assertSee('100.00')
            ->assertSee('Zero-Rated Sales')
            ->assertSee('VAT Amount (12%)')
            ->assertSee('80.00')
            ->assertDontSee('Checkout Discount (0%)');
    }

    public function test_reprint_banner_and_mark_reprint_increment_and_log_without_financial_changes(): void
    {
        $sale = $this->makeSale(['reprint_count' => 1]);

        $existing = $this->get(route('sales.receipt', ['sale' => $sale, 'width' => 58]));
        $existing->assertOk();
        $this->assertSame(2, substr_count($existing->getContent(), '*** REPRINT / DUPLICATE COPY (#1) ***'));

        $before = (array) \Illuminate\Support\Facades\DB::table('sales')->where('id', $sale->id)->first();

        $this->get(route('sales.receipt', ['sale' => $sale, 'width' => 58, 'mark_reprint' => 1]))
            ->assertOk()
            ->assertSee('*** REPRINT / DUPLICATE COPY (#2) ***');

        $sale->refresh();
        $this->assertSame(2, (int) $sale->reprint_count);

        $log = EJournalLog::where('event_type', 'reprint')
            ->where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->firstOrFail();
        $this->assertSame($sale->id, (int) $log->payload_json['sale_id']);
        $this->assertSame('T1-INV-000001', $log->payload_json['invoice_number']);
        $this->assertSame(2, (int) $log->payload_json['reprint_count']);

        $after = (array) \Illuminate\Support\Facades\DB::table('sales')->where('id', $sale->id)->first();
        foreach (['total_amount', 'paid_amount', 'due_amount', 'change_amount', 'vatable_sales', 'vat_exempt_sales', 'zero_rated_sales', 'vat_amount', 'discount_amount'] as $column) {
            $this->assertSame($before[$column], $after[$column], "Re-printing must not change sales.{$column}.");
        }
    }
}
