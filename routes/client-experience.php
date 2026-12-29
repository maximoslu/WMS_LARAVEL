<?php

use App\Http\Controllers\ClientExperienceController;
use Illuminate\Support\Facades\Route;

Route::prefix('experiencia')->name('experience.')->group(function (): void {
    Route::get('/', [ClientExperienceController::class, 'show'])->name('show');
    Route::put('/preferencias', [ClientExperienceController::class, 'preferences'])->middleware('throttle:15,1')->name('preferences');
    Route::put('/ocultar-reflexion', [ClientExperienceController::class, 'preferences'])->middleware('throttle:15,1')->name('hide-reflection');
    Route::post('/valorar', [ClientExperienceController::class, 'survey'])->middleware('throttle:5,1')->name('survey');
});
