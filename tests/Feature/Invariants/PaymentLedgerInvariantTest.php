<?php

namespace Tests\Feature\Invariants;

use App\Services\Payments\PaymentLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PaymentLedgerInvariantTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
    }

    private function makeSale(int $totalCents = 10000, int $paidCents = 4000): Sale
    {
        return Sale::create([
            'date' => '2026-12-20',
            'reference' => 'LEDGER',
            'customer_name' => 'N/A',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $paidCents,
            'total_amount' => $totalCents,
            'due_amount' => max(0, $totalCents - $paidCents),
            'change_amount' => max(0, $paidCents - $totalCents),
            'status' => 'Completed',
            'payment_status' => $paidCents <= 0 ? 'Unpaid' : ($paidCents < $totalCents ? 'Partial' : 'Paid'),
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);
    }

    public function test_partial_payment_ledger_keeps_parent_balances_equal_to_payment_sum(): void
    {
        $sale = $this->makeSale(10000, 4000);
        SalePayment::create([
            'date' => '2026-12-20',
            'reference' => 'PAY-1',
            'amount' => 40,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ]);

        $this->post(route('sale-payments.store'), [
            'date' => '2026-12-20',
            'reference' => 'PAY-2',
            'amount' => '60.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ])->assertRedirect(route('sales.index'));

        $sale->refresh();
        $paymentCents = (int) DB::table('sale_payments')->where('sale_id', $sale->id)->whereNull('deleted_at')->sum('amount');
        $this->assertSame(10000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame($paymentCents, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(0, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame('Paid', $sale->payment_status);

        $secondPayment = SalePayment::where('reference', 'PAY-2')->firstOrFail();
        $this->post(route('sale-payments.store'), [
            'date' => '2026-12-20',
            'reference' => 'PAY-OVER',
            'amount' => '1.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ])->assertSessionHasErrors('amount');

        $this->delete(route('sale-payments.destroy', $secondPayment))->assertRedirect(route('sales.index'));

        $sale->refresh();
        $paymentCents = (int) DB::table('sale_payments')->where('sale_id', $sale->id)->whereNull('deleted_at')->sum('amount');
        $this->assertSame(4000, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame($paymentCents, (int) DB::table('sales')->where('id', $sale->id)->value('paid_amount'));
        $this->assertSame(6000, (int) DB::table('sales')->where('id', $sale->id)->value('due_amount'));
        $this->assertSame('Partial', $sale->payment_status);
    }

    public function test_reconcile_replaces_parent_payment_rows_and_clears_when_zero(): void
    {
        $sale = $this->makeSale(10000, 10000);
        $oldPayment = SalePayment::create([
            'date' => '2026-12-20',
            'reference' => 'PAY-OLD',
            'amount' => 40,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ]);

        $ledger = app(PaymentLedgerService::class);
        $ledger->reconcile($sale, SalePayment::class, 'sale_id', [
            ['amount_cents' => 6000, 'payment_method' => 'Cash'],
            ['amount_cents' => 4000, 'payment_method' => 'GCash'],
        ], '2026-12-20');

        $this->assertSoftDeleted('sale_payments', ['id' => $oldPayment->id]);
        $active = SalePayment::where('sale_id', $sale->id)->orderBy('id')->get();
        $this->assertCount(2, $active);
        $this->assertSame(['Cash', 'GCash'], $active->pluck('payment_method')->all());
        $this->assertSame([6000, 4000], $active->map(fn (SalePayment $payment) => (int) $payment->getRawOriginal('amount'))->all());
        $expectedReference = 'INV/' . $sale->fresh()->reference;
        $this->assertSame([$expectedReference, $expectedReference], $active->pluck('reference')->all());

        $ledger->reconcileSingle($sale, SalePayment::class, 'sale_id', 0, '2026-12-20', 'Cash');

        $this->assertSame(0, SalePayment::where('sale_id', $sale->id)->count());
        $this->assertSame(3, SalePayment::withTrashed()->where('sale_id', $sale->id)->count());
    }

    public function test_payment_mix_void_split_and_overpaid_cash_reconcile_to_ledger(): void
    {
        $this->markTestIncomplete(
            'Known gap from SYSTEM_E2E_AUDIT.md section 2.2 (Payment ledger): payment mix uses sales.payment_method, void does not reverse payments, and overpaid cash parent paid_amount differs from payment rows. Target behavior is scheduled for Commit 6.'
        );
    }
}
