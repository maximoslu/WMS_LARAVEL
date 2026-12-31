<?php

use App\Http\Controllers\Mobile\BlindInventoryCaptureController;
use App\Http\Controllers\Mobile\BlindInventoryReaderController;
use App\Http\Controllers\Mobile\BlindInventoryStartController;
use App\Http\Controllers\Mobile\BookingAgendaController;
use App\Http\Controllers\Mobile\CountDiscrepanciesController;
use App\Http\Controllers\Mobile\CountDiscrepancyApprovalController;
use App\Http\Controllers\Mobile\DispatchDeliveryNoteController;
use App\Http\Controllers\Mobile\DispatchDepartureController;
use App\Http\Controllers\Mobile\DispatchLoadingController;
use App\Http\Controllers\Mobile\ExecutiveClientDirectoryController;
use App\Http\Controllers\Mobile\ExecutiveDailyOperationsController;
use App\Http\Controllers\Mobile\ExecutiveShiftBoardController;
use App\Http\Controllers\Mobile\ExecutiveShiftBoardProposalsController;
use App\Http\Controllers\Mobile\InboundAlertInboxController;
use App\Http\Controllers\Mobile\InboundAlertPreferenceController;
use App\Http\Controllers\Mobile\InventoryMovementHistoryController;
use App\Http\Controllers\Mobile\LocationCapacityController;
use App\Http\Controllers\Mobile\OperationsReadController;
use App\Http\Controllers\Mobile\PackingConfirmationController;
use App\Http\Controllers\Mobile\PackingParcelController;
use App\Http\Controllers\Mobile\PackingParcelVoidController;
use App\Http\Controllers\Mobile\PackingReaderController;
use App\Http\Controllers\Mobile\PackingReopenController;
use App\Http\Controllers\Mobile\PickingPlanningController;
use App\Http\Controllers\Mobile\PickingShortageReaderController;
use App\Http\Controllers\Mobile\PortalExperienceRecognitionController;
use App\Http\Controllers\Mobile\PortalReturnController;
use App\Http\Controllers\Mobile\PortalReturnRequestController;
use App\Http\Controllers\Mobile\ReceiptQuarantineReaderController;
use App\Http\Controllers\Mobile\ReceiptQuarantineReleaseController;
use App\Http\Controllers\Mobile\StockPlacementController;
use Illuminate\Support\Facades\Route;

Route::get('/portal/overview', [OperationsReadController::class, 'overview'])->name('portal.overview');
Route::get('/portal/returns', PortalReturnController::class)->name('portal.returns.index');
Route::get('/portal/returns/{publicId}', [PortalReturnController::class, 'show'])->whereUuid('publicId')->name('portal.returns.show');
Route::get('/portal/return-requests/operations/{key}', [PortalReturnRequestController::class, 'operation'])
    ->where('key', '[0-9a-f-]{36}')->name('portal.return-requests.receipt');
Route::get('/portal/experience', [OperationsReadController::class, 'experience'])->name('portal.experience');
Route::get('/portal/experience/recognition', PortalExperienceRecognitionController::class)->name('portal.experience.recognition');
Route::get('/stock', [OperationsReadController::class, 'stock'])->name('stock.index');
Route::get('/stock/{stockId}/placement', StockPlacementController::class)
    ->whereNumber('stockId')->name('stock.placement');
Route::get('/orders', [OperationsReadController::class, 'orders'])->name('orders.index');
Route::get('/orders/{orderId}', [OperationsReadController::class, 'orderDetail'])
    ->where('orderId', 'pedido-[1-9][0-9]{0,18}')->name('orders.show');
Route::get('/receipts', [OperationsReadController::class, 'receipts'])->name('receipts.index');
Route::get('/receipts/quarantines', ReceiptQuarantineReaderController::class)->name('receipts.quarantines.index');
Route::get('/receipts/quarantines/{case}/release-context', [ReceiptQuarantineReleaseController::class, 'context'])
    ->where('case', '[1-9][0-9]{0,17}')->name('receipts.quarantines.release.context');
Route::get('/receipts/quarantines/{case}/release-operations/{key}', [ReceiptQuarantineReleaseController::class, 'operation'])
    ->where('case', '[1-9][0-9]{0,17}')->whereUuid('key')->name('receipts.quarantines.release.operation');
Route::get('/receipts/{receiptId}', [OperationsReadController::class, 'receiptDetail'])
    ->where('receiptId', 'entrada-[1-9][0-9]{0,18}')->name('receipts.show');
Route::get('/shipments', [OperationsReadController::class, 'shipments'])->name('shipments.index');
Route::get('/shipments/delivery-note-context', [DispatchDeliveryNoteController::class, 'context'])->name('shipments.delivery-note.context');
Route::get('/shipments/{shipmentId}/delivery-note', [DispatchDeliveryNoteController::class, 'content'])
    ->where('shipmentId', 'expedicion-[1-9][0-9]{0,18}')->name('shipments.delivery-note.content');
