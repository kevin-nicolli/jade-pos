<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings') && !Schema::hasColumn('settings', 'invoice_sequence')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->unsignedBigInteger('invoice_sequence')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('settings') && Schema::hasColumn('settings', 'invoice_sequence')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('invoice_sequence');
            });
        }
    }
};
