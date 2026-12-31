<?php

namespace App\Services\Stock;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\LogisticUnit;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\LocationEligibility;
use App\Services\Locations\Eligibility\LocationMeasures;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Services\Locations\Eligibility\RecordedLocationStock;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Locations\Pilot\GuidedPilotTransfer;
use App\Services\Locations\Pilot\PilotReplenishmentRoute;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class StockPutaway
{
    public const SOURCE = 'putaway';

    public function __construct(
        private readonly LocationEligibility $eligibility,
        private readonly LocationAccreditation $accreditation,
        private readonly LocationCapacityLock $capacity,
        private readonly LocationIntegrityService $integrity,
        private readonly RecordedLocationStock $occupation,
        private readonly PalletCapacity $pallets,
        private readonly StockBatchRelocationService $relocation,
        private readonly StockAvailability $availability,
        private readonly GuidedPilotTransfer $transfer,
        private readonly PilotReplenishmentRoute $replenishmentRoutes,
        private readonly PutawayPilot $pilot,
        private readonly AuditLogService $audit,
    ) {}

    public static function intentRules(string $actions): array
    {
        return [
            'putaway' => ['prohibited_unless:action,'.$actions, 'sometimes', 'required', 'array:destination_id,unit,serials,location'],
            'putaway.destination_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'putaway.unit' => ['sometimes', 'required', 'regex:/^'.LogisticUnit::CODE_PATTERN.'$/D'],
            'putaway.serials' => ['sometimes', 'array', 'list', 'max:5000'],
            'putaway.serials.*' => ['required', 'string', 'distinct:strict', 'max:120'],
            'putaway.location' => ['sometimes', 'required', 'string', 'max:120'],
        ];
    }

    public function enabled(): bool
    {
        return $this->pilot->enabled();
    }

    public function assertPilotOpen(OperationalTask $task): void
    {
        $this->pilot->assertOpen($task->client_id, $task->warehouse_id);
    }

    public function replenishmentCandidates(int $client, int $warehouse, int $waitingId, int $destinationId): array
    {
        $waiting = Location::with('warehouse')->where('warehouse_id', $warehouse)->findOrFail($waitingId);
        $destination = Location::with('warehouse')->where('warehouse_id', $warehouse)->findOrFail($destinationId);
        abort_unless($this->replenishmentRoutes->enabled($client, $warehouse, $waiting, $destination), 404);
        $receipts = InventoryMovement::query()->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->where('location_id', $waitingId)->where('movement_type', InventoryMovement::RECEIPT)
            ->where('source_type', (new GoodsReceipt)->getMorphClass())
            ->whereIn('stock_pallet_id', StockPallet::query()->where('location_id', $waitingId)->where('active', true)->select('id'))
            ->orderBy('id')->get();
        $listed = [];
        foreach ($receipts as $receipt) {
            $unit = LogisticUnit::query()->inStock()->where('stock_pallet_id', $receipt->stock_pallet_id)
                ->whereNotIn('id', DB::table('stock_putaways')->whereNotNull('pending_replenishment_unit_id')->select('pending_replenishment_unit_id'))
                ->first();
            if ($unit === null) {
                continue;
            }
            $task = new OperationalTask(['client_id' => $client, 'warehouse_id' => $warehouse, 'source_id' => $receipt->source_id]);
            $row = (object) ['receipt_movement_id' => $receipt->id, 'origin_location_id' => $waitingId, 'logistic_unit_id' => $unit->id];
            try {
                [$batch] = $this->loadUnit($task, $row);
            } catch (ValidationException|NotFoundHttpException|ModelNotFoundException) {
                continue;
            }
            if ($this->availability->preparations(collect([$batch->id]))->get($batch->id, collect())->isEmpty()) {
                $listed[] = ['movement_id' => $receipt->id, 'unit_id' => $unit->id, 'code' => $unit->code,
                    'batch_id' => $batch->id, 'quantity_units' => $batch->quantity_units, 'lot' => $batch->lot];
            }
        }

        return ['waiting' => $waiting->fullDisplayLabel(), 'destination' => $destination->fullDisplayLabel(), 'units' => $listed];
    }

    public function register(OperationalTask $task, int $movementId, int $unitId, ?int $replenishmentDestination = null, ?int $replenishmentTransfer = null): void
    {
        $movement = InventoryMovement::query()->whereKey($movementId)->firstOrFail();
        $replenishment = $replenishmentDestination !== null;
        abort_if($replenishment && $replenishmentTransfer !== null, 422);
        $origin = $replenishmentTransfer === null ? $movement->location_id
            : $this->replenishedOrigin($task, $movementId, $unitId, $replenishmentTransfer);
        $row = (object) [
            'receipt_movement_id' => $movementId,
            'logistic_unit_id' => $unitId,
            'origin_location_id' => $origin,
            'replenishment_destination_id' => $replenishmentDestination,
            'replenishment_transfer_id' => $replenishmentTransfer,
            'putaway_slot' => $replenishment ? null : true,
            'pending_replenishment_unit_id' => $replenishment ? $unitId : null,
        ];
        $locations = $this->capacity->acquire($replenishment ? [(int) $origin, $replenishmentDestination] : [(int) $origin], $task->warehouse_id);
        abort_unless($locations->isNotEmpty(), 422,
            'El movimiento debe identificar una ubicación de origen.');
        if ($replenishment) {
            abort_unless($locations->count() === 2 && $this->replenishmentRoutes->enabled(
                $task->client_id, $task->warehouse_id, $locations->find($origin), $locations->find($replenishmentDestination), true
            ), 422, 'Selecciona una espera y un origen de reposición habilitados.');
        } elseif ($replenishmentTransfer === null) {
            abort_if(DB::table('pilot_replenishment_routes')->where('waiting_location_id', $origin)->sharedLock()->first(), 422,
                'La unidad en espera requiere un traslado de reposición comprobado.');
        }
        [$batch] = $this->loadUnit($task, $row, currentRead: true);
        if ($replenishment) {
            $this->relocation->lockForRelocation($batch->id, $locations->find($replenishmentDestination), validateCapacity: false);
            $this->assertNoPreparation($batch);
        }
        $step = $task->steps->sole();
        abort_unless($step->kind === 'physical' && $step->required && (int) $step->source_ref === (int) $movement->source_line_id, 422);
        DB::table('stock_putaways')->insert(['operational_task_id' => $task->id, ...((array) $row)]);
    }

    private function replenishedOrigin(OperationalTask $task, int $receipt, int $unit, int $transfer): int
    {
        $origin = DB::table('stock_putaways as replenishment')
            ->join('operational_tasks as task', 'task.id', '=', 'replenishment.operational_task_id')
            ->join('inventory_movements as move', 'move.id', '=', 'replenishment.transfer_id')
            ->where('task.client_id', $task->client_id)->where('task.warehouse_id', $task->warehouse_id)
            ->where('task.source_id', $task->source_id)->where('task.source_type', self::SOURCE)
            ->where('replenishment.receipt_movement_id', $receipt)->where('replenishment.logistic_unit_id', $unit)
            ->where('replenishment.transfer_id', $transfer)->where('move.movement_type', InventoryMovement::TRANSFER)
            ->whereColumn('move.to_location_id', 'replenishment.replenishment_destination_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_movements as newer')
                ->whereColumn('newer.stock_pallet_id', 'move.stock_pallet_id')
                ->where(fn ($q) => $q->whereColumn('newer.reversal_of_id', 'move.id')
                    ->orWhere(fn ($q) => $q->where('newer.movement_type', InventoryMovement::TRANSFER)->whereColumn('newer.id', '>', 'move.id'))))
            ->value('move.to_location_id');
        abort_unless($origin !== null, 422, 'El traslado de reposición no acredita el origen vigente de la unidad.');

        return (int) $origin;
    }

    public function view(OperationalTask $task, bool $includeHeldChecks = false): array
    {
        $row = $this->row($task);
        if ($row->held_location_id !== null) {
            $location = Location::with('warehouse')->findOrFail($row->held_location_id);
            $view = ['held' => ['id' => $location->id, 'label' => $location->fullDisplayLabel()]];
            if ($row->replenishment_destination_id !== null) {
                $view['origin'] = Location::with('warehouse')->findOrFail($row->origin_location_id)->fullDisplayLabel();
                $view['held']['unit'] = LogisticUnit::query()->whereKey($row->logistic_unit_id)->value('code');
                $view['held']['quantity_units'] = DB::table('pilot_guided_moves')
                    ->where('operational_task_step_id', $task->steps()->sole()->id)->value('expected_units');
            }

            if ($includeHeldChecks) {
                try {
                    [$batch] = $this->loadUnit($task, $row);
                    $view['origin'] = $batch->fullLocationLabel();
                    $view['serial_count'] = count($batch->serialNumbers());
                } catch (ValidationException) {
                    // Preserve the assigned destination when the physical result requires reconciliation.
                }
            }

            return $view;
        }
        try {
            [$batch, $unit] = $this->loadUnit($task, $row);
        } catch (ValidationException $exception) {
            return ['proposals' => [], 'message' => $exception->getMessage()];
        }

        return [
            'origin' => $batch->fullLocationLabel(),
            'serial_count' => count($batch->serialNumbers()),
            'proposals' => $this->proposals($task, $row, $unit),
        ];
    }

    public function issue(OperationalTask $task, array $intent): void
    {
        $row = $this->row($task);
        [$batch, $unit] = $this->loadUnit($task, $row);
        $this->verifyUnit($batch, $unit, $intent);
        $destinationId = $intent['destination_id'];
        $destination = $this->lockLocations($task, $row, $destinationId);
        $this->assertPilotOpen($task);
        [$batch, $unit] = $this->loadUnit($task, $row, currentRead: true);
        $this->verifyUnit($batch, $unit, $intent);
        abort_if($row->held_location_id !== null, 409);
        $occupied = DB::table('stock_putaways')->where('held_location_id', $destinationId)->lockForUpdate()->first();
        if ($occupied !== null) {
            $this->invalid('El destino ya tiene una instrucción física vigente.');
        }
        // Authorization of alternatives is separate from the operator's physical command.
        $suggested = $row->replenishment_destination_id ?? $row->preferred_location_id;
        $suggested = $suggested === null
            ? collect($this->proposals($task, $row, $unit))->firstWhere('status', 'eligible')['id'] ?? null
            : (int) $suggested;
        if ($destinationId !== $suggested) {
            $this->invalid('Actualiza la propuesta o solicita un desvío autorizado.');
        }
        $type = $this->checkCapacity($task, $row, $unit, $destination);
        $this->relocation->lockForRelocation($batch->id, $destination, validateCapacity: false);
        if ($row->replenishment_destination_id !== null) {
            $this->assertNoPreparation($batch);
        }
        DB::table('stock_putaways')->where('operational_task_id', $task->id)->update(['held_location_id' => $destinationId]);
        DB::table('pilot_guided_moves')->insert([
            'operational_task_step_id' => $task->steps->sole()->id,
            'stock_pallet_id' => $batch->id,
            'origin_location_id' => $row->replenishment_destination_id === null ? $row->origin_location_id : null,
            'waiting_location_id' => $row->replenishment_destination_id !== null ? $row->origin_location_id : null,
            'destination_location_id' => $destinationId,
            'expected_units' => $batch->quantity_units,
            'destination_type' => $type,
        ]);
    }

    public function confirm(OperationalTask $task, User $actor, array $intent, string $key, ?string $sessionHash = null, bool $reconcile = false): int
    {
        $row = $this->row($task);
        $destinationId = $intent['destination_id'];
        if ((int) $row->held_location_id !== $destinationId) {
            $this->invalid('Confirma el destino asignado a la instrucción física.');
        }
        $destination = $this->lockLocations($task, $row, $destinationId);
        if (! LocationCodeAlias::matches($destination, $intent['location'] ?? null)) {
            $this->invalid('El código leído no corresponde a la ubicación asignada.');
        }
        [$batch, $unit] = $this->loadUnit($task, $row, currentRead: true);
        $this->verifyUnit($batch, $unit, $intent);
        $movement = $this->transfer->confirm($actor, $task->id, $task->steps->sole()->id,
            $task->assignment_id, $sessionHash, $key, reconcile: $reconcile);
        DB::table('stock_putaways')->where('operational_task_id', $task->id)->update([
            'transfer_id' => $movement->id, 'held_location_id' => null, 'pending_replenishment_unit_id' => null,
        ]);

        return $movement->id;
    }

    public function reconcileAtOrigin(OperationalTask $task, array $intent): void
    {
        $row = $this->row($task);
        abort_unless($row->held_location_id !== null && $row->transfer_id === null, 409);
        $this->lockLocations($task, $row, (int) $row->held_location_id);
        [$batch, $unit] = $this->loadUnit($task, $row, currentRead: true);
        $this->verifyUnit($batch, $unit, $intent);
        if (! LocationCodeAlias::matches($batch->location, $intent['location'] ?? null)) {
            $this->invalid('Administración debe cotejar físicamente la mercancía en el origen.');
        }
        $removed = DB::table('pilot_guided_moves')->where('operational_task_step_id', $task->steps->sole()->id)
            ->whereNull('inventory_movement_id')->whereNull('operation_key')->whereNull('writer_connection')->delete();
        abort_unless($removed === 1, 409, 'El intento de traslado requiere conciliación.');
        DB::table('stock_putaways')->where('operational_task_id', $task->id)->update([
            'held_location_id' => null, 'pending_replenishment_unit_id' => null,
        ]);
    }

    public function instruction(OperationalTask $task): ?array
    {
        $row = $this->row($task);
        if ($row->held_location_id === null) {
            return null;
        }
        $locations = Location::with('warehouse')->whereKey([$row->origin_location_id, $row->held_location_id])->get()->keyBy('id');

        return [
            'origin_id' => (int) $row->origin_location_id,
            'origin' => $locations[$row->origin_location_id]->fullDisplayLabel(),
            'destination_id' => (int) $row->held_location_id,
            'destination' => $locations[$row->held_location_id]->fullDisplayLabel(),
            'logistic_unit_id' => (int) $row->logistic_unit_id,
        ];
    }

    public function closureOutcome(OperationalTask $task, OperationalTaskStep $step): string
    {
        $row = $this->row($task);
        abort_if($row->held_location_id !== null || $step->status === OperationalTask::IN_PROGRESS, 409,
            'Concilia la instrucción física antes de cerrar.');
        if ($step->status === OperationalTaskStep::CONFIRMED) {
            abort_unless($row->transfer_id !== null && (int) $row->transfer_id === (int) $step->evidence_id, 409,
                'Falta el comprobante del traslado.');

            return 'destination';
        }

        $last = $task->events()->where('operational_task_step_id', $step->id)->whereIn('action', ['start_step', 'reconcile_step'])
            ->latest('id')->first();
        abort_unless($row->transfer_id === null && ($last === null || ($last->action === 'reconcile_step'
            && ($last->result['step_status'] ?? null) === OperationalTask::PENDING)), 409, 'El resultado físico sigue pendiente.');
        if ($row->pending_replenishment_unit_id !== null) {
            DB::table('stock_putaways')->where('operational_task_id', $task->id)->update(['pending_replenishment_unit_id' => null]);
        }

        return $last === null ? 'not_started' : 'origin';
    }

    public function redirect(OperationalTask $task, User $actor, int $destinationId, string $reason): void
    {
        $row = $this->row($task);
        abort_if($row->replenishment_destination_id !== null, 422, 'La reposición solo admite el origen receptor habilitado.');
        abort_if($row->held_location_id !== null || $row->transfer_id !== null, 409, 'Primero concilia la instrucción física.');
        $destination = $this->lockLocations($task, $row, $destinationId);
        [, $unit] = $this->loadUnit($task, $row, currentRead: true);
        $this->checkCapacity($task, $row, $unit, $destination);
        DB::table('stock_putaways')->where('operational_task_id', $task->id)->update(['preferred_location_id' => $destinationId]);
        $this->audit->record('putaway_redirected', 'stock', 'Desvío de ubicación autorizado.', auditable: $task,
            user: $actor, clientId: $task->client_id, newValues: ['location_id' => $destinationId, 'reason' => $reason]);
    }

    private function row(OperationalTask $task): object
    {
        abort_unless($this->enabled() && $task->source_type === self::SOURCE, 404);

        return DB::table('stock_putaways')->where('operational_task_id', $task->id)->firstOrFail();
    }

    private function loadUnit(OperationalTask $task, object $row, bool $currentRead = false): array
    {
        if (($row->replenishment_transfer_id ?? null) !== null) {
            abort_unless((int) $row->origin_location_id === $this->replenishedOrigin($task,
                (int) $row->receipt_movement_id, (int) $row->logistic_unit_id, (int) $row->replenishment_transfer_id), 422);
        }
        $receipt = GoodsReceipt::query()->where('client_id', $task->client_id)->findOrFail($task->source_id);
        $movement = InventoryMovement::query()->whereKey($row->receipt_movement_id)->where('client_id', $task->client_id)
            ->where('source_type', $receipt->getMorphClass())->where('source_id', $receipt->id)
            ->where('warehouse_id', $task->warehouse_id)->where('movement_type', InventoryMovement::RECEIPT)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_movements as r')->whereColumn('r.reversal_of_id', 'inventory_movements.id'))
            ->firstOrFail();
        $batch = StockPallet::query()->with(['location.warehouse', 'item'])->where('client_id', $task->client_id)->findOrFail($movement->stock_pallet_id);
        $unit = LogisticUnit::query()->inStock()->where('client_id', $task->client_id)->where('stock_pallet_id', $batch->id)->findOrFail($row->logistic_unit_id);
        $batch->assertOutsideReceiptQuarantine();
        if (! $receipt->isConfirmed() || ! $receipt->hasStockApplied() || $this->availability->eligibleUnits($batch) === 0
            || $batch->stock_category !== StockPallet::CATEGORY_IN_USE
            || (int) $batch->location?->warehouse_id !== (int) $task->warehouse_id
            || ! $batch->location?->active || (int) $batch->location_id !== (int) $row->origin_location_id
            || (int) $movement->units_delta !== $batch->quantity_units || $unit->quantity() !== $batch->quantity_units
            || count($unit->contents['pieces']) !== 1
            || InventoryMovement::query()->where('stock_pallet_id', $batch->id)->where('id', '<>', $movement->id)
                ->where('movement_type', InventoryMovement::RECEIPT)->exists()
            || LogisticUnit::query()->inStock()->where('stock_pallet_id', $batch->id)->count() !== 1) {
            $this->invalid('La partida debe corresponder a una unidad logística íntegra, admitida y todavía en el origen.');
        }

        if ($this->accreditation->operationalUse($batch->location, $currentRead) === LocationUse::Quarantine) {
            $this->invalid('El origen pertenece al circuito de cuarentena.');
        }

        return [$batch, $unit];
    }

    private function verifyUnit(StockPallet $batch, LogisticUnit $unit, array $intent): void
    {
        $serials = $intent['serials'] ?? [];
        $registered = $batch->serialNumbers();
        sort($serials, SORT_STRING);
        sort($registered, SORT_STRING);
        if (($intent['unit'] ?? null) !== $unit->code || $serials !== $registered) {
            $this->invalid('La matrícula o las series no corresponden a la unidad asignada.');
        }
    }

    private function lockLocations(OperationalTask $task, object $row, int $destinationId): Location
    {
        if ($destinationId === (int) $row->origin_location_id) {
            $this->invalid('Selecciona otro destino.');
        }
        Client::query()->whereKey($task->client_id)->where('active', true)->sharedLock()->firstOrFail();
        Warehouse::query()->whereKey($task->warehouse_id)->sharedLock()->firstOrFail();
        $locations = $this->capacity->acquire([(int) $row->origin_location_id, $destinationId], $task->warehouse_id);
        abort_unless($locations->count() === 2, 404);

        return $locations->firstWhere('id', $destinationId);
    }

    private function proposals(OperationalTask $task, object $row, LogisticUnit $unit): array
    {
        $locations = Location::query()->with('warehouse')->where('warehouse_id', $task->warehouse_id)
            ->whereKeyNot($row->origin_location_id)
            ->when($row->replenishment_destination_id, fn ($query, $id) => $query->whereKey($id))
            ->orderBy('code')->orderBy('id')->get();
        $blocked = DB::table('stock_putaways')->whereNotNull('held_location_id')->pluck('held_location_id')->all();
        $pallets = $this->pallets->read($locations->modelKeys());
        $incoming = PalletCapacity::labelledPallets($unit->quantity(), collect([$unit]))['occupied'];
        $decisions = $this->eligibility->proposals($task->client_id, $task->warehouse_id, $locations->modelKeys(),
            config('wms.putaway_location_types'), null, $this->loadMeasures($unit), $this->reader($pallets));

        $protected = $this->protectedLocations($task)->pluck('location_id')->map(fn ($id) => (int) $id)->all();

        return $locations->map(function (Location $location) use ($row, $blocked, $decisions, $protected, $pallets, $incoming): array {
            $decision = $decisions[$location->id];
            $restriction = $this->pallets->restriction($pallets->get($location->id), $incoming);
            if (in_array($location->id, $blocked, true)) {
                $decision = ['status' => 'rejected', 'reason' => 'held', 'message' => 'Hay una instrucción física vigente.'];
            } elseif ($restriction !== null && ($decision['metric'] === 'logistic_units' || $decision['status'] === 'eligible')) {
                $decision = $restriction;
            } elseif ($decision['status'] === 'eligible' && (! in_array($location->id, $protected, true)
                || ($row->replenishment_destination_id === null && ! in_array((int) $row->origin_location_id, $protected, true)))) {
                $decision = ['status' => 'review', 'reason' => 'outside_pilot', 'message' => 'El origen y el destino requieren un perímetro acreditado.'];
            }

            return [
                'id' => $location->id, 'label' => $location->fullDisplayLabel(),
                ...$decision, 'authorized' => $row->preferred_location_id === null || (int) $row->preferred_location_id === $location->id,
            ];
        })->all();
    }

    private function checkCapacity(OperationalTask $task, object $row, LogisticUnit $unit, Location $destination): string
    {
        $protected = $this->protectedLocations($task)->whereIn('location_id', [(int) $row->origin_location_id, $destination->id])->sharedLock()->get();
        $origin = Location::findOrFail($row->origin_location_id);
        $validRoute = $row->replenishment_destination_id === null ? $protected->count() === 2
            : $this->replenishmentRoutes->enabled($task->client_id, $task->warehouse_id, $origin, $destination, true);
        if (! $validRoute) {
            $this->invalid('El trayecto requiere ubicaciones habilitadas para el piloto.');
        }
        if (! $this->integrity->isCanonicalActiveLocation($origin) || ! $this->integrity->isCanonicalActiveLocation($destination)) {
            $this->invalid('El origen o el destino requiere conciliación.');
        }
        $facts = $this->accreditation->settings($destination, currentRead: true)?->facts ?? [];
        $pallets = collect();
        $incoming = null;
        if (PalletCapacity::limit($facts) !== null) {
            $pallets = $this->pallets->read([$destination->id], current: true, exceptHold: $task->id);
            $incoming = PalletCapacity::labelledPallets($unit->quantity(), collect([$unit]))['occupied'];
            if ($restriction = $this->pallets->restriction($pallets->get($destination->id), $incoming)) {
                $this->invalid($restriction['message']);
            }
        }
        $result = $this->eligibility->revalidate($task->client_id, $task->warehouse_id, $destination->id,
            config('wms.putaway_location_types'), null, $this->loadMeasures($unit, $incoming ?? 1), $this->reader($pallets));
        if ($result['status'] !== 'eligible') {
            $this->invalid($result['message']);
        }

        return $facts['type']['value'];
    }

    private function protectedLocations(OperationalTask $task): Builder
    {
        return DB::table('pilot_active_locations')->where('client_id', $task->client_id)
            ->where('warehouse_id', $task->warehouse_id)->where('product_units_reconciled', true);
    }

    private function reader(Collection $pallets): \Closure
    {
        return $this->accreditation->reader(fn (Location $location, bool $current) => new LocationMeasures([
            'product_units' => $this->occupation->positiveProductUnits($location, $current),
            'logistic_units' => $this->pallets->used($pallets->get($location->id),
                fn () => $this->occupation->identifiedLogisticUnits($location, $current)),
        ]));
    }

    private function loadMeasures(LogisticUnit $unit, int $positions = 1): LocationMeasures
    {
        return new LocationMeasures(['product_units' => $unit->quantity(), 'logistic_units' => $positions]);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['putaway' => $message]);
    }

    public function isReplenishment(OperationalTask $task): bool
    {
        return $this->row($task)->replenishment_destination_id !== null;
    }

    private function assertNoPreparation(StockPallet $batch): void
    {
        if ($this->availability->preparations(collect([$batch->id]), current: true)->get($batch->id, collect())->isNotEmpty()) {
            $this->invalid('La unidad ya tiene una preparación o expedición en curso.');
        }
    }
}
