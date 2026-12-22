<?php

namespace App\Services\Pos;

use Illuminate\Support\Facades\Cache;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\Unit;

class SyncCacheService
{
    public const TTL = 300;

    public const PRODUCTS_KEY = 'pos.catalog.products';

    public const UNITS_KEY = 'pos.catalog.units';

    public const SETTINGS_KEY = 'pos.settings';

    public const CUSTOMERS_KEY = 'pos.customers';

    public function warm(): void
    {
        $this->warmProducts();
        $this->warmUnits();
        $this->warmSettings();
        $this->warmCustomers();
    }

    public function warmProducts(): void
    {
        Cache::remember(self::PRODUCTS_KEY, self::TTL, fn () => Product::withTrashed()
            ->without('media')
            ->orderBy('id')
            ->get()
            ->toArray());
    }

    public function warmUnits(): void
    {
        Cache::remember(self::UNITS_KEY, self::TTL, fn () => Unit::withTrashed()
            ->orderBy('id')
            ->get()
            ->toArray());
    }

    public function warmSettings(): void
    {
        Cache::remember(self::SETTINGS_KEY, self::TTL, fn () => Setting::with('currency')
            ->orderBy('id')
            ->get()
            ->toArray());
    }

    public function warmCustomers(): void
    {
        Cache::remember(self::CUSTOMERS_KEY, self::TTL, fn () => Customer::withTrashed()
            ->orderBy('id')
            ->get()
            ->toArray());
    }

    public function touch(): void
    {
        foreach ([self::PRODUCTS_KEY, self::UNITS_KEY, self::SETTINGS_KEY, self::CUSTOMERS_KEY] as $key) {
            if (Cache::has($key)) {
                Cache::touch($key, self::TTL);
            }
        }
    }

    public function refreshProducts(): void
    {
        Cache::forget(self::PRODUCTS_KEY);
        $this->warmProducts();
    }
}
