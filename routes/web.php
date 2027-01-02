<?php

use App\Http\Controllers\AcademyController;
use App\Http\Controllers\AccessRequestController;
use App\Http\Controllers\AjaxSearchController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\AccountTwoFactorController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\OperatorPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BuyerPortalController;
use App\Http\Controllers\CapacityPlanningController;
use App\Http\Controllers\CarrierDeliveryController;
use App\Http\Controllers\ClientBillingController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientGoodsReceiptDocumentController;
use App\Http\Controllers\ClientPortalActivityController;
use App\Http\Controllers\ClientPortalCommunicationsController;
use App\Http\Controllers\ClientPortalInboundController;
use App\Http\Controllers\ClientPortalIntegrationsController;
use App\Http\Controllers\ClientPortalOrderImportController;
use App\Http\Controllers\ClientPortalRecipientController;
use App\Http\Controllers\ClientPortalReturnsController;
use App\Http\Controllers\DailyOperationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecaController;
use App\Http\Controllers\DecaDriverController;
use App\Http\Controllers\DeliveryNoteArchiveController;
use App\Http\Controllers\DeliveryNoteManagementController;
use App\Http\Controllers\DispatchManifestController;
use App\Http\Controllers\DispatchSimulationController;
use App\Http\Controllers\ExecutedServiceReportController;
use App\Http\Controllers\ExecutiveDashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\GoodsDispatchController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\GoogleCalendarOAuthController;
use App\Http\Controllers\GuidedPickingController;
use App\Http\Controllers\InboundNoticeAlertController;
use App\Http\Controllers\InboundNoticeController;
use App\Http\Controllers\IntegrationAdminController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LocationCapacityController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\LocationRecommendationController;
use App\Http\Controllers\LogisticsBillingController;
use App\Http\Controllers\LogisticsPreparationController;
use App\Http\Controllers\MerchandiseRequestController;
use App\Http\Controllers\MerchandiseRequestForecastController;
use App\Http\Controllers\MerchandiseRequestSelectionController;
use App\Http\Controllers\ModulePlaceholderController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfficeOrderImportController;
use App\Http\Controllers\OperationalTaskController;
use App\Http\Controllers\OrderProcessController;
use App\Http\Controllers\PackingController;
use App\Http\Controllers\Pda\PdaDispatchLoadingController;
use App\Http\Controllers\Pda\PdaIdentityController;
use App\Http\Controllers\Pda\PdaTaskController;
use App\Http\Controllers\PdaInventoryCountController;
use App\Http\Controllers\PdaPickingReplenishmentController;
use App\Http\Controllers\PickingExceptionsController;
use App\Http\Controllers\PickingReplenishmentController;
use App\Http\Controllers\PilotRetirementController;
use App\Http\Controllers\PortalCaseController;
use App\Http\Controllers\PortalReportController;
use App\Http\Controllers\PortalTeamController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PutawayPilotController;
use App\Http\Controllers\ReceiptQuarantineController;
use App\Http\Controllers\ReturnCaseController;
use App\Http\Controllers\ShiftBoardController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockImportController;
use App\Http\Controllers\StockInventoryController;
use App\Http\Controllers\StockInventoryCountController;
use App\Http\Controllers\StockRelocationController;
use App\Http\Controllers\StockReservationController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TiAutoGoodsReceiptExcelImportController;
use App\Http\Controllers\TiAutoWordDispatchImportController;
use App\Http\Controllers\Traceability\ActivityHeartbeatController;
use App\Http\Controllers\Traceability\BusinessAuditLogController;
use App\Http\Controllers\Traceability\ClientInventoryAnalyticsController;
use App\Http\Controllers\Traceability\InventoryMovementController;
use App\Http\Controllers\Traceability\LogisticUnitController;
use App\Http\Controllers\Traceability\LotTraceabilityController;
use App\Http\Controllers\Traceability\StockAlertController;
use App\Http\Controllers\Traceability\TraceabilityDashboardController;
use App\Http\Controllers\Traceability\TraceabilityReportController;
use App\Http\Controllers\Traceability\UserActivityController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingSetupController;
use App\Http\Controllers\TransportVehicleController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseDesignerController;
use App\Http\Controllers\WarehouseVisualController;
use App\Http\Middleware\EnsureBuyerPortalAvailable;
use App\Http\Middleware\EnsureClientExperienceAccess;
use App\Http\Middleware\EnsureClientPortalAccess;
use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Http\Middleware\EnsureDecaDriverAccess;
use App\Http\Middleware\IntegrationLabEnabled;
use App\Http\Middleware\RecordClientExperienceOperation;
use App\Http\Middleware\TrackUserActivity;
use App\Http\Middleware\TrainingLabEnabled;
use App\Models\Role;
use App\Services\Integrations\ClientIntegrationCatalog;
use App\Services\Stock\GuidedPicking;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::prefix('gestion/integraciones')->name('integration-admin.')
    ->middleware([IntegrationLabEnabled::class, 'auth', 'minimum.role:'.Role::ADMINISTRACION])
    ->controller(IntegrationAdminController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/solicitudes-comprador/vincular', 'linkBuyerReturn')->name('buyer-return.link');
        Route::post('/conexiones', 'store')->name('store');
        Route::post('/conexiones/{connection}/revocar', 'revoke')->whereNumber('connection')->name('revoke');
        Route::post('/operaciones/{operation}/reintentar', 'retry')->whereNumber('operation')->name('retry');
    });

Route::prefix('formacion')->name('training.')
    ->middleware([TrainingLabEnabled::class, 'auth'])->group(function (): void {
        Route::get('/', [TrainingController::class, 'index'])->name('index');
        Route::get('/asistente', [TrainingSetupController::class, 'edit'])->name('setup');
        Route::post('/asistente', [TrainingSetupController::class, 'store'])->name('setup.store');
        Route::get('/{workspace}/supervision', [TrainingController::class, 'supervise'])
            ->whereNumber('workspace')->name('supervise');
        Route::post('/{workspace}/objetivos', [TrainingController::class, 'goal'])
            ->whereNumber('workspace')->name('goal');
        Route::post('/{workspace}/previsualizar', [TrainingSetupController::class, 'preview'])
            ->whereNumber('workspace')->middleware('throttle:10,1')->name('preview');
        Route::post('/{workspace}/importar', [TrainingSetupController::class, 'apply'])
            ->whereNumber('workspace')->name('apply');
        Route::get('/{workspace}/practicas/{lesson}', [TrainingController::class, 'lesson'])
            ->whereNumber('workspace')->name('lesson');
        Route::post('/{workspace}/practicas/{lesson}', [TrainingController::class, 'respond'])
            ->whereNumber('workspace')->middleware('throttle:30,1')->name('respond');
        Route::post('/{workspace}/practicas/{lesson}/reiniciar', [TrainingController::class, 'restart'])
            ->whereNumber('workspace')->middleware('throttle:30,1')->name('restart');
    });