Route::get('/shipments/{shipmentId}/return-options', [PortalReturnRequestController::class, 'options'])
    ->where('shipmentId', 'expedicion-[1-9][0-9]{0,18}')->name('portal.return-requests.options');
Route::get('/shipments/{shipmentId}', [OperationsReadController::class, 'shipmentDetail'])
    ->where('shipmentId', 'expedicion-[1-9][0-9]{0,18}')->name('shipments.show');
Route::get('/incidents', [OperationsReadController::class, 'incidents'])->name('incidents.index');
Route::get('/incidents/{incidentId}', [OperationsReadController::class, 'incidentDetail'])
    ->where('incidentId', 'entrada-[1-9][0-9]{0,18}')->name('incidents.show');
Route::get('/alerts', [OperationsReadController::class, 'alerts'])->name('alerts.index');
Route::get('/notifications', [InboundAlertInboxController::class, 'index'])->name('notifications.index');
Route::match(['get', 'post'], '/notifications/inbound/preferences', InboundAlertPreferenceController::class)
    ->name('notifications.inbound.preferences');
Route::get('/notifications/{notification}', [InboundAlertInboxController::class, 'show'])
    ->where('notification', '[A-Za-z0-9_-]{1,768}')->name('notifications.show');
Route::post('/notifications/{notification}/read', [InboundAlertInboxController::class, 'markRead'])
    ->where('notification', '[A-Za-z0-9_-]{1,768}')->name('notifications.read');
Route::get('/executive', [OperationsReadController::class, 'executive'])->name('executive.index');
Route::get('/executive/clients', ExecutiveClientDirectoryController::class)->name('executive.clients.index');
Route::get('/executive/shift-board/proposals', ExecutiveShiftBoardProposalsController::class)->name('executive.shift-board.proposals');
Route::get('/executive/daily-operations', ExecutiveDailyOperationsController::class)->name('executive.daily-operations');
Route::get('/executive/location-capacity', LocationCapacityController::class)->name('executive.location-capacity');
Route::get('/executive/shift-board', ExecutiveShiftBoardController::class)->name('executive.shift-board');
Route::get('/inventory/movements', InventoryMovementHistoryController::class)->name('inventory.movements.index');
Route::get('/inventory/count-discrepancies', [CountDiscrepanciesController::class, 'index'])->name('inventory.count-discrepancies.index');
Route::get('/inventory/count-discrepancies/pending', [CountDiscrepancyApprovalController::class, 'pending'])
    ->name('inventory.count-discrepancies.pending');
Route::get('/inventory/count-discrepancies/{count}/lines/{line}/approval-context', [CountDiscrepancyApprovalController::class, 'context'])
    ->where(['count' => '[1-9][0-9]{0,17}', 'line' => '[1-9][0-9]{0,17}'])->name('inventory.count-discrepancies.approval-context');
Route::get('/inventory/count-discrepancies/approval-operations/{key}', [CountDiscrepancyApprovalController::class, 'operation'])
    ->where('key', '[0-9a-f-]{36}')->name('inventory.count-discrepancies.approval-operation');
Route::get('/inventory/count-discrepancies/{count}', [CountDiscrepanciesController::class, 'show'])
    ->where('count', '[1-9][0-9]{0,17}')->name('inventory.count-discrepancies.show');
Route::get('/tasks/picking', PickingPlanningController::class)->name('tasks.picking');
Route::get('/tasks/picking/shortages/{reference}', PickingShortageReaderController::class)
    ->where('reference', 'PICK-SHORT-[1-9][0-9]{0,18}')->name('tasks.picking.shortages.show');
Route::get('/tasks/picking/{run}', [PickingPlanningController::class, 'show'])
    ->where('run', '[1-9][0-9]{0,17}')->name('tasks.picking.show');
Route::get('/inventory/blind-counts', [BlindInventoryReaderController::class, 'index'])->name('inventory.blind-counts.index');
Route::get('/inventory/blind-counts/start-options', [BlindInventoryStartController::class, 'options'])->name('inventory.blind-counts.start.options');
Route::get('/inventory/blind-counts/start-operations/{key}', [BlindInventoryStartController::class, 'operation'])
    ->where('key', '[0-9a-f-]{36}')->name('inventory.blind-counts.start.operation');
Route::get('/inventory/blind-counts/reading-operations/{key}', [BlindInventoryCaptureController::class, 'operation'])
    ->where('key', '[0-9a-f-]{36}')->name('inventory.blind-counts.capture.operation');
