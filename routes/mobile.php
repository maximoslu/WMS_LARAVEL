<?php

use App\Http\Controllers\Mobile\AdminPortalCaseReadingController;
use App\Http\Controllers\Mobile\AdminPortalCaseReplyController;
use App\Http\Controllers\Mobile\BlindInventoryCaptureController;
use App\Http\Controllers\Mobile\BlindInventoryStartController;
use App\Http\Controllers\Mobile\BookingApprovalController;
use App\Http\Controllers\Mobile\BookingOperationsController;
use App\Http\Controllers\Mobile\BookingPlanningController;
use App\Http\Controllers\Mobile\CountDiscrepancyApprovalController;
use App\Http\Controllers\Mobile\DispatchDepartureController;
use App\Http\Controllers\Mobile\DispatchLoadingController;
use App\Http\Controllers\Mobile\PackingConfirmationController;
use App\Http\Controllers\Mobile\PackingParcelController;
use App\Http\Controllers\Mobile\PackingParcelVoidController;
use App\Http\Controllers\Mobile\PackingReopenController;
use App\Http\Controllers\Mobile\PortalBookingCancellationController;
use App\Http\Controllers\Mobile\PortalBookingNoticeController;
use App\Http\Controllers\Mobile\PortalBookingSubmissionController;
use App\Http\Controllers\Mobile\PortalCaseNoticeController;
use App\Http\Controllers\Mobile\PortalCaseReadingController;
use App\Http\Controllers\Mobile\PortalCaseReplyController;
use App\Http\Controllers\Mobile\PortalDraftController;
use App\Http\Controllers\Mobile\PortalGeneralCaseOpeningController;
use App\Http\Controllers\Mobile\PortalIncidentCaseController;
use App\Http\Controllers\Mobile\PortalOrderCancellationController;
use App\Http\Controllers\Mobile\PortalReturnClosureController;
use App\Http\Controllers\Mobile\PortalReturnDecisionController;
use App\Http\Controllers\Mobile\PortalReturnDispositionController;
use App\Http\Controllers\Mobile\PortalReturnHeldReleaseController;
use App\Http\Controllers\Mobile\PortalReturnIntakeController;
use App\Http\Controllers\Mobile\PortalReturnReceivingController;
use App\Http\Controllers\Mobile\PortalReturnRequestController;
use App\Http\Controllers\Mobile\ReadController;
use App\Http\Controllers\Mobile\ReceiptQuarantineReleaseController;
use App\Http\Controllers\Mobile\ReturnEvidenceContentController;
use App\Http\Controllers\Mobile\ReturnReinspectionController;
use App\Http\Controllers\Mobile\SessionController;
use App\Http\Middleware\MobileBearer;
use App\Http\Middleware\MobileLabRequest;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile/v1')->name('mobile.')->middleware(MobileLabRequest::class)->group(function (): void {
    Route::get('/environment', [SessionController::class, 'environment'])->middleware('throttle:30,1,mobile-environment')->name('environment');

    Route::prefix('auth/sessions')->middleware('throttle:30,1,mobile-auth')->group(function (): void {
        Route::post('/', [SessionController::class, 'store'])->name('session.store');
        Route::post('/mfa', [SessionController::class, 'mfa'])->name('session.mfa');
        Route::post('/refresh', [SessionController::class, 'refresh'])->name('session.refresh');
        Route::delete('/current', [SessionController::class, 'destroy'])->name('session.destroy');
    });

    Route::middleware(['throttle:120,1,mobile-read', MobileBearer::class])->group(function (): void {
        require __DIR__.'/mobile-read.php';
        require __DIR__.'/mobile-tasks.php';

        Route::get('/returns/closure-queue', [PortalReturnClosureController::class, 'index'])->name('returns.closure.index');
        Route::get('/returns/{case}/closure-operations/{key}', [PortalReturnClosureController::class, 'operation'])
            ->whereUuid(['case', 'key'])->name('returns.closure.operation');

        Route::get('/returns/reintegration-queue', [PortalReturnDispositionController::class, 'index'])->name('returns.reintegration.index');
        Route::get('/returns/reintegration-locations', [PortalReturnDispositionController::class, 'locations'])->name('returns.reintegration.locations');
        Route::get('/returns/{case}/lines/{line}/reintegration-operations/{key}', [PortalReturnDispositionController::class, 'operation'])
            ->whereUuid(['case', 'key'])->where('line', '[1-9][0-9]{0,17}')->name('returns.reintegration.operation');
        Route::get('/returns/rejection-queue', [PortalReturnDispositionController::class, 'index'])
            ->defaults('disposition', 'reject')->name('returns.rejection.index');
        Route::get('/returns/{case}/lines/{line}/rejection-operations/{key}', [PortalReturnDispositionController::class, 'operation'])
            ->whereUuid(['case', 'key'])->where('line', '[1-9][0-9]{0,17}')->defaults('disposition', 'reject')->name('returns.rejection.operation');
        Route::get('/returns/release-hold-queue', [PortalReturnHeldReleaseController::class, 'index'])->name('returns.release-hold.index');
        Route::get('/returns/release-hold-locations', [PortalReturnHeldReleaseController::class, 'locations'])->name('returns.release-hold.locations');
        Route::get('/returns/{case}/lines/{line}/release-hold-operations/{key}', [PortalReturnHeldReleaseController::class, 'operation'])
            ->whereUuid(['case', 'key'])->where('line', '[1-9][0-9]{0,17}')->name('returns.release-hold.operation');
        Route::get('/returns/hold-queue', [PortalReturnDispositionController::class, 'index'])
            ->defaults('disposition', 'hold')->name('returns.hold.index');
        Route::get('/returns/hold-locations', [PortalReturnDispositionController::class, 'locations'])
            ->defaults('disposition', 'hold')->name('returns.hold.locations');
        Route::get('/returns/{case}/lines/{line}/hold-operations/{key}', [PortalReturnDispositionController::class, 'operation'])
            ->whereUuid(['case', 'key'])->where('line', '[1-9][0-9]{0,17}')->defaults('disposition', 'hold')->name('returns.hold.operation');

        Route::get('/portal/returns/{case}/decision-context', [PortalReturnDecisionController::class, 'context'])
            ->whereUuid('case')->name('portal.returns.decision.context');
        Route::get('/portal/returns/{case}/decision-operations/{key}', [PortalReturnDecisionController::class, 'operation'])
            ->whereUuid(['case', 'key'])->name('portal.returns.decision.operation');

        Route::get('/bookings/planning-queue', [BookingPlanningController::class, 'index'])->name('bookings.planning.index');
        Route::get('/bookings/planning-warehouses', [BookingPlanningController::class, 'warehouses'])->name('bookings.planning.warehouses');
        Route::get('/bookings/{bookingId}/planning-operations/{key}', [BookingPlanningController::class, 'operation'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->whereUuid('key')->name('bookings.planning.operation');
        Route::get('/bookings/{bookingId}/approval-context', [BookingApprovalController::class, 'context'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->name('bookings.approval.context');
        Route::get('/bookings/{bookingId}/approval-operations/{key}', [BookingApprovalController::class, 'operation'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->whereUuid('key')->name('bookings.approval.operation');
        Route::get('/bookings/{bookingId}/rejection-context', [BookingApprovalController::class, 'context'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->defaults('rejection', true)->name('bookings.rejection.context');
        Route::get('/bookings/{bookingId}/rejection-operations/{key}', [BookingApprovalController::class, 'operation'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->whereUuid('key')->defaults('rejection', true)->name('bookings.rejection.operation');
        Route::get('/bookings/operational-queue', [BookingOperationsController::class, 'index'])->name('bookings.operations.index');
        Route::get('/bookings/{bookingId}/operational-context', [BookingOperationsController::class, 'context'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->name('bookings.operations.context');
        Route::get('/bookings/{bookingId}/operational-transitions/{key}', [BookingOperationsController::class, 'operation'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->whereUuid('key')->name('bookings.operations.operation');
        Route::get('/portal/bookings/operations/{key}', [PortalBookingSubmissionController::class, 'operation'])
            ->whereUuid('key')->name('portal.bookings.submission.operation');
        Route::get('/portal/bookings/{bookingId}/cancellation-context', [PortalBookingCancellationController::class, 'context'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->name('portal.bookings.cancellation.context');
        Route::get('/portal/bookings/{bookingId}/cancellation-operations/{key}', [PortalBookingCancellationController::class, 'operation'])
            ->where('bookingId', '[1-9][0-9]{0,17}')->whereUuid('key')->name('portal.bookings.cancellation.operation');
        Route::get('/orders/{orderId}/cancellation-context', [PortalOrderCancellationController::class, 'context'])
            ->where('orderId', 'pedido-[1-9][0-9]{0,18}')->name('orders.cancellation.context');
        Route::get('/orders/{orderId}/cancellation-operations/{key}', [PortalOrderCancellationController::class, 'operation'])
            ->where('orderId', 'pedido-[1-9][0-9]{0,18}')->whereUuid('key')->name('orders.cancellation.operation');

        Route::get('/returns/authorization-queue', [PortalReturnIntakeController::class, 'index'])->name('returns.authorization.index');
        Route::get('/returns/{case}/authorization-operations/{key}', [PortalReturnIntakeController::class, 'operation'])
            ->whereUuid(['case', 'key'])->name('returns.authorization.operation');
        Route::get('/returns/decline-queue', [PortalReturnIntakeController::class, 'index'])
            ->defaults('action', 'decline')->name('returns.decline.index');
        Route::get('/returns/{case}/decline-operations/{key}', [PortalReturnIntakeController::class, 'operation'])
            ->whereUuid(['case', 'key'])->defaults('action', 'decline')->name('returns.decline.operation');
        Route::get('/returns/arrival-queue', [PortalReturnIntakeController::class, 'index'])
            ->defaults('action', 'arrive')->name('returns.arrival.index');
        Route::get('/returns/{case}/arrival-operations/{key}', [PortalReturnIntakeController::class, 'operation'])
            ->whereUuid(['case', 'key'])->defaults('action', 'arrive')->name('returns.arrival.operation');
        Route::get('/returns/receiving-queue', [PortalReturnReceivingController::class, 'index'])->name('returns.receiving.index');
        Route::get('/returns/{case}/lines/{line}/receiving-operations/{key}', [PortalReturnReceivingController::class, 'operation'])
            ->whereUuid(['case', 'key'])->where('line', '[1-9][0-9]{0,17}')->name('returns.receiving.operation');
        Route::get('/returns/held-inspection-queue', [ReturnReinspectionController::class, 'index'])->name('returns.reinspection.index');
        Route::get('/returns/{case}/lines/{line}/reinspection-operations/{key}', [ReturnReinspectionController::class, 'operation'])
            ->whereUuid(['case', 'key'])->where('line', '[1-9][0-9]{0,18}')->name('returns.reinspection.operation');
        Route::get('/returns/inspection-queue', [PortalReturnReceivingController::class, 'index'])
            ->defaults('inspection', true)->name('returns.inspection.index');
        Route::get('/returns/{case}/lines/{line}/inspection-operations/{key}', [PortalReturnReceivingController::class, 'operation'])
            ->whereUuid(['case', 'key'])->where('line', '[1-9][0-9]{0,17}')->defaults('inspection', true)->name('returns.inspection.operation');
        Route::get('/returns/{case}/lines/{line}/evidence-inspection-operations/{key}', [PortalReturnReceivingController::class, 'evidenceOperation'])
            ->whereUuid(['case', 'key'])->where('line', '[1-9][0-9]{0,17}')->name('returns.inspection.evidence.operation');
        Route::get('/returns/{case}/lines/{line}/evidence-content', ReturnEvidenceContentController::class)
            ->whereUuid('case')->where('line', '[1-9][0-9]{0,18}')->name('returns.evidence.content');

        Route::get('/auth/sessions', [SessionController::class, 'index'])->name('session.index');
        Route::delete('/auth/sessions/{mobileSession}', [SessionController::class, 'destroyOther'])
            ->where('mobileSession', '[1-9][0-9]{0,18}')->name('session.destroy-other');

        Route::get('/me', [ReadController::class, 'me'])->name('me');
        Route::get('/administration/incident-cases/{case}/reply-operations/{key}', [AdminPortalCaseReplyController::class, 'operation'])
            ->whereUuid(['case', 'key'])->name('administration.incident-cases.reply.operation');
        Route::get('/administration/incident-cases', [AdminPortalCaseReadingController::class, 'index'])
            ->name('administration.incident-cases.index');
        Route::get('/administration/incident-cases/{case}', [AdminPortalCaseReadingController::class, 'show'])
            ->whereUuid('case')->name('administration.incident-cases.show');
        Route::get('/portal/booking-notices', [PortalBookingNoticeController::class, 'index'])->name('portal.booking-notices.index');
        Route::get('/portal/incident-case-notices', [PortalCaseNoticeController::class, 'index'])->name('portal.incident-case-notices.index');
        Route::get('/portal/incident-cases', [PortalCaseReadingController::class, 'index'])->name('portal.incident-cases.index');
        Route::get('/portal/incident-cases/{case}', [PortalCaseReadingController::class, 'show'])
            ->whereUuid('case')->name('portal.incident-cases.show');
        Route::get('/portal/incident-cases/{case}/attachments', [PortalCaseReadingController::class, 'attachments'])
            ->whereUuid('case')->name('portal.incident-cases.attachments');
        Route::get('/portal/incident-cases/{case}/attachments/{attachment}/content', [PortalCaseReadingController::class, 'attachment'])
            ->whereUuid('case')->where('attachment', '[1-9][0-9]{0,18}')->name('portal.incident-cases.attachment-content');
        Route::get('/portal/incident-case-operations/{key}', [PortalIncidentCaseController::class, 'operation'])
            ->name('portal.incident-cases.operation');
        Route::get('/portal/incident-case-opening-operations/{key}', [PortalGeneralCaseOpeningController::class, 'operation'])
            ->whereUuid('key')->name('portal.incident-cases.open.operation');
        Route::get('/portal/incident-cases/{case}/reply-operations/{key}', [PortalCaseReplyController::class, 'operation'])
            ->whereUuid(['case', 'key'])->name('portal.incident-cases.reply.operation');
        Route::get('/portal/order-draft-operations/{key}', [PortalDraftController::class, 'operation'])
            ->name('portal.order-drafts.operation');
        Route::get('/portal/order-draft-edit-operations/{key}', [PortalDraftController::class, 'editOperation'])
            ->name('portal.order-drafts.edit.operation');
        Route::get('/portal/order-drafts/{draftId}/edit-state', [PortalDraftController::class, 'editState'])
            ->whereNumber('draftId')->name('portal.order-drafts.edit-state');
        Route::get('/portal/order-draft-submit-operations/{key}', [PortalDraftController::class, 'submitOperation'])
            ->name('portal.order-drafts.submit.operation');
        Route::get('/portal/order-drafts/{draftId}/submit-state', [PortalDraftController::class, 'submitState'])
            ->whereNumber('draftId')->name('portal.order-drafts.submit-state');
        Route::get('/portal/order-draft-options', [PortalDraftController::class, 'options'])
            ->name('portal.order-drafts.options');
        Route::get('/portal/order-drafts', [PortalDraftController::class, 'index'])->name('portal.order-drafts.index');
        Route::get('/portal/order-drafts/{draftId}', [PortalDraftController::class, 'show'])
            ->whereNumber('draftId')->name('portal.order-drafts.show');
        Route::get('/documents', [ReadController::class, 'documents'])->name('documents.index');
        Route::get('/documents/{documentId}/content', [ReadController::class, 'content'])
            ->where('documentId', '[A-Za-z0-9_-]{1,128}')->name('documents.content');
    });

    Route::post('/returns/{case}/authorize', [PortalReturnIntakeController::class, 'store'])
        ->whereUuid('case')->middleware(['throttle:30,1,mobile-return-authorization', MobileBearer::class])
        ->name('returns.authorization.store');
    Route::post('/returns/{case}/decline', [PortalReturnIntakeController::class, 'decline'])
        ->whereUuid('case')->middleware(['throttle:30,1,mobile-return-decline', MobileBearer::class])
        ->name('returns.decline.store');
    Route::post('/returns/{case}/arrive', [PortalReturnIntakeController::class, 'arrive'])
        ->whereUuid('case')->middleware(['throttle:30,1,mobile-return-arrival', MobileBearer::class])
        ->name('returns.arrival.store');
    Route::post('/returns/{case}/lines/{line}/receive', [PortalReturnReceivingController::class, 'store'])
        ->whereUuid('case')->where('line', '[1-9][0-9]{0,17}')
        ->middleware(['throttle:30,1,mobile-return-receiving', MobileBearer::class])->name('returns.receiving.store');
    Route::post('/returns/{case}/lines/{line}/inspect', [PortalReturnReceivingController::class, 'inspect'])
        ->whereUuid('case')->where('line', '[1-9][0-9]{0,17}')
        ->middleware(['throttle:30,1,mobile-return-inspection', MobileBearer::class])->name('returns.inspection.store');
    Route::post('/returns/{case}/lines/{line}/inspect-with-evidence', [PortalReturnReceivingController::class, 'inspectWithEvidence'])
        ->whereUuid('case')->where('line', '[1-9][0-9]{0,17}')
        ->middleware(['throttle:30,1,mobile-return-inspection-evidence', MobileBearer::class])->name('returns.inspection.evidence.store');
    Route::post('/returns/{case}/lines/{line}/reinspect-held', [ReturnReinspectionController::class, 'store'])
        ->whereUuid('case')->where('line', '[1-9][0-9]{0,18}')
        ->middleware(['throttle:30,1,mobile-return-reinspection', MobileBearer::class])->name('returns.reinspection.store');

    Route::post('/bookings/{bookingId}/plan', [BookingPlanningController::class, 'store'])
        ->where('bookingId', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1,mobile-booking-planning', MobileBearer::class])
        ->name('bookings.planning.store');
    Route::post('/bookings/{bookingId}/approve', [BookingApprovalController::class, 'store'])
        ->where('bookingId', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1,mobile-booking-approval', MobileBearer::class])
        ->name('bookings.approval.store');
    Route::post('/bookings/{bookingId}/reject', [BookingApprovalController::class, 'store'])
        ->where('bookingId', '[1-9][0-9]{0,17}')->defaults('rejection', true)
        ->middleware(['throttle:30,1,mobile-booking-rejection', MobileBearer::class])->name('bookings.rejection.store');
    Route::post('/bookings/{bookingId}/operational-transitions', [BookingOperationsController::class, 'store'])
        ->where('bookingId', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1,mobile-booking-operation', MobileBearer::class])
        ->name('bookings.operations.store');
    Route::post('/portal/bookings', [PortalBookingSubmissionController::class, 'store'])
        ->middleware(['throttle:30,1,mobile-portal-booking-submission', MobileBearer::class])
        ->name('portal.bookings.submission.store');
    Route::post('/portal/bookings/{bookingId}/cancel', [PortalBookingCancellationController::class, 'store'])
        ->where('bookingId', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1,mobile-portal-booking-cancellation', MobileBearer::class])
        ->name('portal.bookings.cancellation.store');
    Route::post('/orders/{orderId}/cancel', [PortalOrderCancellationController::class, 'store'])
        ->where('orderId', 'pedido-[1-9][0-9]{0,18}')->middleware(['throttle:12,1,mobile-portal-order-cancellation', MobileBearer::class])
        ->name('orders.cancellation.store');
    Route::post('/portal/returns/{case}/decision', [PortalReturnDecisionController::class, 'store'])
        ->whereUuid('case')->middleware(['throttle:30,1,mobile-portal-return-decision', MobileBearer::class])
        ->name('portal.returns.decision.store');
    Route::post('/returns/{case}/lines/{line}/reintegrate', [PortalReturnDispositionController::class, 'store'])
        ->whereUuid('case')->where('line', '[1-9][0-9]{0,17}')
        ->middleware(['throttle:30,1,mobile-return-reintegration', MobileBearer::class])->name('returns.reintegration.store');
    Route::post('/returns/{case}/lines/{line}/reject', [PortalReturnDispositionController::class, 'store'])
        ->whereUuid('case')->where('line', '[1-9][0-9]{0,17}')->defaults('disposition', 'reject')
        ->middleware(['throttle:30,1,mobile-return-rejection', MobileBearer::class])->name('returns.rejection.store');
    Route::post('/returns/{case}/lines/{line}/release-hold', [PortalReturnHeldReleaseController::class, 'store'])
        ->whereUuid('case')->where('line', '[1-9][0-9]{0,17}')
        ->middleware(['throttle:30,1,mobile-return-held-release', MobileBearer::class])->name('returns.release-hold.store');
    Route::post('/returns/{case}/lines/{line}/hold', [PortalReturnDispositionController::class, 'store'])
        ->whereUuid('case')->where('line', '[1-9][0-9]{0,17}')->defaults('disposition', 'hold')
        ->middleware(['throttle:30,1,mobile-return-hold', MobileBearer::class])->name('returns.hold.store');
    Route::post('/returns/{case}/close', [PortalReturnClosureController::class, 'store'])
        ->whereUuid('case')->middleware(['throttle:30,1,mobile-return-closure', MobileBearer::class])
        ->name('returns.closure.store');
    Route::post('/tasks/dispatch-loading/{manifest}/lookup', [DispatchLoadingController::class, 'lookup'])
        ->where('manifest', '[1-9][0-9]{0,17}')->middleware(['throttle:45,1,mobile-dispatch-loading-lookup', MobileBearer::class])
        ->name('dispatch-loading.lookup');
    Route::post('/dispatches/{dispatchId}/depart', [DispatchDepartureController::class, 'store'])
        ->where('dispatchId', '[1-9][0-9]{0,17}')->middleware(['throttle:12,1,mobile-dispatch-departure', MobileBearer::class])
        ->name('dispatches.departure.store');
    Route::post('/receipts/quarantines/{case}/release', [ReceiptQuarantineReleaseController::class, 'release'])
        ->where('case', '[1-9][0-9]{0,17}')->middleware(['throttle:12,1,mobile-receipt-quarantine-release', MobileBearer::class])
        ->name('receipts.quarantines.release.store');
    Route::post('/tasks/packing/{job}/reopen', [PackingReopenController::class, 'store'])
        ->where('job', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1,mobile-packing-reopen', MobileBearer::class])
        ->name('packing.reopen.store');
    Route::post('/tasks/packing/{job}/handoff', [PackingConfirmationController::class, 'handoff'])
        ->where('job', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1,mobile-packing-handoff', MobileBearer::class])
        ->name('packing.handoff.store');
    Route::post('/tasks/packing/{job}/confirm', [PackingConfirmationController::class, 'confirm'])
        ->where('job', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1,mobile-packing-confirm', MobileBearer::class])
        ->name('packing.confirmation.store');
    Route::post('/tasks/packing/{job}/parcels', [PackingParcelController::class, 'store'])
        ->where('job', '[1-9][0-9]{0,17}')->middleware(['throttle:30,1,mobile-packing-parcel', MobileBearer::class])
        ->name('packing.parcels.store');
    Route::post('/tasks/packing/{job}/parcels/{parcel}/void', [PackingParcelVoidController::class, 'store'])
        ->where(['job' => '[1-9][0-9]{0,17}', 'parcel' => '[1-9][0-9]{0,17}'])
        ->middleware(['throttle:30,1,mobile-packing-parcel-void', MobileBearer::class])->name('packing.parcels.void.store');
    Route::post('/inventory/count-discrepancies/{count}/lines/{line}/approve', [CountDiscrepancyApprovalController::class, 'approve'])
        ->where(['count' => '[1-9][0-9]{0,17}', 'line' => '[1-9][0-9]{0,17}'])
        ->middleware(['throttle:12,1,mobile-count-discrepancy-approval', MobileBearer::class])->name('inventory.count-discrepancies.approve');
    Route::post('/inventory/blind-counts/starts', [BlindInventoryStartController::class, 'store'])
        ->middleware(['throttle:12,1,mobile-blind-count-start', MobileBearer::class])->name('inventory.blind-counts.start.store');
    Route::post('/inventory/blind-counts/{count}/lines/{line}/readings', [BlindInventoryCaptureController::class, 'store'])
        ->where(['count' => '[1-9][0-9]{0,17}', 'line' => '[1-9][0-9]{0,17}'])
        ->middleware(['throttle:30,1,mobile-blind-capture', MobileBearer::class])->name('inventory.blind-counts.capture.store');
    Route::post('/shipments/{shipmentId}/return-requests', [PortalReturnRequestController::class, 'store'])
        ->where('shipmentId', 'expedicion-[1-9][0-9]{0,18}')
        ->middleware(['throttle:12,1,mobile-portal-return-requests', MobileBearer::class])->name('portal.return-requests.store');
    Route::post('/portal/booking-notices/{notice}/read', [PortalBookingNoticeController::class, 'markAsRead'])
        ->whereUuid('notice')->middleware(['throttle:30,1,mobile-portal-booking-notices', MobileBearer::class])->name('portal.booking-notices.read');
    Route::post('/portal/incident-case-notices/{notice}/read', [PortalCaseNoticeController::class, 'markAsRead'])
        ->whereUuid('notice')->middleware(['throttle:30,1,mobile-portal-case-notices', MobileBearer::class])->name('portal.incident-case-notices.read');
    Route::post('/portal/incident-cases', [PortalIncidentCaseController::class, 'store'])
        ->middleware(['throttle:12,1,mobile-portal-incident-cases', MobileBearer::class])
        ->name('portal.incident-cases.store');
    Route::post('/portal/incident-cases/open', [PortalGeneralCaseOpeningController::class, 'store'])
        ->middleware(['throttle:12,1,mobile-portal-general-cases', MobileBearer::class])
        ->name('portal.incident-cases.open.store');
    Route::post('/portal/incident-cases/{case}/reply', [PortalCaseReplyController::class, 'store'])
        ->whereUuid('case')->middleware(['throttle:20,1,mobile-portal-case-reply', MobileBearer::class])
        ->name('portal.incident-cases.reply.store');
    Route::post('/administration/incident-cases/{case}/reply', [AdminPortalCaseReplyController::class, 'store'])
        ->whereUuid('case')->middleware(['throttle:20,1,mobile-admin-portal-case-reply', MobileBearer::class])
        ->name('administration.incident-cases.reply.store');
    Route::post('/portal/order-drafts/{draftId}/edits', [PortalDraftController::class, 'edit'])
        ->whereNumber('draftId')->middleware(['throttle:30,1,mobile-portal-draft-edits', MobileBearer::class])
        ->name('portal.order-drafts.edit');
    Route::post('/portal/order-drafts/{draftId}/submissions', [PortalDraftController::class, 'submit'])
        ->whereNumber('draftId')->middleware(['throttle:30,1,mobile-portal-draft-submissions', MobileBearer::class])
        ->name('portal.order-drafts.submit');
    Route::post('/portal/order-drafts', [PortalDraftController::class, 'store'])
        ->middleware(['throttle:30,1,mobile-portal-drafts', MobileBearer::class])->name('portal.order-drafts.store');
});
