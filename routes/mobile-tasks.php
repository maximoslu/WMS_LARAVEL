<?php

use App\Http\Controllers\Mobile\TaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('tasks')->name('tasks.')->group(function (): void {
    Route::get('/', [TaskController::class, 'index'])->name('index');
    Route::get('/putaway', [TaskController::class, 'putawayIndex'])->name('putaway.index');
    Route::get('/{task}', [TaskController::class, 'show'])->whereNumber('task')->name('show');
    Route::post('/{task}/assignment', [TaskController::class, 'acquire'])->whereNumber('task')->name('assignment.acquire');
    Route::post('/{task}/assignment/renew', [TaskController::class, 'renew'])->whereNumber('task')->name('assignment.renew');
    Route::get('/{task}/operations/{key}', [TaskController::class, 'operation'])->whereNumber('task')
        ->where('key', '[0-9a-f-]{36}')->name('operation');
});
