<?php

namespace App\Services\Stock;

use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\ItemCode;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\Role;
use App\Models\StockInventoryCountLine;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Inventory\InventoryMovementService;
use App\Support\Locations\LocationCode;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockBatchIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BlindStockCount
{
    public function __construct(
        private readonly InventoryMovementService $movements,
        private readonly AuditLogService $audit,
    ) {}

    public function clientSessions(User $actor): Builder
    {
        return StockInventorySession::query()->where('stock_inventory_sessions.mode', StockInventorySession::MODE_BLIND)
            ->when($actor->client_id !== null, fn (Builder $counts) => $counts->where('stock_inventory_sessions.client_id', $actor->client_id));
    }

    public function assignedSessions(User $actor): Builder
    {
        return $this->clientSessions($actor)
            ->where(fn (Builder $assigned) => $assigned->where('counter_id', $actor->id)->orWhere('recounter_id', $actor->id));
    }

    public function pendingFor(Builder $lines, int $operator): Builder
    {
        return $lines->where(function (Builder $rounds) use ($operator): void {
            $rounds->where(fn (Builder $first) => $this->pendingRound($first, 'first', 'counter_id', $operator))
                ->orWhere(fn (Builder $second) => $this->pendingRound($second, 'second', 'recounter_id', $operator));
        });
    }

    private function pendingRound(Builder $lines, string $state, string $assignment, int $operator): Builder
    {
        return $lines->where('state', $state)->whereIn(
            'stock_inventory_session_id', StockInventorySession::query()->where($assignment, $operator)->select('id'),
        );
    }

    public function countableStock(Builder $batches, bool $includeEmpty = false): Builder
    {
        return $batches->where('stock_pallets.active', true)->where('stock_pallets.quantity_units', $includeEmpty ? '>=' : '>', 0);
    }

    public function zoneOptions(int $clientId, int $warehouseId): Builder
    {
        return $this->activeLocations($warehouseId)->whereNotNull('locations.zone')->whereRaw('TRIM(locations.zone) <> ?', [''])
            ->whereHas('stockPallets', fn (Builder $stock) => $this->countableStock($stock)->where('stock_pallets.client_id', $clientId))
            ->select('locations.zone')->distinct()->orderBy('locations.zone');
    }

    private function activeLocations(int $warehouseId): Builder
    {
        return Location::query()->catalog()->where('locations.warehouse_id', $warehouseId)->where('locations.active', true);
    }

    public function start(User $actor, array $scope, string $origin = 'manual', ?string $operationKey = null): ?StockInventorySession
    {
        $scope = [
            ...$scope,
            'client_id' => (int) $scope['client_id'],
            'warehouse_id' => (int) $scope['warehouse_id'],
            'counter_id' => (int) $scope['counter_id'],
            'recounter_id' => (int) $scope['recounter_id'],
            'origin' => $origin,
        ];

        abort_unless($actor->active && $actor->canAccessRole(Role::ADMINISTRACION)
            && ($actor->client_id === null || $actor->client_id === $scope['client_id']), 403);

        return DB::transaction(function () use ($actor, $scope, $origin, $operationKey): ?StockInventorySession {
            $client = Client::query()->where('active', true)->lockForUpdate()->find($scope['client_id']);
            if ($client === null) {
                $this->fail('Selecciona un cliente activo.');
            }

            $previous = $operationKey === null ? null : StockInventorySession::query()->where('uuid', $operationKey)->sharedLock()->first();
            if ($previous !== null) {
                abort_unless($previous->mode === StockInventorySession::MODE_BLIND
                    && $previous->started_by === $actor->id && $previous->scope_filters == $scope, 409);

                return $previous;
            }

            $this->validateStaff($scope['counter_id'], $scope['recounter_id'], $client->id);
            $warehouse = Warehouse::query()->where('active', true)->sharedLock()->find($scope['warehouse_id']);
            if ($warehouse === null || ($warehouse->client_id !== null && $warehouse->client_id !== $client->id)) {
                $this->fail('La nave debe ser compartida o pertenecer al cliente.');
            }

            $locations = $this->activeLocations($warehouse->id)->where('zone', $scope['zone'])
                ->when($origin === 'shortage', fn (Builder $query) => $query->where('code', LocationCode::normalize($scope['location_code'])))
                ->orderBy('id')->sharedLock()->get()->keyBy('id');
            if ($locations->isEmpty()) {
                $this->fail('Selecciona una zona y ubicación activas de la nave.');
            }

            $batches = $this->countableStock(StockPallet::query(), includeEmpty: $origin === 'shortage' && isset($scope['shortage_stock_pallet_id']))
                ->where('client_id', $client->id)
                ->whereIn('location_id', $locations->keys())
                ->when(filled($scope['abc'] ?? null), fn (Builder $query) => $query->whereHas('item', fn (Builder $item) => $item->where('inventory_abc', $scope['abc'])))
                ->when($origin === 'shortage', fn (Builder $query) => $query->whereHas('item', fn (Builder $item) => $item->where('sku', $scope['sku'])))
                ->when(isset($scope['shortage_location_id']), fn (Builder $query) => $query->where('location_id', $scope['shortage_location_id']))
                ->when(isset($scope['shortage_item_id']), fn (Builder $query) => $query->where('item_id', $scope['shortage_item_id']))
                ->when(isset($scope['shortage_stock_pallet_id']), fn (Builder $query) => $query->whereKey($scope['shortage_stock_pallet_id']))
                ->with(['item.codes', 'location.warehouse'])->orderBy('id')->lockForUpdate()->get();
            if ($batches->isEmpty()) {
                return null;
            }

            $session = StockInventorySession::query()->create([
                'uuid' => $operationKey ?? (string) Str::uuid(),
                'client_id' => $client->id,
                'mode' => StockInventorySession::MODE_BLIND,
                'status' => StockInventorySession::STATUS_IN_PROGRESS,
                'open_slot' => null,
                'scope_filters' => $scope,
                'counter_id' => $scope['counter_id'],
                'recounter_id' => $scope['recounter_id'],
                'started_by' => $actor->id,
                'started_at' => now(),
            ]);

            foreach ($batches->groupBy('location_id') as $id => $atLocation) {
                $location = $locations->get($id);
                $lineLocation = $session->locations()->create([
                    'client_id' => $client->id,
                    'location_id' => $id,
                    'warehouse_id' => $warehouse->id,
                    'scope_key' => 'location:'.$id,
                    'warehouse_code' => $warehouse->code,
                    'warehouse_name' => $warehouse->name,
                    'location_code' => $location->code,
                    'location_label' => $location->displayLabel(),
                ]);

                foreach ($atLocation as $batch) {
                    $stock = $this->lockedSnapshot($batch, includeSerials: true);
                    foreach ($stock['units'] as $piece) {
                        $session->countLines()->create([
                            'stock_inventory_location_id' => $lineLocation->id,
                            'stock_pallet_id' => $batch->id,
                            'identity' => [
                                'location_id' => $location->id,
                                'location_code' => $location->code,
                                'item_codes' => [$batch->item->sku, ...$batch->item->codes->pluck('value')->all()],
                                'sku' => $batch->item->sku,
                                'lot' => $batch->lot,
                                'label' => $piece['label'],
                                'unit_id' => $piece['id'],
                                ...(isset($piece['serials']) ? ['expected_serials' => $piece['serials']] : []),
                            ],
                            'expected_units' => $piece['quantity'],
                            'stock_signature' => $stock['signature'],
                        ]);
                    }
                }
            }

            $this->event($actor, $session, 'started', ['scope' => $scope]);

            return $session;
        }, 5);
    }

    public function availableStaff(int $clientId): Builder
    {
        return User::query()->where('users.active', true)
            ->where(fn (Builder $query) => $query->whereNull('users.client_id')->orWhere('users.client_id', $clientId))
            ->whereHas('role', fn (Builder $role) => $role->where('slug', Role::ALMACEN));
    }

    public function validateStaff(int $counter, int $recounter, int $client): void
    {
        if ($counter === $recounter || $this->availableStaff($client)->whereKey([$counter, $recounter])->count() !== 2) {
            $this->fail('Asigna dos operarios de Almacén activos, distintos y válidos para el cliente.');
        }
    }

    public function assign(User $actor, StockInventorySession $session, int $counter, int $recounter): void
    {
        DB::transaction(function () use ($actor, $session, $counter, $recounter): void {
            $session = $this->lockSession($session);
            $this->authorizeManager($actor, $session);
            $this->validateStaff($counter, $recounter, $session->client_id);
            $before = $session->only(['counter_id', 'recounter_id']);
            $session->update(['counter_id' => $counter, 'recounter_id' => $recounter]);
            $this->event($actor, $session, 'assigned', ['before' => $before, 'after' => $session->only(['counter_id', 'recounter_id'])]);
        }, 5);
    }

    public function read(User $actor, StockInventorySession $session, StockInventoryCountLine $line, array $input): string
    {
        return DB::transaction(function () use ($actor, $session, $line, $input): string {
            $session = $this->lockSession($session, requireOpen: false);
            $line = $session->countLines()->lockForUpdate()->findOrFail($line->id);
            $round = (int) $input['round'];
            $version = (int) $input['version'];
            $physical = (int) $input['physical'];
            $scans = [
                'location' => LocationCode::normalize($input['location']),
                'item' => ItemCode::key($input['item']),
                'label' => mb_strtoupper($input['label'] ?? ''),
                'lot' => LotNormalizer::normalize($input['lot'] ?? null),
            ];
            $actorField = $round === 1 ? 'counter_id' : 'recounter_id';
            abort_unless($actor->active && $actor->hasRole(Role::ALMACEN) && $session->{$actorField} === $actor->id
                && ($actor->client_id === null || $actor->client_id === $session->client_id), 403);
            $identity = $line->identity;
            if (! $this->matchesLocationReading($line, $scans['location'])
                || ! in_array($scans['item'], array_map(ItemCode::key(...), $identity['item_codes']), true)
                || $scans['label'] !== mb_strtoupper((string) $identity['label'])
                || ($identity['label'] === null && $scans['lot'] !== $identity['lot'])) {
                $this->fail('Las lecturas no coinciden con la ubicación, el artículo y la matrícula o lote de la línea.');
            }

            if ($line->capturesSerials()) {
                $scans['serials'] = StockSerials::parse($input['serials'] ?? null, 'count');
                if (count($scans['serials']) !== $physical) {
                    $this->fail('Indica un número de serie distinto por cada unidad física contada.');
                }
                sort($scans['serials'], SORT_STRING);
            }

            $previous = $line->readings()->where('version', $version)->where('round', $round)->lockForUpdate()->first();
            if ($previous !== null && $previous->user_id === $actor->id && $previous->physical_units === $physical
                && $previous->scans == $scans && ($previous->scans['serials'] ?? null) === ($scans['serials'] ?? null)) {
                return 'saved';
            }

            if (! $session->isInProgress() || $line->version !== $version || $line->state !== ($round === 1 ? 'first' : 'second')) {
                $this->fail('Esta lectura ya no está pendiente. Vuelve a abrir la línea.');
            }
            if ($round === 2 && $line->readings()->where('version', $version)->where('round', 1)->where('user_id', $actor->id)->lockForUpdate()->first(['id'])) {
                $this->fail('El segundo recuento debe hacerlo otro operario.');
            }

            $batch = $this->lockBatch($line);
            if ($batch === null || $this->lockedSnapshot($batch, $line->capturesSerials(), $identity['location_code'])['signature'] !== $line->stock_signature) {
                return $this->markStale($actor, $session, $line);
            }

            $line->readings()->create([
                'user_id' => $actor->id, 'version' => $version, 'round' => $round,
                'physical_units' => $physical, 'scans' => $scans,
            ]);
            $matches = $physical === $line->expected_units && (! $line->capturesSerials()
                || $this->serialKeys($scans['serials']) === $this->serialKeys($identity['expected_serials']));
            $line->update(['state' => $round === 2 ? 'review' : ($matches ? 'matched' : 'second')]);
            $this->closeIfFinished($actor, $session);

            return 'saved';
        }, 5);
    }

    /** Called with the review line locked. The stock locks remain held through the decision. */
    public function looseApprovalStockState(StockInventoryCountLine $line): string
    {
        $batch = $this->lockBatch($line);
        $stock = $batch ? $this->lockedSnapshot($batch, $line->capturesSerials(), $line->identity['location_code']) : null;
        if ($stock === null || $stock['signature'] !== $line->stock_signature) {
            return 'changed';
        }

        return $batch->active && $batch->item !== null && ! $batch->serial_tracked && $batch->canSplitLooseUnits()
            && count($stock['units']) === 1 && $stock['units'][0]['id'] === null
            && $batch->status === StockPallet::STATUS_AVAILABLE && blank($batch->blocked_reason)
            && ! in_array($batch->stock_category, [StockPallet::CATEGORY_BLOCKED, StockPallet::CATEGORY_OBSOLETE], true)
            ? 'current' : 'ineligible';
    }

    public function decide(User $actor, StockInventorySession $session, StockInventoryCountLine $line, array $input, ?string $correlationId = null): string
    {
        return DB::transaction(function () use ($actor, $session, $line, $input, $correlationId): string {
            $session = $this->lockSession($session, requireOpen: false);
            $line = $session->countLines()->lockForUpdate()->findOrFail($line->id);
            $this->authorizeManager($actor, $session);
            $decision = $input['decision'];
            $reason = $input['reason'];
            if ($line->version !== (int) $input['version']) {
                $this->fail('La versión de la línea ha cambiado. Abre de nuevo la revisión.');
            }
            if ($line->state === 'adjusted' && $decision === 'approve') {
                return 'saved';
            }
            if (! $session->isInProgress() || ! in_array($line->state, ['review', 'stale'], true)) {
                $this->fail('La línea no está disponible para esta decisión.');
            }

            if ($decision === 'dismiss') {
                $this->finishDecision($actor, $session, $line, 'dismissed', $reason);

                return 'saved';
            }

            $batch = $this->lockBatch($line);
            $stock = $batch ? $this->lockedSnapshot($batch, $line->capturesSerials() || $decision === 'restart', $line->identity['location_code']) : null;

            if ($decision === 'restart') {
                $piece = collect($stock['units'] ?? [])->first(fn (array $candidate) => $candidate['id'] === $line->identity['unit_id']
                    && $candidate['label'] === $line->identity['label']);

                if ($batch === null || ! $batch->active || $batch->location_id !== $line->identity['location_id']
                    || ! $stock['location']?->active || ! LocationCodeAlias::matches($stock['location'], $line->identity['location_code'])
                    || $stock['location']?->warehouse_id !== $session->scope_filters['warehouse_id']
                    || $stock['location']?->zone !== $session->scope_filters['zone']
                    || $batch->item?->sku !== $line->identity['sku'] || $batch->lot !== $line->identity['lot'] || $piece === null) {
                    $this->fail('La identidad ya no está en la ubicación. Cierra la incidencia con motivo y abre un recuento del alcance actualizado.');
                }

                $this->event($actor, $session, 'restarted', [
                    'line_id' => $line->id, 'version' => $line->version, 'previous_expected' => $line->expected_units,
                    'expected' => $piece['quantity'], 'reason' => $reason,
                ]);
                $identity = $line->identity;
                unset($identity['expected_serials']);
                $line->update([
                    'identity' => $identity + (isset($piece['serials']) ? ['expected_serials' => $piece['serials']] : []),
                    'expected_units' => $piece['quantity'], 'stock_signature' => $stock['signature'],
                    'version' => $line->version + 1, 'state' => 'first',
                ]);

                return 'saved';
            }

            if ($line->state === 'stale' || $stock === null || $stock['signature'] !== $line->stock_signature) {
                return $this->markStale($actor, $session, $line, $correlationId);
            }

            $readings = $line->readings()->where('version', $line->version)->lockForUpdate()->get();
            $first = $readings->firstWhere('round', 1);
            $second = $readings->firstWhere('round', 2);
            if ($first === null || $second === null || $first->physical_units !== $second->physical_units) {
                $this->fail('Los dos recuentos deben coincidir. Reinicia las lecturas o cierra la incidencia con motivo.');
            }

            $movement = $this->adjust($actor, $session, $line, $batch, $stock, $second->physical_units, $reason);
            $this->finishDecision($actor, $session, $line, 'adjusted', $reason, $movement->id, $correlationId);

            return 'saved';
        }, 5);
    }

    public function assertShortageCountCurrent(StockInventorySession $session): void
    {
        $lines = $session->countLines()->orderBy('id')->lockForUpdate()->get();
        if ($session->isInProgress() || $lines->isEmpty()) {
            $this->fail('Completa el recuento antes de conciliar el faltante.');
        }
        foreach ($lines as $line) {
            $batch = $this->lockBatch($line);
            $stock = $batch ? $this->lockedSnapshot($batch, $line->capturesSerials(), $line->identity['location_code']) : null;
            $matched = $line->state === 'matched' && $stock && $stock['signature'] === $line->stock_signature;
            $adjusted = $line->state === 'adjusted' && $stock && $stock['latest_movement_id'] === $line->movement_id
                && $stock['location']?->active && $stock['location']->id === $line->identity['location_id']
                && $stock['location']->warehouse_id === $session->scope_filters['warehouse_id']
                && $batch->active && $batch->item_id === $session->scope_filters['shortage_item_id'] && $batch->lot === $line->identity['lot']
                && $batch->quantity_units === $line->readings()->where('version', $line->version)->where('round', 2)->lockForUpdate()->first()?->physical_units;
            if (! $matched && ! $adjusted) {
                $this->fail('La conciliación requiere un recuento vigente y todas sus líneas cuadradas o ajustadas.');
            }
        }
    }

    private function adjust(User $actor, StockInventorySession $session, StockInventoryCountLine $line, StockPallet $batch, array $stock, int $physical, string $reason): InventoryMovement
    {
        $wholePallets = $batch->units_per_pallet > 0 && $batch->peaks_count === 0
            && (float) $batch->warehouse_pallets === (float) $batch->full_pallets
            && $batch->quantity_units === $batch->full_pallets * $batch->units_per_pallet
            && $physical % $batch->units_per_pallet === 0;
        if ($batch->serial_tracked || $batch->status !== StockPallet::STATUS_AVAILABLE || filled($batch->blocked_reason)
            || in_array($batch->stock_category, [StockPallet::CATEGORY_BLOCKED, StockPallet::CATEGORY_OBSOLETE], true)
            || count($stock['units']) !== 1 || $stock['units'][0]['id'] !== null
            || (! $batch->canSplitLooseUnits() && ! $wholePallets)) {
            $this->fail('Esta diferencia requiere conciliar la composición, matrícula, series o estado por su circuito específico.');
        }

        $batch->assertOutsideReceiptQuarantine('count');
        if ($physical < $batch->quantity_units && app(StockAvailability::class)->preparations(collect([$batch->id]), current: true)->isNotEmpty()) {
            $this->fail('Concilia la preparación física de esta partida antes de ajustar el saldo.');
        }
        $before = $this->movements->snapshot($batch);
        $batch->forceFill(['quantity_units' => $physical, 'warehouse_pallets' => null])->save();

        return $this->movements->record(
            before: $before,
            after: $this->movements->snapshot($batch),
            movementType: InventoryMovement::MANUAL_ADJUSTMENT,
            idempotencyKey: "inventory-count:{$line->id}:{$line->version}",
            correlationId: $session->uuid,
            source: $session,
            sourceLine: $line,
            user: $actor,
            metadata: ['reason' => $reason, 'physical_units' => $physical, 'version' => $line->version],
            sourceLabel: 'approved_inventory_count',
        );
    }

    private function lockBatch(StockInventoryCountLine $line): ?StockPallet
    {
        return StockPallet::query()->whereKey($line->stock_pallet_id)->lockForUpdate()->first();
    }

    private function matchesLocationReading(StockInventoryCountLine $line, string $code): bool
    {
        if ($code === LocationCode::normalize($line->identity['location_code'])) {
            return true;
        }

        $inventoryLocation = $line->inventoryLocation;
        $location = $inventoryLocation->location;

        return $location && $location->id === (int) $line->identity['location_id']
            && $location->warehouse_id === $inventoryLocation->warehouse_id
            && LocationCodeAlias::matches($location, $code);
    }

    private function lockedSnapshot(StockPallet $batch, bool $includeSerials = false, ?string $previousCode = null): array
    {
        $location = Location::query()->whereKey($batch->location_id)->sharedLock()->first();
        $locationIdentity = $location?->only(['id', 'code', 'warehouse_id', 'zone', 'active']);
        if ($location && $previousCode !== null && LocationCodeAlias::matches($location, $previousCode)) {
            $locationIdentity['code'] = $previousCode;
        }
        $movement = InventoryMovement::query()->where('stock_pallet_id', $batch->id)
            ->orderByDesc('id')->lockForUpdate()->first(['id']);
        $units = $batch->logisticUnits()->inStock()->orderBy('id')->lockForUpdate()->get()
            ->map(fn ($unit) => ['id' => $unit->id, 'label' => $unit->code, 'quantity' => $unit->quantity(), 'contents' => $unit->contents])
            ->all();
        $loose = (int) $batch->quantity_units - array_sum(array_column($units, 'quantity'));
        if ($units === [] || $loose > 0) {
            $units[] = ['id' => null, 'label' => $batch->pallet_code, 'quantity' => max(0, $loose)];
        }

        $registered = null;
        if ($includeSerials && $batch->serial_tracked) {
            $registered = DB::table('stock_serials')->where('stock_pallet_id', $batch->id)
                ->orderBy('id')->lockForUpdate()->pluck('number')->all();
            $unlabelled = array_combine(array_map(mb_strtoupper(...), $registered), $registered);
            foreach ($units as $index => $unit) {
                if ($unit['id'] !== null) {
                    $serials = array_merge(...array_column($unit['contents']['pieces'], 'serials'));
                    $units[$index]['serials'] = $serials;
                    foreach ($serials as $serial) {
                        unset($unlabelled[mb_strtoupper($serial)]);
                    }
                }
            }
            foreach ($units as $index => $unit) {
                if ($unit['id'] === null) {
                    $units[$index]['serials'] = array_values($unlabelled);
                }
            }
        }

        return [
            'location' => $location,
            'latest_movement_id' => $movement?->id,
            'units' => $units,
            'signature' => hash('sha256', json_encode([
                StockBatchIdentity::fromStockPallet($batch)->hash(), $batch->active, $batch->pallet_code,
                $batch->quantity_units, $batch->full_pallets, (string) $batch->warehouse_pallets,
                collect(range(1, StockPallet::MAX_PEAK_COLUMNS))->map(fn (int $i) => (int) $batch->{'peak_'.$i}),
                $locationIdentity,
                $movement?->id, $units, ...($registered === null ? [] : [$registered]),
            ], JSON_THROW_ON_ERROR)),
        ];
    }

    private function serialKeys(array $serials): array
    {
        $keys = array_map(mb_strtoupper(...), $serials);
        sort($keys, SORT_STRING);

        return $keys;
    }

    private function lockSession(StockInventorySession $session, bool $requireOpen = true): StockInventorySession
    {
        $session = StockInventorySession::query()->where('mode', StockInventorySession::MODE_BLIND)->lockForUpdate()->findOrFail($session->id);
        if ($requireOpen && ! $session->isInProgress()) {
            $this->fail('El recuento está cerrado.');
        }

        return $session;
    }

    private function markStale(User $actor, StockInventorySession $session, StockInventoryCountLine $line, ?string $correlationId = null): string
    {
        if ($line->state !== 'stale') {
            $line->update(['state' => 'stale']);
            $this->event($actor, $session, 'stale', ['line_id' => $line->id, 'version' => $line->version], $correlationId);
        }

        return 'stale';
    }

    private function finishDecision(User $actor, StockInventorySession $session, StockInventoryCountLine $line, string $state, string $reason, ?int $movement = null, ?string $correlationId = null): void
    {
        $line->update([
            'state' => $state, 'decided_by' => $actor->id, 'decided_at' => now(),
            'decision_reason' => $reason, 'movement_id' => $movement,
        ]);
        $this->event($actor, $session, $state, [
            'line_id' => $line->id, 'version' => $line->version, 'reason' => $reason, 'movement_id' => $movement,
        ], $correlationId);
        $this->closeIfFinished($actor, $session);
    }

    private function closeIfFinished(User $actor, StockInventorySession $session): void
    {
        $pending = $session->countLines()->whereIn('state', ['first', 'second', 'stale', 'review'])->lockForUpdate()->first(['id']);
        if ($pending === null) {
            $states = $session->countLines()->orderBy('id')->lockForUpdate()->pluck('state');
            $session->update([
                'status' => StockInventorySession::STATUS_COMPLETED, 'completed_at' => now(), 'completed_by' => $actor->id,
                'final_summary' => $states->countBy()->all(),
            ]);
            $this->event($actor, $session, 'completed');
        }
    }

    private function event(User $actor, StockInventorySession $session, string $action, array $values = [], ?string $correlationId = null): void
    {
        $this->audit->record(
            event: 'stock_count_'.$action, module: 'stock_inventory', description: 'Recuento físico de inventario.',
            auditable: $session, user: $actor, clientId: $session->client_id, newValues: $values,
            correlationId: $correlationId, source: $correlationId === null ? 'web' : 'mobile',
        );
    }

    private function authorizeManager(User $actor, StockInventorySession $session): void
    {
        abort_unless($actor->active && $actor->canAccessRole(Role::ADMINISTRACION)
            && ($actor->client_id === null || $actor->client_id === $session->client_id), 403);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['count' => $message]);
    }
}
