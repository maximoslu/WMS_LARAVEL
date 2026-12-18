<?php

use App\Services\ClientPortal\PortalReports;
use App\Services\Stock\InventoryCountScheduler;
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

Artisan::command('wms:inventory-counts:generate', function (InventoryCountScheduler $scheduler) {
    $this->info($scheduler->runDue().' recuentos cíclicos creados.');
})->purpose('Genera los recuentos de inventario programados');

Schedule::command('wms:inventory-counts:generate')->dailyAt('06:15')->withoutOverlapping();

Artisan::command('wms:inventory-counts:picking-shortages', function (PickingShortageCounts $shortages) {
    $this->info($shortages->generate().' recuentos por faltantes de picking creados.');
})->purpose('Genera recuentos desde faltantes de picking confirmados');

Schedule::command('wms:inventory-counts:picking-shortages')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('wms:portal-reports:generate', function (PortalReports $reports): void {
    $this->info('Informes generados: '.$reports->generateDue());
});
Schedule::command('wms:portal-reports:generate')->everyFifteenMinutes()->withoutOverlapping();
