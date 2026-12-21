<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sale_returns') || Schema::hasColumn('sale_returns', 'sale_id')) {
            return;
        }

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->unsignedBigInteger('sale_id')->nullable()->after('customer_id');
            $table->index('sale_id', 'sale_returns_sale_id_idx');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('sale_returns') || !Schema::hasColumn('sale_returns', 'sale_id')) {
            return;
        }

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->dropIndex('sale_returns_sale_id_idx');
            $table->dropColumn('sale_id');
        });
    }
};
