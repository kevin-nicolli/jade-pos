<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('api_token', 80)->nullable()->unique()->after('remember_token');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique()->after('reference');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index(['updated_at', 'id'], 'products_updated_at_id_idx');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->index(['updated_at', 'id'], 'units_updated_at_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropIndex('units_updated_at_id_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_updated_at_id_idx');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique('sales_client_uuid_unique');
            $table->dropColumn('client_uuid');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_api_token_unique');
            $table->dropColumn('api_token');
        });
    }
};
