<?php

declare(strict_types=1);

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\StockPallet;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$cohort = getenv('WMS_MOBILE_RELOCATION_COHORT');
$server = getenv('WMS_MOBILE_RELOCATION_ISOLATED_UUID');
if (! is_string($cohort) || ! preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) || ! is_string($server)) {
    fwrite(STDERR, "Falta la identificación del recinto aislado de reubicación.\n");
    exit(64);
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    if (! Str::isUuid($server) || ! MobileLabBoundary::hasMarkedSchema() || config('mobile.relocations_enabled') !== true
        || ! hash_equals(strtolower($server), strtolower((string) DB::scalar('SELECT @@server_uuid')))) {
        throw new RuntimeException('Instancia de laboratorio incompatible.');
    }

    DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $result = DB::transaction(function () use ($cohort): array {
        $receipt = GoodsReceipt::query()->where('receipt_number', 'MOB-'.$cohort.'-ENT')->whereHas(
            'client', fn ($query) => $query->where('code', 'MOB-AURORA'),
        )->sole();
        $lines = $receipt->lines()->orderBy('sku')->get();
        if ($lines->count() !== 2 || ! $receipt->hasStockApplied()) {
            throw new RuntimeException('Sin entrada sintética confirmada.');
        }

        return $lines->map(function ($line) use ($receipt): array {
            $batch = StockPallet::query()->where('client_id', $receipt->client_id)
                ->where('item_id', $line->item_id)->where('goods_receipt_id', $receipt->id)->sole();
            $movements = InventoryMovement::query()->where('stock_pallet_id', $batch->id)->orderBy('id')->get();
            $transfer = $movements->firstWhere('movement_type', InventoryMovement::TRANSFER);
            $confirmed = DB::table('mobile_operation_receipts')->where('operation', 'stock.relocate')
                ->where('client_id', $batch->client_id)->where('subject_id', $batch->id)->sole();
            if ($movements->count() !== 2 || $movements[0]->movement_type !== InventoryMovement::RECEIPT
                || (int) $movements[0]->units_delta !== 7 || $transfer === null || (int) $transfer->units_delta !== 0
                || (int) $batch->quantity_units !== 7 || ! $batch->active
                || (int) $transfer->from_location_id !== (int) $line->location_id
                || (int) $transfer->to_location_id !== (int) $batch->location_id
                || (int) $confirmed->inventory_movement_id !== (int) $transfer->id || $confirmed->completed_at === null
                || $confirmed->correlation_id !== $transfer->correlation_id
                || DB::table('audit_logs')->where('event', 'stock_batch_relocated')
                    ->where('source', 'mobile')->where('correlation_id', $transfer->correlation_id)->count() !== 1) {
                throw new RuntimeException('El movimiento, saldo, recibo y auditoría no concilian.');
            }

            return ['sku' => $line->sku, 'unidades' => 7, 'traslados' => 1, 'delta_traslado' => 0, 'recibos' => 1];
        })->all();
    });

    echo json_encode(['cohorte' => $cohort, 'resultados' => $result], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "No se pudo conciliar la cohorte sintética de reubicación.\n");
    exit(1);
}
