<?php

use App\Http\Controllers\Api\Sync\SyncCustomersController;
use App\Http\Controllers\Api\Sync\SyncProductsController;
use App\Http\Controllers\Api\Sync\SyncSalesController;
use App\Http\Controllers\Api\Sync\SyncSettingsController;
use App\Http\Controllers\Api\Sync\SyncUnitsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1/sync')
    ->middleware('auth:api')
    ->group(function () {
        Route::get('/products', SyncProductsController::class)->name('api.sync.products');
        Route::get('/units', SyncUnitsController::class)->name('api.sync.units');
        Route::get('/settings', SyncSettingsController::class)->name('api.sync.settings');
        Route::get('/customers', SyncCustomersController::class)->name('api.sync.customers');
        Route::post('/sales', [SyncSalesController::class, 'store'])->name('api.sync.sales.store');
    });
