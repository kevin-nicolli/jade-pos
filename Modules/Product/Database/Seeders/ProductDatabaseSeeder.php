<?php

namespace Modules\Product\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Model;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Setting\Entities\Unit;
use Faker\Generator as Faker;

class ProductDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run(Faker $faker)
    {
        Model::unguard();

        $categories = array(
            [
                'category_code' => 'CA_01',
                'category_name' => 'Uncategorized'
            ],
            [
                'category_code' => 'CA_02',
                'category_name' => 'Beverages'
            ],
            [
                'category_code' => 'CA_03',
                'category_name' => 'Bakery'
            ],
            [
                'category_code' => 'CA_04',
                'category_name' => 'Dairy & Eggs'
            ],
            [
                'category_code' => 'CA_05',
                'category_name' => 'Produce'
            ],
            [
                'category_code' => 'CA_06',
                'category_name' => 'Meat & Seafood'
            ],
            [
                'category_code' => 'CA_07',
                'category_name' => 'Frozen Foods'
            ],
            [
                'category_code' => 'CA_08',
                'category_name' => 'Canned Goods'
            ],
            [
                'category_code' => 'CA_09',
                'category_name' => 'Snacks'
            ],
            [
                'category_code' => 'CA_10',
                'category_name' => 'Condiments & Sauces'
            ],
            [
                'category_code' => 'CA_11',
                'category_name' => 'Grains, Pasta & Beans'
            ],
            [
                'category_code' => 'CA_12',
                'category_name' => 'Household'
            ],
            [
                'category_code' => 'CA_13',
                'category_name' => 'Personal Care'
            ],
            [
                'category_code' => 'CA_14',
                'category_name' => 'Baby Care'
            ],
            [
                'category_code' => 'CA_15',
                'category_name' => 'Pet Supplies'
            ],
            [
                'category_code' => 'CA_16',
                'category_name' => 'Health & Wellness'
            ],
            [
                'category_code' => 'CA_17',
                'category_name' => 'Office & School Supplies'
            ],
            [
                'category_code' => 'CA_18',
                'category_name' => 'Household Cleaning'
            ],
            [
                'category_code' => 'CA_19',
                'category_name' => 'International Foods'
            ],
            [
                'category_code' => 'CA_20',
                'category_name' => 'Ethnic Foods'
            ],
            [
                'category_code' => 'CA_21',
                'category_name' => 'Organic & Natural'
            ],
            [
                'category_code' => 'CA_22',
                'category_name' => 'Specialty Foods'
            ],
            [
                'category_code' => 'CA_23',
                'category_name' => 'Deli'
            ],
            [
                'category_code' => 'CA_24',
                'category_name' => 'Desserts & Sweets'
            ],
            [
                'category_code' => 'CA_25',
                'category_name' => 'Grilling & BBQ'
            ],
            [
                'category_code' => 'CA_26',
                'category_name' => 'Holiday & Seasonal'
            ],
            [
                'category_code' => 'CA_27',
                'category_name' => 'Medicine and First-aid'
            ]
        );

        foreach ($categories as $categoryData) {
            $category = new Category();
            $category->category_code = $categoryData['category_code'];
            $category->category_name = $categoryData['category_name'];
            $category->created_by = 1;
            $category->save();
        }

        Unit::create(
            [
                'name' => 'Piece',
                'short_name' => 'piece',
                'operator' => '*',
                'operation_value' => 1
            ],
            [
                'name' => 'Dozen',
                'short_name' => 'dozen',
                'operator' => '*',
                'operation_value' => 1
            ],
            [
                'name' => 'Package',
                'short_name' => 'package',
                'operator' => '*',
                'operation_value' => 1
            ],
            [
                'name' => 'Case',
                'short_name' => 'case',
                'operator' => '*',
                'operation_value' => 1
            ]
        );

//        Product::create([
//            'product_code' => 'PR_01',
//            'product_name' => Faker\Factory::create(),
//            'category_id' => 1,
//            'product_cost' => Str::random(2),
//            'product_price' => Str::random(2),
//            'unit_id' => 1,
//            'product_stock_alert' => 5,
//        ]);

        // Define categories and units
        $units = ['piece(s)', 'box', 'pack', 'dozen']; // Example unit IDs
        $barcodeSymbologies = ['PDF417', 'C39', 'C39+', 'C39E', 'C39E+', 'C93', 'S25', 'S25+', 'I25', 'I25+', 'C128', 'C128A', 'C128B', 'C128C'];


        foreach (range(1, 50) as $index) {
            $product = new Product();
            $product->category_id = $faker->numberBetween(1, 26);
            $product->product_name = $faker->word;
            $product->product_code = $faker->unique()->ean13;
            $product->product_barcode_symbology = $faker->randomElement($barcodeSymbologies);
            $product->product_quantity = $faker->numberBetween(1, 20);
            $product->product_cost = $faker->randomFloat(2, 80, 100);
            $product->product_price = $faker->randomFloat(2, 101, 120);
            $product->product_unit = $faker->randomElement($units);
            $product->product_stock_alert = $faker->randomNumber(1);
            $product->created_by = 1;
            $product->save();
        }
    }
}
