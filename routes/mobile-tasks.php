<?php

use App\Http\Controllers\Mobile\GuidedReceiptExecutionController;
use App\Http\Controllers\Mobile\PickingExecutionController;
use App\Http\Controllers\Mobile\PickingShortageReconciliationController;
use App\Http\Controllers\Mobile\PutawayConfirmationController;
use App\Http\Controllers\Mobile\ReceiptCheckCompletionController;
use App\Http\Controllers\Mobile\ReceiptCheckDocumentController;
use App\Http\Controllers\Mobile\ReceiptCheckIncidentController;
use App\Http\Controllers\Mobile\ReceiptCheckIncidentResolutionController;
use App\Http\Controllers\Mobile\ReceiptCheckReleaseController;
use App\Http\Controllers\Mobile\ReceiptCheckResumeController;
use App\Http\Controllers\Mobile\ReceiptTaskAssignmentController;
use App\Http\Controllers\Mobile\ReceiptTaskCreationController;
use App\Http\Controllers\Mobile\TaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('tasks')->name('tasks.')->group(function (): void {
    Route::get('/', [TaskController::class, 'index'])->name('index');
    Route::prefix('picking/shortages/{reference}')->where(['reference' => 'PICK-SHORT-[1-9][0-9]{0,18}'])
        ->name('picking.shortages.reconciliation.')->group(function (): void {
            Route::get('/reconciliation-context', [PickingShortageReconciliationController::class, 'context'])->name('context');
            Route::post('/reconcile', [PickingShortageReconciliationController::class, 'store'])
                ->middleware('throttle:30,1,mobile-picking-shortage-reconciliation')->name('store');
            Route::get('/reconciliation-operations/{key}', [PickingShortageReconciliationController::class, 'operation'])
                ->whereUuid('key')->name('operation');
            Route::get('/repeat-context', [PickingShortageReconciliationController::class, 'context'])
                ->defaults('repeat', true)->name('repeat.context');
            Route::post('/repeat', [PickingShortageReconciliationController::class, 'store'])
                ->defaults('repeat', true)->middleware('throttle:30,1,mobile-picking-shortage-repeat')->name('repeat.store');
            Route::get('/repeat-operations/{key}', [PickingShortageReconciliationController::class, 'operation'])
                ->defaults('repeat', true)->whereUuid('key')->name('repeat.operation');
        });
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
        Route::get('/multi-execution', [PickingExecutionController::class, 'show'])->defaults('multi', true)->name('multi.execution');
        Route::get('/multi-operations/{key}', [PickingExecutionController::class, 'operation'])->defaults('multi', true)
            ->where('key', '[0-9a-f-]{36}')->name('multi.operation');
        Route::post('/multi-assignment', [PickingExecutionController::class, 'acquire'])->defaults('multi', true)
            ->middleware('throttle:30,1,mobile-picking-command')->name('multi.acquire');
        Route::post('/multi-assignment/renew', [PickingExecutionController::class, 'renew'])->defaults('multi', true)->name('multi.renew');
        Route::post('/multi-actions', [PickingExecutionController::class, 'execute'])->defaults('multi', true)
            ->middleware('throttle:30,1,mobile-picking-command')->name('multi.execute');
        Route::post('/shortages', [PickingExecutionController::class, 'recordShortage'])
            ->middleware('throttle:30,1,mobile-picking-command')->name('shortages.record');
        Route::get('/shortage-operations/{key}', [PickingExecutionController::class, 'shortageOperation'])
            ->where('key', '[0-9a-f-]{36}')->name('shortages.operation');
        Route::get('/release-context', [PickingExecutionController::class, 'releaseContext'])->name('release.context');
        Route::post('/release', [PickingExecutionController::class, 'release'])
            ->middleware('throttle:30,1,mobile-picking-command')->name('release.store');
        Route::get('/release-operations/{key}', [PickingExecutionController::class, 'releaseOperation'])
            ->where('key', '[0-9a-f-]{36}')->name('release.operation');
    });
    Route::get('/receipt-check-options', [ReceiptTaskCreationController::class, 'options'])->name('receipt-creation.options');
    Route::post('/receipt-checks', [ReceiptTaskCreationController::class, 'store'])
        ->middleware('throttle:30,1,mobile-task-supervisor-creation')->name('receipt-creation.store');
    Route::get('/receipt-check-operations/{key}', [ReceiptTaskCreationController::class, 'operation'])
        ->whereUuid('key')->name('receipt-creation.operation');
    Route::prefix('{task}')->where(['task' => '[1-9][0-9]{0,17}'])->group(function (): void {
        Route::get('/receipt-check-context', [ReceiptCheckCompletionController::class, 'show'])->name('receipt-check-completion.context');
        Route::get('/receipt-check-document', ReceiptCheckDocumentController::class)->name('receipt-check-document.content');
        Route::get('/receipt-check-history', [TaskController::class, 'receiptCheckHistory'])->name('receipt-check-history');
        Route::post('/complete-receipt-check', [ReceiptCheckCompletionController::class, 'store'])
            ->middleware('throttle:30,1,mobile-receipt-check-completion')->name('receipt-check-completion.store');
        Route::get('/receipt-check-completion-operations/{key}', [ReceiptCheckCompletionController::class, 'operation'])
            ->whereUuid('key')->name('receipt-check-completion.operation');
        Route::get('/receipt-check-release-context', [ReceiptCheckReleaseController::class, 'show'])->name('receipt-check-release.context');
        Route::post('/release-receipt-check', [ReceiptCheckReleaseController::class, 'store'])
            ->middleware('throttle:30,1,mobile-receipt-check-release')->name('receipt-check-release.store');
        Route::get('/receipt-check-release-operations/{key}', [ReceiptCheckReleaseController::class, 'operation'])
            ->whereUuid('key')->name('receipt-check-release.operation');
        Route::get('/receipt-check-incident-context', [ReceiptCheckIncidentController::class, 'show'])->name('receipt-check-incident.context');
        Route::post('/report-receipt-check-incident', [ReceiptCheckIncidentController::class, 'store'])
            ->middleware('throttle:30,1,mobile-receipt-check-incident')->name('receipt-check-incident.store');
        Route::get('/receipt-check-incident-operations/{key}', [ReceiptCheckIncidentController::class, 'operation'])
            ->whereUuid('key')->name('receipt-check-incident.operation');
        Route::get('/receipt-check-incident-resolution-context', [ReceiptCheckIncidentResolutionController::class, 'show'])
            ->name('receipt-check-incident-resolution.context');
        Route::post('/resolve-receipt-check-incident', [ReceiptCheckIncidentResolutionController::class, 'store'])
            ->middleware('throttle:30,1,mobile-receipt-check-incident-resolution')->name('receipt-check-incident-resolution.store');
        Route::get('/receipt-check-incident-resolution-operations/{key}', [ReceiptCheckIncidentResolutionController::class, 'operation'])
            ->whereUuid('key')->name('receipt-check-incident-resolution.operation');
        Route::get('/receipt-check-resume-context', [ReceiptCheckResumeController::class, 'show'])->name('receipt-check-resume.context');
        Route::post('/resume-receipt-check', [ReceiptCheckResumeController::class, 'store'])
            ->middleware('throttle:30,1,mobile-receipt-check-resume')->name('receipt-check-resume.store');
        Route::get('/receipt-check-resume-operations/{key}', [ReceiptCheckResumeController::class, 'operation'])
            ->whereUuid('key')->name('receipt-check-resume.operation');
        Route::get('/receipt-execution', [GuidedReceiptExecutionController::class, 'show'])->name('receipt-execution');
        Route::post('/receipt-actions', [GuidedReceiptExecutionController::class, 'execute'])
            ->middleware('throttle:30,1,mobile-guided-receipt-command')->name('receipt-actions');
        Route::get('/receipt-operations/{key}', [GuidedReceiptExecutionController::class, 'operation'])
            ->where('key', '[0-9a-f-]{36}')->name('receipt-operation');
        Route::get('/receipt-pallet-execution', [GuidedReceiptExecutionController::class, 'show'])
            ->defaults('pallets', true)->name('receipt-pallet-execution');
        Route::post('/receipt-pallet-actions', [GuidedReceiptExecutionController::class, 'execute'])->defaults('pallets', true)
            ->middleware('throttle:30,1,mobile-guided-receipt-command')->name('receipt-pallet-actions');
        Route::get('/receipt-pallet-operations/{key}', [GuidedReceiptExecutionController::class, 'operation'])->defaults('pallets', true)
            ->where('key', '[0-9a-f-]{36}')->name('receipt-pallet-operation');
    });
    Route::prefix('{task}')->where(['task' => '[1-9][0-9]{0,17}'])->group(function (): void {
        Route::get('/supervisor-assignment', [ReceiptTaskAssignmentController::class, 'context'])->name('supervisor-assignment.context');
        Route::post('/supervisor-assignment', [ReceiptTaskAssignmentController::class, 'store'])
            ->middleware('throttle:30,1,mobile-task-supervisor-assignment')->name('supervisor-assignment.store');
        Route::get('/supervisor-assignment-operations/{key}', [ReceiptTaskAssignmentController::class, 'operation'])
            ->whereUuid('key')->name('supervisor-assignment.operation');
        Route::get('/supervisor-reassignment', [ReceiptTaskAssignmentController::class, 'reassignmentContext'])
            ->name('supervisor-reassignment.context');
        Route::post('/supervisor-reassignment', [ReceiptTaskAssignmentController::class, 'reassign'])
            ->middleware('throttle:30,1,mobile-task-supervisor-reassignment')->name('supervisor-reassignment.store');
        Route::get('/supervisor-reassignment-operations/{key}', [ReceiptTaskAssignmentController::class, 'reassignmentOperation'])
            ->whereUuid('key')->name('supervisor-reassignment.operation');
    });
    Route::get('/{task}', [TaskController::class, 'show'])->whereNumber('task')->name('show');
    Route::post('/{task}/assignment', [TaskController::class, 'acquire'])->whereNumber('task')->name('assignment.acquire');
    Route::post('/{task}/assignment/renew', [TaskController::class, 'renew'])->whereNumber('task')->name('assignment.renew');
    Route::get('/{task}/operations/{key}', [TaskController::class, 'operation'])->whereNumber('task')
        ->where('key', '[0-9a-f-]{36}')->name('operation');
});
