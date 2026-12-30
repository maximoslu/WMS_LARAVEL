<?php

declare(strict_types=1);

namespace App\Services\Locations\Pilot;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\OperationalTask;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\LocationEligibility;
use App\Services\Locations\Eligibility\LocationMeasures;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Services\Locations\Eligibility\RecordedLocationStock;
use App\Services\Locations\LocationIntegrityService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\StockAvailability;
use App\Services\Stock\StockBatchRelocationService;
use App\Services\Stock\StockPutaway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class GuidedPilotTransfer
{
    public const SOURCE_TYPE = 'pilot_putaway';

    public function __construct(
        private readonly TaskAccess $access,
        private readonly LocationCapacityLock $locations,
        private readonly LocationIntegrityService $integrity,
        private readonly LocationAccreditation $accreditation,
        private readonly RecordedLocationStock $stock,
        private readonly LocationEligibility $eligibility,
        private readonly PalletCapacity $pallets,
        private readonly OperationalCapacity $operationalCapacity,
        private readonly StockBatchRelocationService $relocation,
        private readonly PilotReplenishmentRoute $replenishmentRoutes,
        private readonly StockAvailability $availability,
        private readonly InventoryMovementService $movements,
    ) {}

    /**
     * Confirm the server-authored intent for this physical step. The caller owns the
     * outer transaction and records the PDA step and its receipt before committing.
     */
    public function confirm(
        User $user,
        int $taskId,
        int $stepId,
        ?string $assignmentId,
        ?string $sessionHash,
        string $operationKey,
        bool $reconcile = false,
    ): InventoryMovement {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('El traslado guiado exige la transacción del paso físico.');
        }

        abort_unless(Str::isUuid($operationKey), 422, 'El traslado requiere un UUID de operación.');
        $operationKey = strtolower($operationKey);

        return DB::transaction(function () use ($user, $taskId, $stepId, $assignmentId, $sessionHash, $operationKey, $reconcile): InventoryMovement {
            $actor = $this->access->actor($user);
            $task = OperationalTask::query()->lockForUpdate()->findOrFail($taskId);
            $integrated = $task->source_type === StockPutaway::SOURCE;
            abort_unless($integrated || $task->source_type === self::SOURCE_TYPE, 404);
            $this->access->view($actor, $task, lock: true);
            if ($reconcile) {
                abort_unless($integrated && $actor->canAccessRole(Role::ADMINISTRACION), 403);
                abort_unless(filled($task->assignment_id) && ! $task->hasActiveAssignment(), 409, 'La asignación todavía está vigente.');
                $assignmentId = $task->assignment_id;
            } else {
                abort_unless($actor->hasRole(Role::ALMACEN) && (int) $task->assignee_id === (int) $actor->id, 404);
                abort_unless($sessionHash !== null && $assignmentId !== null && $task->hasActiveAssignment()
                    && $task->assignment_id === $assignmentId && hash_equals((string) $task->assignment_session_hash, $sessionHash),
                    409, 'La asignación del traslado no está vigente.');
            }

            $step = $task->steps()->lockForUpdate()->findOrFail($stepId);
            $moves = DB::table('pilot_guided_moves');
            $intent = (clone $moves)->where('operational_task_step_id', $step->id)->lockForUpdate()->first();
            abort_unless($step->kind === 'physical' && $intent, 409, 'El paso carece de una orden de traslado autorizada.');
            $replenishment = $intent->waiting_location_id !== null;
            $originId = (int) ($intent->waiting_location_id ?? $intent->origin_location_id);
            $metadata = ['operation_key' => $operationKey];
            if ($integrated) {
                $putaway = DB::table('stock_putaways')->where('operational_task_id', $task->id)->lockForUpdate()->first();
                abort_unless($putaway && (int) $putaway->origin_location_id === $originId
                    && ($replenishment
                        ? $intent->origin_location_id === null && (int) $putaway->replenishment_destination_id === (int) $intent->destination_location_id
                        : $putaway->replenishment_destination_id === null)
                    && (int) ($putaway->held_location_id ?? $intent->destination_location_id) === (int) $intent->destination_location_id
                    && ($putaway->held_location_id !== null || $putaway->transfer_id !== null),
                    409, 'La orden física ya no corresponde al paso.');
                $receipt = InventoryMovement::query()->whereKey($putaway->receipt_movement_id)
                    ->where('movement_type', InventoryMovement::RECEIPT)->where('stock_pallet_id', $intent->stock_pallet_id)
                    ->where('source_type', (new GoodsReceipt)->getMorphClass())->where('source_id', $task->source_id)
                    ->where('source_line_id', $step->source_ref)->where('client_id', $task->client_id)
                    ->where('warehouse_id', $task->warehouse_id)->firstOrFail();
                $metadata['receipt_movement_id'] = $receipt->id;
                if ($putaway->replenishment_transfer_id !== null) {
                    $metadata['replenishment_transfer_id'] = (int) $putaway->replenishment_transfer_id;
                }
            } else {
                abort_unless(! $replenishment && (int) $task->source_id === (int) $intent->stock_pallet_id
                    && (int) $step->source_ref === (int) $intent->stock_pallet_id, 409);
            }

            if ($intent->inventory_movement_id !== null) {
                abort_unless($intent->operation_key === $operationKey, 409, 'El paso ya está confirmado con otro UUID.');
                $movement = InventoryMovement::query()->findOrFail($intent->inventory_movement_id);
                abort_unless((int) $movement->user_id === (int) $actor->id
                    && hash_equals((string) $intent->confirmed_assignment_hash, hash('sha256', $assignmentId)), 409, 'El comprobante pertenece a otra asignación.');

                return $movement;
            }

            $validStates = $reconcile
                ? [OperationalTask::IN_PROGRESS, OperationalTask::PAUSED, OperationalTask::INCIDENT]
                : [OperationalTask::IN_PROGRESS];
            abort_unless(in_array($task->status, $validStates, true) && $step->status === OperationalTask::IN_PROGRESS
                && $intent->writer_connection === null && $intent->operation_key === null, 409, 'El paso físico no está disponible.');

            $clientId = (int) $task->client_id;
            $warehouseId = (int) $task->warehouse_id;
            $client = Client::query()->whereKey($clientId)->where('active', true)->sharedLock()->first();
            $warehouse = Warehouse::query()->whereKey($warehouseId)->where('client_id', $clientId)->where('active', true)->sharedLock()->first();
            abort_unless($client && $warehouse, 404);

            $destinationId = (int) $intent->destination_location_id;
            abort_if($originId === $destinationId, 409, 'El origen y el destino deben ser distintos.');
            $ids = [$originId, $destinationId];
            $locations = $this->locations->acquire($ids, $warehouseId)->keyBy('id');
            $protected = DB::table('pilot_active_locations')->whereIn('location_id', $ids)
                ->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
                ->where('product_units_reconciled', true)->sharedLock()->get();
            abort_unless($locations->count() === 2, 404);
            $origin = $locations->get($originId);
            $destination = $locations->get($destinationId);
            abort_unless($replenishment
                ? $this->replenishmentRoutes->enabled($clientId, $warehouseId, $origin, $destination, true)
                : $protected->count() === 2, 404);
            abort_unless($this->integrity->isCanonicalActiveLocation($origin)
                && $this->integrity->isCanonicalActiveLocation($destination), 409, 'El origen o el destino requiere conciliación.');
            abort_if($this->accreditation->operationalUse($origin, currentRead: true) === LocationUse::Quarantine,
                409, 'El origen pertenece al circuito de cuarentena.');

            $batch = $this->relocation->lockForRelocation((int) $intent->stock_pallet_id, $destination, validateCapacity: false);
            abort_unless((int) $batch->client_id === $clientId && (int) $batch->location_id === $originId
                && (int) $batch->quantity_units === (int) $intent->expected_units && (int) $batch->quantity_units > 0
                && $batch->status === StockPallet::STATUS_AVAILABLE && $batch->stock_category === StockPallet::CATEGORY_IN_USE,
                409, 'La partida o su cantidad ya no corresponde al paso autorizado.');
            if ($replenishment) {
                abort_if($this->availability->preparations(collect([$batch->id]), current: true)->get($batch->id, collect())->isNotEmpty(),
                    409, 'La unidad ya tiene una preparación o expedición en curso.');
            }

            $pallets = null;
            $positions = $integrated ? 1 : null;
            $facts = $this->accreditation->settings($destination, currentRead: true)?->facts ?? [];
            if (PalletCapacity::limit($facts) !== null) {
                $pallets = $this->pallets->read([$destinationId], current: true, exceptHold: $integrated ? $task->id : null)->get($destinationId);
                $positions = $this->operationalCapacity->stockLoad($batch)->pallets;
                $restriction = $this->pallets->restriction($pallets, $positions);
                abort_if($restriction !== null, 409, $restriction['message'] ?? '');
            }

            $decision = $this->eligibility->revalidate(
                $clientId,
                $warehouseId,
                $destinationId,
                [$intent->destination_type],
                null,
                new LocationMeasures(['product_units' => (int) $batch->quantity_units, ...($positions !== null ? ['logistic_units' => $positions] : [])]),
                $this->accreditation->reader(fn (Location $location, bool $currentRead): LocationMeasures => new LocationMeasures([
                    'product_units' => $this->stock->positiveProductUnits($location, $currentRead),
                    'logistic_units' => $this->pallets->used($pallets, fn () => $this->stock->identifiedLogisticUnits($location, $currentRead)),
                ])),
            );
            abort_unless($decision['status'] === 'eligible', 409, $decision['message']);

            if ($integrated) {
                $metadata['logistic_unit_codes'] = [$batch->logisticUnits()->inStock()->whereKey($putaway->logistic_unit_id)->valueOrFail('code')];
            }
            $before = $this->movements->snapshot($batch);
            $connection = DB::getDriverName() === 'mysql' ? DB::scalar('SELECT CONNECTION_ID()') : 0;
            (clone $moves)->where('id', $intent->id)->update([
                'writer_connection' => $connection,
                'operation_key' => $operationKey,
            ]);
            $affected = DB::table('stock_pallets')->where('id', $batch->id)->where('location_id', $originId)->update([
                'location_id' => $destinationId,
                'location_text' => $destination->code,
                'updated_at' => now(),
            ]);
            abort_unless($affected === 1, 409, 'La partida cambió antes de registrar el traslado.');
            (clone $moves)->where('id', $intent->id)->update(['writer_connection' => null]);

            $movement = $this->movements->record(
                before: $before,
                after: $this->movements->snapshot($batch->fresh()),
                movementType: InventoryMovement::TRANSFER,
                idempotencyKey: "pilot-guided-move:{$intent->id}",
                correlationId: $operationKey,
                source: $task,
                sourceLine: $step,
                user: $actor,
                metadata: $metadata,
                sourceLabel: $replenishment ? 'pilot_replenishment' : 'pilot_putaway',
            );
            $moves->where('id', $intent->id)->update([
                'inventory_movement_id' => $movement->id,
                'confirmed_assignment_hash' => hash('sha256', $assignmentId),
            ]);

            return $movement;
        });
    }
}
