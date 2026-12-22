<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'credit_balance')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->decimal('credit_balance', 15, 2)->default(0)->after('customer_type');
            });
        }

        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'stock')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('stock', 15, 3)->default(0)->after('stock_quantity');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'credit_balance')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('credit_balance');
            });
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'stock')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('stock');
            });
        }
    }
};
