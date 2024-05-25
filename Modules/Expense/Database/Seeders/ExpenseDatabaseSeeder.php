<?php

namespace Modules\Expense\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Model;
use Modules\Expense\Entities\ExpenseCategory;

class ExpenseDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Model::unguard();

        // $this->call("OthersTableSeeder");

        $expenseCategories = ['Electricity', 'Rent', 'Water', 'Food', 'Transportation', 'Internet'];

        foreach ($expenseCategories as $e) {
            $expenseCategory = new ExpenseCategory();
            $expenseCategory->category_name = $e;
            $expenseCategory->category_description = $e;
            $expenseCategory->save();
        }
    }
}
