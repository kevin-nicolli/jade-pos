<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addSettingColumns();
        $this->addSalesColumns();
        $this->addProductColumns();
        $this->createZReadingsTable();
        $this->createEJournalLogsTable();
    }

    public function down(): void
    {
        Schema::dropIfExists('e_journal_logs');
        Schema::dropIfExists('z_readings');

        $this->dropProductColumns();
        $this->dropSalesColumns();
        $this->dropSettingColumns();
    }

    private function addSettingColumns(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        $columns = [
            'tin' => fn (Blueprint $table) => $table->string('tin', 64)->nullable(),
            'tax_type' => fn (Blueprint $table) => $table->string('tax_type', 16)->nullable()->default('vat'),
            'branch_address' => fn (Blueprint $table) => $table->string('branch_address')->nullable(),
            'min' => fn (Blueprint $table) => $table->string('min', 64)->nullable(),
            'serial_number' => fn (Blueprint $table) => $table->string('serial_number', 64)->nullable(),
            'ptu_ac_number' => fn (Blueprint $table) => $table->string('ptu_ac_number', 64)->nullable(),
            'ptu_issued_at' => fn (Blueprint $table) => $table->date('ptu_issued_at')->nullable(),
            'terminal_code' => fn (Blueprint $table) => $table->string('terminal_code', 64)->nullable(),
        ];

        $this->addMissingColumns('settings', $columns);
    }

    private function addSalesColumns(): void
    {
        if (!Schema::hasTable('sales')) {
            return;
        }

        $columns = [
            'invoice_number' => fn (Blueprint $table) => $table->string('invoice_number')->nullable()->unique('sales_invoice_number_unique'),
            'terminal_id' => fn (Blueprint $table) => $table->foreignId('terminal_id')->nullable()->constrained('settings')->nullOnDelete(),
            'vatable_sales' => fn (Blueprint $table) => $table->decimal('vatable_sales', 12, 2)->default(0),
            'vat_exempt_sales' => fn (Blueprint $table) => $table->decimal('vat_exempt_sales', 12, 2)->default(0),
            'zero_rated_sales' => fn (Blueprint $table) => $table->decimal('zero_rated_sales', 12, 2)->default(0),
            'vat_amount' => fn (Blueprint $table) => $table->decimal('vat_amount', 12, 2)->default(0),
            'client_temp_ref' => fn (Blueprint $table) => $table->string('client_temp_ref')->nullable()->unique('sales_client_temp_ref_unique'),
            'discount_type' => fn (Blueprint $table) => $table->string('discount_type', 16)->nullable(),
            'beneficiary_name' => fn (Blueprint $table) => $table->string('beneficiary_name')->nullable(),
            'beneficiary_id_no' => fn (Blueprint $table) => $table->string('beneficiary_id_no', 64)->nullable(),
            'reprint_count' => fn (Blueprint $table) => $table->unsignedInteger('reprint_count')->default(0),
        ];

        $this->addMissingColumns('sales', $columns);
    }

    private function addProductColumns(): void
    {
        if (!Schema::hasTable('products')) {
            return;
        }

        $columns = [
            'tax_class' => fn (Blueprint $table) => $table->string('tax_class', 16)->default('vatable'),
            'is_basic_necessity' => fn (Blueprint $table) => $table->boolean('is_basic_necessity')->default(false),
        ];

        $this->addMissingColumns('products', $columns);
    }

    private function createZReadingsTable(): void
    {
        if (Schema::hasTable('z_readings')) {
            return;
        }

        Schema::create('z_readings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('z_counter')->unique('z_readings_z_counter_unique');
            $table->foreignId('terminal_id')->nullable()->constrained('settings')->nullOnDelete();
            $table->date('reading_date');
            $table->string('beg_invoice_no')->nullable();
            $table->string('end_invoice_no')->nullable();
            $table->decimal('gross_sales', 14, 2)->default(0);
            $table->decimal('discounts_total', 14, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('prev_grand_total', 14, 2)->default(0);
            $table->decimal('new_grand_total', 14, 2)->default(0);
            $table->decimal('expected_cash', 14, 2)->default(0);
            $table->decimal('actual_cash', 14, 2)->default(0);
            $table->decimal('cash_variance', 14, 2)->default(0);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('reading_date', 'z_readings_reading_date_idx');
        });
    }

    private function createEJournalLogsTable(): void
    {
        if (Schema::hasTable('e_journal_logs')) {
            return;
        }

        Schema::create('e_journal_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('terminal_id')->nullable()->constrained('settings')->nullOnDelete();
            $table->string('event_type', 32);
            $table->string('reference_type');
            $table->unsignedBigInteger('reference_id');
            $table->json('payload_json');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['reference_type', 'reference_id'], 'e_journal_logs_reference_idx');
            $table->index('event_type', 'e_journal_logs_event_type_idx');
        });
    }

    /**
     * @param  array<string, callable(Blueprint): mixed>  $columns
     */
    private function addMissingColumns(string $tableName, array $columns): void
    {
        $missing = array_filter(
            array_keys($columns),
            fn (string $column) => !Schema::hasColumn($tableName, $column)
        );

        if ($missing === []) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $missing) {
            foreach ($missing as $column) {
                ($columns[$column])($table);
            }
        });
    }

    private function dropProductColumns(): void
    {
        if (!Schema::hasTable('products')) {
            return;
        }

        $columns = array_values(array_filter(
            ['tax_class', 'is_basic_necessity'],
            fn (string $column) => Schema::hasColumn('products', $column)
        ));

        if ($columns !== []) {
            Schema::table('products', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }

    private function dropSalesColumns(): void
    {
        if (!Schema::hasTable('sales')) {
            return;
        }

        if (Schema::hasColumn('sales', 'terminal_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropForeign(['terminal_id']);
            });
        }

        if (Schema::hasColumn('sales', 'invoice_number')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropUnique('sales_invoice_number_unique');
            });
        }

        if (Schema::hasColumn('sales', 'client_temp_ref')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropUnique('sales_client_temp_ref_unique');
            });
        }

        $columns = array_values(array_filter(
            [
                'invoice_number',
                'terminal_id',
                'vatable_sales',
                'vat_exempt_sales',
                'zero_rated_sales',
                'vat_amount',
                'client_temp_ref',
                'discount_type',
                'beneficiary_name',
                'beneficiary_id_no',
                'reprint_count',
            ],
            fn (string $column) => Schema::hasColumn('sales', $column)
        ));

        if ($columns !== []) {
            Schema::table('sales', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }

    private function dropSettingColumns(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        $columns = array_values(array_filter(
            [
                'tin',
                'tax_type',
                'branch_address',
                'min',
                'serial_number',
                'ptu_ac_number',
                'ptu_issued_at',
                'terminal_code',
            ],
            fn (string $column) => Schema::hasColumn('settings', $column)
        ));

        if ($columns !== []) {
            Schema::table('settings', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
