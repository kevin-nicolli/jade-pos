<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('source_type', 50);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->decimal('base_quantity_delta', 12, 3);
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();

            $table->index(['source_type', 'source_id'], 'stock_movements_source_idx');
            $table->index(['product_id', 'occurred_at'], 'stock_movements_product_occurred_idx');
        });

        $now = now();

        DB::table('products')->orderBy('id')->chunkById(200, function ($products) use ($now) {
            $rows = [];

            foreach ($products as $product) {
                $quantity = round((float) $product->product_quantity, 3);
                if (abs($quantity) <= 0.0001) {
                    continue;
                }

                $rows[] = [
                    'product_id' => $product->id,
                    'source_type' => 'opening',
                    'source_id' => $product->id,
                    'base_quantity_delta' => $quantity,
                    'unit_cost' => round(((float) $product->product_cost) / 100, 2),
                    'user_id' => $product->created_by ?? null,
                    'reason' => 'Opening stock balance',
                    'occurred_at' => $product->created_at ?? $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('stock_movements')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
