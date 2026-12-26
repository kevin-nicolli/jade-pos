<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Expense\Entities\Expense;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\People\Entities\Customer;
use Modules\Purchase\Entities\Purchase;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class InboxHandoffTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
        $this->actingAs($this->adminUser());
    }

    private function makeSale(Customer $customer, array $overrides = []): Sale
    {
        $totalCents = (int) ($overrides['total_cents'] ?? 10000);
        $paidCents = (int) ($overrides['paid_cents'] ?? 0);

        $sale = Sale::create([
            'date' => $overrides['date'] ?? '2026-12-20',
            'reference' => 'TEMP',
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $paidCents,
            'total_amount' => $totalCents,
            'due_amount' => max(0, $totalCents - $paidCents),
            'change_amount' => 0,
            'status' => 'Completed',
            'payment_status' => $paidCents <= 0 ? 'Unpaid' : ($paidCents < $totalCents ? 'Partial' : 'Paid'),
            'payment_method' => 'Store Credit',
            'created_by' => $this->adminUser()->id,
        ]);

        return $sale->fresh();
    }

    private function purchasePayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->createSupplier()->id,
            'date' => '2026-12-26',
            'reference' => 'PR-TEST',
            'tax_percentage' => 0,
            'discount_percentage' => 0,
            'shipping_amount' => 0,
            'total_amount' => 15,
            'paid_amount' => 15,
            'status' => 'Pending',
            'payment_method' => 'Cash',
            'note' => null,
        ], $overrides);
    }

    public function test_expense_form_prefills_from_inbox_query_and_store_flashes_reviewed(): void
    {
        $this->get(route('expenses.create', ['inbox_id' => '42']))
            ->assertOk()
            ->assertSee('data-inbox-draft-banner', false)
            ->assertSee('data-inbox-form="expense"', false)
            ->assertSee('name="inbox_id" value="42"', false)
            ->assertSee('Pre-filled from Inbox OCR draft');

        $this->get(route('expenses.create'))
            ->assertOk()
            ->assertDontSee('data-inbox-draft-banner', false);

        $category = ExpenseCategory::create([
            'category_name' => 'Supplies',
            'category_description' => 'Store supplies',
        ]);

        $this->post(route('expenses.store'), [
            'inbox_id' => '42',
            'date' => '2026-12-26',
            'reference' => 'EXP',
            'category_id' => $category->id,
            'amount' => '1250.00',
            'details' => 'Inbox OCR: GCash · Ref 0123456789012',
        ])->assertRedirect(route('expenses.index'))
            ->assertSessionHas('inbox_reviewed', function ($flash) {
                return $flash['inbox_id'] === '42'
                    && $flash['linked_type'] === 'expense'
                    && $flash['linked_id'] === (string) Expense::firstOrFail()->id;
            });

        $this->assertSame(125000, (int) Expense::firstOrFail()->getRawOriginal('amount'));
    }

    public function test_purchase_form_prefills_from_inbox_query_and_store_flashes_reviewed(): void
    {
        $this->get(route('purchases.create', ['inbox_id' => '77']))
            ->assertOk()
            ->assertSee('data-inbox-draft-banner', false)
            ->assertSee('data-inbox-form="purchase"', false)
            ->assertSee('name="inbox_id" value="77"', false)
            ->assertSee('<option value="GCash"', false)
            ->assertSee('<option value="Maya"', false);

        $this->get(route('purchases.create'))
            ->assertOk()
            ->assertDontSee('data-inbox-draft-banner', false);

        $product = $this->createProduct([
            'product_cost' => 4,
            'product_price' => 10,
            'product_quantity' => 10,
            'product_minimum_purchase_as_wholesale' => 99,
            'product_wholesale_price' => 5,
        ]);
        $this->addCartItem('purchase', $product, 5, 4.0);

        $this->post(route('purchases.store'), $this->purchasePayload([
            'inbox_id' => '77',
            'payment_method' => 'GCash',
            'note' => 'Inbox OCR: GCash · Ref 0123456789012',
        ]))->assertRedirect(route('purchases.index'))
            ->assertSessionHas('inbox_reviewed', function ($flash) {
                return $flash['inbox_id'] === '77'
                    && $flash['linked_type'] === 'purchase'
                    && $flash['linked_id'] === (string) Purchase::firstOrFail()->id;
            });
    }

    public function test_sale_payment_form_prefills_from_inbox_query_and_store_flashes_reviewed(): void
    {
        $customer = $this->createCustomer('Aling Nena');
        $sale = $this->makeSale($customer);

        $this->get(route('sale-payments.create', ['sale_id' => $sale->id, 'inbox_id' => '99']))
            ->assertOk()
            ->assertSee('data-inbox-draft-banner', false)
            ->assertSee('data-inbox-form="sale_payment"', false)
            ->assertSee('name="inbox_id" value="99"', false)
            ->assertSee('<option value="Maya"', false);

        $this->get(route('sale-payments.create', $sale->id))
            ->assertOk()
            ->assertDontSee('data-inbox-draft-banner', false);

        $this->from(route('utang.show', ['customer' => $customer->id, 'inbox_id' => '99']))
            ->get(route('sale-payments.create', ['sale_id' => $sale->id, 'inbox_id' => '99']))
            ->assertOk();

        $this->post(route('sale-payments.store'), [
            'inbox_id' => '99',
            'date' => '2026-12-26',
            'reference' => '0123456789012',
            'amount' => '25.00',
            'note' => 'Inbox OCR: GCash · Ref 0123456789012',
            'sale_id' => $sale->id,
            'payment_method' => 'GCash',
        ])->assertRedirect(route('utang.show', $customer))
            ->assertSessionHas('inbox_reviewed', function ($flash) {
                return $flash['inbox_id'] === '99'
                    && $flash['linked_type'] === 'sale_payment'
                    && $flash['linked_id'] === (string) SalePayment::firstOrFail()->id;
            });
    }

    public function test_utang_pages_propagate_inbox_id_to_the_payment_form(): void
    {
        $customer = $this->createCustomer('Aling Nena');
        $sale = $this->makeSale($customer);

        $this->get(route('utang.index', ['inbox_id' => '5']))
            ->assertOk()
            ->assertSee('data-inbox-draft-banner', false)
            ->assertSee('Choose a customer to continue')
            ->assertSee('inbox_id=5', false);

        $this->get(route('utang.show', ['customer' => $customer->id, 'inbox_id' => '5']))
            ->assertOk()
            ->assertSee('data-inbox-draft-banner', false)
            ->assertSee('Choose an open utang sale')
            ->assertSee('sale-payments/'.$sale->id.'/create?inbox_id=5', false);

        $this->get(route('utang.index'))
            ->assertOk()
            ->assertDontSee('data-inbox-draft-banner', false);
    }

    public function test_invalid_inbox_id_is_ignored(): void
    {
        $this->get(route('expenses.create', ['inbox_id' => 'abc']))
            ->assertOk()
            ->assertDontSee('data-inbox-draft-banner', false);

        $category = ExpenseCategory::create([
            'category_name' => 'Supplies',
            'category_description' => 'Store supplies',
        ]);

        $this->post(route('expenses.store'), [
            'inbox_id' => 'abc',
            'date' => '2026-12-26',
            'reference' => 'EXP',
            'category_id' => $category->id,
            'amount' => '10.00',
            'details' => 'No inbox link',
        ])->assertRedirect(route('expenses.index'))
            ->assertSessionMissing('inbox_reviewed');
    }
}
