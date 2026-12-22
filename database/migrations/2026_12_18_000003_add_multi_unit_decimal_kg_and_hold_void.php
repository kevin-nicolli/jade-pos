<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $detailTables = [
        'sale_details',
        'sale_return_details',
        'purchase_details',
        'purchase_return_details',
        'quotation_details',
        'adjusted_products',
    ];

    public function up(): void
    {
        $this->addUnitColumns();
        $this->ensureBaseUnits();
        $this->createProductUnitsTable();
        $this->widenQuantityColumns();
        $this->addDetailUnitColumns();
        $this->backfillProductUnits();
        $this->backfillDetailUnits();
        $this->addHoldVoidColumns();
        $this->createSaleAuditsTable();
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_audits');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['held_at', 'resumed_at', 'voided_at', 'voided_by', 'void_reason']);
        });

        foreach ($this->detailTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex($tableName . '_unit_id_idx');
                $table->dropColumn(['unit_id', 'unit_short_name', 'conversion_factor', 'base_quantity']);
                $table->integer('quantity')->change();
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_base_unit_id_idx');
            $table->dropColumn('base_unit_id');
            $table->integer('product_quantity')->change();
            $table->integer('product_minimum_purchase_as_wholesale')->nullable()->change();
        });

        Schema::dropIfExists('product_units');

        Schema::table('units', function (Blueprint $table) {
            $table->dropIndex('units_base_unit_id_idx');
            $table->dropColumn(['conversion_factor', 'base_unit_id', 'allow_decimal', 'is_active']);
        });
    }

    private function addUnitColumns(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->decimal('conversion_factor', 18, 6)->default(1)->after('operation_value');
            $table->unsignedBigInteger('base_unit_id')->nullable()->after('short_name');
            $table->boolean('allow_decimal')->default(false)->after('conversion_factor');
            $table->boolean('is_active')->default(true)->after('allow_decimal');
            $table->index('base_unit_id', 'units_base_unit_id_idx');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('base_unit_id')->nullable()->after('product_unit');
            $table->decimal('product_quantity', 12, 3)->change();
            $table->decimal('product_minimum_purchase_as_wholesale', 12, 3)->nullable()->change();
            $table->index('base_unit_id', 'products_base_unit_id_idx');
        });
    }

    private function ensureBaseUnits(): void
    {
        $known = [
            ['name' => 'Piece', 'short_name' => 'pc', 'conversion_factor' => 1, 'allow_decimal' => false],
            ['name' => 'Pack', 'short_name' => 'pack', 'conversion_factor' => 12, 'allow_decimal' => false],
            ['name' => 'Case', 'short_name' => 'case', 'conversion_factor' => 24, 'allow_decimal' => false],
            ['name' => 'Kilogram', 'short_name' => 'kg', 'conversion_factor' => 1, 'allow_decimal' => true],
        ];

        foreach ($known as $unit) {
            $existing = DB::table('units')->where('short_name', $unit['short_name'])->first();
            if ($existing) {
                DB::table('units')->where('id', $existing->id)->update([
                    'conversion_factor' => $unit['conversion_factor'],
                    'allow_decimal' => $unit['allow_decimal'],
                    'is_active' => true,
                    'updated_at' => now(),
                ]);
                continue;
            }

            DB::table('units')->insert([
                'name' => $unit['name'],
                'short_name' => $unit['short_name'],
                'conversion_factor' => $unit['conversion_factor'],
                'allow_decimal' => $unit['allow_decimal'],
                'is_active' => true,
                'created_by' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function createProductUnitsTable(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('conversion_factor', 18, 6)->default(1);
            $table->bigInteger('b2c_price')->nullable();
            $table->bigInteger('b2b_price')->nullable();
            $table->decimal('b2b_min_qty', 12, 3)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['product_id', 'unit_id'], 'product_units_product_unit_unique');
            $table->index('unit_id', 'product_units_unit_id_idx');
        });
    }

    private function widenQuantityColumns(): void
    {
        foreach ($this->detailTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->decimal('quantity', 12, 3)->change();
            });
        }
    }

    private function addDetailUnitColumns(): void
    {
        foreach ($this->detailTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->unsignedBigInteger('unit_id')->nullable()->after('quantity');
                $table->string('unit_short_name')->nullable()->after('unit_id');
                $table->decimal('conversion_factor', 18, 6)->default(1)->after('unit_short_name');
                $table->decimal('base_quantity', 12, 3)->default(0)->after('conversion_factor');
                $table->index('unit_id', $tableName . '_unit_id_idx');
            });
        }
    }

    private function backfillProductUnits(): void
    {
        $unitIds = DB::table('units')->pluck('id', 'short_name')->all();
        $fallbackUnitId = $unitIds['pc'] ?? DB::table('units')->insertGetId([
            'name' => 'Piece',
            'short_name' => 'pc',
            'conversion_factor' => 1,
            'allow_decimal' => false,
            'is_active' => true,
            'created_by' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $unitIds['pc'] = $fallbackUnitId;

        DB::table('products')->orderBy('id')->chunkById(200, function ($products) use (&$unitIds, $fallbackUnitId) {
            foreach ($products as $product) {
                $shortName = $product->product_unit ?: 'pc';
                $unitId = $unitIds[$shortName] ?? null;
                if (!$unitId) {
                    $unitId = DB::table('units')->insertGetId([
                        'name' => $shortName,
                        'short_name' => $shortName,
                        'conversion_factor' => 1,
                        'allow_decimal' => $shortName === 'kg',
                        'is_active' => true,
                        'created_by' => $product->created_by ?? 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $unitIds[$shortName] = $unitId;
                }

                if (!$product->base_unit_id) {
                    DB::table('products')->where('id', $product->id)->update(['base_unit_id' => $unitId]);
                }

                $exists = DB::table('product_units')
                    ->where('product_id', $product->id)
                    ->where('unit_id', $unitId)
                    ->exists();

                if (!$exists) {
                    DB::table('product_units')->insert([
                        'product_id' => $product->id,
                        'unit_id' => $unitId,
                        'conversion_factor' => 1,
                        'b2c_price' => (int) round((float) $product->product_price),
                        'b2b_price' => $product->product_wholesale_price !== null ? (int) round((float) $product->product_wholesale_price * 100) : null,
                        'b2b_min_qty' => $product->product_minimum_purchase_as_wholesale,
                        'is_default' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    private function backfillDetailUnits(): void
    {
        $unitIds = DB::table('units')->pluck('id', 'short_name')->all();

        foreach ($this->detailTables as $tableName) {
            DB::table($tableName)->update([
                'base_quantity' => DB::raw('quantity'),
                'conversion_factor' => 1,
            ]);

            DB::table($tableName)
                ->whereNotNull('product_id')
                ->whereNull('unit_short_name')
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($tableName, $unitIds) {
                    $productIds = $rows->pluck('product_id')->filter()->unique()->values()->all();
                    $productUnits = DB::table('products')
                        ->whereIn('id', $productIds)
                        ->pluck('product_unit', 'id');

                    foreach ($rows as $row) {
                        $shortName = $productUnits[$row->product_id] ?? null;
                        if (!$shortName) {
                            continue;
                        }

                        DB::table($tableName)->where('id', $row->id)->update([
                            'unit_short_name' => $shortName,
                            'unit_id' => $unitIds[$shortName] ?? null,
                        ]);
                    }
                });
        }
    }

    private function addHoldVoidColumns(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('held_at')->nullable()->after('note');
            $table->timestamp('resumed_at')->nullable()->after('held_at');
            $table->timestamp('voided_at')->nullable()->after('resumed_at');
            $table->unsignedBigInteger('voided_by')->nullable()->after('voided_at');
            $table->text('void_reason')->nullable()->after('voided_by');
        });
    }

    private function createSaleAuditsTable(): void
    {
        Schema::create('sale_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('action');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['sale_id', 'action'], 'sale_audits_sale_action_idx');
        });
    }
};
