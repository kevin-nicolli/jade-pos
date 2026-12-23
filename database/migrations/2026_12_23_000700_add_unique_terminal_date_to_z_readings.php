<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('z_readings')) {
            return;
        }

        Schema::table('z_readings', function (Blueprint $table) {
            $table->unique(['terminal_id', 'reading_date'], 'z_readings_terminal_date_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('z_readings')) {
            return;
        }

        Schema::table('z_readings', function (Blueprint $table) {
            $table->dropUnique('z_readings_terminal_date_unique');
        });
    }
};
