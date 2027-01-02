<?php

use App\Http\Controllers\WarehouseOperatorController;
use App\Models\Role;
use Illuminate\Support\Facades\Route;

Route::middleware('minimum.role:'.Role::ADMINISTRACION)->prefix('operarios')->name('operators.')->group(function (): void {
    Route::get('/', [WarehouseOperatorController::class, 'index'])->name('index');
    Route::get('/crear', [WarehouseOperatorController::class, 'create'])->name('create');
    Route::post('/', [WarehouseOperatorController::class, 'store'])->name('store');
    Route::get('/{operator}/editar', [WarehouseOperatorController::class, 'edit'])->whereNumber('operator')->name('edit');
    Route::put('/{operator}', [WarehouseOperatorController::class, 'update'])->whereNumber('operator')->name('update');
    Route::patch('/{operator}/estado', [WarehouseOperatorController::class, 'status'])->whereNumber('operator')->name('status');
    Route::patch('/{operator}/contrasena', [WarehouseOperatorController::class, 'resetPassword'])->whereNumber('operator')->name('password');
});
