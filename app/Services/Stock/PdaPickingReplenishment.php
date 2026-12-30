<?php

namespace App\Services\Stock;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\PickingReplenishment;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\LocationIntegrityService;
use App\Support\Locations\LocationCode;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockBatchIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PdaPickingReplenishment
{
    public function __construct(
        private readonly StockBatchRelocationService $relocations,
        private readonly InventoryMovementService $movements,
        private readonly StockAvailability $availability,
        private readonly LocationIntegrityService $locations,
        private readonly AuditLogService $audit,
        private readonly OperationalCapacity $capacity,
    ) {}

    public function visible(array $scope): Builder
    {
        abort_unless(PickingReplenishments::enabled(), 404);

        return PickingReplenishment::query()->where('operator_id', $scope['user']->id)
            ->whereHas('rule', fn (Builder $query) => $query->where('client_id', $scope['client_id'])->where('warehouse_id', $scope['warehouse_id']));
    }

    public function execute(array $scope, int $id, array $data): string
    {
        // Caller locks the authorized PDA identity. Administrative operations use the same rule/job order.
        $candidate = $this->visible($scope)->findOrFail($id);
        $rule = $candidate->rule()->lockForUpdate()->firstOrFail();
        $job = $this->visible($scope)->lockForUpdate()->findOrFail($id);
        $device = $scope['device']->id;
        $key = strtolower($data['operation_key']);
        $action = $data['action'];
        $readingHash = hash('sha256', json_encode([LocationCode::normalize($data['location'] ?? null),
            mb_strtoupper(trim($data['sku'] ?? '')), LotNormalizer::normalize($data['lot'] ?? null),
            (int) ($data['quantity'] ?? 0)], JSON_THROW_ON_ERROR));

        if ($action === 'confirm' && $job->inventory_movement_id && $job->confirmation_key === $key && $job->pda_device_id === $device) {
            abort_unless(hash_equals($job->confirmation_reading, $readingHash), 409, 'El comprobante corresponde a otra lectura.');

            return 'Traslado registrado. Comprobante '.$job->inventory_movement_id.'.';
        }

        abort_if($job->closed_at, 409, 'La reposición ya está cerrada.');
        abort_if($job->pda_device_id !== null && $job->pda_device_id !== $device, 409, 'La acción física se inició desde otra PDA.');
        if ($action === 'incident') {
            abort_unless($job->started_at && $job->incident_reason === null, 409);
            $job->update(['incident_reason' => $data['reason']]);

            return 'Incidencia registrada. Mantén la mercancía bajo custodia hasta conciliar.';
        }
        abort_if($job->incident_reason !== null, 409, 'La incidencia requiere conciliación de Administración.');

        $ids = [(int) $job->assessment['origin_id'], (int) $job->assessment['destination_id']];
        $locations = Location::query()->where('warehouse_id', $rule->warehouse_id)->whereKey($ids)
            ->whereNotIn('id', DB::table('pilot_location_write_guards')->select('location_id'))
            ->with('warehouse')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $origin = $locations->get($ids[0]);
        $destination = $locations->get($ids[1]);
        abort_unless($origin && $destination && $this->locations->isLocationCompatibleWithClient($origin, $rule->client_id)
            && $this->locations->isLocationCompatibleWithClient($destination, $rule->client_id), 409, 'Revisa la ruta de reposición.');

        if ($action === 'start') {
            if ($job->started_at) {
                abort_unless($job->start_key === $key && hash_equals($job->start_reading, $readingHash), 409,
                    'La instrucción ya está en curso. Comprueba el estado físico.');

                return 'Instrucción recuperada. Comprueba el estado físico antes de mover mercancía.';
            }

            $source = StockPallet::query()->lockForUpdate()->findOrFail($job->stock_pallet_id);
            $this->validateStock($source, $job, $origin, $destination, $data);
            $this->capacity->assertAdmission($destination, $source->item, $this->capacity->stockLoad($source, $job->quantity_units, []), 'replenishment');
            $job->update(['started_at' => now(), 'pda_device_id' => $device, 'start_key' => $key,
                'start_reading' => $readingHash, 'physical_fingerprint' => $this->stockFingerprint($source)]);

            return 'Traslada la cantidad indicada y confirma en el destino.';
        }

        abort_unless($job->started_at && $job->pda_device_id === $device, 409, 'Inicia la instrucción desde la PDA asignada.');
        if (! LocationCodeAlias::matches($destination, $data['location']) || (int) $data['quantity'] !== $job->quantity_units) {
            throw ValidationException::withMessages(['location' => 'Coteja el destino y la cantidad exacta de la instrucción.']);
        }

        $before = null;
        $transfer = $this->relocations->splitFullPallets($job->stock_pallet_id, [[
            'location' => $destination, 'pallets' => 0, 'units' => $job->quantity_units, 'error_key' => 'quantity',
        ]], $scope['user'], function (StockPallet $source) use ($job, $origin, $destination, &$before): void {
            $this->validateStock($source, $job, $origin, $destination);
            abort_unless(hash_equals($job->physical_fingerprint, $this->stockFingerprint($source)), 409,
                'La partida cambió tras la instrucción. Mantén la custodia y registra una incidencia.');
            $before = $this->movements->snapshot($source);
        });
        $correlation = $this->audit->correlationId();
        $before['units'] = $job->quantity_units;
        $destinationBatch = $transfer['transfers'][0]['stock_pallet'];
        $after = array_replace($this->movements->snapshot($destinationBatch), ['units' => $job->quantity_units]);
        $movement = $this->movements->record($before, $after, InventoryMovement::TRANSFER, 'picking-replenishment:'.$job->id, $correlation,
            source: $job, user: $scope['user'], metadata: ['source_stock_pallet_id' => $job->stock_pallet_id, 'pda_device_id' => $device]);
        $job->update(['closed_at' => now(), 'closed_by' => $scope['user']->id, 'confirmation_key' => $key,
            'confirmation_reading' => $readingHash, 'inventory_movement_id' => $movement->id]);
        $this->audit->record('picking_replenishment_transferred', 'stock', 'Reposición confirmada en destino.',
            auditable: $job, user: $scope['user'], clientId: $rule->client_id, newValues: ['inventory_movement_id' => $movement->id],
            correlationId: $correlation);

        return 'Traslado registrado. Comprobante '.$movement->id.'.';
    }

    private function validateStock(StockPallet $source, PickingReplenishment $job, Location $origin, Location $destination, ?array $reading = null): void
    {
        $rule = $job->rule;
        abort_unless($source->client_id === $rule->client_id && $source->item_id === $rule->item_id
            && $source->location_id === $origin->id && $source->active
            && $source->canSplitLooseUnits() && ! $source->serial_tracked
            && ! str_starts_with((string) $source->blocked_reason, ReceiptQuarantineCase::BATCH_MARKER)
            && ! $source->logisticUnits()->inStock()->lockForUpdate()->first(), 409, 'La partida de origen requiere revisión.');
        GuidedPicking::assertBatchRelocatable($source->id, 'location');
        $holds = StockReservation::query()->active()->where('stock_pallet_id', $source->id)->orderBy('id')->lockForUpdate()->get();
        $loads = $this->availability->preparations(collect([$source->id]), current: true)->get($source->id, collect());
        $atPicking = StockPallet::query()->where('client_id', $rule->client_id)->where('item_id', $rule->item_id)
            ->where('location_id', $destination->id)->where('active', true)->orderBy('id')->lockForUpdate()->get(['quantity_units']);
        abort_unless($loads->isEmpty() && $this->availability->eligibleUnits($source) - $holds->sum('remaining_units') >= $job->quantity_units
            && $atPicking->sum('quantity_units') + $job->quantity_units <= $job->assessment['maximum_units'], 409,
            'Cambió la disponibilidad, la preparación o el máximo de picking.');
        if ($reading !== null && (! LocationCodeAlias::matches($origin, $reading['location'])
            || mb_strtoupper(trim($reading['sku'])) !== mb_strtoupper($source->item->sku)
            || LotNormalizer::normalize($reading['lot'] ?? null) !== $source->lot)) {
            throw ValidationException::withMessages(['location' => 'Lee la ubicación, la referencia y el lote del origen indicado.']);
        }
    }

    private function stockFingerprint(StockPallet $stock): string
    {
        return hash('sha256', StockBatchIdentity::fromStockPallet($stock)->hash().':'.$stock->quantity_units);
    }
}
