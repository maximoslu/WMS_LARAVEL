<?php

namespace App\Services\Stock;

use App\Enums\StockRotationPolicy;
use App\Models\Client;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\PickingReplenishment;
use App\Models\PickingReplenishmentRule;
use App\Models\ReceiptQuarantineCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\LocationIntegrityService;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PickingReplenishments
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly StockAvailability $availability,
        private readonly AuditLogService $audit,
        private readonly LocationCapacityLock $locationLock,
        private readonly OperationalCapacity $capacity,
    ) {}

    public static function enabled(): bool
    {
        return GuidedPicking::enabled() && config('wms.picking_replenishment_laboratory');
    }

    public function locations(int $warehouse): Collection
    {
        return app(LocationIntegrityService::class)->canonicalActiveLocations(
            $this->locationQuery($warehouse)->with('warehouse')->get(),
        );
    }

    private function locationQuery(int $warehouse): Builder
    {
        return Location::query()->where('warehouse_id', $warehouse)->where('active', true)
            ->whereNotIn('id', DB::table('pilot_location_write_guards')->select('location_id'));
    }

    /** The caller scopes the rule and both locations. No instruction or stock is created. */
    public function preview(PickingReplenishmentRule $rule, Location $origin, Location $destination): ?array
    {
        if (! $this->capacity->canRelease($origin, $rule->item)) {
            return null;
        }

        try {
            [$source, $quantity] = $this->calculate($rule);
            if ($rule->operator_id !== null) {
                $this->assertOperator($rule->operator_id, $rule->client_id, $rule->warehouse_id);
            }
        } catch (ValidationException) {
            return null;
        }

        $decisions = $this->capacity->recommend($destination->warehouse, $source->item,
            $this->capacity->stockLoad($source, $quantity, []), $origin, [$destination->id]);

        return ($decisions[0]['status'] ?? null) === 'eligible' ? [
            'origin' => $origin->code,
            'destination' => $destination->code,
            'lot' => $source->lot,
            'quantity_units' => $quantity,
        ] : null;
    }

    public function save(User $user, array $data): void
    {
        $client = (int) $data['client_id'];
        $warehouse = (int) $data['warehouse_id'];
        $actor = $this->authorize($user, $client, $warehouse);
        $reserve = (int) $data['reserve_location_id'];
        $picking = (int) $data['picking_location_id'];
        $itemId = (int) $data['item_id'];
        $operator = isset($data['operator_id']) ? (int) $data['operator_id'] : null;
        $automatic = (bool) ($data['automatic'] ?? false);
        $this->check(! $automatic || $operator !== null, 'Indica el operario de la reposición automática.');
        if ($operator !== null) {
            $this->assertOperator($operator, $client, $warehouse);
        }
        abort_unless($this->locations($warehouse)->whereIn('id', [$reserve, $picking])->count() === 2, 404);

        DB::transaction(function () use ($client, $warehouse, $actor, $reserve, $picking, $itemId, $operator, $automatic, $data): void {
            // The item row also serializes concurrent creation before the rule exists.
            $item = Item::query()->where('client_id', $client)->where('active', true)
                ->where('merchandise_management_mode', 'units')->lockForUpdate()->findOrFail($itemId);
            $rule = PickingReplenishmentRule::query()->firstOrNew([
                'client_id' => $client, 'warehouse_id' => $warehouse, 'item_id' => $item->id,
            ]);
            if ($rule->exists) {
                $rule = PickingReplenishmentRule::query()->lockForUpdate()->findOrFail($rule->id);
                $this->check(! $rule->open()->exists(), 'Cierra o cancela la reposición pendiente antes de editar la regla.');
            }
            $rule->fill([
                'reserve_location_id' => $reserve, 'picking_location_id' => $picking,
                'minimum_units' => (int) $data['minimum_units'], 'maximum_units' => (int) $data['maximum_units'],
                'managed_by' => $actor->id, 'operator_id' => $operator, 'automatic' => $automatic,
            ]);
            if ($rule->isDirty()) {
                $before = $rule->getOriginal();
                $changes = $rule->getDirty();
                $rule->save();
                $this->audit->record('picking_replenishment_rule_saved', 'stock', 'Regla de reposición actualizada.',
                    auditable: $rule, user: $actor, clientId: $client, oldValues: array_intersect_key($before, $changes), newValues: $changes);
            }
        }, 3);
    }

    public function plan(User $user, PickingReplenishmentRule $rule, string $key): PickingReplenishment
    {
        $actor = $this->authorize($user, $rule->client_id, $rule->warehouse_id);
        $key = strtolower($key);

        try {
            return DB::transaction(function () use ($actor, $rule, $key): PickingReplenishment {
                $rule = PickingReplenishmentRule::query()->lockForUpdate()->findOrFail($rule->id);
                $previous = PickingReplenishment::query()->where('operation_key', $key)->lockForUpdate()->first();
                if ($previous !== null) {
                    abort_unless($previous->rule_id === $rule->id && $previous->created_by === $actor->id, 409);

                    return $previous;
                }
                $open = $rule->open()->lockForUpdate()->first();
                if ($open) {
                    return $open;
                }
                abort_unless($rule->item->active && $rule->item->merchandise_management_mode?->value === 'units'
                    && $this->locations($rule->warehouse_id)->whereIn('id', [$rule->reserve_location_id, $rule->picking_location_id])->count() === 2, 409);
                $destination = $this->locationLock->acquire([$rule->reserve_location_id, $rule->picking_location_id], $rule->warehouse_id)
                    ->find($rule->picking_location_id);
                abort_unless($destination, 409, 'Revisa la ruta de reposición.');

                [$source, $quantity, $assessment] = $this->calculate($rule);
                $this->capacity->assertAdmission($destination, $source->item, $this->capacity->stockLoad($source, $quantity, []), 'replenishment');

                if ($rule->operator_id !== null) {
                    $this->assertOperator($rule->operator_id, $rule->client_id, $rule->warehouse_id);
                }

                // Route and calculation are retained even if the rule changes after closure.
                return PickingReplenishment::query()->create([
                    'rule_id' => $rule->id, 'stock_pallet_id' => $source->id, 'created_by' => $actor->id,
                    'operation_key' => $key, 'quantity_units' => $quantity,
                    'operator_id' => $rule->operator_id,
                    'assessment' => $assessment,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'El identificador ya pertenece a otro cálculo de reposición.');
        }
    }

    /** @return array{StockPallet, int, array} */
    private function calculate(PickingReplenishmentRule $rule): array
    {
        $physicalBatches = StockPallet::query()->where('client_id', $rule->client_id)->where('item_id', $rule->item_id)
            ->where('active', true)->whereIn('location_id', [$rule->reserve_location_id, $rule->picking_location_id])
            ->with(['item', 'logisticUnits' => fn ($query) => $query->inStock()])->get();
        $physical = (int) $physicalBatches->where('location_id', $rule->picking_location_id)->sum('quantity_units');
        $batches = $physicalBatches->reject(fn ($batch) => str_starts_with((string) $batch->blocked_reason, ReceiptQuarantineCase::BATCH_MARKER));
        $availability = $this->availability->forBatches($batches);
        $forward = $batches->where('location_id', $rule->picking_location_id);
        $free = (int) $forward->sum(fn ($batch) => $availability[$batch->id]['available']);
        $holds = StockReservation::query()->active()->where('client_id', $rule->client_id)
            ->whereIn('stock_pallet_id', $batches->where('location_id', $rule->reserve_location_id)->pluck('id'))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereHas('reservationOrder', fn ($query) => $query->where('client_id', $rule->client_id)
                ->whereIn('status', [...GuidedPicking::pendingStates(), MerchandiseRequest::STATUS_PARTIALLY_FULFILLED])
                ->whereNull('remainder_closed_at'))
            ->whereExists(fn ($lines) => $lines->selectRaw('1')->from('merchandise_request_lines as line')
                ->whereColumn('line.id', 'stock_reservations.merchandise_request_line_id')
                ->whereColumn('line.merchandise_request_id', 'stock_reservations.merchandise_request_id')
                ->where('line.item_id', $rule->item_id))
            ->with('reservationOrder')->get();
        $demand = (int) $holds->sum('remaining_units');
        $urgent = $holds->contains(fn ($hold) => GuidedPicking::priority($hold->reservationOrder) === 'urgent');
        $shortfall = max($rule->minimum_units, $demand) - $free;
        $need = min($shortfall, $rule->maximum_units - $physical);
        $this->check($need > 0, 'El picking cubre la demanda registrada o ya está en su máximo.');

        $rotation = Client::query()->findOrFail($rule->client_id)->stock_rotation_policy ?? StockRotationPolicy::Fifo;
        $assigned = DB::table('guided_picking_lines')->whereIn('stock_pallet_id', $batches->pluck('id'))
            ->whereIn('guided_picking_id', GuidedPickingRun::query()->whereNull('cancelled_at')->select('id'))
            ->pluck('stock_pallet_id');
        $source = $batches->where('location_id', $rule->reserve_location_id)->whereNotIn('id', $assigned)
            ->filter(fn ($batch) => $batch->canSplitLooseUnits() && ! $batch->serial_tracked && $batch->logisticUnits->isEmpty()
                && $availability[$batch->id]['prepared'] === 0 && $availability[$batch->id]['available'] > 0)
            ->sortBy(fn ($batch) => $rotation->priority($batch))->first();
        $this->check($source !== null, 'No hay una partida de unidades sueltas disponible para la reposición.');
        $quantity = min($need, $availability[$source->id]['available']);

        return [$source, $quantity, [
            'origin_id' => $rule->reserve_location_id, 'destination_id' => $rule->picking_location_id,
            'physical_units' => $physical, 'free_units' => $free, 'demand_units' => $demand,
            'uncovered_units' => $shortfall - $quantity,
            'priority' => $urgent ? 'urgent' : 'normal', 'order_ids' => $holds->pluck('merchandise_request_id')->unique()->values()->all(),
            'minimum_units' => $rule->minimum_units, 'maximum_units' => $rule->maximum_units, 'rotation' => $rotation->value,
        ]];
    }

    public function automatic(): int
    {
        if (! self::enabled()) {
            return 0;
        }

        $count = 0;
        foreach (PickingReplenishmentRule::query()->where('automatic', true)->whereNotNull('operator_id')
            ->whereNotNull('managed_by')->whereDoesntHave('open')->with('manager:id')->lazyById() as $rule) {
            $actor = $rule->manager;
            if ($actor === null) {
                continue;
            }

            try {
                $key = (string) Str::uuid();
                $job = $this->plan($actor, $rule, $key);
                $count += (int) ($job->operation_key === $key);
            } catch (ValidationException) {
                // There may be no deficit, usable reserve stock or authorized operator at this check.
            } catch (HttpExceptionInterface $error) {
                if (! in_array($error->getStatusCode(), [403, 404, 409], true)) {
                    throw $error;
                }
            }
        }

        return $count;
    }

    public function assign(User $user, PickingReplenishment $job, int $operator): void
    {
        $rule = $job->rule;
        $actor = $this->authorize($user, $rule->client_id, $rule->warehouse_id);
        $this->assertOperator($operator, $rule->client_id, $rule->warehouse_id);
        DB::transaction(function () use ($rule, $job, $operator, $actor): void {
            $rule->newQuery()->lockForUpdate()->findOrFail($rule->id);
            $job = $job->newQuery()->lockForUpdate()->findOrFail($job->id);
            abort_if($job->closed_at || $job->started_at, 409, 'El relevo requiere conciliar la reposición física.');
            if ($job->operator_id !== $operator) {
                $before = $job->operator_id;
                $job->update(['operator_id' => $operator]);
                $this->audit->record('picking_replenishment_assigned', 'stock', 'Reposición asignada a un operario.',
                    auditable: $job, user: $actor, clientId: $rule->client_id, oldValues: ['operator_id' => $before],
                    newValues: ['operator_id' => $operator]);
            }
        }, 3);
    }

    public function receipts(User $user, PickingReplenishment $job): Collection
    {
        $rule = $job->rule;
        $this->authorize($user, $rule->client_id, $rule->warehouse_id);

        return InventoryMovement::query()->where('client_id', $rule->client_id)->where('item_id', $rule->item_id)
            ->where('movement_type', InventoryMovement::TRANSFER)
            ->where('from_warehouse_id', $rule->warehouse_id)->where('to_warehouse_id', $rule->warehouse_id)
            ->where('from_location_id', $job->assessment['origin_id'])->where('to_location_id', $job->assessment['destination_id'])
            ->where('units_before', $job->quantity_units)->where('units_after', $job->quantity_units)
            ->where('recorded_at', '>=', $job->created_at)
            ->where(fn ($source) => $source->where('metadata->source_stock_pallet_id', $job->stock_pallet_id)
                ->orWhere(fn ($whole) => $whole->whereNull('metadata->source_stock_pallet_id')->where('stock_pallet_id', $job->stock_pallet_id)))
            ->whereNotIn('id', PickingReplenishment::query()->whereNotNull('inventory_movement_id')->select('inventory_movement_id'))
            ->latest('id')->limit(10)->get();
    }

    public function close(User $user, PickingReplenishment $job, ?int $movementId, ?string $reason, bool $verifiedAtOrigin = false): void
    {
        $rule = $job->rule;
        $actor = $this->authorize($user, $rule->client_id, $rule->warehouse_id);

        DB::transaction(function () use ($actor, $rule, $job, $movementId, $reason, $verifiedAtOrigin): void {
            $rule = PickingReplenishmentRule::query()->lockForUpdate()->findOrFail($rule->id);
            $job = PickingReplenishment::query()->lockForUpdate()->findOrFail($job->id);
            if ($job->closed_at) {
                abort_unless($job->inventory_movement_id === $movementId && $job->cancellation_reason === $reason, 409);

                return;
            }
            abort_if($job->started_at && $movementId === null && (! $verifiedAtOrigin || ! $job->incident_reason), 409,
                'Verifica físicamente el retorno a origen o vincula el comprobante del traslado.');
            if ($movementId !== null) {
                $movement = InventoryMovement::query()->lockForUpdate()->findOrFail($movementId);
                abort_unless($movement->client_id === $rule->client_id && $movement->item_id === $rule->item_id
                    && $movement->from_warehouse_id === $rule->warehouse_id && $movement->to_warehouse_id === $rule->warehouse_id, 404);
                $verifiedSource = $movement->metadata['source_stock_pallet_id'] ?? $movement->stock_pallet_id;
                $this->check($movement->movement_type === InventoryMovement::TRANSFER
                    && (int) $verifiedSource === $job->stock_pallet_id && $movement->from_location_id === $job->assessment['origin_id']
                    && $movement->to_location_id === $job->assessment['destination_id']
                    && $movement->units_before === $job->quantity_units && $movement->units_after === $job->quantity_units
                    && $movement->recorded_at->gte($job->created_at)
                    && ! PickingReplenishment::query()->where('inventory_movement_id', $movementId)->exists(),
                    'El comprobante debe corresponder al traslado exacto desde reserva a picking y estar libre.');
            }
            $job->update(['closed_at' => now(), 'closed_by' => $actor->id, 'inventory_movement_id' => $movementId, 'cancellation_reason' => $reason]);
        }, 3);
    }

    private function assertOperator(int $operator, int $client, int $warehouse): void
    {
        $user = User::query()->with('role')->find($operator);
        $this->check($user?->hasRole(Role::ALMACEN) && $this->access->allows($user, $client, $warehouse),
            'El operario debe estar habilitado para ese cliente y nave.');
    }

    private function authorize(User $user, int $clientId, int $warehouseId): User
    {
        abort_unless(self::enabled(), 404);
        $actor = $this->access->actor($user);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);
        $client = Client::query()->whereKey($clientId)->whereNotNull('stock_reservations_enabled_at')->first();
        abort_unless($client && ! $client->allowsUnitStockDeficit()
            && $this->access->allows($actor, $clientId, $warehouseId), 404);

        return $actor;
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['replenishment' => $message]);
        }
    }
}
