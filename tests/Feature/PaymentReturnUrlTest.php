<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PaymentReturnUrlTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
    }

    private function saleForPayment(): Sale
    {
        return Sale::create([
            'date' => '2026-12-20',
            'reference' => 'RET-SALE',
            'customer_name' => 'N/A',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 0,
            'total_amount' => 20000,
            'due_amount' => 20000,
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Cash',
            'created_by' => $this->adminUser()->id,
        ]);
    }

    private function purchaseForPayment(): Purchase
    {
        return Purchase::create([
            'date' => '2026-12-20',
            'reference' => 'RET-PURCHASE',
            'supplier_name' => 'Supplier',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'paid_amount' => 0,
            'total_amount' => 20000,
            'due_amount' => 20000,
            'status' => 'Completed',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Cash',
            'note' => null,
            'created_by' => $this->adminUser()->id,
        ]);
    }

    private function salePaymentPayload(Sale $sale, array $overrides = []): array
    {
        return array_merge([
            'date' => '2026-12-20',
            'reference' => 'PAY-RET-S',
            'amount' => '25.00',
            'note' => null,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ], $overrides);
    }

    private function purchasePaymentPayload(Purchase $purchase, array $overrides = []): array
    {
        return array_merge([
            'date' => '2026-12-20',
            'reference' => 'PAY-RET-P',
            'amount' => '25.00',
            'note' => null,
            'purchase_id' => $purchase->id,
            'payment_method' => 'Cash',
        ], $overrides);
    }

    public function test_sale_payment_returns_to_previous_internal_page_after_create_and_update(): void
    {
        $sale = $this->saleForPayment();
        $returnUrl = route('sales.show', $sale);

        $this->from($returnUrl)->get(route('sale-payments.create', $sale))->assertOk();
        $this->post(route('sale-payments.store'), $this->salePaymentPayload($sale))
            ->assertRedirect($returnUrl);

        $payment = SalePayment::where('sale_id', $sale->id)->firstOrFail();

        $this->from($returnUrl)->get(route('sale-payments.edit', [$sale->id, $payment->id]))->assertOk();
        $this->patch(route('sale-payments.update', $payment), $this->salePaymentPayload($sale, ['amount' => '30.00']))
            ->assertRedirect($returnUrl);
    }

    public function test_sale_payment_ignores_external_return_urls(): void
    {
        $sale = $this->saleForPayment();
        $payment = SalePayment::create([
            'date' => '2026-12-20',
            'reference' => 'PAY-EXT-S',
            'amount' => 10,
            'sale_id' => $sale->id,
            'payment_method' => 'Cash',
        ]);

        $this->from('https://evil.test/steal')->get(route('sale-payments.create', $sale))->assertOk();
        $this->assertFalse(session()->has('sale_payments.return_url'));
        $this->post(route('sale-payments.store'), $this->salePaymentPayload($sale, ['reference' => 'PAY-EXT-S-1']))
            ->assertRedirect(route('sales.index'));

        $this->from('https://evil.test/steal')->get(route('sale-payments.edit', [$sale->id, $payment->id]))->assertOk();
        $this->assertFalse(session()->has('sale_payments.return_url'));
        $this->patch(route('sale-payments.update', $payment), $this->salePaymentPayload($sale, [
            'reference' => 'PAY-EXT-S',
            'amount' => '15.00',
        ]))->assertRedirect(route('sales.index'));

        $this->withSession(['sale_payments.return_url' => 'https://evil.test/steal'])
            ->post(route('sale-payments.store'), $this->salePaymentPayload($sale, ['reference' => 'PAY-EXT-S-2']))
            ->assertRedirect(route('sales.index'));
    }

    public function test_sale_payment_falls_back_to_list_without_saved_page(): void
    {
        $sale = $this->saleForPayment();

        $this->post(route('sale-payments.store'), $this->salePaymentPayload($sale))
            ->assertRedirect(route('sales.index'));

        $payment = SalePayment::where('sale_id', $sale->id)->firstOrFail();
        $this->patch(route('sale-payments.update', $payment), $this->salePaymentPayload($sale, ['amount' => '30.00']))
            ->assertRedirect(route('sales.index'));
    }

    public function test_purchase_payment_returns_to_previous_internal_page_after_create_and_update(): void
    {
        $purchase = $this->purchaseForPayment();
        $returnUrl = route('purchases.show', $purchase);

        $this->from($returnUrl)->get(route('purchase-payments.create', $purchase))->assertOk();
        $this->post(route('purchase-payments.store'), $this->purchasePaymentPayload($purchase))
            ->assertRedirect($returnUrl);

        $payment = PurchasePayment::where('purchase_id', $purchase->id)->firstOrFail();

        $this->from($returnUrl)->get(route('purchase-payments.edit', [$purchase->id, $payment->id]))->assertOk();
        $this->patch(route('purchase-payments.update', $payment), $this->purchasePaymentPayload($purchase, ['amount' => '30.00']))
            ->assertRedirect($returnUrl);
    }

    public function test_purchase_payment_ignores_external_return_urls(): void
    {
        $purchase = $this->purchaseForPayment();
        $payment = PurchasePayment::create([
            'date' => '2026-12-20',
            'reference' => 'PAY-EXT-P',
            'amount' => 10,
            'purchase_id' => $purchase->id,
            'payment_method' => 'Cash',
        ]);

        $this->from('https://evil.test/steal')->get(route('purchase-payments.create', $purchase))->assertOk();
        $this->assertFalse(session()->has('purchase_payments.return_url'));
        $this->post(route('purchase-payments.store'), $this->purchasePaymentPayload($purchase, ['reference' => 'PAY-EXT-P-1']))
            ->assertRedirect(route('purchases.index'));

        $this->from('https://evil.test/steal')->get(route('purchase-payments.edit', [$purchase->id, $payment->id]))->assertOk();
        $this->assertFalse(session()->has('purchase_payments.return_url'));
        $this->patch(route('purchase-payments.update', $payment), $this->purchasePaymentPayload($purchase, [
            'reference' => 'PAY-EXT-P',
            'amount' => '15.00',
        ]))->assertRedirect(route('purchases.index'));

        $this->withSession(['purchase_payments.return_url' => 'https://evil.test/steal'])
            ->post(route('purchase-payments.store'), $this->purchasePaymentPayload($purchase, ['reference' => 'PAY-EXT-P-2']))
            ->assertRedirect(route('purchases.index'));
    }

    public function test_purchase_payment_falls_back_to_list_without_saved_page(): void
    {
        $purchase = $this->purchaseForPayment();

        $this->post(route('purchase-payments.store'), $this->purchasePaymentPayload($purchase))
            ->assertRedirect(route('purchases.index'));

        $payment = PurchasePayment::where('purchase_id', $purchase->id)->firstOrFail();
        $this->patch(route('purchase-payments.update', $payment), $this->purchasePaymentPayload($purchase, ['amount' => '30.00']))
            ->assertRedirect(route('purchases.index'));
    }
}
