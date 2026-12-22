<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('settings', 'timezone')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->string('timezone')->nullable()->default('Asia/Manila')->after('default_currency_position');
            });
        }

        if (!Schema::hasColumn('settings', 'receipt_show_logo')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->boolean('receipt_show_logo')->default(1)->after('site_logo');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('settings', 'timezone')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('timezone');
            });
        }

        if (Schema::hasColumn('settings', 'receipt_show_logo')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('receipt_show_logo');
            });
        }
    }
};
