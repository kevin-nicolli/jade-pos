<?php

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$dbPath = getenv('DB_DATABASE') ?: ($root . '/e2e/e2e.sqlite');
if (!is_file($dbPath)) {
    touch($dbPath);
}

config(['database.connections.sqlite.database' => $dbPath]);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
echo Illuminate\Support\Facades\Artisan::output();

use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\ProductUnit;
use Modules\Setting\Entities\Unit;

$units = Unit::whereNull('deleted_at')->orderBy('id')->get()->unique('short_name')->pluck('id', 'short_name');
$category = Category::first();
$adminId = App\Models\User::where('email', 'super.admin@test.com')->value('id') ?: 1;

$makeProduct = function (array $attrs, array $unitRows) use ($category, $units, $adminId) {
    $product = Product::create(array_merge([
        'category_id' => $category?->id,
        'product_barcode_symbology' => 'C128',
        'product_cost' => 0,
        'product_stock_alert' => 5,
        'product_order_tax' => 0,
        'product_tax_type' => 0,
        'created_by' => $adminId,
    ], $attrs));

    foreach ($unitRows as $row) {
        $unitId = $units[$row['short_name']] ?? null;
        if (!$unitId) {
            continue;
        }
        $payload = [
            'conversion_factor' => $row['conversion_factor'],
            'b2c_price' => $row['b2c_price'],
            'b2b_price' => $row['b2b_price'] ?? null,
            'b2b_min_qty' => $row['b2b_min_qty'] ?? null,
            'is_default' => $row['is_default'] ?? false,
        ];
        ProductUnit::updateOrCreate(
            ['product_id' => $product->id, 'unit_id' => $unitId],
            $payload
        );
        // Seed data can contain duplicate unit short names; keep the product's base unit pivot in sync too.
        if (!empty($row['is_default']) && $product->base_unit_id && (int) $product->base_unit_id !== (int) $unitId) {
            ProductUnit::updateOrCreate(
                ['product_id' => $product->id, 'unit_id' => $product->base_unit_id],
                $payload
            );
        }
    }

    return $product;
};

$makeProduct([
    'product_name' => 'Coca-Cola 330ml',
    'product_code' => 'DEMO-001',
    'product_quantity' => 48,
    'product_price' => 75,
    'product_wholesale_price' => 68,
    'product_minimum_purchase_as_wholesale' => 12,
    'product_unit' => 'pc',
    'base_unit_id' => $units['pc'] ?? null,
], [
    ['short_name' => 'pc', 'conversion_factor' => 1, 'b2c_price' => 7500, 'b2b_price' => 6800, 'b2b_min_qty' => 12, 'is_default' => true],
    ['short_name' => 'pack', 'conversion_factor' => 12, 'b2c_price' => 84000, 'b2b_price' => 78000, 'b2b_min_qty' => 0, 'is_default' => false],
    ['short_name' => 'case', 'conversion_factor' => 24, 'b2c_price' => 168000, 'b2b_price' => 156000, 'b2b_min_qty' => 0, 'is_default' => false],
]);

$makeProduct([
    'product_name' => 'Instant Noodles',
    'product_code' => 'DEMO-004',
    'product_quantity' => 120,
    'product_price' => 15,
    'product_unit' => 'pc',
    'base_unit_id' => $units['pc'] ?? null,
], [
    ['short_name' => 'pc', 'conversion_factor' => 1, 'b2c_price' => 1500, 'b2b_price' => 1200, 'b2b_min_qty' => 0, 'is_default' => true],
]);

$makeProduct([
    'product_name' => 'Jade Rice',
    'product_code' => 'DEMO-RICE',
    'product_quantity' => 200,
    'product_price' => 55,
    'product_unit' => 'kg',
    'base_unit_id' => $units['kg'] ?? null,
], [
    ['short_name' => 'kg', 'conversion_factor' => 1, 'b2c_price' => 5500, 'is_default' => true],
]);

$makeProduct([
    'product_name' => 'Coffee Beans',
    'product_code' => 'DEMO-COFFEE',
    'product_quantity' => 50,
    'product_price' => 320,
    'product_unit' => 'kg',
    'base_unit_id' => $units['kg'] ?? null,
], [
    ['short_name' => 'kg', 'conversion_factor' => 1, 'b2c_price' => 32000, 'is_default' => true],
]);

Customer::firstOrCreate(
    ['customer_email' => 'nena@example.test'],
    [
        'customer_name' => 'Aling Nena',
        'customer_phone' => '09170000001',
        'city' => 'Manila',
        'country' => 'PH',
        'address' => 'Sari-sari Lane',
        'created_by' => $adminId,
    ]
);

$cashierRole = Spatie\Permission\Models\Role::firstOrCreate(['name' => 'POS Cashier']);
$cashierRole->syncPermissions(['create_pos_sales']);
$cashier = App\Models\User::firstOrCreate(
    ['email' => 'pos.cashier@test.com'],
    [
        'name' => 'POS Cashier',
        'password' => Illuminate\Support\Facades\Hash::make('12345678'),
        'is_active' => 1,
    ]
);
$cashier->syncRoles([$cashierRole]);

echo "Seeded e2e database at {$dbPath}\n";
