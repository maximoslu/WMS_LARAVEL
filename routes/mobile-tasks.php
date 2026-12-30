<?php

use App\Http\Controllers\Mobile\GuidedReceiptExecutionController;
use App\Http\Controllers\Mobile\PickingExecutionController;
use App\Http\Controllers\Mobile\PutawayConfirmationController;
use App\Http\Controllers\Mobile\TaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('tasks')->name('tasks.')->group(function (): void {
    Route::get('/', [TaskController::class, 'index'])->name('index');
    Route::get('/putaway', [TaskController::class, 'putawayIndex'])->name('putaway.index');
    Route::prefix('putaway/{task}')->where(['task' => '[1-9][0-9]{0,17}'])->name('putaway.')->group(function (): void {
        Route::get('/', [PutawayConfirmationController::class, 'show'])->name('show');
        Route::get('/operations/{key}', [PutawayConfirmationController::class, 'operation'])
            ->where('key', '[0-9a-f-]{36}')->name('operation');
        Route::post('/assignment', [PutawayConfirmationController::class, 'acquire'])
            ->middleware('throttle:30,1,mobile-putaway-command')->name('acquire');
        Route::post('/assignment/renew', [PutawayConfirmationController::class, 'renew'])->name('renew');
        Route::post('/actions', [PutawayConfirmationController::class, 'execute'])
            ->middleware('throttle:30,1,mobile-putaway-command')->name('execute');
    });
    Route::prefix('picking/{run}')->where(['run' => '[1-9][0-9]{0,17}'])->name('picking.')->group(function (): void {
        Route::get('/execution', [PickingExecutionController::class, 'show'])->name('execution');
        Route::get('/operations/{key}', [PickingExecutionController::class, 'operation'])
            ->where('key', '[0-9a-f-]{36}')->name('operation');
        Route::post('/assignment', [PickingExecutionController::class, 'acquire'])
            ->middleware('throttle:30,1,mobile-picking-command')->name('acquire');
        Route::post('/assignment/renew', [PickingExecutionController::class, 'renew'])->name('renew');
        Route::post('/actions', [PickingExecutionController::class, 'execute'])
            ->middleware('throttle:30,1,mobile-picking-command')->name('execute');
        Route::post('/shortages', [PickingExecutionController::class, 'recordShortage'])
            ->middleware('throttle:30,1,mobile-picking-command')->name('shortages.record');
        Route::get('/shortage-operations/{key}', [PickingExecutionController::class, 'shortageOperation'])
            ->where('key', '[0-9a-f-]{36}')->name('shortages.operation');
    });
    Route::prefix('{task}')->where(['task' => '[1-9][0-9]{0,17}'])->group(function (): void {
        Route::get('/receipt-execution', [GuidedReceiptExecutionController::class, 'show'])->name('receipt-execution');
        Route::post('/receipt-actions', [GuidedReceiptExecutionController::class, 'execute'])
            ->middleware('throttle:30,1,mobile-guided-receipt-command')->name('receipt-actions');
        Route::get('/receipt-operations/{key}', [GuidedReceiptExecutionController::class, 'operation'])
            ->where('key', '[0-9a-f-]{36}')->name('receipt-operation');
    });
    Route::get('/{task}', [TaskController::class, 'show'])->whereNumber('task')->name('show');
    Route::post('/{task}/assignment', [TaskController::class, 'acquire'])->whereNumber('task')->name('assignment.acquire');
    Route::post('/{task}/assignment/renew', [TaskController::class, 'renew'])->whereNumber('task')->name('assignment.renew');
    Route::get('/{task}/operations/{key}', [TaskController::class, 'operation'])->whereNumber('task')
        ->where('key', '[0-9a-f-]{36}')->name('operation');
});
