<?php

use App\Http\Controllers\ClientAcademyController;
use Illuminate\Support\Facades\Route;

Route::prefix('academia')->name('academy.')->controller(ClientAcademyController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/{module}', 'show')->where('module', '[a-z0-9-]{1,80}')->name('show');
    Route::get('/{module}/captura', 'capture')->where('module', '[a-z0-9-]{1,80}')->name('capture');
    Route::post('/{module}/evaluacion', 'assessment')->where('module', '[a-z0-9-]{1,80}')->middleware('throttle:30,1')->name('assessment');
    Route::post('/{module}/reto', 'challenge')->where('module', '[a-z0-9-]{1,80}')->middleware('throttle:30,1')->name('challenge');
    Route::post('/{module}/reiniciar', 'restart')->where('module', '[a-z0-9-]{1,80}')->middleware('throttle:30,1')->name('restart');
});