Route::get('/', function () {
    return redirect()->route(Auth::check() ? 'dashboard' : 'login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/login/verificacion', [AccountTwoFactorController::class, 'challenge'])->name('login.two-factor');
    Route::post('/login/verificacion', [AccountTwoFactorController::class, 'verify'])->middleware('throttle:6,1')->name('login.two-factor.verify');
    Route::middleware(EnsureClientPortalSelfService::class)->group(function (): void {
        Route::get('/equipo/invitacion/{token}', [PortalTeamController::class, 'invitation'])->where('token', '[A-Za-z0-9]{64}')->name('portal-invitation.show');
        Route::post('/equipo/invitacion/{token}', [PortalTeamController::class, 'accept'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:6,1')->name('portal-invitation.accept');
    });

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');

    Route::get('/solicitar-acceso', [AccessRequestController::class, 'create'])->name('access-requests.create');
    Route::post('/solicitar-acceso', [AccessRequestController::class, 'store'])->name('access-requests.store');
});

Route::middleware([EnsureBuyerPortalAvailable::class, 'guest'])->prefix('mi-compra')->name('buyer-portal.')->group(function (): void {
    Route::get('/', [BuyerPortalController::class, 'access'])->name('access');
    Route::post('/acceso', [BuyerPortalController::class, 'authenticate'])->middleware('throttle:6,1')->name('authenticate');
    Route::get('/operacion', [BuyerPortalController::class, 'operation'])->name('operation');
    Route::post('/devoluciones', [BuyerPortalController::class, 'requestReturn'])->middleware('throttle:10,1')->name('returns.store');
    Route::post('/salir', [BuyerPortalController::class, 'logout'])->name('logout');
});

Route::get('/documentos/entradas/{goodsReceipt}/descargar', [ClientGoodsReceiptDocumentController::class, 'downloadSigned'])
    ->middleware('signed')
    ->name('client-goods-receipts.signed-download');

Route::get('/documentos/deca/{token}.pdf', [DecaController::class, 'publicDownload'])
    ->where('token', '[a-f0-9]{64}')
    ->name('deca.public-download');

Route::prefix('deca-choferes')->name('driver.')->group(function (): void {
    Route::get('/', [DecaDriverController::class, 'login'])->name('login');
    Route::post('/', [DecaDriverController::class, 'authenticate'])->middleware('throttle:5,1')->name('authenticate');
    Route::middleware(EnsureDecaDriverAccess::class)->group(function (): void {
        Route::view('/guia-formacion', 'training.driver')
            ->middleware(TrainingLabEnabled::class)->name('training-guide');
        Route::post('/salir', [DecaDriverController::class, 'logout'])->name('logout');
        Route::get('/rapido', [DecaDriverController::class, 'index'])->name('quick');
        Route::get('/rapido/{template}', [DecaDriverController::class, 'create'])->name('create');
        Route::post('/rapido/{template}', [DecaDriverController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/documentos/{decaDocument}', [DecaDriverController::class, 'show'])->name('show');
    });
});
Route::middleware(['auth', 'minimum.role:'.Role::ADMINISTRACION])->group(function (): void {
    Route::get('/deca/acceso-choferes', [DecaDriverController::class, 'settings'])->name('deca.driver.settings');
    Route::post('/deca/acceso-choferes', [DecaDriverController::class, 'saveSettings'])->middleware('throttle:5,1')->name('deca.driver.save');
});

Route::post('/gestion/expediciones/{goodsDispatch}/proceso', [OrderProcessController::class, 'check'])
    ->whereNumber('goodsDispatch')->middleware(['auth', 'minimum.role:'.Role::ALMACEN])->name('dispatches.process.check');

Route::prefix('terminal-pda')->name('pda.')->group(function (): void {
    Route::get('/', [PdaTaskController::class, 'page'])->name('terminal');
    Route::get('/academia', [AcademyController::class, 'terminal'])->name('academy');
    Route::get('/academia/{guide}/captura', [AcademyController::class, 'terminalImage'])->name('academy.image');
    Route::prefix('carga')->name('dispatch-loading.')->group(function (): void {
        Route::get('/', [PdaDispatchLoadingController::class, 'index'])->name('index');
        Route::get('/{manifest}', [PdaDispatchLoadingController::class, 'show'])->whereNumber('manifest')->name('show');
        Route::post('/{manifest}/lectura', [PdaDispatchLoadingController::class, 'scan'])->whereNumber('manifest')->name('scan');
        Route::post('/{manifest}/firma', [PdaDispatchLoadingController::class, 'sign'])->whereNumber('manifest')->name('sign');
    });
    Route::post('/entrar', [PdaIdentityController::class, 'login'])->name('login');
    Route::post('/salir', [PdaIdentityController::class, 'logout'])->name('logout');
    Route::get('/reposiciones', [PdaPickingReplenishmentController::class, 'index'])->name('replenishments.index');
    Route::get('/reposiciones/{job}', [PdaPickingReplenishmentController::class, 'show'])->whereNumber('job')->name('replenishments.show');
    Route::post('/reposiciones/{job}', [PdaPickingReplenishmentController::class, 'execute'])->whereNumber('job')->name('replenishments.execute');
    Route::get('/recuentos', [PdaInventoryCountController::class, 'index'])->name('inventory.index');
    Route::get('/recuentos/{count}', [PdaInventoryCountController::class, 'show'])->whereNumber('count')->name('inventory.show');
    Route::post('/recuentos/{count}/lineas/{line}', [PdaInventoryCountController::class, 'read'])
        ->whereNumber(['count', 'line'])->name('inventory.read');
    Route::get('/api/sesion', [PdaTaskController::class, 'session'])->name('session');
    Route::get('/api/tareas', [PdaTaskController::class, 'index'])->name('tasks.index');
    Route::get('/api/tareas/{task}', [PdaTaskController::class, 'show'])->whereNumber('task')->name('tasks.show');
    Route::post('/api/tareas/{task}/asignacion', [PdaTaskController::class, 'acquire'])->whereNumber('task')->name('tasks.acquire');
    Route::put('/api/tareas/{task}/asignacion', [PdaTaskController::class, 'renew'])->whereNumber('task')->name('tasks.renew');
    Route::post('/api/tareas/{task}/comandos', [PdaTaskController::class, 'command'])->whereNumber('task')->name('tasks.command');
    Route::post('/api/tareas/{task}/oleada', [PdaTaskController::class, 'wave'])->whereNumber('task')->name('tasks.wave');
    Route::post('/api/tareas/{task}/danos', [PdaTaskController::class, 'damage'])->whereNumber('task')->name('tasks.damage');
    Route::get('/api/tareas/{task}/destinos-recepcion', [PdaTaskController::class, 'receiptDestinations'])->whereNumber('task')->name('tasks.receipt-destinations');
    Route::get('/api/tareas/{task}/comprobantes/{operation}', [PdaTaskController::class, 'receipt'])
        ->whereNumber('task')->whereUuid('operation')->name('tasks.receipt');
});

Route::middleware(['auth', 'minimum.role:'.Role::ADMINISTRACION])->prefix('gestion/terminal-pda')->name('pda.')->group(function (): void {
    Route::get('/', [PdaIdentityController::class, 'admin'])->name('admin');
    Route::post('/dispositivos', [PdaIdentityController::class, 'provision'])->name('devices.store');
    Route::delete('/dispositivos/{device}', [PdaIdentityController::class, 'revokeDevice'])->whereNumber('device')->name('devices.destroy');
    Route::post('/pines', [PdaIdentityController::class, 'savePin'])->name('pins.store');
    Route::delete('/pines/{user}', [PdaIdentityController::class, 'revokePin'])->whereNumber('user')->name('pins.destroy');
});

Route::middleware(['auth', 'minimum.role:'.Role::ADMINISTRACION])
    ->prefix('gestion/preparacion-guiada')->name('picking.')->group(function (): void {
        Route::get('/', [GuidedPickingController::class, 'index'])->name('index');
        Route::get('/excepciones', PickingExceptionsController::class)->name('exceptions.index');
        Route::post('/', [GuidedPickingController::class, 'store'])->name('store');
        Route::post('/oleadas', [GuidedPickingController::class, 'createWave'])->name('waves.store');
        Route::get('/oleadas/{wave}/etiquetas', [GuidedPickingController::class, 'waveLabels'])->whereNumber('wave')->name('waves.labels');
        Route::post('/procesos', [OrderProcessController::class, 'publish'])->name('processes.publish');
        Route::post('/procesos/asignar', [OrderProcessController::class, 'assign'])->name('processes.assign');
        Route::post('/procesos/cross-dock/{order}/entrada', [OrderProcessController::class, 'link'])->whereNumber('order')->name('processes.crossdock.link');
        Route::post('/procesos/cross-dock/{order}/preparar', [OrderProcessController::class, 'release'])->whereNumber('order')->name('processes.crossdock.release');
        Route::post('/reposicion', [PickingReplenishmentController::class, 'store'])->name('replenishment.store');
        Route::post('/reposicion/{rule}/plan', [PickingReplenishmentController::class, 'plan'])->whereNumber('rule')->name('replenishment.plan');
        Route::post('/reposicion/{job}/asignar', [PickingReplenishmentController::class, 'assign'])->whereNumber('job')->name('replenishment.assign');
        Route::post('/reposicion/{job}/cierre', [PickingReplenishmentController::class, 'close'])->whereNumber('job')->name('replenishment.close');
        Route::post('/{run}/packing', [GuidedPickingController::class, 'pack'])->whereNumber('run')->name('pack');
        Route::post('/{run}', [GuidedPickingController::class, 'manage'])->whereNumber('run')->name('manage');
    });

Route::middleware(['auth', 'minimum.role:'.Role::ADMINISTRACION])
    ->prefix('gestion/panel-turno')->name('shift-board.')->group(function (): void {
        Route::get('/', ShiftBoardController::class)->name('index');
        Route::get('/propuestas', [ShiftBoardController::class, 'proposals'])->name('proposals');
        Route::get('/{task}/asignacion', [ShiftBoardController::class, 'assignment'])->whereNumber('task')->name('assignment');
        Route::post('/{task}/asignacion', [ShiftBoardController::class, 'assign'])->whereNumber('task')->name('assign');
    });

Route::middleware(['auth', 'minimum.role:'.Role::ADMINISTRACION])
    ->prefix('gestion/ubicacion-guiada')->name('putaway-admin.')->group(function (): void {
        Route::get('/tareas/{task}', [PutawayPilotController::class, 'task'])->whereNumber('task')->name('task');
        Route::post('/tareas/{task}', [PutawayPilotController::class, 'update'])->whereNumber('task')->name('update');
        Route::get('/piloto/{client}/{warehouse}', [PutawayPilotController::class, 'overview'])->whereNumber(['client', 'warehouse'])->name('pilot');
        Route::post('/piloto/{client}/{warehouse}', [PutawayPilotController::class, 'close'])->whereNumber(['client', 'warehouse'])->name('close');
    });

Route::middleware(['auth', 'minimum.role:'.Role::ALMACEN])->prefix('gestion/ubicacion-guiada/retirada/{client}/{warehouse}')
    ->where(['client' => '[0-9]+', 'warehouse' => '[0-9]+'])->name('putaway-retirement.')->group(function (): void {
        Route::get('/', [PilotRetirementController::class, 'show'])->name('show');
        Route::post('/', [PilotRetirementController::class, 'update'])->name('update');
        Route::get('/recuento-wms', [PilotRetirementController::class, 'template'])->name('template');
        Route::get('/comprobantes/{key}', [PilotRetirementController::class, 'event'])->whereUuid('key')->name('event');
    });

require __DIR__.'/receipt-documents.php';

Route::middleware('auth')->group(function (): void {

    Route::middleware('minimum.role:'.Role::ADMINISTRACION)->prefix('direccion/indicadores')->name('executive.')->group(function (): void {
        Route::get('/', [ExecutiveDashboardController::class, 'index'])->name('index');
        Route::get('/exportar', [ExecutiveDashboardController::class, 'export'])->name('export');
        Route::post('/costes/validar', [ExecutiveDashboardController::class, 'validateCosts'])->name('costs.validate');
    });

    Route::middleware('minimum.role:'.Role::ALMACEN)->prefix('gestion/packing')->name('packing.')->group(function (): void {
        Route::get('/', [PackingController::class, 'index'])->name('index');
        Route::post('/configuracion/{warehouse}', [PackingController::class, 'configure'])->whereNumber('warehouse')->name('configure');
        Route::post('/configuracion/{warehouse}/destinatarios', [PackingController::class, 'configureRecipient'])
            ->middleware('minimum.role:'.Role::ADMINISTRACION)->whereNumber('warehouse')->name('recipients.configure');
        Route::post('/{job}/bultos/{parcel}/verificar-etiqueta', [PackingController::class, 'verifyRecipient'])
            ->whereNumber(['job', 'parcel'])->name('recipients.verify');
        Route::get('/{job}', [PackingController::class, 'show'])->whereNumber('job')->name('show');
        Route::post('/{job}/bultos', [PackingController::class, 'add'])->whereNumber('job')->name('add');
        Route::post('/{job}/estado', [PackingController::class, 'advance'])->whereNumber('job')->name('advance');
        Route::post('/{job}/corregir', [PackingController::class, 'reopen'])->whereNumber('job')->name('reopen');
        Route::post('/{job}/bultos/{parcel}/anular', [PackingController::class, 'void'])->whereNumber(['job', 'parcel'])->name('void');
        Route::get('/{job}/bultos/{parcel}/etiqueta', [PackingController::class, 'label'])->whereNumber(['job', 'parcel'])->name('label');
        Route::get('/{job}/bultos/{parcel}/evidencia', [PackingController::class, 'evidence'])->whereNumber(['job', 'parcel'])->name('evidence');
    });

    Route::prefix('gestion/tareas-operativas')->name('operational-tasks.')->group(function (): void {
        Route::get('/', [OperationalTaskController::class, 'index'])
            ->middleware('minimum.role:'.Role::ALMACEN)->name('index');
        Route::post('/ubicacion', [OperationalTaskController::class, 'createPutaway'])
            ->middleware('minimum.role:'.Role::ADMINISTRACION)->name('putaway');
        Route::get('/reposicion', [OperationalTaskController::class, 'replenishmentCandidates'])
            ->middleware('minimum.role:'.Role::ALMACEN)->name('replenishment.candidates');
        Route::post('/', [OperationalTaskController::class, 'store'])
            ->middleware('minimum.role:'.Role::ADMINISTRACION)->name('store');
        Route::get('/{task}', [OperationalTaskController::class, 'show'])
            ->whereNumber('task')->middleware('minimum.role:'.Role::ALMACEN)->name('show');
        Route::post('/{task}/asignacion', [OperationalTaskController::class, 'acquire'])
            ->whereNumber('task')->middleware('minimum.role:'.Role::ALMACEN)->name('acquire');
        Route::put('/{task}/asignacion', [OperationalTaskController::class, 'renew'])
            ->whereNumber('task')->middleware('minimum.role:'.Role::ALMACEN)->name('renew');
        Route::post('/{task}/comandos', [OperationalTaskController::class, 'execute'])
            ->whereNumber('task')->middleware('minimum.role:'.Role::ALMACEN)->name('execute');
        Route::put('/habilitaciones/{user}', [OperationalTaskController::class, 'scope'])
            ->whereNumber('user')->middleware('minimum.role:'.Role::SUPERADMIN)->name('scope');
    });

    Route::get('/gestion/trazabilidad/matriculas/{logisticUnit}', [LogisticUnitController::class, 'show'])
        ->middleware('minimum.role:'.Role::CLIENTE)->name('traceability.logistic-units.show');
    Route::get('/gestion/trazabilidad/matriculas/{logisticUnit}/etiqueta', [LogisticUnitController::class, 'label'])
        ->middleware('minimum.role:'.Role::ALMACEN)->name('traceability.logistic-units.label');
    Route::get('/stock/partidas/{stockPallet}/matriculas', [LogisticUnitController::class, 'batch'])
        ->middleware('minimum.role:'.Role::ALMACEN)->name('stock.logistic-units.index');
    Route::post('/stock/partidas/{stockPallet}/matriculas', [LogisticUnitController::class, 'issue'])
        ->middleware('minimum.role:'.Role::ALMACEN)->name('stock.logistic-units.store');
    Route::post('/stock/partidas/{stockPallet}/matriculas/composicion', [LogisticUnitController::class, 'regroup'])
        ->middleware('minimum.role:'.Role::ALMACEN)->name('stock.logistic-units.regroup');

    Route::post('/busqueda-global', GlobalSearchController::class)
        ->withoutMiddleware(TrackUserActivity::class)
        ->middleware(['minimum.role:'.Role::CLIENTE, 'throttle:60,1,global-search:'])
        ->name('global-search.index');

    Route::post('/actividad/heartbeat', ActivityHeartbeatController::class)
        ->name('traceability.activity.heartbeat');

    Route::get('/gestion/trazabilidad', TraceabilityDashboardController::class)
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('traceability.index');
    Route::get('/gestion/trazabilidad/actividad', [UserActivityController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.activity.index');
    Route::get('/gestion/trazabilidad/auditoria', [BusinessAuditLogController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.audit.index');
    Route::get('/gestion/trazabilidad/movimientos', [InventoryMovementController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('traceability.movements.index');
    Route::get('/gestion/trazabilidad/lotes', [LotTraceabilityController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('traceability.lots.index');
    Route::get('/gestion/trazabilidad/analitica', [ClientInventoryAnalyticsController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.analytics.index');
    Route::get('/gestion/trazabilidad/alertas', [StockAlertController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('traceability.alerts.index');
    Route::post('/gestion/trazabilidad/alertas/reglas', [StockAlertController::class, 'store'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.alerts.rules.store');
    Route::put('/gestion/trazabilidad/alertas/reglas/{stockAlertRule}', [StockAlertController::class, 'update'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.alerts.rules.update');
    Route::patch('/gestion/trazabilidad/alertas/{stockAlertEvent}/reconocer', [StockAlertController::class, 'acknowledge'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.alerts.acknowledge');
    Route::patch('/gestion/trazabilidad/alertas/{stockAlertEvent}/silenciar', [StockAlertController::class, 'silence'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.alerts.silence');
    Route::patch('/gestion/trazabilidad/alertas/{stockAlertEvent}/resolver', [StockAlertController::class, 'resolve'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.alerts.resolve');
    Route::get('/gestion/trazabilidad/informes', [TraceabilityReportController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.reports.index');
    Route::get('/gestion/trazabilidad/informes/movimientos.csv', [TraceabilityReportController::class, 'movementsCsv'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('traceability.reports.movements.csv');

    Route::get('/ajax/items', [AjaxSearchController::class, 'items'])
        ->name('ajax.items');
    Route::get('/ajax/stock-variants', [AjaxSearchController::class, 'stockVariants'])
        ->name('ajax.stock-variants');
    Route::get('/ajax/clients', [AjaxSearchController::class, 'clients'])
        ->name('ajax.clients');
    Route::get('/ajax/locations', [AjaxSearchController::class, 'locations'])
        ->name('ajax.locations');
    Route::get('/ajax/lots', [AjaxSearchController::class, 'lots'])
        ->name('ajax.lots');
    Route::get('/ajax/suppliers', [AjaxSearchController::class, 'suppliers'])
        ->name('ajax.suppliers');

    Route::get('/laboratorio/recorrido', function () {
        abort_unless(GuidedPicking::enabled(), 404);

        return view('lab.joint');
    })->middleware('minimum.role:'.Role::ADMINISTRACION)->name('lab.joint');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    require __DIR__.'/client-experience-admin.php';
    require __DIR__.'/client-experience-content.php';
    require __DIR__.'/client-experience-academy-admin.php';

    Route::prefix('academia')->name('academy.')->middleware('minimum.role:'.Role::ALMACEN)->group(function (): void {
        Route::get('/', [AcademyController::class, 'index'])->name('index');
        Route::get('/{guide}', [AcademyController::class, 'show'])->name('show');
        Route::get('/{guide}/captura', [AcademyController::class, 'image'])->name('image');
    });

    Route::middleware(EnsureClientPortalAccess::class)->prefix('mi-portal')->name('client-portal.')->group(function (): void {
        Route::middleware(EnsureClientExperienceAccess::class)->group(function (): void {
            require __DIR__.'/client-experience.php';
            require __DIR__.'/client-experience-academy.php';
        });
        if (class_exists(ClientIntegrationCatalog::class) && method_exists(ClientIntegrationCatalog::class, 'orderSync')) {
            Route::middleware([IntegrationLabEnabled::class, 'can:client-portal.integrations'])
                ->prefix('integraciones')->name('integrations.')->group(function (): void {
                    Route::get('/', [ClientPortalIntegrationsController::class, 'index'])->name('index');
                    Route::get('/{connection}', [ClientPortalIntegrationsController::class, 'show'])->whereNumber('connection')->name('show');
                    Route::put('/{connection}', [ClientPortalIntegrationsController::class, 'update'])->whereNumber('connection')->name('update');
                });
        }

        Route::view('/inicio', 'client.portal.delegate')->name('delegate');
        Route::prefix('facturacion')->name('billing.')->middleware('can:client-portal.billing')->group(function (): void {
            Route::get('/', [ClientBillingController::class, 'index'])->name('index');
            Route::get('/liquidacion/{month}', [ClientBillingController::class, 'liquidation'])->where('month', '[0-9]{4}-[0-9]{2}')->name('liquidation');
            Route::get('/facturas/{publicId}/pdf', [ClientBillingController::class, 'pdf'])->whereUuid('publicId')->name('pdf');
            Route::post('/estimar', [ClientBillingController::class, 'estimate'])->middleware('throttle:30,1')->name('estimate');
        });

        Route::middleware(EnsureClientPortalSelfService::class)->group(function (): void {
            Route::get('/atencion', [PortalCaseController::class, 'index'])->name('cases.index');
            Route::post('/atencion', [PortalCaseController::class, 'store'])->middleware('throttle:12,1')->name('cases.store');
            Route::get('/atencion/{case}', [PortalCaseController::class, 'show'])->whereUuid('case')->name('cases.show');
            Route::post('/atencion/{case}', [PortalCaseController::class, 'reply'])->whereUuid('case')->middleware('throttle:20,1')->name('cases.reply');
            Route::get('/atencion/{case}/adjuntos/{message}', [PortalCaseController::class, 'download'])->whereUuid('case')->whereNumber('message')->name('cases.download');
            Route::get('/informes-privados', [PortalReportController::class, 'index'])->name('reports.index');
            Route::post('/informes-privados', [PortalReportController::class, 'generate'])->middleware('throttle:6,1')->name('reports.generate');
            Route::put('/informes-privados/programacion', [PortalReportController::class, 'schedule'])->name('reports.schedule');
            Route::get('/informes-privados/{report}', [PortalReportController::class, 'download'])->whereUuid('report')->name('reports.download');
            Route::put('/preferencias', [PortalReportController::class, 'preferences'])->name('preferences');
            Route::get('/equipo', [PortalTeamController::class, 'index'])->name('team.index');
            Route::post('/equipo', [PortalTeamController::class, 'store'])->middleware('throttle:10,1')->name('team.store');
            Route::put('/equipo/{memberId}', [PortalTeamController::class, 'update'])->whereNumber('memberId')->middleware('throttle:12,1')->name('team.update');
            Route::get('/informes', [ClientPortalActivityController::class, 'index'])->name('activity.index');
            Route::get('/informes/movimientos', [ClientPortalActivityController::class, 'movements'])->name('activity.movements');
            Route::get('/comunicaciones', ClientPortalCommunicationsController::class)->name('communications');
            Route::get('/devoluciones', [ClientPortalReturnsController::class, 'index'])->name('returns.index');
            Route::get('/devoluciones/solicitar', [ClientPortalReturnsController::class, 'create'])->name('return-request.create');
            Route::post('/devoluciones/solicitar', [ClientPortalReturnsController::class, 'store'])->middleware('throttle:10,1')->name('return-request.store');
            Route::get('/devoluciones/{publicId}', [ClientPortalReturnsController::class, 'show'])->whereUuid('publicId')->name('returns.show');
            Route::post('/devoluciones/{publicId}/decision', [ClientPortalReturnsController::class, 'respond'])->whereUuid('publicId')->middleware('throttle:10,1')->name('return-request.respond');
            Route::get('/avisos-entrada', [ClientPortalInboundController::class, 'index'])->name('inbound.index');
            Route::get('/avisos-entrada/nuevo', [ClientPortalInboundController::class, 'create'])->name('inbound.create');
            Route::post('/avisos-entrada', [ClientPortalInboundController::class, 'store'])->name('inbound.store');
            Route::get('/pedidos/excel', [ClientPortalOrderImportController::class, 'index'])->name('orders.index');
            Route::get('/pedidos/excel/plantilla', [ClientPortalOrderImportController::class, 'template'])->name('orders.template');
            Route::post('/pedidos/excel/previsualizar', [ClientPortalOrderImportController::class, 'preview'])->middleware('throttle:10,1')->name('orders.preview');
            Route::post('/pedidos/excel/confirmar', [ClientPortalOrderImportController::class, 'confirm'])
                ->middleware(RecordClientExperienceOperation::class)->name('orders.confirm');
            Route::resource('destinatarios', ClientPortalRecipientController::class)
                ->parameters(['destinatarios' => 'recipient'])->names('recipients')->except(['create', 'show']);
        });
    });
    Route::middleware([EnsureClientPortalSelfService::class, 'minimum.role:'.Role::ADMINISTRACION])
        ->prefix('gestion/portal')->name('portal-admin.')->group(function (): void {
            Route::get('/atencion', [PortalCaseController::class, 'index'])->name('cases.index');
            Route::get('/atencion/{case}', [PortalCaseController::class, 'show'])->whereUuid('case')->name('cases.show');
            Route::post('/atencion/{case}', [PortalCaseController::class, 'reply'])->whereUuid('case')->name('cases.reply');
            Route::get('/atencion/{case}/adjuntos/{message}', [PortalCaseController::class, 'download'])->whereUuid('case')->whereNumber('message')->name('cases.download');
            Route::get('/equipo/{client}', [PortalTeamController::class, 'index'])->whereNumber('client')->name('team.index');
            Route::post('/equipo/{client}', [PortalTeamController::class, 'store'])->whereNumber('client')->name('team.store');
            Route::put('/equipo/miembros/{memberId}/{client}', [PortalTeamController::class, 'update'])->whereNumber(['memberId', 'client'])->name('team.update');
        });
    Route::get('/deca', DecaController::class)
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('deca.index');
    Route::middleware('minimum.role:'.Role::ALMACEN)->prefix('deca')->name('deca.')->group(function (): void {
        Route::get('/rapido', [DecaController::class, 'quick'])->name('quick');
        Route::get('/rapido/{template}', [DecaController::class, 'quickCreate'])->name('quick.create');
        Route::post('/rapido/{template}', [DecaController::class, 'quickStore'])->middleware('throttle:20,1')->name('quick.store');
        Route::get('/crear', [DecaController::class, 'create'])->name('create');
        Route::post('/documentos', [DecaController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/documentos', [DecaController::class, 'documents'])->name('documents');
        Route::get('/documentos/{decaDocument}', [DecaController::class, 'show'])->name('show');
        Route::get('/documentos/{decaDocument}/pdf', [DecaController::class, 'download'])->name('download');
    });
    Route::get('/google-calendar/oauth/redirect', [GoogleCalendarOAuthController::class, 'redirect'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('google-calendar.oauth.redirect');
    Route::get('/google-calendar/oauth/callback', [GoogleCalendarOAuthController::class, 'callback'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('google-calendar.oauth.callback');
    Route::post('/google-calendar/oauth/disconnect', [GoogleCalendarOAuthController::class, 'disconnect'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('google-calendar.oauth.disconnect');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/operario/cambiar-contrasena', [OperatorPasswordController::class, 'edit'])->name('operator.password.edit');
    Route::put('/operario/cambiar-contrasena', [OperatorPasswordController::class, 'update'])
        ->middleware('throttle:10,1')->name('operator.password.update');
    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/perfil/seguridad', [AccountTwoFactorController::class, 'settings'])->name('profile.security.index');
    Route::post('/perfil/seguridad/inscribir', [AccountTwoFactorController::class, 'start'])->middleware('throttle:6,1')->name('profile.security.start');
    Route::post('/perfil/seguridad/confirmar', [AccountTwoFactorController::class, 'enable'])->middleware('throttle:6,1')->name('profile.security.enable');
    Route::post('/perfil/seguridad/revocar', [AccountTwoFactorController::class, 'disable'])->middleware('throttle:6,1')->name('profile.security.disable');
    Route::put('/perfil', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/perfil/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::get('/notificaciones', [NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::patch('/notificaciones/{notification}/leer', [NotificationController::class, 'markAsRead'])
        ->name('notifications.read');
    Route::post('/notificaciones/marcar-todas-leidas', [NotificationController::class, 'markAllAsRead'])
        ->name('notifications.read-all');
    Route::delete('/notificaciones/no-leidas', [NotificationController::class, 'destroyAllUnread'])
        ->name('notifications.destroy-unread');
    Route::delete('/notificaciones/todas', [NotificationController::class, 'destroyAll'])
        ->name('notifications.destroy-all');

    Route::get('/articulos', [ItemController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('items.index');
    Route::get('/articulos/crear', [ItemController::class, 'create'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('items.create');
    Route::post('/articulos', [ItemController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('items.store');
    Route::get('/articulos/{item}/editar', [ItemController::class, 'edit'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('items.edit');
    Route::put('/articulos/{item}', [ItemController::class, 'update'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('items.update');
    Route::patch('/articulos/{item}/activar-desactivar', [ItemController::class, 'toggleActive'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('items.toggle-active');

    Route::get('/stock', [StockController::class, 'index'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('stock.index');
    Route::prefix('almacen-visual')->name('warehouse-visual.')->middleware('minimum.role:'.Role::ALMACEN)->group(function (): void {
        Route::get('/', [WarehouseVisualController::class, 'index'])->name('index');
        Route::get('/{warehouse}', [WarehouseVisualController::class, 'map'])->whereNumber('warehouse')->name('map');
        Route::get('/{warehouse}/ubicaciones/{location}', [WarehouseVisualController::class, 'detail'])->whereNumber(['warehouse', 'location'])->name('detail');
        Route::get('/{warehouse}/capacidad', [WarehouseVisualController::class, 'capacity'])->whereNumber('warehouse')->name('capacity');
        Route::get('/{warehouse}/actividad', [WarehouseVisualController::class, 'activity'])->whereNumber('warehouse')->name('activity');
        Route::post('/{warehouse}/planos/validar', [WarehouseVisualController::class, 'previewImport'])->whereNumber('warehouse')->middleware('can:manage-warehouse-structures')->name('preview-import');
        Route::post('/{warehouse}/planos', [WarehouseVisualController::class, 'store'])->whereNumber('warehouse')->middleware('can:manage-warehouse-structures')->name('store');
    });

    Route::prefix('naves/disenador')->name('warehouse-designer.')
        ->middleware('can:manage-warehouse-structures')->group(function (): void {
            Route::get('/', [WarehouseDesignerController::class, 'index'])->name('index');
            Route::get('/{warehouse}', [WarehouseDesignerController::class, 'show'])->whereNumber('warehouse')->name('show');
            Route::get('/{warehouse}/borrador', [WarehouseDesignerController::class, 'state'])->whereNumber('warehouse')->name('state');
            Route::post('/{warehouse}/borrador', [WarehouseDesignerController::class, 'save'])->whereNumber('warehouse')->name('save');
            Route::post('/{warehouse}/vista-previa', [WarehouseDesignerController::class, 'preview'])->whereNumber('warehouse')->name('preview');
            Route::post('/{warehouse}/publicar', [WarehouseDesignerController::class, 'publish'])->whereNumber('warehouse')->name('publish');
            Route::post('/{warehouse}/retirada/vista-previa', [WarehouseDesignerController::class, 'retirePreview'])->whereNumber('warehouse')->name('retire-preview');
            Route::post('/{warehouse}/retirada', [WarehouseDesignerController::class, 'retire'])->whereNumber('warehouse')->name('retire');
            Route::post('/{warehouse}/prefijo/vista-previa', [WarehouseDesignerController::class, 'prefixPreview'])->whereNumber('warehouse')->name('prefix-preview');
            Route::post('/{warehouse}/prefijo', [WarehouseDesignerController::class, 'prefixApply'])->whereNumber('warehouse')->name('prefix-apply');
            Route::post('/{warehouse}/reiniciar/vista-previa', [WarehouseDesignerController::class, 'resetPreview'])
                ->whereNumber('warehouse')->name('reset-preview');
            Route::post('/{warehouse}/reiniciar', [WarehouseDesignerController::class, 'reset'])
                ->whereNumber('warehouse')->name('reset');
            Route::post('/{warehouse}/fondo', [WarehouseDesignerController::class, 'upload'])->whereNumber('warehouse')->name('upload');
            Route::get('/{warehouse}/fondo/{asset}', [WarehouseDesignerController::class, 'asset'])->whereNumber('warehouse')
                ->where('asset', '[0-9a-f]{32}\\.(?:png|jpg|webp|pdf)')->name('asset');
        });
    Route::get('/naves/{warehouse}/ubicaciones/{location}/etiqueta', [WarehouseDesignerController::class, 'label'])
        ->middleware('minimum.role:'.Role::ALMACEN)->whereNumber(['warehouse', 'location'])->name('warehouse-designer.label');
    Route::prefix('planificacion-capacidad')->name('capacity-planning.')->middleware('minimum.role:'.Role::ADMINISTRACION)->group(function (): void {
        Route::get('/', [CapacityPlanningController::class, 'index'])->name('index');
        Route::post('/', [CapacityPlanningController::class, 'store'])->name('store');
        Route::get('/clientes/{client}/articulos', [CapacityPlanningController::class, 'items'])->whereNumber('client')->name('items');
        Route::get('/{scenario}/calibracion/{warehouse}/plantilla', [CapacityPlanningController::class, 'calibrationTemplate'])->whereNumber(['scenario', 'warehouse'])->name('calibration.template');
        Route::post('/{scenario}/calibracion/{warehouse}', [CapacityPlanningController::class, 'calibrate'])->whereNumber(['scenario', 'warehouse'])->name('calibration.compare');
        Route::get('/{scenario}', [CapacityPlanningController::class, 'show'])->whereNumber('scenario')->name('show');
    });
    Route::get('/stock/exportar/{format}', [StockController::class, 'export'])
        ->whereIn('format', ['xlsx', 'csv', 'pdf'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('stock.export');
    Route::get('/calidad/inspecciones', [ReturnCaseController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)->name('returns.quality');
    Route::prefix('devoluciones')->name('returns.')->middleware('minimum.role:'.Role::ALMACEN)->group(function (): void {
        Route::get('/', [ReturnCaseController::class, 'index'])->name('index');
        Route::get('/nueva', [ReturnCaseController::class, 'create'])->name('create');
        Route::post('/', [ReturnCaseController::class, 'store'])->name('store');
        Route::get('/{returnCase}', [ReturnCaseController::class, 'show'])->whereNumber('returnCase')->name('show');
        Route::post('/{returnCase}/acciones/{action}', [ReturnCaseController::class, 'act'])->whereNumber('returnCase')->name('act');
        Route::get('/{returnCase}/evidencias/{line}', [ReturnCaseController::class, 'evidence'])
            ->whereNumber(['returnCase', 'line'])->name('evidence');
    });

    Route::prefix('stock/recuentos')->name('stock.counts.')->middleware('minimum.role:'.Role::ALMACEN)->group(function (): void {
        Route::get('/', [StockInventoryCountController::class, 'index'])->name('index');
        Route::middleware('minimum.role:'.Role::ADMINISTRACION)->group(function (): void {
            Route::get('/nuevo', [StockInventoryCountController::class, 'create'])->name('create');
            Route::post('/', [StockInventoryCountController::class, 'store'])->name('store');
            Route::post('/ciclos', [StockInventoryCountController::class, 'schedule'])->name('schedule');
            Route::patch('/ciclos/{schedule}', [StockInventoryCountController::class, 'toggleSchedule'])->whereNumber('schedule')->name('toggle-schedule');
            Route::post('/clasificacion', [StockInventoryCountController::class, 'classify'])->name('classify');
            Route::get('/{inventoryCount}', [StockInventoryCountController::class, 'show'])->whereNumber('inventoryCount')->name('show');
            Route::patch('/{inventoryCount}/asignacion', [StockInventoryCountController::class, 'assign'])->whereNumber('inventoryCount')->name('assign');
            Route::post('/{inventoryCount}/repetir-faltante', [StockInventoryCountController::class, 'repeatShortage'])
                ->whereNumber('inventoryCount')->name('repeat-shortage');
            Route::post('/{inventoryCount}/conciliar-faltante', [StockInventoryCountController::class, 'reconcileShortage'])
                ->whereNumber('inventoryCount')->name('reconcile-shortage');
            Route::post('/{inventoryCount}/lineas/{countLine}', [StockInventoryCountController::class, 'decide'])
                ->whereNumber(['inventoryCount', 'countLine'])->name('decide');
        });
    });

    Route::get('/stock/inventario', [StockInventoryController::class, 'index'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('stock.inventory.index');
    Route::post('/stock/inventario', [StockInventoryController::class, 'start'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('stock.inventory.start');
    Route::get('/stock/inventario/descargar', [StockInventoryController::class, 'export'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('stock.inventory.export');
    Route::get('/stock/inventario/{stockInventorySession}', [StockInventoryController::class, 'show'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('stock.inventory.show');
    Route::patch('/stock/inventario/{stockInventorySession}/ubicaciones/{stockInventoryLocation}/comprobar', [StockInventoryController::class, 'check'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('stock.inventory.locations.check');
    Route::post('/stock/inventario/{stockInventorySession}/finalizar', [StockInventoryController::class, 'complete'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('stock.inventory.complete');
    Route::get('/stock/reubicar', [StockRelocationController::class, 'create'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('stock.relocations.create');
    Route::post('/stock/reubicar', [StockRelocationController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('stock.relocations.store');
    Route::get('/stock/regularizar', [StockAdjustmentController::class, 'create'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('stock.adjustments.create');
    Route::post('/stock/regularizar', [StockAdjustmentController::class, 'store'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('stock.adjustments.store');
    Route::get('/stock/partidas/{stockPallet}/regularizar', [StockAdjustmentController::class, 'stockPallet'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('stock.adjustments.stock-pallet');
    Route::get('/stock/partidas/{stockPallet}/editar', [StockController::class, 'edit'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('stock.batches.edit');
    Route::put('/stock/partidas/{stockPallet}', [StockController::class, 'update'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('stock.batches.update');
    Route::get('/stock/importar', [StockImportController::class, 'index'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('stock.import');
    Route::post('/stock/importar/previsualizar', [StockImportController::class, 'preview'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('stock.import.preview');
    Route::post('/stock/importar/confirmar', [StockImportController::class, 'confirm'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('stock.import.confirm');
    Route::get('/ubicaciones', [LocationController::class, 'index'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.index');
    Route::post('/ubicaciones/recomendaciones', LocationRecommendationController::class)
        ->middleware(['minimum.role:'.Role::ALMACEN, 'throttle:30,1'])
        ->name('locations.recommendations');
    Route::get('/ubicaciones/crear', [LocationController::class, 'create'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.create');
    Route::post('/ubicaciones', [LocationController::class, 'store'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.store');
    Route::post('/ubicaciones/rango', [LocationController::class, 'storeRange'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.range.store');
    Route::post('/ubicaciones/matriz', [LocationController::class, 'storeMatrix'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.matrix.store');
    Route::post('/ubicaciones/purgar', [LocationController::class, 'purge'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.purge');
    Route::get('/ubicaciones/{location}/editar', [LocationController::class, 'edit'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.edit');
    Route::get('/ubicaciones/{location}/capacidad', [LocationCapacityController::class, 'edit'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('locations.capacity.edit');
    Route::put('/ubicaciones/{location}/capacidad', [LocationCapacityController::class, 'update'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.capacity.update');
    Route::put('/ubicaciones/{location}', [LocationController::class, 'update'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.update');
    Route::patch('/ubicaciones/{location}/activar-desactivar', [LocationController::class, 'toggleActive'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.toggle-active');
    Route::delete('/ubicaciones/{location}', [LocationController::class, 'destroy'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.destroy');
    Route::post('/ubicaciones/seleccion/vista-previa', [LocationController::class, 'previewSelection'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.selection.preview');
    Route::post('/ubicaciones/seleccion/aplicar', [LocationController::class, 'applySelection'])
        ->middleware('can:manage-warehouse-structures')
        ->name('locations.selection.apply');
    Route::get('/palets', ModulePlaceholderController::class)
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->defaults('module', 'pallets')
        ->name('modules.pallets');

    Route::middleware('minimum.role:'.Role::ADMINISTRACION)
        ->prefix('solicitudes-mercancia/importacion')->name('merchandise-requests.import.')->group(function (): void {
            Route::get('/', [OfficeOrderImportController::class, 'index'])->name('index');
            Route::get('/plantilla/{format}', [OfficeOrderImportController::class, 'template'])
                ->whereIn('format', ['csv', 'xlsx'])->name('template');
            Route::post('/previsualizar', [OfficeOrderImportController::class, 'preview'])
                ->middleware('throttle:10,1')->block(30, 10)->name('preview');
            Route::post('/columnas', [OfficeOrderImportController::class, 'map'])
                ->block(30, 10)->name('map');
            Route::patch('/filas/{row}', [OfficeOrderImportController::class, 'correct'])
                ->whereNumber('row')->block(30, 10)->name('correct');
            Route::post('/confirmar', [OfficeOrderImportController::class, 'confirm'])
                ->middleware('throttle:10,1')->block(30, 10)->name('confirm');
            Route::get('/incidencias/{token}', [OfficeOrderImportController::class, 'report'])
                ->whereUuid('token')->name('report');
        });

    Route::get('/solicitudes-mercancia', [MerchandiseRequestController::class, 'index'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('merchandise-requests.index');
    Route::middleware('minimum.role:'.Role::ADMINISTRACION)
        ->prefix('solicitudes-mercancia/seleccion')->name('merchandise-requests.selection.')->group(function (): void {
            Route::post('/revisar', [MerchandiseRequestSelectionController::class, 'preview'])->block(10, 5)->name('preview');
            Route::get('/revision', [MerchandiseRequestSelectionController::class, 'review'])->block(10, 5)->name('review');
            Route::post('/csv', [MerchandiseRequestSelectionController::class, 'download'])->block(10, 5)->name('download');
        });
    Route::get('/prevision-pedidos', [MerchandiseRequestForecastController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('merchandise-requests.forecast.index');
    Route::get('/prevision-pedidos/{merchandiseRequest}', [MerchandiseRequestForecastController::class, 'show'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('merchandise-requests.forecast.show');
    Route::get('/solicitudes-mercancia/crear', [MerchandiseRequestController::class, 'create'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('merchandise-requests.create');
    Route::get('/solicitudes-mercancia/buscar-mercancias', [MerchandiseRequestController::class, 'searchItems'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('merchandise-requests.items.search');
    Route::post('/solicitudes-mercancia/previsualizar-picos', [MerchandiseRequestController::class, 'previewPeaks'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('merchandise-requests.peaks.preview');
    Route::post('/solicitudes-mercancia', [MerchandiseRequestController::class, 'store'])
        ->middleware(['minimum.role:'.Role::CLIENTE, RecordClientExperienceOperation::class])
        ->name('merchandise-requests.store');
    Route::get('/solicitudes-mercancia/{merchandiseRequest}/editar-borrador', [MerchandiseRequestController::class, 'editDraft'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('merchandise-requests.draft.edit');
    Route::patch('/solicitudes-mercancia/{merchandiseRequest}/borrador', [MerchandiseRequestController::class, 'updateDraft'])
        ->middleware(['minimum.role:'.Role::CLIENTE, RecordClientExperienceOperation::class])
        ->name('merchandise-requests.draft.update');
    Route::post('/solicitudes-mercancia/{merchandiseRequest}/lineas', [MerchandiseRequestController::class, 'storeLine'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('merchandise-requests.lines.store');
    Route::post('/solicitudes-mercancia/{merchandiseRequest}/previsualizar-picos', [MerchandiseRequestController::class, 'previewAddedPeaks'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('merchandise-requests.lines.peaks.preview');
    Route::patch('/solicitudes-mercancia/{merchandiseRequest}/lineas', [MerchandiseRequestController::class, 'updateLines'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('merchandise-requests.lines.update');
    Route::post('/solicitudes-mercancia/{merchandiseRequest}/autorizacion-logistica', [LogisticsPreparationController::class, 'store'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('merchandise-requests.logistics-preparation.store');
    Route::post('/solicitudes-mercancia/{merchandiseRequest}/reservas', [StockReservationController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('merchandise-requests.reservations.store');
    Route::get('/solicitudes-mercancia/{merchandiseRequest}', [MerchandiseRequestController::class, 'show'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('merchandise-requests.show');
    Route::patch('/solicitudes-mercancia/{merchandiseRequest}/cancelar', [MerchandiseRequestController::class, 'cancel'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('merchandise-requests.cancel');
    Route::patch('/solicitudes-mercancia/{merchandiseRequest}/estado', [MerchandiseRequestController::class, 'updateStatus'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('merchandise-requests.update-status');
    Route::get('/solicitudes-mercancia/{merchandiseRequest}/preparacion-pdf', [MerchandiseRequestController::class, 'preparationPdf'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('merchandise-requests.preparation-pdf');

    Route::middleware('minimum.role:'.Role::ADMINISTRACION)->prefix('avisos-entrada')->name('inbound-notices.')->group(function (): void {
        Route::get('/', [InboundNoticeController::class, 'index'])->name('index');
        Route::get('/crear', [InboundNoticeController::class, 'create'])->name('create');
        Route::get('/alertas', [InboundNoticeAlertController::class, 'index'])->name('alerts.index');
        Route::get('/alertas/{alert}', [InboundNoticeAlertController::class, 'show'])->whereNumber('alert')->name('alerts.show');
        Route::post('/alertas/{alert}/revisar', [InboundNoticeAlertController::class, 'review'])->whereNumber('alert')->name('alerts.review');
        Route::post('/', [InboundNoticeController::class, 'store'])->name('store');
        Route::get('/{inboundNotice}', [InboundNoticeController::class, 'show'])->whereNumber('inboundNotice')->name('show');
        Route::get('/{inboundNotice}/editar', [InboundNoticeController::class, 'edit'])->whereNumber('inboundNotice')->name('edit');
        Route::put('/{inboundNotice}', [InboundNoticeController::class, 'update'])->whereNumber('inboundNotice')->name('update');
        Route::post('/{inboundNotice}/entradas', [InboundNoticeController::class, 'link'])->whereNumber('inboundNotice')->name('link');
    });

    Route::get('/entradas', [GoodsReceiptController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.index');
    Route::post('/entradas/articulos', [GoodsReceiptController::class, 'quickCreateItem'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.items.quick-create');
    Route::post('/entradas/proveedores', [GoodsReceiptController::class, 'quickCreateSupplier'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.suppliers.quick-create');
    Route::get('/entradas/crear', [GoodsReceiptController::class, 'create'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.create');
    Route::get('/entradas/excel-ti-auto', [TiAutoGoodsReceiptExcelImportController::class, 'create'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.ti-auto-excel.create');
    Route::post('/entradas/excel-ti-auto', [TiAutoGoodsReceiptExcelImportController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.ti-auto-excel.store');
    Route::post('/entradas', [GoodsReceiptController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.store');
    Route::get('/entradas/{goodsReceipt}', [GoodsReceiptController::class, 'show'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.show');
    Route::get('/entradas/{goodsReceipt}/editar', [GoodsReceiptController::class, 'edit'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.edit');
    Route::put('/entradas/{goodsReceipt}', [GoodsReceiptController::class, 'update'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.update');
    Route::post('/entradas/{goodsReceipt}/lineas/{line}/cuarentena', [ReceiptQuarantineController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.quarantine.store');
    Route::get('/entradas/{goodsReceipt}/cuarentena/{quarantine}/evidencia', [ReceiptQuarantineController::class, 'evidence'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.quarantine.evidence');
    Route::patch('/entradas/{goodsReceipt}/cuarentena/{quarantine}/liberar', [ReceiptQuarantineController::class, 'release'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('goods-receipts.quarantine.release');
    Route::patch('/entradas/{goodsReceipt}/confirmar', [GoodsReceiptController::class, 'confirm'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.confirm');
    Route::patch('/entradas/{goodsReceipt}/cancelar', [GoodsReceiptController::class, 'cancel'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.cancel');
    Route::post('/entradas/{goodsReceipt}/documento', [GoodsReceiptController::class, 'attachDocument'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.attach-document');
    Route::get('/entradas/{goodsReceipt}/documento', [GoodsReceiptController::class, 'downloadDocument'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.document');
    Route::get('/etiquetas', [LabelController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('labels.index');
    Route::get('/etiquetas/entradas/{goodsReceipt}', [LabelController::class, 'goodsReceipt'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('labels.goods-receipt');
    Route::get('/etiquetas/entradas/{goodsReceipt}/lineas/{line}', [LabelController::class, 'goodsReceiptLine'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('labels.goods-receipt-line');
    Route::get('/etiquetas/stock/{stockPallet}', [LabelController::class, 'stockPallet'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('labels.stock-pallet');
    Route::delete('/entradas/{goodsReceipt}', [GoodsReceiptController::class, 'destroy'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('goods-receipts.destroy');
    Route::post('/entradas/{goodsReceipt}/ia-extraer', [GoodsReceiptController::class, 'extractAi'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.ai-extract');
    Route::post('/entradas/{goodsReceipt}/ia-aplicar', [GoodsReceiptController::class, 'applyAi'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('goods-receipts.ai-apply');

    Route::get('/mis-albaranes', [ClientGoodsReceiptDocumentController::class, 'index'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('client-goods-receipts.index');
    Route::get('/mis-albaranes/salidas/{goodsDispatch}/descargar', [ClientGoodsReceiptDocumentController::class, 'downloadDispatch'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('client-goods-receipts.dispatches.download');
    Route::get('/mis-albaranes/{goodsReceipt}/descargar', [ClientGoodsReceiptDocumentController::class, 'download'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('client-goods-receipts.download');

    Route::prefix('operaciones-diarias/preliquidacion')->name('logistics-billing.')
        ->middleware('minimum.role:'.Role::ADMINISTRACION)->group(function (): void {
            Route::get('/', [LogisticsBillingController::class, 'index'])->name('index');
            Route::get('/incidencias', [LogisticsBillingController::class, 'incidents'])->name('incidents');
            Route::post('/actualizar', [LogisticsBillingController::class, 'refresh'])->name('refresh');
            Route::post('/servicios', [LogisticsBillingController::class, 'addService'])->name('services');
            Route::post('/tarifas', [LogisticsBillingController::class, 'addRate'])->name('rates');
            Route::post('/extras', [LogisticsBillingController::class, 'addExtra'])->name('extras');
            Route::post('/consolidar', [LogisticsBillingController::class, 'close'])->name('close');
            Route::get('/exportar', [LogisticsBillingController::class, 'export'])->name('export');
            Route::get('/intercambio', [LogisticsBillingController::class, 'exchange'])->name('exchange');
            Route::get('/intercambio/estado', [LogisticsBillingController::class, 'exchangeStatus'])->name('exchange.status');
            Route::post('/intercambio/respuesta', [LogisticsBillingController::class, 'importExchange'])->name('exchange.import');
            Route::post('/intercambio/cobro', [LogisticsBillingController::class, 'importPayment'])->name('exchange.payment');
            Route::post('/corregir', [LogisticsBillingController::class, 'correctDraft'])->name('correct');
            Route::post('/ajustes', [LogisticsBillingController::class, 'adjust'])->name('adjustments');
            Route::post('/externo', [LogisticsBillingController::class, 'external'])->name('external');
            Route::post('/compartir', [LogisticsBillingController::class, 'share'])->name('share');
            Route::post('/tareas', [LogisticsBillingController::class, 'createWork'])->name('work.create');
            Route::post('/tareas/{id}/revisar', [LogisticsBillingController::class, 'approveWork'])->whereNumber('id')->name('work.approve');
            Route::post('/simular', [LogisticsBillingController::class, 'simulate'])->name('simulate');
        });

    Route::get('/operaciones-diarias', [DailyOperationController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('daily-operations.index');
    Route::get('/operaciones-diarias/servicios-ejecutados', [ExecutedServiceReportController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('daily-operations.executed-services');
    Route::post('/operaciones-diarias/dia', [DailyOperationController::class, 'upsertDay'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('daily-operations.day.upsert');
    Route::post('/operaciones-diarias/lineas', [DailyOperationController::class, 'storeLine'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('daily-operations.lines.store');
    Route::post('/operaciones-diarias/recalcular', [DailyOperationController::class, 'recalculate'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('daily-operations.recalculate');
    Route::post('/operaciones-diarias/{dailyOperationDay}/ajustar-base-historica', [DailyOperationController::class, 'adjustHistoricalBase'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('daily-operations.historical-base.adjust');
    Route::put('/operaciones-diarias/lineas/{dailyOperationLine}', [DailyOperationController::class, 'updateLine'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('daily-operations.lines.update');
    Route::delete('/operaciones-diarias/lineas/{dailyOperationLine}', [DailyOperationController::class, 'destroyLine'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('daily-operations.lines.destroy');

    Route::get('/bookings', [BookingController::class, 'index'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.index');
    Route::get('/bookings/calendario', [BookingController::class, 'calendar'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.calendar');
    Route::get('/bookings/crear', [BookingController::class, 'create'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.create');
    Route::post('/bookings', [BookingController::class, 'store'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.store');
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.show');
    Route::get('/bookings/{booking}/editar', [BookingController::class, 'edit'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.edit');
    Route::put('/bookings/{booking}', [BookingController::class, 'update'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.update');
    Route::patch('/bookings/{booking}/estado', [BookingController::class, 'updateStatus'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.update-status');
    Route::patch('/bookings/{booking}/google-calendar/reintentar', [BookingController::class, 'retryGoogleCalendarSync'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('bookings.google-calendar.retry');
    Route::delete('/bookings/{booking}', [BookingController::class, 'destroy'])
        ->middleware('minimum.role:'.Role::CLIENTE)
        ->name('bookings.destroy');

    Route::get('/salidas', [GoodsDispatchController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.index');
    Route::get('/salidas/crear', [GoodsDispatchController::class, 'create'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.create');
    Route::prefix('transportista/entregas')->name('carrier-deliveries.')->middleware('minimum.role:'.Role::ALMACEN)->group(function (): void {
        Route::get('/', [CarrierDeliveryController::class, 'index'])->name('index');
        Route::get('/{shipment}', [CarrierDeliveryController::class, 'show'])->whereNumber('shipment')->name('show');
        Route::post('/{shipment}/firma', [CarrierDeliveryController::class, 'deliver'])->whereNumber('shipment')->name('deliver');
        Route::post('/{shipment}/incidencia', [CarrierDeliveryController::class, 'incident'])->whereNumber('shipment')->name('incident');
    });
    Route::prefix('gestion/transporte/vehiculos')->name('transport-vehicles.')
        ->middleware('minimum.role:'.Role::ADMINISTRACION)->group(function (): void {
            Route::get('/', [TransportVehicleController::class, 'index'])->name('index');
            Route::post('/', [TransportVehicleController::class, 'store'])->name('store');
            Route::get('/{vehicle}/editar', [TransportVehicleController::class, 'edit'])->whereNumber('vehicle')->name('edit');
            Route::put('/{vehicle}', [TransportVehicleController::class, 'update'])->whereNumber('vehicle')->name('update');
        });

    Route::prefix('salidas/expediciones')->name('dispatch-manifests.')
        ->middleware('minimum.role:'.Role::ALMACEN)->group(function (): void {
            Route::get('/', [DispatchManifestController::class, 'index'])->name('index');
            Route::get('/{manifest}', [DispatchManifestController::class, 'show'])->whereNumber('manifest')->name('show');
            Route::get('/documentos/{client}/{warehouse}/{dispatch}/albaran', [DispatchManifestController::class, 'downloadDeliveryNote'])
                ->whereNumber(['client', 'warehouse', 'dispatch'])->name('documents.delivery-note');
            Route::middleware('minimum.role:'.Role::ADMINISTRACION)->group(function (): void {
                Route::get('/documentos/{client}/{warehouse}/{dispatch}/deca', [DispatchManifestController::class, 'downloadDeca'])
                    ->whereNumber(['client', 'warehouse', 'dispatch'])->name('documents.deca');
                Route::post('/servicios', [DispatchManifestController::class, 'createService'])->name('services.store');
                Route::post('/', [DispatchManifestController::class, 'createManifest'])->name('store');
                Route::post('/{manifest}/salidas', [DispatchManifestController::class, 'assign'])->whereNumber('manifest')->name('assign');
                Route::post('/{manifest}/salidas/{dispatch}/reasignar', [DispatchManifestController::class, 'reassign'])->whereNumber(['manifest', 'dispatch'])->name('reassign');
                Route::post('/{manifest}/salidas/{dispatch}/transportista', [DispatchManifestController::class, 'carrier'])->whereNumber(['manifest', 'dispatch'])->name('carrier');
                Route::delete('/{manifest}/salidas/{dispatch}', [DispatchManifestController::class, 'unassign'])->whereNumber(['manifest', 'dispatch'])->name('unassign');
                Route::post('/{manifest}/firma', [DispatchManifestController::class, 'sign'])->whereNumber('manifest')->name('sign');
                Route::post('/{manifest}/salidas/{dispatch}/expedir', [DispatchManifestController::class, 'depart'])->whereNumber(['manifest', 'dispatch'])->name('depart');
                Route::post('/{manifest}/salidas/{dispatch}/entrega', [DispatchManifestController::class, 'deliver'])->whereNumber(['manifest', 'dispatch'])->name('deliver');
                Route::get('/{manifest}/salidas/{dispatch}/simulacion', [DispatchSimulationController::class, 'show'])->whereNumber(['manifest', 'dispatch'])->name('simulation');
                Route::get('/{manifest}/salidas/{dispatch}/simulacion/etiqueta', [DispatchSimulationController::class, 'label'])->whereNumber(['manifest', 'dispatch'])->name('simulation.label');
            });
        });
    Route::get('/salidas/word-ti-auto', [TiAutoWordDispatchImportController::class, 'create'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.ti-auto-word.create');
    Route::post('/salidas/word-ti-auto', [TiAutoWordDispatchImportController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.ti-auto-word.store');
    Route::post('/salidas', [GoodsDispatchController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.store');
    Route::get('/salidas/pedidos-pendientes', [GoodsDispatchController::class, 'pendingRequests'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.requests.index');
    Route::get('/salidas/pedidos/{merchandiseRequest}', [GoodsDispatchController::class, 'showRequest'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.requests.show');
    Route::post('/salidas/pedidos/{merchandiseRequest}/generar', [GoodsDispatchController::class, 'generateFromRequest'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.requests.generate');
    Route::patch('/salidas/pedidos/{merchandiseRequest}/cancelar', [GoodsDispatchController::class, 'cancelRequest'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.requests.cancel');
    Route::put('/salidas/pedidos/{merchandiseRequest}/direccion-entrega', [GoodsDispatchController::class, 'updateRequestDeliveryAddress'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.requests.delivery-address.update');
    Route::get('/salidas/{goodsDispatch}', [GoodsDispatchController::class, 'show'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.show');
    Route::patch('/salidas/{goodsDispatch}/confirmar-carga', [GoodsDispatchController::class, 'confirmLoading'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.confirm-loading');
    Route::patch('/salidas/{goodsDispatch}/estado', [GoodsDispatchController::class, 'updateStatus'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.update-status');
    Route::put('/salidas/{goodsDispatch}/camion-propio', [GoodsDispatchController::class, 'updateOwnTruck'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.own-truck.update');
    Route::get('/salidas/{goodsDispatch}/albaran', [GoodsDispatchController::class, 'deliveryNotePdf'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('dispatches.delivery-note');

    Route::get('/clientes', [ClientController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.index');
    Route::get('/clientes/crear', [ClientController::class, 'create'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.create');
    Route::post('/clientes', [ClientController::class, 'store'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.store');
    Route::get('/clientes/{client}/editar', [ClientController::class, 'edit'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.edit');
    Route::put('/clientes/{client}', [ClientController::class, 'update'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.update');
    Route::patch('/clientes/{client}/piloto-portal', [ClientController::class, 'updatePortalPilot'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.portal-pilot.update');
    Route::patch('/clientes/{client}/activar-desactivar', [ClientController::class, 'toggleActive'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.toggle-active');
    Route::get('/gestion/albaranes', [DeliveryNoteManagementController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('delivery-notes.management.index');
    Route::middleware('minimum.role:'.Role::ADMINISTRACION)
        ->prefix('gestion/albaranes/paquete')->name('delivery-notes.archive.')->group(function (): void {
            Route::post('/previsualizar', [DeliveryNoteArchiveController::class, 'preview'])
                ->middleware('throttle:10,1')->block(30, 10)->name('preview');
            Route::get('/', [DeliveryNoteArchiveController::class, 'review'])->name('review');
            Route::post('/descargar', [DeliveryNoteArchiveController::class, 'download'])
                ->middleware('throttle:10,1')->block(30, 10)->name('download');
        });
    Route::post('/clientes/{client}/emails-albaranes', [ClientController::class, 'storeReceiptEmailRecipient'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.receipt-emails.store');
    Route::delete('/clientes/{client}/emails-albaranes/{clientReceiptEmailRecipient}', [ClientController::class, 'destroyReceiptEmailRecipient'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.receipt-emails.destroy');
    Route::post('/clientes/{client}/emails-albaranes-salida', [ClientController::class, 'storeDispatchEmailRecipient'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.dispatch-emails.store');
    Route::delete('/clientes/{client}/emails-albaranes-salida/{clientDispatchEmailRecipient}', [ClientController::class, 'destroyDispatchEmailRecipient'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.dispatch-emails.destroy');
    Route::post('/clientes/{client}/emails-preparacion', [ClientController::class, 'storePreparationEmailRecipient'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.preparation-emails.store');
    Route::delete('/clientes/{client}/emails-preparacion/{clientPreparationEmailRecipient}', [ClientController::class, 'destroyPreparationEmailRecipient'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.preparation-emails.destroy');
    Route::post('/clientes/{client}/emails-avisos-stock', [ClientController::class, 'storeStockAlertEmailRecipient'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.stock-alert-emails.store');
    Route::delete('/clientes/{client}/emails-avisos-stock/{clientStockAlertEmailRecipient}', [ClientController::class, 'destroyStockAlertEmailRecipient'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('clients.stock-alert-emails.destroy');

    Route::get('/almacenes', [WarehouseController::class, 'index'])
        ->middleware('can:manage-warehouse-structures')
        ->name('warehouses.index');
    Route::get('/almacenes/crear', [WarehouseController::class, 'create'])
        ->middleware('can:manage-warehouse-structures')
        ->name('warehouses.create');
    Route::post('/almacenes', [WarehouseController::class, 'store'])
        ->middleware('can:manage-warehouse-structures')
        ->name('warehouses.store');
    Route::get('/almacenes/{warehouse}/editar', [WarehouseController::class, 'edit'])
        ->middleware('can:manage-warehouse-structures')
        ->name('warehouses.edit');
    Route::put('/almacenes/{warehouse}', [WarehouseController::class, 'update'])
        ->middleware('can:manage-warehouse-structures')
        ->name('warehouses.update');
    Route::patch('/almacenes/{warehouse}/activar-desactivar', [WarehouseController::class, 'toggleActive'])
        ->middleware('can:manage-warehouse-structures')
        ->name('warehouses.toggle-active');

    Route::get('/proveedores', [SupplierController::class, 'index'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('suppliers.index');
    Route::get('/proveedores/crear', [SupplierController::class, 'create'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('suppliers.create');
    Route::post('/proveedores', [SupplierController::class, 'store'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('suppliers.store');
    Route::get('/proveedores/{supplier}/editar', [SupplierController::class, 'edit'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('suppliers.edit');
    Route::put('/proveedores/{supplier}', [SupplierController::class, 'update'])
        ->middleware('minimum.role:'.Role::ALMACEN)
        ->name('suppliers.update');
    Route::patch('/proveedores/{supplier}/activar-desactivar', [SupplierController::class, 'toggleActive'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('suppliers.toggle-active');

    require __DIR__.'/operators.php';
    require __DIR__.'/operators-activity.php';

    Route::get('/usuarios', [UserManagementController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('users.index');
    Route::get('/usuarios/{user}/editar', [UserManagementController::class, 'edit'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('users.edit');
    Route::put('/usuarios/{user}', [UserManagementController::class, 'update'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('users.update');
    Route::patch('/usuarios/{user}/activar-desactivar', [UserManagementController::class, 'toggleActive'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('users.toggle-active');

    Route::get('/solicitudes-acceso', [AccessRequestController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('access-requests.index');
    Route::get('/solicitudes-acceso/{accessRequest}', [AccessRequestController::class, 'show'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('access-requests.show');
    Route::patch('/solicitudes-acceso/{accessRequest}/aprobar', [AccessRequestController::class, 'approve'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('access-requests.approve');
    Route::patch('/solicitudes-acceso/{accessRequest}/rechazar', [AccessRequestController::class, 'reject'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('access-requests.reject');

    Route::get('/auditoria', [AuditController::class, 'index'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('audit.index');
    Route::post('/auditoria/limpieza/previsualizar', [AuditController::class, 'previewCleanup'])
        ->middleware('minimum.role:'.Role::ADMINISTRACION)
        ->name('audit.cleanup.preview');
    Route::post('/auditoria/limpieza/ejecutar', [AuditController::class, 'executeCleanup'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('audit.cleanup.execute');
    Route::post('/auditoria/limpieza-archivos', [AuditController::class, 'executeDocumentCleanup'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('audit.documents-cleanup.execute');

    Route::get('/backups', [BackupController::class, 'index'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('backups.index');
    Route::post('/backups', [BackupController::class, 'store'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('backups.store');
    Route::get('/backups/{backup}/download', [BackupController::class, 'download'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('backups.download');
    Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])
        ->middleware('minimum.role:'.Role::SUPERADMIN)
        ->name('backups.destroy');
});
