<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('brands')) {
            Schema::create('brands', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->timestamps();
            });
        }

        $addBrand = !Schema::hasColumn('products', 'brand_id');
        $addSourceSku = !Schema::hasColumn('products', 'source_sku');
        $addBarcode = !Schema::hasColumn('products', 'barcode');
        $addStockQuantity = !Schema::hasColumn('products', 'stock_quantity');
        $addNeedsPriceReview = !Schema::hasColumn('products', 'needs_price_review');
        $addPackInfo = !Schema::hasColumn('products', 'pack_info');
        $addCaseQty = !Schema::hasColumn('products', 'case_qty');
        $addProductImage = !Schema::hasColumn('products', 'product_image');

        if ($addBrand || $addSourceSku || $addBarcode || $addStockQuantity || $addNeedsPriceReview || $addPackInfo || $addCaseQty || $addProductImage) {
            Schema::table('products', function (Blueprint $table) use (
                $addBrand,
                $addSourceSku,
                $addBarcode,
                $addStockQuantity,
                $addNeedsPriceReview,
                $addPackInfo,
                $addCaseQty,
                $addProductImage
            ) {
                if ($addBrand) {
                    $table->unsignedBigInteger('brand_id')->nullable()->after('category_id');
                    $table->index('brand_id', 'products_brand_id_idx');
                }
                if ($addSourceSku) {
                    $table->string('source_sku')->nullable()->after('product_code');
                    $table->index('source_sku', 'products_source_sku_idx');
                }
                if ($addBarcode) {
                    $table->string('barcode')->nullable()->after('source_sku');
                    $table->index('barcode', 'products_barcode_idx');
                }
                if ($addStockQuantity) {
                    $table->decimal('stock_quantity', 15, 3)->default(0)->after('product_quantity');
                }
                if ($addNeedsPriceReview) {
                    $table->boolean('needs_price_review')->default(false)->after('product_price');
                }
                if ($addPackInfo) {
                    $table->string('pack_info')->nullable()->after('product_unit');
                }
                if ($addCaseQty) {
                    $table->unsignedInteger('case_qty')->nullable()->after('pack_info');
                }
                if ($addProductImage) {
                    $table->string('product_image')->nullable()->after('product_note');
                }
            });
        }
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['brand_id', 'source_sku', 'barcode', 'stock_quantity', 'needs_price_review', 'pack_info', 'case_qty', 'product_image'],
            fn (string $column) => Schema::hasColumn('products', $column)
        ));

        if ($columns !== []) {
            Schema::table('products', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }

        Schema::dropIfExists('brands');
    }
};
