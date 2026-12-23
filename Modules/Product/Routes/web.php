<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::group(['middleware' => 'auth'], function () {
    //Catalog import review
    Route::prefix('admin/products/import-review')->name('admin.products.import-review.')->group(function () {
        Route::get('/', 'CatalogImportReviewController@index')->name('index');
        Route::post('/commit', 'CatalogImportReviewController@commit')->name('commit');
        Route::post('/url', 'CatalogImportReviewController@scrape')->name('url');
        Route::post('/scrape', 'CatalogImportReviewController@scrape')->name('scrape');
        Route::post('/ignore', 'CatalogImportReviewController@ignore')->name('ignore');
    });
    //Print Barcode
    Route::get('/products/print-barcode', 'BarcodeController@printBarcode')->name('barcode.print');
    //Product
    Route::patch('/products/{product}/quick', 'ProductController@quickUpdate')->name('products.quick-update');
    Route::resource('products', 'ProductController');
    //Product Category
    Route::resource('product-categories', 'CategoriesController')->except('create', 'show');
});

