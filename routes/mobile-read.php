<?php

use App\Http\Controllers\Mobile\OperationsReadController;
use App\Http\Controllers\Mobile\StockPlacementController;
use Illuminate\Support\Facades\Route;

Route::get('/portal/overview', [OperationsReadController::class, 'overview'])->name('portal.overview');
Route::get('/portal/experience', [OperationsReadController::class, 'experience'])->name('portal.experience');
Route::get('/stock', [OperationsReadController::class, 'stock'])->name('stock.index');
Route::get('/stock/{stockId}/placement', StockPlacementController::class)
    ->whereNumber('stockId')->name('stock.placement');
Route::get('/orders', [OperationsReadController::class, 'orders'])->name('orders.index');
Route::get('/receipts', [OperationsReadController::class, 'receipts'])->name('receipts.index');
Route::get('/shipments', [OperationsReadController::class, 'shipments'])->name('shipments.index');
Route::get('/incidents', [OperationsReadController::class, 'incidents'])->name('incidents.index');
Route::get('/alerts', [OperationsReadController::class, 'alerts'])->name('alerts.index');
Route::get('/executive', [OperationsReadController::class, 'executive'])->name('executive.index');
