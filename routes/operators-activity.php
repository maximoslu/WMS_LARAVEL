<?php

use App\Http\Controllers\OperatorActivityController;
use App\Models\Role;
use Illuminate\Support\Facades\Route;

Route::middleware('minimum.role:'.Role::ADMINISTRACION)
    ->prefix('operarios/actividad')->name('operators.activity.')->group(function (): void {
        Route::get('/', [OperatorActivityController::class, 'index'])->name('index');
        Route::get('/{source}/{id}', [OperatorActivityController::class, 'show'])
            ->whereIn('source', ['audit', 'movement'])->whereNumber('id')->name('show');
    });
