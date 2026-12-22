<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->widenMoneyColumns();
        $this->addIndexes();
    }

    public function down(): void
    {
        $this->dropIndexes();
        $this->narrowMoneyColumns();
    }

    private function widenMoneyColumns(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->bigInteger('product_cost')->change();
            $table->bigInteger('product_price')->change();
            $table->bigInteger('product_wholesale_price')->nullable()->change();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->bigInteger('tax_amount')->default(0)->change();
            $table->bigInteger('discount_amount')->default(0)->change();
            $table->bigInteger('shipping_amount')->default(0)->change();
            $table->bigInteger('total_amount')->change();
            $table->bigInteger('paid_amount')->change();
            $table->bigInteger('due_amount')->change();
        });

        Schema::table('sale_details', function (Blueprint $table) {
            $table->bigInteger('price')->change();
            $table->bigInteger('unit_price')->change();
            $table->bigInteger('wholesale_price')->default(0)->change();
            $table->bigInteger('sub_total')->change();
            $table->bigInteger('product_discount_amount')->change();
            $table->bigInteger('product_tax_amount')->change();
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->bigInteger('amount')->change();
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->bigInteger('tax_amount')->default(0)->change();
            $table->bigInteger('discount_amount')->default(0)->change();
            $table->bigInteger('shipping_amount')->default(0)->change();
            $table->bigInteger('total_amount')->change();
            $table->bigInteger('paid_amount')->change();
            $table->bigInteger('due_amount')->change();
        });

        Schema::table('sale_return_details', function (Blueprint $table) {
            $table->bigInteger('price')->change();
            $table->bigInteger('unit_price')->change();
            $table->bigInteger('sub_total')->change();
            $table->bigInteger('product_discount_amount')->change();
            $table->bigInteger('product_tax_amount')->change();
        });

        Schema::table('sale_return_payments', function (Blueprint $table) {
            $table->bigInteger('amount')->change();
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->bigInteger('tax_amount')->default(0)->change();
            $table->bigInteger('discount_amount')->default(0)->change();
            $table->bigInteger('shipping_amount')->default(0)->change();
            $table->bigInteger('total_amount')->change();
            $table->bigInteger('paid_amount')->change();
            $table->bigInteger('due_amount')->change();
        });

        Schema::table('purchase_details', function (Blueprint $table) {
            $table->bigInteger('price')->change();
            $table->bigInteger('unit_price')->change();
            $table->bigInteger('sub_total')->change();
            $table->bigInteger('product_discount_amount')->change();
            $table->bigInteger('product_tax_amount')->change();
        });

        Schema::table('purchase_payments', function (Blueprint $table) {
            $table->bigInteger('amount')->change();
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->bigInteger('tax_amount')->default(0)->change();
            $table->bigInteger('discount_amount')->default(0)->change();
            $table->bigInteger('shipping_amount')->default(0)->change();
            $table->bigInteger('total_amount')->change();
            $table->bigInteger('paid_amount')->change();
            $table->bigInteger('due_amount')->change();
        });

        Schema::table('purchase_return_details', function (Blueprint $table) {
            $table->bigInteger('price')->change();
            $table->bigInteger('unit_price')->change();
            $table->bigInteger('sub_total')->change();
            $table->bigInteger('product_discount_amount')->change();
            $table->bigInteger('product_tax_amount')->change();
        });

        Schema::table('purchase_return_payments', function (Blueprint $table) {
            $table->bigInteger('amount')->change();
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->bigInteger('tax_amount')->default(0)->change();
            $table->bigInteger('discount_amount')->default(0)->change();
            $table->bigInteger('shipping_amount')->default(0)->change();
            $table->bigInteger('total_amount')->change();
        });

        Schema::table('quotation_details', function (Blueprint $table) {
            $table->bigInteger('price')->change();
            $table->bigInteger('unit_price')->change();
            $table->bigInteger('sub_total')->change();
            $table->bigInteger('product_discount_amount')->change();
            $table->bigInteger('product_tax_amount')->change();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->bigInteger('amount')->change();
        });
    }

    private function addIndexes(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->index('category_id', 'products_category_id_idx');
            $table->index('product_unit', 'products_product_unit_idx');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->index('date', 'sales_date_idx');
            $table->index('status', 'sales_status_idx');
            $table->index('customer_id', 'sales_customer_id_idx');
            $table->index(['status', 'date'], 'sales_status_date_idx');
        });

        Schema::table('sale_details', function (Blueprint $table) {
            $table->index('sale_id', 'sale_details_sale_id_idx');
            $table->index('product_id', 'sale_details_product_id_idx');
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->index('sale_id', 'sale_payments_sale_id_idx');
            $table->index('date', 'sale_payments_date_idx');
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->index('date', 'sale_returns_date_idx');
            $table->index('status', 'sale_returns_status_idx');
            $table->index('customer_id', 'sale_returns_customer_id_idx');
        });

        Schema::table('sale_return_details', function (Blueprint $table) {
            $table->index('sale_return_id', 'sale_return_details_sale_return_id_idx');
            $table->index('product_id', 'sale_return_details_product_id_idx');
        });

        Schema::table('sale_return_payments', function (Blueprint $table) {
            $table->index('sale_return_id', 'sale_return_payments_sale_return_id_idx');
            $table->index('date', 'sale_return_payments_date_idx');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->index('date', 'purchases_date_idx');
            $table->index('status', 'purchases_status_idx');
            $table->index('supplier_id', 'purchases_supplier_id_idx');
        });

        Schema::table('purchase_details', function (Blueprint $table) {
            $table->index('purchase_id', 'purchase_details_purchase_id_idx');
            $table->index('product_id', 'purchase_details_product_id_idx');
        });

        Schema::table('purchase_payments', function (Blueprint $table) {
            $table->index('purchase_id', 'purchase_payments_purchase_id_idx');
            $table->index('date', 'purchase_payments_date_idx');
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->index('date', 'purchase_returns_date_idx');
            $table->index('status', 'purchase_returns_status_idx');
            $table->index('supplier_id', 'purchase_returns_supplier_id_idx');
        });

        Schema::table('purchase_return_details', function (Blueprint $table) {
            $table->index('purchase_return_id', 'purchase_return_details_purchase_return_id_idx');
            $table->index('product_id', 'purchase_return_details_product_id_idx');
        });

        Schema::table('purchase_return_payments', function (Blueprint $table) {
            $table->index('purchase_return_id', 'purchase_return_payments_purchase_return_id_idx');
            $table->index('date', 'purchase_return_payments_date_idx');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->index('date', 'quotations_date_idx');
            $table->index('status', 'quotations_status_idx');
            $table->index('customer_id', 'quotations_customer_id_idx');
        });

        Schema::table('quotation_details', function (Blueprint $table) {
            $table->index('quotation_id', 'quotation_details_quotation_id_idx');
            $table->index('product_id', 'quotation_details_product_id_idx');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->index('category_id', 'expenses_category_id_idx');
            $table->index('date', 'expenses_date_idx');
        });

        Schema::table('adjusted_products', function (Blueprint $table) {
            $table->index('adjustment_id', 'adjusted_products_adjustment_id_idx');
            $table->index('product_id', 'adjusted_products_product_id_idx');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->index('short_name', 'units_short_name_idx');
        });
    }

    private function dropIndexes(): void
    {
        $indexes = [
            'products' => ['products_category_id_idx', 'products_product_unit_idx'],
            'sales' => ['sales_date_idx', 'sales_status_idx', 'sales_customer_id_idx', 'sales_status_date_idx'],
            'sale_details' => ['sale_details_sale_id_idx', 'sale_details_product_id_idx'],
            'sale_payments' => ['sale_payments_sale_id_idx', 'sale_payments_date_idx'],
            'sale_returns' => ['sale_returns_date_idx', 'sale_returns_status_idx', 'sale_returns_customer_id_idx'],
            'sale_return_details' => ['sale_return_details_sale_return_id_idx', 'sale_return_details_product_id_idx'],
            'sale_return_payments' => ['sale_return_payments_sale_return_id_idx', 'sale_return_payments_date_idx'],
            'purchases' => ['purchases_date_idx', 'purchases_status_idx', 'purchases_supplier_id_idx'],
            'purchase_details' => ['purchase_details_purchase_id_idx', 'purchase_details_product_id_idx'],
            'purchase_payments' => ['purchase_payments_purchase_id_idx', 'purchase_payments_date_idx'],
            'purchase_returns' => ['purchase_returns_date_idx', 'purchase_returns_status_idx', 'purchase_returns_supplier_id_idx'],
            'purchase_return_details' => ['purchase_return_details_purchase_return_id_idx', 'purchase_return_details_product_id_idx'],
            'purchase_return_payments' => ['purchase_return_payments_purchase_return_id_idx', 'purchase_return_payments_date_idx'],
            'quotations' => ['quotations_date_idx', 'quotations_status_idx', 'quotations_customer_id_idx'],
            'quotation_details' => ['quotation_details_quotation_id_idx', 'quotation_details_product_id_idx'],
            'expenses' => ['expenses_category_id_idx', 'expenses_date_idx'],
            'adjusted_products' => ['adjusted_products_adjustment_id_idx', 'adjusted_products_product_id_idx'],
            'units' => ['units_short_name_idx'],
        ];

        foreach ($indexes as $tableName => $names) {
            Schema::table($tableName, function (Blueprint $table) use ($names) {
                foreach ($names as $name) {
                    $table->dropIndex($name);
                }
            });
        }
    }

    private function narrowMoneyColumns(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->integer('product_cost')->change();
            $table->integer('product_price')->change();
            $table->integer('product_wholesale_price')->nullable()->change();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->integer('tax_amount')->default(0)->change();
            $table->integer('discount_amount')->default(0)->change();
            $table->integer('shipping_amount')->default(0)->change();
            $table->integer('total_amount')->change();
            $table->integer('paid_amount')->change();
            $table->integer('due_amount')->change();
        });

        Schema::table('sale_details', function (Blueprint $table) {
            $table->integer('price')->change();
            $table->integer('unit_price')->change();
            $table->integer('wholesale_price')->default(0)->change();
            $table->integer('sub_total')->change();
            $table->integer('product_discount_amount')->change();
            $table->integer('product_tax_amount')->change();
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->integer('amount')->change();
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->integer('tax_amount')->default(0)->change();
            $table->integer('discount_amount')->default(0)->change();
            $table->integer('shipping_amount')->default(0)->change();
            $table->integer('total_amount')->change();
            $table->integer('paid_amount')->change();
            $table->integer('due_amount')->change();
        });

        Schema::table('sale_return_details', function (Blueprint $table) {
            $table->integer('price')->change();
            $table->integer('unit_price')->change();
            $table->integer('sub_total')->change();
            $table->integer('product_discount_amount')->change();
            $table->integer('product_tax_amount')->change();
        });

        Schema::table('sale_return_payments', function (Blueprint $table) {
            $table->integer('amount')->change();
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->integer('tax_amount')->default(0)->change();
            $table->integer('discount_amount')->default(0)->change();
            $table->integer('shipping_amount')->default(0)->change();
            $table->integer('total_amount')->change();
            $table->integer('paid_amount')->change();
            $table->integer('due_amount')->change();
        });

        Schema::table('purchase_details', function (Blueprint $table) {
            $table->integer('price')->change();
            $table->integer('unit_price')->change();
            $table->integer('sub_total')->change();
            $table->integer('product_discount_amount')->change();
            $table->integer('product_tax_amount')->change();
        });

        Schema::table('purchase_payments', function (Blueprint $table) {
            $table->integer('amount')->change();
        });

        Schema::table('purchase_returns', function (Blueprint $table) {
            $table->integer('tax_amount')->default(0)->change();
            $table->integer('discount_amount')->default(0)->change();
            $table->integer('shipping_amount')->default(0)->change();
            $table->integer('total_amount')->change();
            $table->integer('paid_amount')->change();
            $table->integer('due_amount')->change();
        });

        Schema::table('purchase_return_details', function (Blueprint $table) {
            $table->integer('price')->change();
            $table->integer('unit_price')->change();
            $table->integer('sub_total')->change();
            $table->integer('product_discount_amount')->change();
            $table->integer('product_tax_amount')->change();
        });

        Schema::table('purchase_return_payments', function (Blueprint $table) {
            $table->integer('amount')->change();
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->integer('tax_amount')->default(0)->change();
            $table->integer('discount_amount')->default(0)->change();
            $table->integer('shipping_amount')->default(0)->change();
            $table->integer('total_amount')->change();
        });

        Schema::table('quotation_details', function (Blueprint $table) {
            $table->integer('price')->change();
            $table->integer('unit_price')->change();
            $table->integer('sub_total')->change();
            $table->integer('product_discount_amount')->change();
            $table->integer('product_tax_amount')->change();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->integer('amount')->change();
        });
    }
};
