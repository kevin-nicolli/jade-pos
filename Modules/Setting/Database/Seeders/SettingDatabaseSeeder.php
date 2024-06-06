<?php

namespace Modules\Setting\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Model;
use Modules\Currency\Entities\Currency;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\Unit;

class SettingDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Setting::create([
            'company_name' => 'Jade Store',
            'company_email' => 'store.cahrene@gmail.com',
            'company_phone' => '09707999941',
            'notification_email' => 'store.cahrene@gmail.com',
            'default_currency_id' => 1,
            'default_currency_position' => 'prefix',
            'footer_text' => 'Jade Store © 2024',
            'company_address' => 'Laua-an, Antique, PH'
        ]);

        $units = ['piece(s)', 'case', 'box', 'pack', 'dozen'];

        foreach ($units as $u) {
            $unit = new Unit();
            $unit->name = $u;
            $unit->short_name = $u;
            $unit->created_by = 1;
            $unit->save();
        }

        Currency::create([
            'currency_name' => 'Philippine Peso',
            'code' => 'PHP',
            'symbol' => '₱',
            'thousand_separator' => ',',
            'decimal_separator' => '.',
        ]);
    }
}
