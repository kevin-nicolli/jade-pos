<?php

namespace Tests\Feature;

use App\Models\EJournalLog;
use App\Models\ZReading;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Sale\Entities\Sale;
use Tests\Support\InteractsWithPos;
use Tests\TestCase;

class BirComplianceSchemaTest extends TestCase
{
    use RefreshDatabase, InteractsWithPos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPos();
    }

    public function test_bir_tables_and_columns_exist(): void
    {
        foreach (['tin', 'tax_type', 'branch_address', 'min', 'serial_number', 'ptu_ac_number', 'ptu_issued_at', 'terminal_code'] as $column) {
            $this->assertTrue(Schema::hasColumn('settings', $column), "settings.{$column} is missing");
        }

        foreach ([
            'invoice_number',
            'terminal_id',
            'vatable_sales',
            'vat_exempt_sales',
            'zero_rated_sales',
            'vat_amount',
            'status',
            'client_temp_ref',
            'discount_type',
            'beneficiary_name',
            'beneficiary_id_no',
            'discount_amount',
            'voided_by',
            'voided_at',
            'void_reason',
            'reprint_count',
            'deleted_at',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('sales', $column), "sales.{$column} is missing");
        }

        foreach (['tax_class', 'is_basic_necessity'] as $column) {
            $this->assertTrue(Schema::hasColumn('products', $column), "products.{$column} is missing");
        }

        foreach ([
            'z_counter',
            'terminal_id',
            'reading_date',
            'beg_invoice_no',
            'end_invoice_no',
            'gross_sales',
            'discounts_total',
            'vat_amount',
            'prev_grand_total',
            'new_grand_total',
            'expected_cash',
            'actual_cash',
            'cash_variance',
            'closed_by',
            'created_at',
            'updated_at',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('z_readings', $column), "z_readings.{$column} is missing");
        }

        foreach ([
            'terminal_id',
            'event_type',
            'reference_type',
            'reference_id',
            'payload_json',
            'user_id',
            'created_at',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('e_journal_logs', $column), "e_journal_logs.{$column} is missing");
        }

        $this->assertFalse(Schema::hasColumn('e_journal_logs', 'updated_at'));
    }

    public function test_bir_migration_rolls_back_and_reapplies_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_22_000200_add_bir_compliance_schema.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('z_readings'));
        $this->assertFalse(Schema::hasTable('e_journal_logs'));
        $this->assertFalse(Schema::hasColumn('sales', 'invoice_number'));
        $this->assertFalse(Schema::hasColumn('settings', 'tin'));
        $this->assertFalse(Schema::hasColumn('products', 'tax_class'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('z_readings'));
        $this->assertTrue(Schema::hasTable('e_journal_logs'));
        $this->assertTrue(Schema::hasColumn('sales', 'invoice_number'));
        $this->assertTrue(Schema::hasColumn('settings', 'tin'));
        $this->assertTrue(Schema::hasColumn('products', 'tax_class'));
    }

    public function test_legacy_sale_creation_succeeds_with_safe_defaults(): void
    {
        $sale = Sale::create([
            'date' => '2026-12-22',
            'reference' => 'SL-LEGACY',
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
            'created_by' => 1,
        ])->fresh();

        $this->assertNotNull($sale);
        $this->assertSame('0.00', $sale->vatable_sales);
        $this->assertSame('0.00', $sale->vat_exempt_sales);
        $this->assertSame('0.00', $sale->zero_rated_sales);
        $this->assertSame('0.00', $sale->vat_amount);
        $this->assertSame(0, $sale->reprint_count);
        $this->assertNull($sale->invoice_number);
        $this->assertNull($sale->client_temp_ref);
        $this->assertNull($sale->discount_type);

        $product = $this->createProduct()->fresh();
        $this->assertSame('vatable', $product->tax_class);
        $this->assertFalse($product->is_basic_necessity);
    }

    public function test_z_reading_counter_must_be_unique(): void
    {
        ZReading::create([
            'z_counter' => 1,
            'reading_date' => '2026-12-22',
        ]);

        $this->expectException(QueryException::class);
        ZReading::create([
            'z_counter' => 1,
            'reading_date' => '2026-12-22',
        ]);
    }

    public function test_e_journal_log_persists_payload_json_and_blocks_edits(): void
    {
        $payload = [
            'invoice_number' => 'INV-0001',
            'total' => 112,
            'items' => [['name' => 'Rice', 'quantity' => 2]],
        ];

        $log = EJournalLog::create([
            'event_type' => 'sale',
            'reference_type' => Sale::class,
            'reference_id' => 99,
            'payload_json' => $payload,
        ])->fresh();

        $this->assertSame($payload, $log->payload_json);
        $this->assertSame(99, $log->reference_id);
        $this->assertNotNull($log->created_at);

        $updated = $log->update(['payload_json' => ['tampered' => true]]);
        $this->assertFalse($updated);
        $this->assertSame($payload, $log->fresh()->payload_json);
    }
}
