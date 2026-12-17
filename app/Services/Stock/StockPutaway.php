<?php

namespace App\Services\Stock;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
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
use App\Services\Locations\Eligibility\RecordedLocationStock;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Locations\Pilot\GuidedPilotTransfer;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StockPutaway
{
    public const SOURCE = 'putaway';

    public function __construct(
        private readonly LocationEligibility $eligibility,
        private readonly LocationAccreditation $accreditation,
        private readonly LocationCapacityLock $capacity,
        private readonly LocationIntegrityService $integrity,
        private readonly RecordedLocationStock $occupation,
        private readonly StockBatchRelocationService $relocation,
        private readonly StockAvailability $availability,
        private readonly GuidedPilotTransfer $transfer,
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

    public function register(OperationalTask $task, int $movementId, int $unitId): void
    {
        $movement = InventoryMovement::query()->whereKey($movementId)->firstOrFail();
        $row = (object) [
            'receipt_movement_id' => $movementId,
            'logistic_unit_id' => $unitId,
            'origin_location_id' => $movement->location_id,
        ];
        abort_unless($this->capacity->acquire([(int) $row->origin_location_id], $task->warehouse_id)->isNotEmpty(), 422,
            'El movimiento debe identificar una ubicación de origen.');
        $this->loadUnit($task, $row, currentRead: true);
        $step = $task->steps->sole();
        abort_unless($step->kind === 'physical' && $step->required && (int) $step->source_ref === (int) $movement->source_line_id, 422);
        DB::table('stock_putaways')->insert(['operational_task_id' => $task->id, ...((array) $row)]);
    }

    public function view(OperationalTask $task): array
    {
        $row = $this->row($task);
        if ($row->held_location_id !== null) {
            $location = Location::with('warehouse')->findOrFail($row->held_location_id);

            return ['held' => ['id' => $location->id, 'label' => $location->fullDisplayLabel()]];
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
        $suggested = $row->preferred_location_id === null ? collect($this->proposals($task, $row, $unit))
            ->firstWhere('status', 'eligible')['id'] ?? null : (int) $row->preferred_location_id;
        if ($destinationId !== $suggested) {
            $this->invalid('Actualiza la propuesta o solicita un desvío autorizado.');
        }
        $type = $this->checkCapacity($task, $row, $unit, $destination);
        $this->relocation->lockForRelocation($batch->id, $destination);
        DB::table('stock_putaways')->where('operational_task_id', $task->id)->update(['held_location_id' => $destinationId]);
        DB::table('pilot_guided_moves')->insert([
            'operational_task_step_id' => $task->steps->sole()->id,
            'stock_pallet_id' => $batch->id,
            'origin_location_id' => $row->origin_location_id,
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
        if (($intent['location'] ?? null) !== $destination->code) {
            $this->invalid('El código leído no corresponde a la ubicación asignada.');
        }
        [$batch, $unit] = $this->loadUnit($task, $row, currentRead: true);
        $this->verifyUnit($batch, $unit, $intent);
        $movement = $this->transfer->confirm($actor, $task->id, $task->steps->sole()->id,
            $task->assignment_id, $sessionHash, $key, reconcile: $reconcile);
        DB::table('stock_putaways')->where('operational_task_id', $task->id)->update([
            'transfer_id' => $movement->id, 'held_location_id' => null,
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
        if (($intent['location'] ?? null) !== $batch->location->code) {
            $this->invalid('Administración debe cotejar físicamente la mercancía en el origen.');
        }
        $removed = DB::table('pilot_guided_moves')->where('operational_task_step_id', $task->steps->sole()->id)
            ->whereNull('inventory_movement_id')->whereNull('operation_key')->whereNull('writer_connection')->delete();
        abort_unless($removed === 1, 409, 'El intento de traslado requiere conciliación.');
        DB::table('stock_putaways')->where('operational_task_id', $task->id)->update(['held_location_id' => null]);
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

        return $last === null ? 'not_started' : 'origin';
    }

    public function redirect(OperationalTask $task, User $actor, int $destinationId, string $reason): void
    {
        $row = $this->row($task);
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
            ->whereKeyNot($row->origin_location_id)->orderBy('code')->orderBy('id')->get();
        $blocked = DB::table('stock_putaways')->whereNotNull('held_location_id')->pluck('held_location_id')->all();
        $decisions = $this->eligibility->proposals($task->client_id, $task->warehouse_id, $locations->modelKeys(),
            config('wms.putaway_location_types'), null, $this->loadMeasures($unit), $this->reader());

        $protected = $this->protectedLocations($task)->pluck('location_id')->map(fn ($id) => (int) $id)->all();

        return $locations->map(function (Location $location) use ($row, $blocked, $decisions, $protected): array {
            $decision = $decisions[$location->id];
            if (in_array($location->id, $blocked, true)) {
                $decision = ['status' => 'rejected', 'reason' => 'held', 'message' => 'Hay una instrucción física vigente.'];
            } elseif ($decision['status'] === 'eligible' && (! in_array($location->id, $protected, true)
                || ! in_array((int) $row->origin_location_id, $protected, true))) {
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
        if ($protected->count() !== 2) {
            $this->invalid('El origen y el destino requieren un perímetro acreditado.');
        }
        $origin = Location::findOrFail($row->origin_location_id);
        if (! $this->integrity->isCanonicalActiveLocation($origin) || ! $this->integrity->isCanonicalActiveLocation($destination)) {
            $this->invalid('El origen o el destino requiere conciliación.');
        }
        $result = $this->eligibility->revalidate($task->client_id, $task->warehouse_id, $destination->id,
            config('wms.putaway_location_types'), null, $this->loadMeasures($unit), $this->reader());
        if ($result['status'] !== 'eligible') {
            $this->invalid($result['message']);
        }

        return $this->accreditation->settings($destination, currentRead: true)->facts['type']['value'];
    }

    private function protectedLocations(OperationalTask $task): Builder
    {
        return DB::table('pilot_protected_locations')->where('client_id', $task->client_id)
            ->where('warehouse_id', $task->warehouse_id)->where('product_units_reconciled', true);
    }

    private function reader(): \Closure
    {
        return $this->accreditation->reader(fn (Location $location, bool $current) => new LocationMeasures([
            'product_units' => $this->occupation->positiveProductUnits($location, $current),
        ]));
    }

    private function loadMeasures(LogisticUnit $unit): LocationMeasures
    {
        return new LocationMeasures(['product_units' => $unit->quantity(), 'logistic_units' => 1]);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['putaway' => $message]);
    }
}
