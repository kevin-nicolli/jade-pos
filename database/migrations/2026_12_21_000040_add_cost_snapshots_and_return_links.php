<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sale_details') && !Schema::hasColumn('sale_details', 'unit_cost')) {
            Schema::table('sale_details', function (Blueprint $table) {
                $table->bigInteger('unit_cost')->nullable()->after('product_tax_amount');
            });
        }

        if (Schema::hasTable('purchase_details') && !Schema::hasColumn('purchase_details', 'unit_cost')) {
            Schema::table('purchase_details', function (Blueprint $table) {
                $table->bigInteger('unit_cost')->nullable()->after('product_tax_amount');
            });
        }

        if (Schema::hasTable('purchase_return_details') && !Schema::hasColumn('purchase_return_details', 'unit_cost')) {
            Schema::table('purchase_return_details', function (Blueprint $table) {
                $table->bigInteger('unit_cost')->nullable()->after('product_tax_amount');
            });
        }

        if (Schema::hasTable('sale_returns')) {
            Schema::table('sale_returns', function (Blueprint $table) {
                if (!Schema::hasColumn('sale_returns', 'return_condition')) {
                    $table->string('return_condition', 20)->default('resellable')->after('sale_id');
                }
                if (!Schema::hasColumn('sale_returns', 'restock')) {
                    $table->boolean('restock')->default(true)->after('return_condition');
                }
            });
        }

        if (Schema::hasTable('sale_return_details')) {
            Schema::table('sale_return_details', function (Blueprint $table) {
                if (!Schema::hasColumn('sale_return_details', 'sale_detail_id')) {
                    $table->unsignedBigInteger('sale_detail_id')->nullable()->after('sale_return_id');
                    $table->index('sale_detail_id', 'sale_return_details_sale_detail_id_idx');
                }
                if (!Schema::hasColumn('sale_return_details', 'unit_cost')) {
                    $table->bigInteger('unit_cost')->nullable()->after('product_tax_amount');
                }
                if (!Schema::hasColumn('sale_return_details', 'return_condition')) {
                    $table->string('return_condition', 20)->default('resellable')->after('unit_cost');
                }
                if (!Schema::hasColumn('sale_return_details', 'restock')) {
                    $table->boolean('restock')->default(true)->after('return_condition');
                }
            });
        }

        $this->backfillCosts();
        $this->backfillSaleReturnLinks();
    }

    public function down(): void
    {
        if (Schema::hasTable('sale_return_details')) {
            Schema::table('sale_return_details', function (Blueprint $table) {
                if (Schema::hasColumn('sale_return_details', 'sale_detail_id')) {
                    $table->dropIndex('sale_return_details_sale_detail_id_idx');
                }
                $columns = array_values(array_filter(
                    ['sale_detail_id', 'unit_cost', 'return_condition', 'restock'],
                    fn ($column) => Schema::hasColumn('sale_return_details', $column)
                ));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }

        if (Schema::hasTable('sale_returns')) {
            Schema::table('sale_returns', function (Blueprint $table) {
                $columns = array_values(array_filter(
                    ['return_condition', 'restock'],
                    fn ($column) => Schema::hasColumn('sale_returns', $column)
                ));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }

        foreach (['sale_details', 'purchase_details', 'purchase_return_details'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'unit_cost')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('unit_cost');
                });
            }
        }
    }

    private function backfillCosts(): void
    {
        if (Schema::hasTable('sale_details') && Schema::hasColumn('sale_details', 'unit_cost')) {
            DB::table('sale_details')
                ->whereNull('unit_cost')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    $productIds = $rows->pluck('product_id')->filter()->unique()->values()->all();
                    $costs = DB::table('products')
                        ->whereIn('id', $productIds)
                        ->pluck('product_cost', 'id');

                    foreach ($rows as $row) {
                        $cost = $row->product_id !== null
                            ? (int) ($costs[$row->product_id] ?? 0)
                            : 0;

                        DB::table('sale_details')->where('id', $row->id)->update([
                            'unit_cost' => $cost,
                        ]);
                    }
                });
        }

        foreach (['purchase_details', 'purchase_return_details'] as $tableName) {
            if (!Schema::hasTable($tableName) || !Schema::hasColumn($tableName, 'unit_cost')) {
                continue;
            }

            DB::table($tableName)
                ->whereNull('unit_cost')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($tableName) {
                    $productIds = $rows->pluck('product_id')->filter()->unique()->values()->all();
                    $costs = DB::table('products')
                        ->whereIn('id', $productIds)
                        ->pluck('product_cost', 'id');

                    foreach ($rows as $row) {
                        $quantity = (float) ($row->quantity ?? 0);
                        $baseQuantity = (float) ($row->base_quantity ?? 0);
                        if ($baseQuantity <= 0 || !Schema::hasColumn($tableName, 'base_quantity')) {
                            $baseQuantity = $quantity;
                        }

                        if ($baseQuantity > 0 && $quantity > 0) {
                            $cost = (int) round(((float) $row->price * $quantity) / $baseQuantity);
                        } else {
                            $cost = $row->product_id !== null
                                ? (int) ($costs[$row->product_id] ?? 0)
                                : 0;
                        }

                        DB::table($tableName)->where('id', $row->id)->update([
                            'unit_cost' => $cost,
                        ]);
                    }
                });
        }
    }

    private function backfillSaleReturnLinks(): void
    {
        if (!Schema::hasTable('sale_return_details') || !Schema::hasColumn('sale_return_details', 'sale_detail_id')) {
            return;
        }

        $saleIds = DB::table('sale_returns')->pluck('sale_id', 'id');
        $productCosts = DB::table('products')->pluck('product_cost', 'id');

        DB::table('sale_return_details')
            ->where(function ($query) {
                $query->whereNull('sale_detail_id')->orWhereNull('unit_cost');
            })
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($saleIds, $productCosts) {
                foreach ($rows as $row) {
                    $saleDetail = null;
                    $saleId = $saleIds[$row->sale_return_id] ?? null;

                    if ($saleId !== null && $row->product_id !== null) {
                        $query = DB::table('sale_details')
                            ->where('sale_id', $saleId)
                            ->where('product_id', $row->product_id);

                        if (($row->unit_id ?? null) !== null) {
                            $query->where('unit_id', $row->unit_id);
                        } elseif (($row->unit_short_name ?? null) !== null) {
                            $query->where('unit_short_name', $row->unit_short_name);
                        }

                        $saleDetail = $query->orderBy('id')->first();
                    }

                    $cost = $saleDetail && $saleDetail->unit_cost !== null
                        ? (int) $saleDetail->unit_cost
                        : ($row->product_id !== null ? (int) ($productCosts[$row->product_id] ?? 0) : 0);

                    $updates = [];
                    if ($row->sale_detail_id === null && $saleDetail) {
                        $updates['sale_detail_id'] = $saleDetail->id;
                    }
                    if ($row->unit_cost === null) {
                        $updates['unit_cost'] = $cost;
                    }

                    if ($updates !== []) {
                        DB::table('sale_return_details')->where('id', $row->id)->update($updates);
                    }
                }
            });
    }
};
