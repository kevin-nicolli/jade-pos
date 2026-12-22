<?php

namespace Tests\Support;

use App\Models\User;
use Database\Seeders\SuperUserSeeder;
use Gloudemans\Shoppingcart\Facades\Cart;
use Illuminate\Support\Facades\Cache;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Supplier;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Setting\Database\Seeders\SettingDatabaseSeeder;
use Modules\Setting\Entities\Setting;
use Modules\User\Database\Seeders\PermissionsTableSeeder;

trait InteractsWithPos
{
    protected static int $productSequence = 0;

    protected function setUpPos(): void
    {
        $this->seed(PermissionsTableSeeder::class);
        $this->seed(SuperUserSeeder::class);
        $this->seed(SettingDatabaseSeeder::class);

        Cache::flush();
    }

    protected function adminUser(): User
    {
        return User::where('email', 'super.admin@test.com')->firstOrFail();
    }

    protected function settings(): Setting
    {
        return Setting::firstOrFail();
    }

    protected function createCategory(string $name = 'General'): Category
    {
        return Category::create([
            'category_code' => 'CAT-' . strtoupper(substr(md5($name . microtime(true) . random_int(1, 999999)), 0, 6)),
            'category_name' => $name,
            'created_by' => 1,
        ]);
    }

    protected function createProduct(array $overrides = []): Product
    {
        static::$productSequence++;

        $category = $overrides['category_id'] ?? null;
        unset($overrides['category_id']);

        if (! $category) {
            $category = $this->createCategory()->id;
        }

        return Product::create(array_merge([
            'category_id' => $category,
            'product_name' => 'Product ' . static::$productSequence,
            'product_code' => 'P' . str_pad((string) static::$productSequence, 4, '0', STR_PAD_LEFT),
            'product_barcode_symbology' => 'C128',
            'product_quantity' => 10,
            'product_cost' => 5,
            'product_price' => 10,
            'product_unit' => 'pc',
            'product_stock_alert' => 1,
            'product_minimum_purchase_as_wholesale' => 5,
            'product_wholesale_price' => 8,
            'product_order_tax' => 0,
            'product_tax_type' => 0,
            'created_by' => 1,
        ], $overrides));
    }

    protected function createCustomer(string $name = 'Test Customer'): Customer
    {
        return Customer::create([
            'customer_name' => $name,
            'customer_email' => 'customer@example.test',
            'customer_phone' => '09170000000',
            'city' => 'Town',
            'country' => 'PH',
            'address' => 'Street',
            'created_by' => 1,
        ]);
    }

    protected function createSupplier(string $name = 'Test Supplier'): Supplier
    {
        return Supplier::create([
            'supplier_name' => $name,
            'supplier_email' => 'supplier@example.test',
            'supplier_phone' => '09170000000',
            'city' => 'Town',
            'country' => 'PH',
            'address' => 'Street',
            'created_by' => 1,
        ]);
    }

    protected function addCartItem(string $instance, Product $product, float|int $qty = 1, ?float $price = null, array $optionOverrides = []): void
    {
        $price = $price ?? (float) $product->product_price;

        Cart::instance($instance)->add([
            'id' => $product->id,
            'name' => $product->product_name,
            'qty' => $qty,
            'price' => $price,
            'weight' => 1,
            'options' => array_merge([
                'product_discount' => 0.0,
                'product_discount_type' => 'fixed',
                'sub_total' => $price * $qty,
                'code' => $product->product_code,
                'stock' => $product->product_quantity,
                'unit' => $product->product_unit,
                'product_tax' => 0.0,
                'unit_price' => $price,
                'base_price' => $product->product_price,
                'wholesale_min_qty' => $product->product_minimum_purchase_as_wholesale,
                'wholesale_price' => $product->product_wholesale_price,
            ], $optionOverrides),
        ]);
    }
}
