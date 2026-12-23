<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\People\Entities\Customer;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class CustomerUtangPageTest extends TestCase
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
        $status = $overrides['status'] ?? 'Completed';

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
            'change_amount' => max(0, $paidCents - $totalCents),
            'status' => $status,
            'payment_status' => $status !== 'Completed'
                ? 'Unpaid'
                : ($paidCents <= 0 ? 'Unpaid' : ($paidCents < $totalCents ? 'Partial' : 'Paid')),
            'payment_method' => $overrides['payment_method'] ?? 'Store Credit',
            'created_by' => $this->adminUser()->id,
        ]);

        return $sale->fresh();
    }

    private function makePayment(Sale $sale, string $date, string $reference, float $amount, string $method = 'Cash'): SalePayment
    {
        return SalePayment::create([
            'date' => $date,
            'reference' => $reference,
            'amount' => $amount,
            'sale_id' => $sale->id,
            'payment_method' => $method,
            'note' => null,
        ]);
    }

    public function test_customer_utang_page_shows_all_time_open_balances_and_filters(): void
    {
        $nena = $this->createCustomer('Aling Nena');
        $ben = $this->createCustomer('Mang Ben');
        $paid = $this->createCustomer('Paid Customer');

        // Old sale outside typical report ranges still carries an open balance.
        $oldSale = $this->makeSale($nena, [
            'date' => '2025-01-10',
            'total_cents' => 10000,
            'paid_cents' => 4000,
        ]);
        $this->makePayment($oldSale, '2025-01-10', 'INIT-1', 40, 'Cash');

        // Settled sale should not count as open utang.
        $settledSale = $this->makeSale($paid, [
            'date' => '2026-12-15',
            'total_cents' => 5000,
            'paid_cents' => 5000,
        ]);
        $this->makePayment($settledSale, '2026-12-15', 'PAY-PAID', 50, 'Cash');

        // Voided sale must be ignored.
        $this->makeSale($nena, [
            'date' => '2025-02-01',
            'total_cents' => 3000,
            'paid_cents' => 0,
            'status' => 'Void',
        ]);

        $benzSale = $this->makeSale($ben, [
            'date' => '2026-12-20',
            'total_cents' => 2000,
            'paid_cents' => 0,
        ]);

        $response = $this->get(route('utang.index'))->assertOk();
        $response->assertSee('Customer Utang');
        $response->assertSee('Aling Nena');
        $response->assertSee('Mang Ben');
        $response->assertDontSee('Paid Customer');
        $response->assertSee('2025');

        $summary = $response->viewData('summary');
        $this->assertSame(8000, $summary['open_utang_cents']);
        $this->assertSame(2, $summary['open_sales_count']);
        $this->assertSame(2, $summary['customers_with_utang']);

        $rows = collect($response->viewData('customers')->items())->keyBy('customer_name');
        $this->assertSame(6000, $rows['Aling Nena']['due_cents']);
        $this->assertSame(1, $rows['Aling Nena']['open_sales']);
        $this->assertSame(2000, $rows['Mang Ben']['due_cents']);
        $this->assertSame(1, $rows['Mang Ben']['sale_count']);
        $this->assertSame(1, $rows['Mang Ben']['open_sales']);

        $all = $this->get(route('utang.index', ['status' => 'all']))->assertOk();
        $all->assertSee('Aling Nena');
        $all->assertSee('Mang Ben');
        $all->assertSee('Paid Customer');

        $settled = $this->get(route('utang.index', ['status' => 'settled']))->assertOk();
        $settled->assertSee('Paid Customer');
        $settled->assertDontSee('Aling Nena');

        $search = $this->get(route('utang.index', ['status' => 'all', 'q' => 'Nena']))->assertOk();
        $search->assertSee('Aling Nena');
        $search->assertDontSee('Mang Ben');
    }

    public function test_customers_list_table_shows_all_time_utang_balance(): void
    {
        $nena = $this->createCustomer('Aling Nena');
        $ben = $this->createCustomer('Mang Ben');

        // Old open sale plus a newer open sale count toward the same all-time balance.
        $this->makeSale($nena, [
            'date' => '2025-01-10',
            'total_cents' => 10000,
            'paid_cents' => 4000,
        ]);
        $this->makeSale($nena, [
            'date' => '2026-12-20',
            'total_cents' => 3000,
            'paid_cents' => 0,
        ]);
        $this->makeSale($nena, [
            'date' => '2026-12-21',
            'total_cents' => 5000,
            'paid_cents' => 0,
            'status' => 'Void',
        ]);

        $this->makeSale($ben, [
            'date' => '2026-12-20',
            'total_cents' => 2500,
            'paid_cents' => 2500,
        ]);

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee('Utang Balance');

        $columns = [
            ['data' => 'channel_badge', 'name' => 'channel_badge', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'customer_type', 'name' => 'customer_type', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'customer_name', 'name' => 'customer_name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'utang_balance', 'name' => 'utang_balance', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'business_name', 'name' => 'business_name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'tin', 'name' => 'tin', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'customer_email', 'name' => 'customer_email', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'customer_phone', 'name' => 'customer_phone', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'action', 'name' => 'action', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'created_at', 'name' => 'created_at', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
        ];

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('customers.index', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'columns' => $columns,
            'order' => [['column' => 2, 'dir' => 'asc']],
            'search' => ['value' => '', 'regex' => 'false'],
        ]))->assertOk();

        $rows = collect($response->json('data'))->keyBy('customer_name');
        $this->assertSame(format_currency(90), $rows['Aling Nena']['utang_balance']);
        $this->assertSame(format_currency(0), $rows['Mang Ben']['utang_balance']);
    }

    public function test_customer_utang_statement_shows_running_balance_and_payment_history(): void
    {
        $customer = $this->createCustomer('Aling Nena');

        $oldSale = $this->makeSale($customer, [
            'date' => '2025-01-10',
            'total_cents' => 10000,
            'paid_cents' => 4000,
        ]);
        $this->makePayment($oldSale, '2025-01-10', 'INIT-1', 40, 'Cash');

        $this->post(route('sale-payments.store'), [
            'date' => '2025-02-01',
            'reference' => 'PAY-2',
            'amount' => '25.00',
            'note' => 'First collection',
            'sale_id' => $oldSale->id,
            'payment_method' => 'Cash',
        ])->assertRedirect(route('sales.index'));

        $this->post(route('sale-payments.store'), [
            'date' => '2025-03-01',
            'reference' => 'PAY-3',
            'amount' => '10.00',
            'note' => null,
            'sale_id' => $oldSale->id,
            'payment_method' => 'GCash',
        ])->assertRedirect(route('sales.index'));

        $newSale = $this->makeSale($customer, [
            'date' => '2026-12-20',
            'total_cents' => 5000,
            'paid_cents' => 5000,
        ]);
        $this->makePayment($newSale, '2026-12-20', 'PAY-C', 50, 'Cash');

        $response = $this->get(route('utang.show', $customer))->assertOk();
        $response->assertSee('Running Balance');
        $response->assertSee('Payment History');
        $response->assertSee('Open Utang Sales');
        $response->assertSee($oldSale->reference);
        $response->assertSee($newSale->reference);
        $response->assertSee('PAY-2');
        $response->assertSee('PAY-3');
        $response->assertSee('First collection');

        $summary = $response->viewData('summary');
        $this->assertSame(2500, $summary['balance_cents']);
        $this->assertSame(15000, $summary['charged_cents']);
        $this->assertSame(12500, $summary['paid_cents']);
        $this->assertSame(1, $summary['open_sales_count']);
        $this->assertSame(2500, $summary['open_sales_due_cents']);

        $ledger = collect($response->viewData('ledger')->items());
        $this->assertSame([10000, 6000, 3500, 2500, 7500, 2500], $ledger->pluck('balance_cents')->all());
        $this->assertSame([10000, 0, 0, 0, 5000, 0], $ledger->pluck('charge_cents')->all());
        $this->assertSame([0, 4000, 2500, 1000, 0, 5000], $ledger->pluck('payment_cents')->all());

        $payments = collect($response->viewData('paymentHistory')->items());
        $this->assertSame(['PAY-C', 'PAY-3', 'PAY-2', 'INIT-1'], $payments->pluck('reference')->all());
        $this->assertSame([5000, 1000, 2500, 4000], $payments->pluck('payment_cents')->all());

        $openSales = collect($response->viewData('openSales'));
        $this->assertCount(1, $openSales);
        $this->assertSame($oldSale->id, (int) $openSales->first()->id);
        $this->assertSame(2500, (int) $openSales->first()->due_amount);
    }

    public function test_customer_utang_statement_keeps_legacy_paid_amount_as_payment_history(): void
    {
        $customer = $this->createCustomer('Legacy Customer');

        $legacySale = $this->makeSale($customer, [
            'date' => '2024-05-05',
            'total_cents' => 10000,
            'paid_cents' => 4000,
            'payment_method' => 'Cash',
        ]);

        $this->assertSame(0, SalePayment::where('sale_id', $legacySale->id)->count());

        $response = $this->get(route('utang.show', $customer))->assertOk();
        $response->assertSee('Paid with sale');

        $summary = $response->viewData('summary');
        $this->assertSame(6000, $summary['balance_cents']);
        $this->assertSame(10000, $summary['charged_cents']);
        $this->assertSame(4000, $summary['paid_cents']);

        $ledger = collect($response->viewData('ledger')->items());
        $this->assertSame([10000, 6000], $ledger->pluck('balance_cents')->all());
        $this->assertTrue((bool) $ledger->last()['is_synthetic']);

        $payments = collect($response->viewData('paymentHistory')->items());
        $this->assertCount(1, $payments);
        $this->assertTrue((bool) $payments->first()['is_synthetic']);
        $this->assertSame(4000, $payments->first()['payment_cents']);
    }

    public function test_customer_utang_pages_require_customer_permissions(): void
    {
        $customer = $this->createCustomer('Protected Customer');
        $user = \App\Models\User::create([
            'name' => 'No Access User',
            'email' => 'no.access@test.com',
            'password' => bcrypt('12345678'),
            'is_active' => 1,
        ]);

        $this->actingAs($user)->get(route('utang.index'))->assertStatus(403);
        $this->actingAs($user)->get(route('utang.show', $customer))->assertStatus(403);
    }
}
