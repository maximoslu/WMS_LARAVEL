<?php

use App\Http\Controllers\IntegrationApiController;
use App\Http\Middleware\AuthenticateIntegration;
use App\Http\Middleware\IntegrationLabEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware([IntegrationLabEnabled::class, 'throttle:120,1'])->group(function (): void {
    Route::get('/items', [IntegrationApiController::class, 'items'])->middleware(AuthenticateIntegration::class.':items.read');
    Route::get('/stock/{item}', [IntegrationApiController::class, 'stock'])->whereNumber('item')->middleware(AuthenticateIntegration::class.':stock.read');
    Route::get('/orders', [IntegrationApiController::class, 'orders'])->middleware(AuthenticateIntegration::class.':orders.read');
    Route::get('/orders/by-external/{external}', [IntegrationApiController::class, 'externalOrder'])
        ->where('external', '[A-Za-z0-9._-]{1,100}')->middleware(AuthenticateIntegration::class.':orders.read');
    Route::post('/orders', [IntegrationApiController::class, 'submit'])->middleware(AuthenticateIntegration::class.':orders.write');
    Route::get('/shipments', [IntegrationApiController::class, 'shipments'])->middleware(AuthenticateIntegration::class.':shipments.read');
    Route::post('/shipments/{dispatch}/lab-label', [IntegrationApiController::class, 'label'])
        ->whereNumber('dispatch')->middleware(AuthenticateIntegration::class.':transport.write');
    Route::get('/shipments/{dispatch}/lab-tracking', [IntegrationApiController::class, 'tracking'])
        ->whereNumber('dispatch')->middleware(AuthenticateIntegration::class.':transport.write');
    Route::get('/operations/{operation}', [IntegrationApiController::class, 'operation'])
        ->whereNumber('operation')->middleware(AuthenticateIntegration::class.':orders.write,transport.write,webhooks.read');
    Route::get('/lab-events', [IntegrationApiController::class, 'events'])->middleware(AuthenticateIntegration::class.':webhooks.read');
});
