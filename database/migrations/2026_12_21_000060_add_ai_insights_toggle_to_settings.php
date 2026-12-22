<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('settings', 'enable_ai_insights')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->boolean('enable_ai_insights')->nullable()->default(null)->after('enable_pos');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('settings', 'enable_ai_insights')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('enable_ai_insights');
            });
        }
    }
};
