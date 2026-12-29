<?php

use App\Http\Controllers\ClientExperienceContentController;
use App\Models\ClientExperiencePublication;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:manage,'.ClientExperiencePublication::class])
    ->prefix('gestion/experiencia-maximo/contenidos')->name('client-experience.content.')->group(function (): void {
        Route::get('/', [ClientExperienceContentController::class, 'index'])->name('index');
        Route::put('/', [ClientExperienceContentController::class, 'update'])->name('update');
        Route::put('/vista-previa', [ClientExperienceContentController::class, 'preview'])->name('preview');
    });
