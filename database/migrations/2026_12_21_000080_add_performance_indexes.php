<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->index(['updated_at', 'id'], 'customers_updated_at_id_idx');
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->index(['status', 'date'], 'sale_returns_status_date_idx');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->index(['status', 'date'], 'purchases_status_date_idx');
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->index(['status', 'date'], 'purchase_returns_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_updated_at_id_idx');
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->dropIndex('sale_returns_status_date_idx');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex('purchases_status_date_idx');
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->dropIndex('purchase_returns_status_date_idx');
        });
    }
};
