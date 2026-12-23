<?php

namespace Tests\Feature\Pos;

use App\Models\EJournalLog;
use App\Models\User;
use App\Models\ZReading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Sale\Entities\Sale;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class PosShiftCloseTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
    }

    private function makeShiftSale(array $overrides = []): Sale
    {
        $total = (int) ($overrides['total_amount'] ?? 10000);
        $paid = (int) ($overrides['paid_amount'] ?? $total);

        return Sale::create(array_merge([
            'date' => now()->format('Y-m-d'),
            'reference' => 'SL-SHIFT',
            'invoice_number' => 'INV-SHIFT-0001',
            'terminal_id' => $this->settings()->id,
            'customer_name' => 'Walk-in',
            'tax_percentage' => 0,
            'tax_amount' => 0,
            'discount_percentage' => 0,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'paid_amount' => $paid,
            'total_amount' => $total,
            'due_amount' => max(0, $total - $paid),
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'payment_channel' => 'cash',
            'created_by' => $this->adminUser()->id,
        ], $overrides));
    }

    private function seedShiftSales(): void
    {
        $this->makeShiftSale([
            'invoice_number' => 'INV-SHIFT-0001',
            'total_amount' => 10000,
            'payment_method' => 'Cash',
            'payment_channel' => 'cash',
        ]);
        $this->makeShiftSale([
            'invoice_number' => 'INV-SHIFT-0002',
            'total_amount' => 5000,
            'payment_method' => 'GCash',
            'payment_channel' => 'gcash',
        ]);
        $this->makeShiftSale([
            'invoice_number' => 'INV-SHIFT-0003',
            'total_amount' => 3000,
            'payment_method' => 'Cash',
            'payment_channel' => 'cash',
            'status' => 'Void',
        ]);
    }

    public function test_preview_returns_current_shift_totals_and_next_z_counter(): void
    {
        $this->seedShiftSales();
        $this->actingAs($this->adminUser());

        $response = $this->getJson(route('app.pos.shift.preview'))->assertOk();

        $response->assertJsonPath('terminal_id', $this->settings()->id)
            ->assertJsonPath('terminal_name', $this->settings()->terminal_code ?: 'Terminal ' . $this->settings()->id)
            ->assertJsonPath('reading_date', now()->format('Y-m-d'))
            ->assertJsonPath('reading.expected_cash', 100)
            ->assertJsonPath('reading.ewallet_expected_total', 50)
            ->assertJsonPath('reading.gross_sales', 150)
            ->assertJsonPath('reading.sale_count', 2)
            ->assertJsonPath('reading.tender_breakdown.cash', 100)
            ->assertJsonPath('reading.tender_breakdown.gcash', 50)
            ->assertJsonPath('next_z_counter', 1)
            ->assertJsonPath('generated_by', $this->adminUser()->name);
    }

    public function test_x_reading_returns_count_variance_without_closing_shift(): void
    {
        $this->seedShiftSales();

        $response = $this->actingAs($this->adminUser())
            ->postJson(route('app.pos.shift.x-reading'), [
                'actual_cash' => 95,
                'actual_ewallet' => 50,
            ])
            ->assertOk();

        $response->assertJsonPath('type', 'x')
            ->assertJsonPath('title', 'X-Reading')
            ->assertJsonPath('actual_cash', 95)
            ->assertJsonPath('actual_ewallet', 50)
            ->assertJsonPath('cash_variance', -5)
            ->assertJsonPath('ewallet_variance', 0)
            ->assertJsonPath('reading.expected_cash', 100)
            ->assertJsonPath('reading.ewallet_expected_total', 50)
            ->assertJsonPath('reading.tender_breakdown.gcash', 50);

        $this->assertSame(0, ZReading::count());
        $this->assertSame(0, EJournalLog::where('event_type', 'z_read')->count());
    }

    public function test_z_reading_close_saves_append_only_reading_and_advances_counter(): void
    {
        $this->seedShiftSales();
        $admin = $this->adminUser();

        $response = $this->actingAs($admin)
            ->postJson(route('app.pos.shift.close'), [
                'actual_cash' => 90,
                'actual_ewallet' => 55,
            ])
            ->assertCreated();

        $response->assertJsonPath('type', 'z')
            ->assertJsonPath('title', 'Z-Reading')
            ->assertJsonPath('z_counter', 1)
            ->assertJsonPath('z_reading.prev_grand_total', 0)
            ->assertJsonPath('z_reading.new_grand_total', 150)
            ->assertJsonPath('actual_cash', 90)
            ->assertJsonPath('cash_variance', -10)
            ->assertJsonPath('ewallet_variance', 5)
            ->assertJsonPath('reading.expected_cash', 100)
            ->assertJsonPath('reading.ewallet_expected_total', 50)
            ->assertJsonPath('reading.gross_sales', 150)
            ->assertJsonPath('reading.sale_count', 2)
            ->assertJsonPath('reading.beg_invoice_no', 'INV-SHIFT-0001')
            ->assertJsonPath('reading.end_invoice_no', 'INV-SHIFT-0002');

        $zReading = ZReading::firstOrFail();
        $this->assertSame(1, $zReading->z_counter);
        $this->assertEquals(150.0, (float) $zReading->gross_sales);
        $this->assertEquals(100.0, (float) $zReading->expected_cash);
        $this->assertEquals(90.0, (float) $zReading->actual_cash);
        $this->assertEquals(-10.0, (float) $zReading->cash_variance);
        $this->assertEquals(50.0, (float) $zReading->ewallet_expected_total);
        $this->assertEquals(55.0, (float) $zReading->ewallet_actual_total);
        $this->assertEquals(5.0, (float) $zReading->ewallet_variance);
        $this->assertSame($admin->id, (int) $zReading->closed_by);

        $log = EJournalLog::where('event_type', 'z_read')->where('reference_id', $zReading->id)->firstOrFail();
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertSame($zReading->tender_breakdown_json, $log->payload_json['tender_breakdown']);

        $this->getJson(route('app.pos.shift.preview'))
            ->assertOk()
            ->assertJsonPath('next_z_counter', 2);
    }

    public function test_second_z_reading_close_for_same_terminal_and_date_is_rejected(): void
    {
        $this->seedShiftSales();
        $admin = $this->adminUser();
        $payload = [
            'actual_cash' => 100,
            'actual_ewallet' => 50,
            'date' => now()->format('Y-m-d'),
        ];

        $this->actingAs($admin)
            ->postJson(route('app.pos.shift.close'), $payload)
            ->assertCreated()
            ->assertJsonPath('z_counter', 1);

        $this->actingAs($admin)
            ->postJson(route('app.pos.shift.close'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');

        $this->assertSame(1, ZReading::count());
        $this->assertSame(1, EJournalLog::where('event_type', 'z_read')->count());

        $zReading = ZReading::firstOrFail();
        $this->assertSame(1, $zReading->z_counter);
        $this->assertEquals(150.0, (float) $zReading->gross_sales);
        $this->assertEquals(150.0, (float) $zReading->new_grand_total);
        $this->assertSame(now()->format('Y-m-d'), $zReading->reading_date?->format('Y-m-d'));
    }

    public function test_shift_readings_validate_count_inputs(): void
    {
        $this->actingAs($this->adminUser());

        $this->postJson(route('app.pos.shift.x-reading'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('actual_cash');

        $this->postJson(route('app.pos.shift.close'), ['actual_cash' => -1, 'actual_ewallet' => -5])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['actual_cash', 'actual_ewallet']);

        $this->getJson(route('app.pos.shift.preview', ['date' => 'bad']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');

        $this->assertSame(0, ZReading::count());
    }

    public function test_cashier_with_pos_permission_can_read_and_close_shift(): void
    {
        $this->seedShiftSales();

        $cashier = User::create([
            'name' => 'POS Cashier',
            'email' => 'shift.cashier@example.test',
            'password' => Hash::make('password'),
            'is_active' => 1,
        ]);
        $cashier->givePermissionTo('create_pos_sales');

        $this->actingAs($cashier);
        $this->getJson(route('app.pos.shift.preview'))->assertOk();
        $this->postJson(route('app.pos.shift.x-reading'), ['actual_cash' => 100, 'actual_ewallet' => 50])->assertOk();
        $this->postJson(route('app.pos.shift.close'), ['actual_cash' => 100, 'actual_ewallet' => 50])->assertCreated();

        // Back-office reports still need the reports permission.
        $this->get(route('z-reading.index'))->assertStatus(403);

        $noAccess = User::create([
            'name' => 'No Access',
            'email' => 'shift.noaccess@example.test',
            'password' => Hash::make('password'),
            'is_active' => 1,
        ]);

        $this->actingAs($noAccess);
        $this->getJson(route('app.pos.shift.preview'))->assertStatus(403);
        $this->postJson(route('app.pos.shift.x-reading'), ['actual_cash' => 0])->assertStatus(403);
        $this->postJson(route('app.pos.shift.close'), ['actual_cash' => 0])->assertStatus(403);
    }

    public function test_pos_bootstrap_exposes_shift_endpoints(): void
    {
        $response = $this->actingAs($this->adminUser())->get(route('app.pos.index'))->assertOk();

        $response->assertSee('"previewUrl":"' . route('app.pos.shift.preview') . '"', false);
        $response->assertSee('"xReadingUrl":"' . route('app.pos.shift.x-reading') . '"', false);
        $response->assertSee('"closeUrl":"' . route('app.pos.shift.close') . '"', false);
    }
}
