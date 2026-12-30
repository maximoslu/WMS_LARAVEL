<?php

use App\Http\Controllers\Mobile\ReceiptConfirmationController;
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
    });
