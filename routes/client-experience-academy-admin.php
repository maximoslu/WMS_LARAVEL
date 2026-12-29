<?php

use App\Http\Controllers\ClientAcademyAdminController;
use App\Models\Role;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'minimum.role:'.Role::SUPERADMIN])->prefix('gestion/experiencia-clientes/academia')
    ->name('client-experience.admin.academy.')->controller(ClientAcademyAdminController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/{module}', 'edit')->where('module', '[a-z0-9-]{1,80}')->name('edit');
        Route::get('/{module}/captura', 'capture')->where('module', '[a-z0-9-]{1,80}')->name('capture');
        Route::put('/{module}', 'update')->where('module', '[a-z0-9-]{1,80}')->middleware('throttle:30,1')->name('update');
    });
