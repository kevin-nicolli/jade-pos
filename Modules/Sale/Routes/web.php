<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// POS shell is user-neutral and can be precached without a session.
// PosController enforces login/permission for normal requests.
Route::get('/app/pos', 'PosController@index')->name('app.pos.index');

Route::group(['middleware' => 'auth'], function () {

    //POS
    Route::get('/app/pos/session', 'PosController@session')->name('app.pos.session');
    Route::post('/app/pos', 'PosController@store')->name('app.pos.store');
    Route::post('/app/pos/hold', 'PosController@hold')->name('app.pos.hold');
    Route::get('/app/pos/held', 'PosController@held')->name('app.pos.held');
    Route::post('/app/pos/{id}/resume', 'PosController@resume')->name('app.pos.resume');
    Route::post('/app/pos/{id}/void', 'PosController@void')->name('app.pos.void');
    Route::get('/app/pos/shift/preview', 'PosShiftController@preview')->name('app.pos.shift.preview');
    Route::post('/app/pos/shift/x-reading', 'PosShiftController@xReading')->name('app.pos.shift.x-reading');
    Route::post('/app/pos/shift/close', 'PosShiftController@close')->name('app.pos.shift.close');

    //Generate PDF
    Route::get('/sales/pdf/{id}', function ($id) {
        $sale = \Modules\Sale\Entities\Sale::findOrFail($id);
        $customer = $sale->customer_id ? \Modules\People\Entities\Customer::findOrFail($sale->customer_id) : 0;

        return app(\App\Services\PdfDocumentService::class)->stream('sale::print', [
            'sale' => $sale,
            'customer' => $customer,
        ], 'sale-' . $sale->reference . '.pdf', 'a4');
    })->name('sales.pdf');

    Route::get('/sales/pos/pdf/{id}', function ($id) {
        $sale = \Modules\Sale\Entities\Sale::findOrFail($id);

        return app(\App\Services\PdfDocumentService::class)->stream('sale::print-pos', [
            'sale' => $sale,
        ], 'sale-' . $sale->reference . '.pdf', 'thermal', [
            'margin-top' => 8,
            'margin-bottom' => 8,
            'margin-left' => 5,
            'margin-right' => 5,
        ]);
    })->name('sales.pos.pdf');

    //Sales
    Route::get('/sales/{sale}/receipt', 'SaleController@receipt')->name('sales.receipt');
    Route::resource('sales', 'SaleController');

    //Payments
    Route::get('/sale-payments/{sale_id}', 'SalePaymentsController@index')->name('sale-payments.index');
    Route::get('/sale-payments/{sale_id}/create', 'SalePaymentsController@create')->name('sale-payments.create');
    Route::post('/sale-payments/store', 'SalePaymentsController@store')->name('sale-payments.store');
    Route::get('/sale-payments/{sale_id}/edit/{salePayment}', 'SalePaymentsController@edit')->name('sale-payments.edit');
    Route::patch('/sale-payments/update/{salePayment}', 'SalePaymentsController@update')->name('sale-payments.update');
    Route::delete('/sale-payments/destroy/{salePayment}', 'SalePaymentsController@destroy')->name('sale-payments.destroy');
});
