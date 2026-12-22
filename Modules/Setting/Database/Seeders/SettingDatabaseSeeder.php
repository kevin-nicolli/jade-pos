<?php

namespace Modules\Setting\Database\Seeders;

use Illuminate\Database\Seeder;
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
        $currency = Currency::create([
            'currency_name' => 'Philippine Peso',
            'code' => 'PHP',
            'symbol' => '₱',
            'thousand_separator' => ',',
            'decimal_separator' => '.',
        ]);

        Setting::create([
            'company_name' => 'Jade Store',
            'company_email' => 'store.cahrene@gmail.com',
            'company_phone' => '09707999941',
            'notification_email' => 'store.cahrene@gmail.com',
            'default_currency_id' => $currency->id,
            'default_currency_position' => 'prefix',
            'footer_text' => 'Jade Store © 2024',
            'company_address' => 'Laua-an, Antique, PH'
        ]);

        $units = [
            ['name' => 'piece(s)', 'short_name' => 'piece(s)', 'conversion_factor' => 1, 'allow_decimal' => false],
            ['name' => 'Piece', 'short_name' => 'pc', 'conversion_factor' => 1, 'allow_decimal' => false],
            ['name' => 'case', 'short_name' => 'case', 'conversion_factor' => 24, 'allow_decimal' => false],
            ['name' => 'box', 'short_name' => 'box', 'conversion_factor' => 1, 'allow_decimal' => false],
            ['name' => 'pack', 'short_name' => 'pack', 'conversion_factor' => 12, 'allow_decimal' => false],
            ['name' => 'dozen', 'short_name' => 'dozen', 'conversion_factor' => 12, 'allow_decimal' => false],
            ['name' => 'Kilogram', 'short_name' => 'kg', 'conversion_factor' => 1, 'allow_decimal' => true],
        ];

        foreach ($units as $u) {
            $unit = new Unit();
            $unit->name = $u['name'];
            $unit->short_name = $u['short_name'];
            $unit->conversion_factor = $u['conversion_factor'];
            $unit->allow_decimal = $u['allow_decimal'];
            $unit->is_active = true;
            $unit->created_by = 1;
            $unit->save();
        }
    }
}
