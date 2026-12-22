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

Route::group(['middleware' => 'auth'], function () {

    //Mail Settings
    Route::patch('/settings/smtp', 'SettingController@updateSmtp')->name('settings.smtp.update');
    //General Settings
    Route::get('/settings', 'SettingController@index')->name('settings.index');
    Route::patch('/settings/info', 'SettingController@updateInfo')->name('settings.info.update');
    Route::patch('/settings/pos', 'SettingController@updatePOS')->name('settings.pos.update');
    Route::patch('/settings/ai', 'SettingController@updateAI')->name('settings.ai.update');
    Route::patch('/settings', 'SettingController@update')->name('settings.update');
    Route::post('/settings/system/clear-cache', 'SettingController@clearCache')->name('settings.system.clear-cache');
    Route::post('/settings/system/clear-views', 'SettingController@clearViews')->name('settings.system.clear-views');
    Route::post('/settings/system/storage-link', 'SettingController@createStorageLink')->name('settings.system.storage-link');
    Route::post('/settings/mail/test', 'SettingController@sendTestMail')->name('settings.mail.test');
    // Units
    Route::resource('units', 'UnitsController')->except('show');
});
