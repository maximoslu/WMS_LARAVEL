<?php

use App\Http\Controllers\Mobile\ReceiptConfirmationController;
use App\Http\Controllers\Mobile\StockRelocationConfirmationController;
use App\Http\Middleware\MobileBearer;
use App\Http\Middleware\MobileLabRequest;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile/v1')->name('mobile.')->middleware([MobileLabRequest::class, MobileBearer::class])
    ->group(function (): void {
        Route::get('/receipts/pending', [ReceiptConfirmationController::class, 'index'])
            ->middleware('throttle:60,1,mobile-logistics')->name('receipts.pending');
        Route::post('/receipts/{mobileReceipt}/confirmation', [ReceiptConfirmationController::class, 'confirm'])
            ->where('mobileReceipt', '[A-Za-z0-9_-]{1,128}')
            ->middleware('throttle:20,1,mobile-confirmation')->name('receipts.confirm');
        Route::get('/receipts/confirmation-history', [ReceiptConfirmationController::class, 'history'])
            ->middleware('throttle:60,1,mobile-logistics')->name('receipts.confirmation-history');
        Route::get('/operations/{idempotencyKey}', [ReceiptConfirmationController::class, 'operation'])
            ->where('idempotencyKey', '[A-Za-z0-9_-]{1,128}')
            ->middleware('throttle:60,1,mobile-logistics')->name('operations.show');
        Route::post('/stock/{stockId}/relocations', [StockRelocationConfirmationController::class, 'confirm'])
            ->whereNumber('stockId')->middleware('throttle:20,1,mobile-confirmation')->name('stock.relocations.confirm');
        Route::get('/stock/relocations/history', [StockRelocationConfirmationController::class, 'history'])
            ->middleware('throttle:60,1,mobile-logistics')->name('stock.relocations.history');
        Route::get('/stock/relocations/{key}', [StockRelocationConfirmationController::class, 'receipt'])
            ->where('key', '[0-9a-f-]{36}')->middleware('throttle:60,1,mobile-logistics')->name('stock.relocations.receipt');
    });
