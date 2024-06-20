<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('auth.login');
})->middleware('guest');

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
});

