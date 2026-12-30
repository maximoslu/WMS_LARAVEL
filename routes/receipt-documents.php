<?php

use App\Http\Controllers\GoodsReceiptDraftDocumentController;
use App\Models\Role;
use Illuminate\Support\Facades\Route;

Route::get('/entradas/capturar', [GoodsReceiptDraftDocumentController::class, 'landing'])->name('goods-receipts.capture.landing');

Route::middleware(['auth', 'minimum.role:'.Role::ALMACEN])->controller(GoodsReceiptDraftDocumentController::class)->group(function (): void {
    Route::post('/entradas/capturar/comprobar', 'inspect')->middleware('throttle:15,1,receipt-capture-inspect')->name('goods-receipts.capture.inspect');
    Route::post('/entradas/capturar/enviar', 'receive')->middleware('throttle:10,1,receipt-capture-upload')->name('goods-receipts.capture.receive');

    Route::prefix('entradas/{goodsReceipt}/documentacion')->where(['goodsReceipt' => '[0-9]+'])->name('goods-receipts.')->group(function (): void {
        Route::get('/vista', 'preview')->name('documents.preview');
        Route::post('/', 'attach')->name('documents.attach');
        Route::delete('/', 'remove')->name('documents.remove');
        Route::post('/captura', 'start')->middleware('throttle:10,1,receipt-capture-start')->name('capture.start');
        Route::get('/captura/{capture}', 'status')->whereUlid('capture')->middleware('throttle:60,1,receipt-capture-poll')->name('capture.status');
        Route::delete('/captura/{capture}', 'revoke')->whereUlid('capture')->name('capture.revoke');
    });
});
