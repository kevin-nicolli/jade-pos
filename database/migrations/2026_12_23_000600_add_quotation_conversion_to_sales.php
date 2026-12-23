<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sales')) {
            return;
        }

        $addedQuotationId = false;

        if (!Schema::hasColumn('sales', 'quotation_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->unsignedBigInteger('quotation_id')->nullable()->after('customer_id');
            });
            $addedQuotationId = true;
        }

        if (!Schema::hasColumn('sales', 'quotation_reference')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->string('quotation_reference')->nullable()->after('quotation_id');
            });
        }

        if ($addedQuotationId) {
            Schema::table('sales', function (Blueprint $table) {
                $table->index('quotation_id', 'sales_quotation_id_idx');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('sales')) {
            return;
        }

        if (Schema::hasColumn('sales', 'quotation_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropIndex('sales_quotation_id_idx');
                $table->dropColumn('quotation_id');
            });
        }

        if (Schema::hasColumn('sales', 'quotation_reference')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('quotation_reference');
            });
        }
    }
};
