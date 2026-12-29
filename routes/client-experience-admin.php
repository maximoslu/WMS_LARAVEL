<?php

use App\Http\Controllers\ClientExperienceAdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('gestion/experiencia-maximo')->name('client-experience.admin.')->group(function (): void {
    Route::get('/', [ClientExperienceAdminController::class, 'index'])->name('index');
    Route::put('/reconocimiento', [ClientExperienceAdminController::class, 'update'])
        ->middleware('throttle:15,1')->name('update');
});
