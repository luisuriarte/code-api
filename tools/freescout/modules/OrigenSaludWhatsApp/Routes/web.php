<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas del módulo OrigenSaludWhatsApp
|--------------------------------------------------------------------------
|
| Los endpoints S2S usan el grupo "open" (sin sesión ni CSRF): la autenticidad
| se comprueba con HMAC sobre el cuerpo crudo. La pantalla administrativa usa
| "web" + auth + roles admin.
|
*/

Route::group([
    'prefix' => 'origen-whatsapp',
    'namespace' => 'Modules\OrigenSaludWhatsApp\Http\Controllers',
], function () {
    Route::post('/inbound', 'InboundController@inbound')
        ->middleware('open')
        ->name('origensaludwhatsapp.inbound');

    Route::post('/status', 'InboundController@status')
        ->middleware('open')
        ->name('origensaludwhatsapp.status');

    Route::get('/health', 'InboundController@health')
        ->middleware('open')
        ->name('origensaludwhatsapp.health');

    Route::group([
        'prefix' => 'admin',
        'middleware' => ['web', 'auth', 'roles'],
        'roles' => ['admin'],
    ], function () {
        Route::get('/', 'AdminController@index')
            ->name('origensaludwhatsapp.admin.index');

        Route::post('/save', 'AdminController@save')
            ->name('origensaludwhatsapp.admin.save');

        Route::post('/test', 'AdminController@test')
            ->name('origensaludwhatsapp.admin.test');

        Route::post('/clear-errors', 'AdminController@clearErrors')
            ->name('origensaludwhatsapp.admin.clear');
    });
});
