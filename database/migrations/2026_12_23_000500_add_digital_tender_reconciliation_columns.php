<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales')) {
            $columns = array_values(array_filter(
                ['payment_channel', 'payment_reference_no'],
                fn (string $column) => ! Schema::hasColumn('sales', $column)
            ));

            if ($columns !== []) {
                Schema::table('sales', function (Blueprint $table) use ($columns) {
                    if (in_array('payment_channel', $columns, true)) {
                        $table->string('payment_channel', 20)->nullable();
                    }
                    if (in_array('payment_reference_no', $columns, true)) {
                        $table->string('payment_reference_no', 64)->nullable();
                    }
                });
            }
        }

        if (Schema::hasTable('z_readings')) {
            $columns = array_values(array_filter(
                [
                    'ewallet_expected_total',
                    'ewallet_actual_total',
                    'ewallet_variance',
                    'tender_breakdown_json',
                ],
                fn (string $column) => ! Schema::hasColumn('z_readings', $column)
            ));

            if ($columns !== []) {
                Schema::table('z_readings', function (Blueprint $table) use ($columns) {
                    if (in_array('ewallet_expected_total', $columns, true)) {
                        $table->decimal('ewallet_expected_total', 14, 2)->default(0);
                    }
                    if (in_array('ewallet_actual_total', $columns, true)) {
                        $table->decimal('ewallet_actual_total', 14, 2)->default(0);
                    }
                    if (in_array('ewallet_variance', $columns, true)) {
                        $table->decimal('ewallet_variance', 14, 2)->default(0);
                    }
                    if (in_array('tender_breakdown_json', $columns, true)) {
                        $table->json('tender_breakdown_json')->nullable();
                    }
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales')) {
            $columns = array_values(array_filter(
                ['payment_channel', 'payment_reference_no'],
                fn (string $column) => Schema::hasColumn('sales', $column)
            ));

            if ($columns !== []) {
                Schema::table('sales', function (Blueprint $table) use ($columns) {
                    $table->dropColumn($columns);
                });
            }
        }

        if (Schema::hasTable('z_readings')) {
            $columns = array_values(array_filter(
                [
                    'ewallet_expected_total',
                    'ewallet_actual_total',
                    'ewallet_variance',
                    'tender_breakdown_json',
                ],
                fn (string $column) => Schema::hasColumn('z_readings', $column)
            ));

            if ($columns !== []) {
                Schema::table('z_readings', function (Blueprint $table) use ($columns) {
                    $table->dropColumn($columns);
                });
            }
        }
    }
};
