<?php

namespace App\Providers;

use App\Observers\BusinessCacheObserver;
use App\Services\Analytics\Insights\LaravelAiTextGenerator;
use App\Services\Analytics\Insights\TextGenerator;
use Illuminate\Database\Eloquent\Model;
use Modules\Adjustment\Entities\AdjustedProduct;
use Modules\Adjustment\Entities\Adjustment;
use Modules\Expense\Entities\Expense;
use Modules\People\Entities\Customer;
use Modules\Product\Entities\Product;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchaseDetail;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnDetail;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SaleDetails;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnDetail;
use Modules\SalesReturn\Entities\SaleReturnPayment;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Entities\Unit;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(TextGenerator::class, LaravelAiTextGenerator::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Model::preventLazyLoading(!app()->isProduction());

        // Apply the store timezone saved in Settings to all date and time output.
        try {
            $timezone = settings()->timezone;
            if (is_string($timezone) && $timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
                config(['app.timezone' => $timezone]);
                date_default_timezone_set($timezone);
            }
        } catch (\Throwable) {
            // The settings table may not exist yet during install or migrations.
        }

        JsonApiResource::configure('1.0');

        foreach ([
            Sale::class,
            SaleDetails::class,
            SalePayment::class,
            SaleReturn::class,
            SaleReturnDetail::class,
            SaleReturnPayment::class,
            Purchase::class,
            PurchaseDetail::class,
            PurchasePayment::class,
            PurchaseReturn::class,
            PurchaseReturnDetail::class,
            PurchaseReturnPayment::class,
            Expense::class,
            Adjustment::class,
            AdjustedProduct::class,
            \App\Models\StockMovement::class,
            Product::class,
            Setting::class,
            Unit::class,
            Customer::class,
        ] as $modelClass) {
            $modelClass::observe(BusinessCacheObserver::class);
        }

        // PHP on Windows can have no CA bundle configured. Use the bundled one
        // so outbound HTTPS calls, such as the AI provider, can verify TLS.
        $caBundle = storage_path('certs/cacert.pem');
        if (is_file($caBundle)
            && trim((string) ini_get('curl.cainfo')) === ''
            && trim((string) ini_get('openssl.cafile')) === '') {
            Http::globalOptions(['verify' => $caBundle]);
        }
    }
}
