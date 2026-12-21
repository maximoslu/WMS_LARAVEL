<?php

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Http\Middleware\IntegrationLabEnabled;
use App\Services\ClientPortal\PortalReports;
use App\Services\Integrations\IntegrationQueue;
use App\Services\Integrations\IntegrationReconciliation;
use App\Services\OperationalTasks\WarehouseTaskAutomation;
use App\Services\Stock\InventoryCountScheduler;
use App\Services\Stock\PickingReplenishments;
use App\Services\Stock\PickingShortageCounts;
use App\Services\Stock\StockReservations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('wms:stock-alerts:evaluate --apply')
    ->dailyAt('06:00')
    ->withoutOverlapping();

Schedule::command('wms:backups:stock-snapshots')
    ->dailyAt('02:15')
    ->withoutOverlapping();

Schedule::command('wms:backups:create --type=database')
    ->dailyAt('02:30')
    ->withoutOverlapping();

Schedule::command('wms:backups:prune --days=365 --type=stock_snapshot_daily --apply')
    ->dailyAt('03:00')
    ->withoutOverlapping();

Schedule::command('wms:stock-imports:prune-temp --hours=24 --apply')
    ->dailyAt('03:15')
    ->withoutOverlapping();

Artisan::command('wms:stock-reservations:expire', function (StockReservations $reservations) {
    $this->info($reservations->expireDue().' reservas caducadas.');
})->purpose('Libera las reservas vencidas sin carga física registrada');

Schedule::command('wms:stock-reservations:expire')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('wms:warehouse-tasks:sync', function (WarehouseTaskAutomation $automation): void {
    $result = $automation->run();
    $this->info(json_encode($result, JSON_THROW_ON_ERROR));
})->purpose('Publica tareas desde documentos de los ámbitos de almacén habilitados');

Schedule::command('wms:warehouse-tasks:sync')->everyMinute()->withoutOverlapping()
    ->when(fn (): bool => collect(config('warehouse_tasks.scopes'))->contains(fn (array $scope): bool => ($scope['enabled'] ?? false) === true));

Artisan::command('wms:inventory-counts:generate', function (InventoryCountScheduler $scheduler) {
    $this->info($scheduler->runDue().' recuentos cíclicos creados.');
})->purpose('Genera los recuentos de inventario programados');

Schedule::command('wms:inventory-counts:generate')->dailyAt('06:15')->withoutOverlapping();

Artisan::command('wms:inventory-counts:picking-shortages', function (PickingShortageCounts $shortages) {
    $this->info($shortages->generate().' recuentos por faltantes de picking creados.');
})->purpose('Genera recuentos desde faltantes de picking confirmados');

Schedule::command('wms:inventory-counts:picking-shortages')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('wms:picking-replenishments:plan', function (PickingReplenishments $replenishments): void {
    $this->info($replenishments->automatic().' reposiciones planificadas.');
})->purpose('Planifica reposiciones de picking para las rutas automáticas habilitadas');

Schedule::command('wms:picking-replenishments:plan')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('wms:portal-reports:generate', function (PortalReports $reports): void {
    $this->info('Informes generados: '.$reports->generateDue());
});
Schedule::command('wms:portal-reports:generate')->everyFifteenMinutes()
    ->when(EnsureClientPortalSelfService::enabled(...))->withoutOverlapping();
Artisan::command('integrations:work {--limit=25}', function (IntegrationQueue $queue): int {
    if (! IntegrationLabEnabled::enabled()) {
        $this->error('El laboratorio de integraciones está desactivado.');

        return 1;
    }

    $this->info($queue->work(max(1, min(100, (int) $this->option('limit')))).' operaciones procesadas.');

    return 0;
})->purpose('Procesa operaciones de integración de laboratorio con vencimiento cumplido');

Artisan::command('integrations:reconcile {--connection=}', function (IntegrationReconciliation $reconciliation): int {
    if (! IntegrationLabEnabled::enabled()) {
        $this->error('El laboratorio de integraciones está desactivado.');

        return 1;
    }

    $id = $this->option('connection');
    $result = $reconciliation->run($id === null ? null : (int) $id);
    $this->info($result['changes'].' cambios y '.$result['discrepancies'].' diferencias de tienda conciliadas.');

    return 0;
})->purpose('Registra cambios y concilia tiendas de laboratorio');

Schedule::command('integrations:reconcile')->everyFifteenMinutes()
    ->when(IntegrationLabEnabled::enabled(...))->withoutOverlapping();
