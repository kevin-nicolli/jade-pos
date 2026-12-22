<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sale_details', 'is_misc')) {
            Schema::table('sale_details', function (Blueprint $table) {
                $table->boolean('is_misc')->default(false)->after('is_wholesale');
                $table->index('is_misc', 'sale_details_is_misc_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sale_details', 'is_misc')) {
            Schema::table('sale_details', function (Blueprint $table) {
                $table->dropIndex('sale_details_is_misc_idx');
                $table->dropColumn('is_misc');
            });
        }
    }
};