Route::get('/inventory/blind-counts/{count}/lines/{line}/reading-context', [BlindInventoryCaptureController::class, 'context'])
    ->where(['count' => '[1-9][0-9]{0,17}', 'line' => '[1-9][0-9]{0,17}'])->name('inventory.blind-counts.capture.context');
Route::get('/inventory/blind-counts/{count}', [BlindInventoryReaderController::class, 'show'])
    ->where('count', '[1-9][0-9]{0,17}')->name('inventory.blind-counts.show');
Route::get('/bookings', [BookingAgendaController::class, 'index'])->name('bookings.index');
Route::get('/bookings/{bookingId}', [BookingAgendaController::class, 'show'])->whereNumber('bookingId')->name('bookings.show');
Route::get('/tasks/dispatch-loading', [DispatchLoadingController::class, 'index'])->name('dispatch-loading.index');
Route::get('/tasks/dispatch-loading/{manifest}', [DispatchLoadingController::class, 'detail'])
    ->where('manifest', '[1-9][0-9]{0,17}')->name('dispatch-loading.detail');
Route::get('/dispatches/departure-queue', [DispatchDepartureController::class, 'index'])->name('dispatches.departure.queue');
Route::get('/dispatches/{dispatchId}/departure-context', [DispatchDepartureController::class, 'context'])
    ->where('dispatchId', '[1-9][0-9]{0,17}')->name('dispatches.departure.context');
Route::get('/dispatches/{dispatchId}/departure-operations/{key}', [DispatchDepartureController::class, 'operation'])
    ->where('dispatchId', '[1-9][0-9]{0,17}')->whereUuid('key')->name('dispatches.departure.operation');
Route::get('/tasks/packing', [PackingReaderController::class, 'index'])->name('packing.index');
Route::get('/tasks/packing/{job}/reopen-context', [PackingReopenController::class, 'context'])
    ->where('job', '[1-9][0-9]{0,17}')->name('packing.reopen.context');
Route::get('/tasks/packing/{job}/reopen-operations/{key}', [PackingReopenController::class, 'operation'])
    ->where('job', '[1-9][0-9]{0,17}')->whereUuid('key')->name('packing.reopen.operation');
Route::get('/tasks/packing/{job}/handoff-context', [PackingConfirmationController::class, 'handoffContext'])
    ->where('job', '[1-9][0-9]{0,17}')->name('packing.handoff.context');
Route::get('/tasks/packing/{job}/handoff-operations/{key}', [PackingConfirmationController::class, 'handoffOperation'])
    ->where('job', '[1-9][0-9]{0,17}')->whereUuid('key')->name('packing.handoff.operation');
Route::get('/tasks/packing/{job}/confirmation-context', [PackingConfirmationController::class, 'context'])
    ->where('job', '[1-9][0-9]{0,17}')->name('packing.confirmation.context');
Route::get('/tasks/packing/{job}/confirmation-operations/{key}', [PackingConfirmationController::class, 'operation'])
    ->where(['job' => '[1-9][0-9]{0,17}', 'key' => '[0-9a-f-]{36}'])->name('packing.confirmation.operation');
Route::get('/tasks/packing/{job}/parcel-context', [PackingParcelController::class, 'context'])
    ->where('job', '[1-9][0-9]{0,17}')->name('packing.parcels.context');
Route::get('/tasks/packing/{job}/parcel-corrections', [PackingParcelVoidController::class, 'index'])
    ->where('job', '[1-9][0-9]{0,17}')->name('packing.parcels.void.index');
Route::get('/tasks/packing/{job}/parcel-void-operations/{key}', [PackingParcelVoidController::class, 'operation'])
    ->where('job', '[1-9][0-9]{0,17}')->whereUuid('key')->name('packing.parcels.void.operation');
Route::get('/tasks/packing/{job}/audit', [PackingReaderController::class, 'audit'])
    ->where('job', '[1-9][0-9]{0,17}')->name('packing.audit');
Route::get('/tasks/packing/{job}/parcel-labels', [PackingReaderController::class, 'labels'])
    ->where('job', '[1-9][0-9]{0,17}')->name('packing.parcels.labels');
Route::get('/tasks/packing/{job}/parcel-labels/{parcel}/barcode', [PackingReaderController::class, 'barcode'])
    ->where(['job' => '[1-9][0-9]{0,17}', 'parcel' => '[1-9][0-9]{0,17}'])->name('packing.parcels.barcode');
Route::get('/tasks/packing/{job}/parcel-operations/{key}', [PackingParcelController::class, 'operation'])
    ->where(['job' => '[1-9][0-9]{0,17}', 'key' => '[0-9a-f-]{36}'])->name('packing.parcels.operation');
Route::get('/tasks/packing/{packingId}', [PackingReaderController::class, 'show'])->whereNumber('packingId')->name('packing.show');
