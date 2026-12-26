<?php

use App\Http\Controllers\InboxController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('auth.login');
})->middleware('guest');

Route::get('/sw.js', function () {
    $path = public_path('build/sw.js');
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/javascript; charset=UTF-8',
        'Service-Worker-Allowed' => '/',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
});

Route::get('/manifest.webmanifest', function () {
    $path = public_path('build/manifest.webmanifest');
    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/manifest+json; charset=UTF-8',
        'Cache-Control' => 'no-cache',
    ]);
});

Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');

Auth::routes(['register' => false]);

Route::group(['middleware' => 'auth'], function () {
    Route::get('/home', 'HomeController@index')
        ->name('home');
    Route::get('/dashboard', 'DashboardController@index')
        ->name('dashboard');

    Route::get('/current-top-products/chart-data', 'DashboardController@currentTopProducts')
        ->name('current-top-products.chart');

    Route::get('/sales-purchases/chart-data', 'DashboardController@salesPurchasesChart')
        ->name('sales-purchases.chart');

    Route::get('/current-month/chart-data', 'DashboardController@currentMonthChart')
        ->name('current-month.chart');

    Route::get('/payment-flow/chart-data', 'DashboardController@paymentChart')
        ->name('payment-flow.chart');

    Route::get('/analytics/overview', 'AnalyticsController@overview')
        ->name('analytics.overview');

    Route::get('/analytics/kpis', 'AnalyticsController@kpis')
        ->name('analytics.kpis');

    Route::get('/analytics/timeseries', 'AnalyticsController@timeseries')
        ->name('analytics.timeseries');

    Route::get('/analytics/breakdown', 'AnalyticsController@breakdown')
        ->name('analytics.breakdown');

    Route::get('/analytics/payments', 'AnalyticsController@payments')
        ->name('analytics.payments');

    Route::get('/analytics/peak', 'AnalyticsController@peak')
        ->name('analytics.peak');

    Route::get('/analytics/products', 'AnalyticsController@products')
        ->name('analytics.products');

    Route::get('/analytics/exceptions', 'AnalyticsController@exceptions')
        ->name('analytics.exceptions');

    Route::get('/analytics/ai-summary', 'AnalyticsController@insights')
        ->name('analytics.insights');

    Route::post('/analytics/ai-summary', 'AnalyticsController@regenerateInsights')
        ->name('analytics.insights.regenerate');

    Route::post('/analytics/ask', 'AnalyticsController@ask')
        ->name('analytics.ask');

    Route::post('/analytics/pin', 'AnalyticsController@pin')
        ->name('analytics.pin');

    Route::delete('/analytics/pin', 'AnalyticsController@unpin')
        ->name('analytics.unpin');
});

