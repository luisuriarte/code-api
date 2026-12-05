<?php

use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => 'origen-sso',
    'namespace' => 'Modules\OrigenSaludSso\Http\Controllers',
], function () {
    // Recepción del ticket SSO vía POST del navegador. Usa el grupo
    // "origensso.web" (sesión/cookies sin VerifyCsrfToken) porque el POST
    // proviene de otro origen y la autenticidad se valida S2S con HMAC.
    Route::post('/callback', 'SsoController@callback')
        ->middleware('origensso.web')
        ->name('origensaludsso.callback');

    Route::post('/logout', 'SsoController@logout')
        ->middleware('web')
        ->name('origensaludsso.logout');

    Route::group(['middleware' => ['web', 'origensso.auth']], function () {
        Route::get('/tickets', 'TicketController@index')->name('origensaludsso.tickets.index');
        Route::get('/tickets/create', 'TicketController@create')->name('origensaludsso.tickets.create');
        Route::post('/tickets/create', 'TicketController@store')->name('origensaludsso.tickets.store');
        Route::get('/tickets/{id}', 'TicketController@show')
            ->where('id', '[0-9]+')
            ->name('origensaludsso.tickets.show');
        Route::post('/tickets/{id}/reply', 'TicketController@reply')
            ->where('id', '[0-9]+')
            ->name('origensaludsso.tickets.reply');
    });
});
