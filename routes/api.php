<?php

use App\Http\Controllers\IntegrationApiController;
use App\Http\Controllers\IntegrationBuyerController;
use App\Http\Controllers\IntegrationCatalogController;
use App\Http\Controllers\IntegrationShopController;
use App\Http\Middleware\AuthenticateIntegration;
use App\Http\Middleware\IntegrationLabEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware([IntegrationLabEnabled::class, 'throttle:120,1'])->group(function (): void {
    Route::get('/receipts', [IntegrationCatalogController::class, 'receipts'])->middleware(AuthenticateIntegration::class.':receipts.read');
    Route::post('/receipts', [IntegrationApiController::class, 'submitReceiptNotice'])->middleware(AuthenticateIntegration::class.':receipts.write');
    Route::get('/returns', [IntegrationCatalogController::class, 'returns'])->middleware(AuthenticateIntegration::class.':returns.read');
    Route::post('/returns', [IntegrationApiController::class, 'submitReturnRequest'])->middleware(AuthenticateIntegration::class.':returns.write');
    Route::get('/warehouses', [IntegrationApiController::class, 'warehouses'])->middleware(AuthenticateIntegration::class.':receipts.write,returns.write');
    Route::get('/shipments/{dispatch}/return-options', [IntegrationApiController::class, 'returnOptions'])
        ->whereNumber('dispatch')->middleware(AuthenticateIntegration::class.':returns.write');
    Route::get('/changes', [IntegrationCatalogController::class, 'changes'])->middleware(AuthenticateIntegration::class.':changes.read');
    Route::get('/connections', [IntegrationCatalogController::class, 'connections'])->middleware(AuthenticateIntegration::class.':connections.read');
    Route::prefix('shop')->middleware(AuthenticateIntegration::class.':shop.manage')->controller(IntegrationShopController::class)->group(function (): void {
        Route::get('/variants', 'variants');
        Route::put('/variants/{sku}', 'map')->where('sku', '[A-Za-z0-9._-]{1,100}');
        Route::post('/orders', 'order');
        Route::post('/orders/{external}/changes', 'change')->where('external', '[A-Za-z0-9._-]{1,100}');
        Route::post('/orders/{external}/cancel', 'cancel')->where('external', '[A-Za-z0-9._-]{1,100}');
    });
    Route::get('/items', [IntegrationApiController::class, 'items'])->middleware(AuthenticateIntegration::class.':items.read');
    Route::get('/stock/{item}', [IntegrationApiController::class, 'stock'])->whereNumber('item')->middleware(AuthenticateIntegration::class.':stock.read');
    Route::get('/orders', [IntegrationApiController::class, 'orders'])->middleware(AuthenticateIntegration::class.':orders.read');
    Route::get('/orders/by-external/{external}', [IntegrationApiController::class, 'externalOrder'])
        ->where('external', '[A-Za-z0-9._-]{1,100}')->middleware(AuthenticateIntegration::class.':orders.read');
    Route::post('/orders/by-external/{external}/buyer-access', [IntegrationBuyerController::class, 'issue'])
        ->where('external', '[A-Za-z0-9._-]{1,100}')->middleware(AuthenticateIntegration::class.':buyer.grants');
    Route::delete('/orders/by-external/{external}/buyer-access', [IntegrationBuyerController::class, 'revoke'])
        ->where('external', '[A-Za-z0-9._-]{1,100}')->middleware(AuthenticateIntegration::class.':buyer.grants');
    Route::prefix('buyer')->controller(IntegrationBuyerController::class)->group(function (): void {
        Route::get('/operation', 'show');
        Route::get('/return-requests', 'returns');
        Route::post('/return-requests', 'requestReturn');
    });

    Route::post('/orders', [IntegrationApiController::class, 'submit'])->middleware(AuthenticateIntegration::class.':orders.write');
    Route::get('/shipments', [IntegrationApiController::class, 'shipments'])->middleware(AuthenticateIntegration::class.':shipments.read');
    Route::post('/shipments/{dispatch}/lab-label', [IntegrationApiController::class, 'label'])
        ->whereNumber('dispatch')->middleware(AuthenticateIntegration::class.':transport.write');
    Route::post('/shipments/{dispatch}/lab-label/cancel', [IntegrationApiController::class, 'cancelLabel'])
        ->whereNumber('dispatch')->middleware(AuthenticateIntegration::class.':transport.write');
    Route::post('/shipments/{dispatch}/lab-return-label', [IntegrationApiController::class, 'returnLabel'])
        ->whereNumber('dispatch')->middleware(AuthenticateIntegration::class.':transport.write');
    Route::get('/shipments/{dispatch}/lab-tracking', [IntegrationApiController::class, 'tracking'])
        ->whereNumber('dispatch')->middleware(AuthenticateIntegration::class.':transport.write');
    Route::get('/operations/{operation}', [IntegrationApiController::class, 'operation'])
        ->whereNumber('operation')->middleware(AuthenticateIntegration::class.':orders.write,transport.write,webhooks.read,receipts.write,returns.write');
    Route::get('/lab-events', [IntegrationApiController::class, 'events'])->middleware(AuthenticateIntegration::class.':webhooks.read');
});

require __DIR__.'/mobile.php';
require __DIR__.'/mobile-logistics.php';
