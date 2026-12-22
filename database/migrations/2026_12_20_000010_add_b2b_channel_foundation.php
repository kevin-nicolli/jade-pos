<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addColumns('settings', function (Blueprint $table) {
            $table->boolean('enable_b2b')->default(true)->after('enable_pos');
            $table->string('default_sale_channel', 16)->default('b2c')->after('enable_b2b');
        }, [
            'enable_b2b' => fn (Blueprint $table) => $table->boolean('enable_b2b')->default(true)->after('enable_pos'),
            'default_sale_channel' => fn (Blueprint $table) => $table->string('default_sale_channel', 16)->default('b2c')->after('enable_b2b'),
        ]);

        $this->addColumns('customers', function (Blueprint $table) {
            $table->string('customer_type', 16)->default('b2c')->after('customer_name');
            $table->string('business_name')->nullable()->after('customer_type');
            $table->string('tin', 64)->nullable()->after('business_name');
            $table->unsignedInteger('credit_terms_days')->nullable()->after('tin');
        }, [
            'customer_type' => fn (Blueprint $table) => $table->string('customer_type', 16)->default('b2c')->after('customer_name'),
            'business_name' => fn (Blueprint $table) => $table->string('business_name')->nullable()->after('customer_type'),
            'tin' => fn (Blueprint $table) => $table->string('tin', 64)->nullable()->after('business_name'),
            'credit_terms_days' => fn (Blueprint $table) => $table->unsignedInteger('credit_terms_days')->nullable()->after('tin'),
        ]);

        if (!Schema::hasColumn('sales', 'sale_channel')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->string('sale_channel', 16)->default('b2c')->after('reference');
            });
        }
        $this->addIndex('sales', 'sales_sale_channel_idx', ['sale_channel']);

        if (!Schema::hasColumn('quotations', 'sale_channel')) {
            Schema::table('quotations', function (Blueprint $table) {
                $table->string('sale_channel', 16)->default('b2c')->after('reference');
            });
        }
        $this->addIndex('quotations', 'quotations_sale_channel_idx', ['sale_channel']);
    }

    public function down(): void
    {
        $this->dropIndex('quotations', 'quotations_sale_channel_idx');
        $this->dropColumn('quotations', 'sale_channel');

        $this->dropIndex('sales', 'sales_sale_channel_idx');
        $this->dropColumn('sales', 'sale_channel');

        foreach (['credit_terms_days', 'tin', 'business_name', 'customer_type'] as $column) {
            $this->dropColumn('customers', $column);
        }

        foreach (['default_sale_channel', 'enable_b2b'] as $column) {
            $this->dropColumn('settings', $column);
        }
    }

    /**
     * @param  array<string, callable(Blueprint): mixed>  $columns
     */
    private function addColumns(string $tableName, callable $all, array $columns): void
    {
        $missing = array_filter(
            array_keys($columns),
            fn (string $column) => !Schema::hasColumn($tableName, $column)
        );

        if ($missing === []) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $missing) {
            foreach ($missing as $column) {
                ($columns[$column])($table);
            }
        });
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function addIndex(string $tableName, string $indexName, array $columns): void
    {
        $exists = collect(Schema::getIndexes($tableName))->contains(fn (array $index) => ($index['name'] ?? null) === $indexName);
        if ($exists) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
            $table->index($columns, $indexName);
        });
    }

    private function dropIndex(string $tableName, string $indexName): void
    {
        if (!Schema::hasTable($tableName)) {
            return;
        }

        $exists = collect(Schema::getIndexes($tableName))->contains(fn (array $index) => ($index['name'] ?? null) === $indexName);
        if ($exists) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                $table->dropIndex($indexName);
            });
        }
    }

    private function dropColumn(string $tableName, string $column): void
    {
        if (Schema::hasColumn($tableName, $column)) {
            Schema::table($tableName, function (Blueprint $table) use ($column) {
                $table->dropColumn($column);
            });
        }
    }
};
