<?php

namespace App\Services\Stock;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GuidedPickingRun;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\StockReservationEvent;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\Stock\LotNormalizer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StockReservations
{
    public function __construct(
        private readonly StockAvailability $availability,
        private readonly AuditLogService $audit,
    ) {}

    /** @param list<string> $serials */
    public function revise(
        MerchandiseRequest $order,
        int $lineId,
        int $batchId,
        int $quantity,
        string $operationKey,
        User $actor,
        ?int $reservationId = null,
        ?int $logisticUnitId = null,
        array $serials = [],
        ?CarbonInterface $expiresAt = null,
        ?string $reason = null,
        ?GuidedPickingRun $continuation = null,
    ): StockReservation {
        if ($quantity < 0 || ($quantity === 0 && $reservationId === null)) {
            $this->invalid('Indica una cantidad válida para la reserva.');
        }

        $serials = StockSerials::parse(implode("\n", $serials), 'reservation');
        $serialKeys = $this->serialKeys($serials);
        sort($serialKeys);
        $fingerprint = hash('sha256', json_encode([
            $lineId, $batchId, $quantity, $reservationId, $logisticUnitId, $serialKeys,
            $expiresAt?->toJSON(), $reason,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($order, $lineId, $batchId, $quantity, $operationKey, $actor, $reservationId, $logisticUnitId, $serials, $expiresAt, $reason, $fingerprint, $continuation): StockReservation {
            $order = MerchandiseRequest::query()->lockForUpdate()->findOrFail($order->id);
            $previous = StockReservationEvent::query()->where('merchandise_request_id', $order->id)
                ->where('operation_key', $operationKey)->lockForUpdate()->first();
            if ($previous !== null) {
                if ($previous->fingerprint !== $fingerprint) {
                    $this->invalid('La clave de operación ya se utilizó con otros datos.');
                }

                return $previous->reservation()->lockForUpdate()->firstOrFail();
            }

            if ($continuation === null) {
                GuidedPicking::assertOrderEditable($order->id);
            } else {
                $latest = GuidedPickingRun::query()->where('merchandise_request_id', $order->id)
                    ->whereNull('cancelled_at')->latest('id')->lockForUpdate()->first();
                abort_unless(GuidedPicking::enabled() && $latest?->is($continuation) && $latest->handed_off_at
                    && isset($latest->handoff['pending'][$lineId]), 409, 'El saldo pendiente de la preparación ha cambiado.');
            }
            $line = $order->lines()->lockForUpdate()->findOrFail($lineId);
            $batch = StockPallet::query()->where('client_id', $order->client_id)->lockForUpdate()->findOrFail($batchId);
            $active = StockReservation::query()->where('stock_pallet_id', $batch->id)->active()
                ->orderBy('id')->lockForUpdate()->get();
            $reservation = $reservationId === null
                ? new StockReservation([
                    'client_id' => $order->client_id,
                    'merchandise_request_id' => $order->id,
                    'merchandise_request_line_id' => $line->id,
                    'stock_pallet_id' => $batch->id,
                    'logistic_unit_id' => $logisticUnitId,
                    'remaining_units' => 0,
                ])
                : $active->first(fn (StockReservation $entry) => $entry->id === $reservationId
                    && (int) $entry->merchandise_request_line_id === $lineId);
            if ($reservation === null || ($reservation->exists && $reservation->logistic_unit_id !== $logisticUnitId)) {
                $this->invalid('La reserva no está activa en la partida indicada.');
            }

            $before = $reservation->remaining_units;
            if ($line->logistics_authorization !== null && $reservation->exists && $quantity !== $before) {
                $this->invalid('La reserva está vinculada a una autorización logística de palés completos.');
            }
            if ($continuation === null && $reservation->exists && $quantity !== $before
                && DB::table('cross_dock_links')->where('stock_reservation_id', $reservation->id)->exists()) {
                $this->invalid('La reserva procede de una entrada de cross-docking. Concilia la tanda para modificarla.');
            }
            if ($continuation !== null) {
                abort_unless($batch->stockWarehouseId() === (int) $continuation->task->warehouse_id, 404);
            }
            $this->validateOrder($order, $line, $batch, $reservation, $quantity);
            if ($reservation->exists && $this->hasPreparedUnits($lineId)
                && ($quantity < $before || $serials !== ($reservation->serials ?? []))
                && ($continuation === null || ! $this->retainsPreparedLoad($batch, $lineId, $reservation, $quantity, $serials))) {
                $this->invalid('Revisa la carga registrada antes de liberar o cambiar las unidades preparadas.');
            }
            if ($quantity < $before && ! filled($reason)) {
                $this->invalid('Indica el motivo de la liberación.');
            }

            if ($quantity > 0) {
                if ($expiresAt?->isPast()) {
                    $this->invalid('La fecha de caducidad de la reserva debe ser futura.');
                }
                $this->validatePhysicalSelection($batch, $lineId, $active->reject(fn (StockReservation $entry) => $entry->is($reservation)), $logisticUnitId, $serials, $quantity);
            }

            $reservation->fill([
                'remaining_units' => $quantity,
                'serials' => $quantity > 0 ? $serials : [],
                'expires_at' => $expiresAt,
            ])->save();

            $event = match (true) {
                $reservation->wasRecentlyCreated => 'created',
                $quantity < $before => 'released',
                default => 'modified',
            };
            $this->record($reservation, $event, $before, $operationKey, $fingerprint, $actor, $reason);
            $this->audit->record(
                'stock_reserved', 'stock', match ($event) {
                    'created' => 'Mercancía reservada para el pedido.',
                    'released' => 'Unidades de la reserva liberadas.',
                    default => 'Reserva de mercancía modificada.',
                },
                auditable: $order, subject: $reservation, user: $actor, clientId: $order->client_id,
                oldValues: ['quantity_units' => $before],
                newValues: ['quantity_units' => $quantity],
                metadata: [
                    'warehouse_id' => $batch->stockWarehouseId(),
                    'location_id' => $batch->location_id,
                    'sku' => $line->item?->sku,
                    'lot' => $batch->lot,
                    'stock_pallet_id' => $batch->id,
                ],
                correlationId: $operationKey,
            );

            return $reservation;
        }, attempts: 5);
    }

    /** @param list<int> $batchIds */
    public function assertPreparation(GoodsDispatch $dispatch, array $batchIds): void
    {
        if ($batchIds !== [] && DB::table('pilot_guided_moves')->whereIn('stock_pallet_id', $batchIds)
            ->whereNotNull('waiting_location_id')->whereNull('inventory_movement_id')->lockForUpdate()->first()) {
            throw ValidationException::withMessages([
                'dispatch' => 'Concilia la reposición física pendiente antes de confirmar la carga de esa partida.',
            ]);
        }

        $batches = StockPallet::query()->where('client_id', $dispatch->client_id)
            ->when($dispatch->client->stock_reservations_enabled_at === null, fn ($query) => $query->pendingPlacement())
            ->whereKey($batchIds)->with('item')->orderBy('id')->lockForUpdate()->get();
        $preparations = $this->availability->preparations($batches->pluck('id'));
        $holds = StockReservation::query()->active()->whereIn('stock_pallet_id', $batches->modelKeys())
            ->with('logisticUnit')->orderBy('id')->lockForUpdate()->get()->groupBy('stock_pallet_id');

        foreach ($batches as $batch) {
            $loads = $preparations->get($batch->id, collect());
            $current = $loads->where('dispatch_id', $dispatch->id);
            if ($current->isEmpty()) {
                continue;
            }

            $eligible = $batch->hasReceiptQuarantine() ? 0 : $this->availability->eligibleUnits($batch);
            $entries = $holds->get($batch->id, collect());
            $before = $loads->where('dispatch_id', '!=', $dispatch->id);
            if ($eligible === 0 && (int) $batch->quantity_units > 0) {
                $this->invalid('La partida bloqueada, obsoleta o caducada no se puede preparar.');
            }

            foreach ($current as $load) {
                $foreign = $entries->where('merchandise_request_line_id', '!=', $load['line_id']);
                $serials = $this->serialKeys($load['serials']);
                if ($foreign->contains(fn (StockReservation $entry): bool => in_array($entry->logisticUnit?->code, $load['codes'], true)
                    || array_intersect($serials, $this->serialKeys($entry->serials ?? [])) !== [])
                    || $before->contains(fn (array $other): bool => array_intersect($other['codes'], $load['codes']) !== []
                        || array_intersect($this->serialKeys($other['serials']), $serials) !== [])) {
                    $this->invalid('La matrícula o serie está reservada o preparada para otra carga.');
                }
            }

            $occupied = $loads->sum('units') + $entries->sum('remaining_units') - $this->availability->preparedOverlap($entries, $loads);
            $limit = $batch->isPendingPlacement() ? $eligible : max($eligible, $current->sum('units'));
            if ($occupied > $limit) {
                $this->invalid('La preparación ocuparía las unidades reservadas o preparadas de otra demanda.');
            }
        }
    }

    public function consume(
        StockPallet $batch,
        GoodsDispatch $dispatch,
        GoodsDispatchLine $line,
        int $physicalUnits,
        array $serials,
        array $logisticCodes,
        ?User $actor,
        string $correlationId,
        string $leg,
    ): void {
        $authorization = $line->sourceRequestLine?->logistics_authorization;
        if ($authorization !== null && $physicalUnits > 0) {
            $approved = collect($authorization['pallets'])->where('stock_pallet_id', $batch->id)->keyBy('code');
            $selected = $approved->only(array_unique($logisticCodes));
            if ($selected->count() !== count($logisticCodes)
                || $physicalUnits !== $selected->sum(fn ($pallet) => $pallet['quantity_units'] ?? $authorization['profile']['merchandise']['units_per_pallet'])) {
                $this->invalid('La salida debe usar los palés completos de la autorización logística.');
            }
        }

        $active = StockReservation::query()->where('stock_pallet_id', $batch->id)->active()
            ->orderBy('id')->lockForUpdate()->get();
        if ($active->isEmpty() && $dispatch->client->stock_reservations_enabled_at === null && ! $batch->isPendingPlacement()) {
            return;
        }

        $registered = (int) $batch->getOriginal('quantity_units');
        $eligible = $this->availability->eligibleUnits($batch, $registered);
        if ($physicalUnits > 0 && ($eligible === 0 || ($batch->isPendingPlacement() && $physicalUnits > $eligible))) {
            $this->invalid('La partida no es elegible para la expedición.');
        }

        $codesById = $batch->logisticUnits()->whereIn('code', $logisticCodes)->pluck('code', 'id');
        $loadedKeys = $this->serialKeys($serials);
        $remaining = $physicalUnits;

        foreach ($active as $entry) {
            $ownsReservation = $dispatch->merchandise_request_id !== null
                && (int) $entry->merchandise_request_id === (int) $dispatch->merchandise_request_id
                && (int) $entry->merchandise_request_line_id === (int) $line->source_request_line_id;
            $heldSerials = $entry->serials ?? [];
            $pickedSerials = array_values(array_filter($heldSerials, fn (string $number): bool => in_array(mb_strtoupper($number), $loadedKeys, true)));
            $pickedUnit = $codesById->has($entry->logistic_unit_id);
            if (! $ownsReservation && ($pickedSerials !== [] || $pickedUnit)) {
                $this->invalid('La serie o matrícula cargada pertenece a otra demanda.');
            }

            if (! $ownsReservation || $remaining <= 0) {
                continue;
            }

            $take = match (true) {
                $entry->logistic_unit_id !== null => $pickedUnit ? $entry->remaining_units : 0,
                $heldSerials !== [] => count($pickedSerials),
                default => min($remaining, $entry->remaining_units),
            };
            if ($take === 0) {
                continue;
            }
            if ($take > $remaining) {
                $this->invalid('La carga no contiene todas las unidades seleccionadas.');
            }

            $before = $entry->remaining_units;
            $entry->remaining_units -= $take;
            $entry->serials = array_values(array_diff($heldSerials, $pickedSerials));
            $entry->save();
            $remaining -= $take;
            $key = 'consume:'.hash('sha256', "$dispatch->id:$correlationId:$leg:$entry->id");
            $this->record($entry, 'consumed', $before, $key, hash('sha256', $key), $actor, "Salida $dispatch->id",
                dispatchId: $dispatch->id, consumedSerials: $pickedSerials);
        }

        $otherLoads = $this->availability->preparations(collect([$batch->id]))->get($batch->id, collect())
            ->where('dispatch_id', '!=', $dispatch->id);
        $preparedUnreserved = $otherLoads->sum('units') - $this->availability->preparedOverlap($active, $otherLoads);
        $availableAfterDispatch = ($batch->isPendingPlacement() ? $eligible : $registered) - $physicalUnits;
        if ($active->sum('remaining_units') + $preparedUnreserved > max(0, $availableAfterDispatch)) {
            $this->invalid('La carga ocuparía unidades reservadas para otra demanda o identidad.');
        }
    }

    public function restoreDispatch(GoodsDispatch $dispatch, User $actor): void
    {
        $events = StockReservationEvent::query()->where('goods_dispatch_id', $dispatch->id)->where('event', 'consumed')
            ->whereNotExists(fn ($query) => $query->from('stock_reservation_events as reversal')
                ->whereColumn('reversal.reverts_event_id', 'stock_reservation_events.id'))
            ->with('reservation')->orderBy('id')->lockForUpdate()->get();

        foreach ($events as $event) {
            $quantity = $event->before_units - $event->after_units;
            $details = $event->details;
            $batch = StockPallet::query()->lockForUpdate()->findOrFail($details['batch_id']);
            $original = $event->reservation;
            $entry = StockReservation::query()->active()->whereKey($original->id)->lockForUpdate()->first();
            if ($entry === null || (int) $entry->stock_pallet_id !== (int) $batch->id
                || $entry->logistic_unit_id !== $details['logistic_unit_id']) {
                $entry = $original->replicate();
                $entry->fill([
                    'stock_pallet_id' => $batch->id,
                    'logistic_unit_id' => $details['logistic_unit_id'],
                    'merchandise_request_line_id' => $details['line_id'],
                    'remaining_units' => 0,
                    'serials' => [],
                ]);
            }

            $before = $entry->remaining_units;
            $entry->remaining_units += $quantity;
            $entry->serials = array_values(array_merge($entry->serials ?? [], $details['consumed_serials']));
            $entry->save();
            $key = 'reverse:'.$event->id;
            $this->record($entry, 'restored', $before, $key, hash('sha256', $key), $actor, "Rectificación de salida $dispatch->id",
                dispatchId: $dispatch->id, revertsEventId: $event->id);
        }
    }

    public function releaseOrder(MerchandiseRequest $order, User $actor, string $reason): void
    {
        $batchIds = StockReservation::query()->active()->where('merchandise_request_id', $order->id)
            ->distinct()->pluck('stock_pallet_id');
        StockPallet::query()->whereKey($batchIds)->orderBy('id')->lockForUpdate()->get(['id']);

        $active = StockReservation::query()->active()->where('merchandise_request_id', $order->id)
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($active as $entry) {
            $this->close($entry, 'released', 'close-order:'.$entry->id, $actor, $reason);
        }
    }

    private function close(StockReservation $entry, string $event, string $key, ?User $actor, string $reason): void
    {
        $before = $entry->remaining_units;
        $entry->update(['remaining_units' => 0, 'serials' => []]);
        $this->record($entry, $event, $before, $key, hash('sha256', $key), $actor, $reason);
    }

    public function assertCovered(StockPallet $batch): void
    {
        $active = StockReservation::query()->where('stock_pallet_id', $batch->id)->active()
            ->orderBy('id')->lockForUpdate()->get();
        if ($active->isEmpty()) {
            return;
        }

        if (! $batch->active || $batch->isDirty(['client_id', 'item_id', 'serial_tracked'])
            || LotNormalizer::normalize($batch->getRawOriginal('lot')) !== $batch->lot
            || $active->sum('remaining_units') > (int) $batch->quantity_units) {
            $this->invalid('El cambio dejaría una reserva sin las existencias de su partida.');
        }

        if ($batch->serial_tracked) {
            $numbers = DB::table('stock_serials')->where('stock_pallet_id', $batch->id)
                ->lockForUpdate()->pluck('number')->all();
            $reserved = $active->flatMap(fn (StockReservation $entry): array => $entry->serials ?? [])->all();
            if (array_diff($this->serialKeys($reserved), $this->serialKeys($numbers)) !== []) {
                $this->invalid('El cambio retiraría números de serie de una reserva.');
            }
        }
    }

    /** @param list<int> $batchIds */
    public function assertDeletable(array $batchIds): void
    {
        if (StockReservation::query()->whereIn('stock_pallet_id', $batchIds)->active()->lockForUpdate()->first(['id']) !== null) {
            $this->invalid('La partida tiene reservas activas.');
        }
    }

    public function transfer(
        StockPallet $source,
        StockPallet $destination,
        int $sourceUnitsAfterTransfer,
        int $movedUnits,
        array $serials,
        array $codes,
        ?User $actor,
    ): void {
        $active = StockReservation::query()->where('stock_pallet_id', $source->id)->active()
            ->orderBy('id')->lockForUpdate()->get();
        if ($active->isEmpty()) {
            return;
        }

        $movedUnitIds = $destination->logisticUnits()->inStock()->whereIn('code', $codes)->pluck('id');
        $movedSerialKeys = $this->serialKeys($serials);
        $generic = $active->filter(fn (StockReservation $entry): bool => $entry->logistic_unit_id === null && empty($entry->serials));

        foreach ($active->diff($generic) as $entry) {
            if ($entry->logistic_unit_id !== null) {
                if ($movedUnitIds->contains($entry->logistic_unit_id)) {
                    $this->transferEntry($entry, $destination, $entry->remaining_units, $entry->serials ?? [], $actor);
                }

                continue;
            }

            $selected = array_values(array_filter($entry->serials, fn (string $number): bool => in_array(mb_strtoupper($number), $movedSerialKeys, true)));
            if ($selected !== []) {
                $this->transferEntry($entry, $destination, count($selected), $selected, $actor);
            }
        }

        $overhang = max(0, $active->where('stock_pallet_id', $source->id)->sum('remaining_units') - $sourceUnitsAfterTransfer);
        $moveable = $destination->logisticUnits()->inStock()->whereIn('code', $codes)->get();
        $anonymousMoved = $source->serial_tracked
            ? 0
            : $movedUnits - $moveable->sum(fn (LogisticUnit $unit): int => $unit->quantity());
        if ($overhang > $generic->sum('remaining_units') || $overhang > $anonymousMoved) {
            $this->invalid('El reparto separaría las unidades de una reserva. Revisa las series y las matrículas.');
        }

        foreach ($generic as $entry) {
            if ($overhang === 0) {
                break;
            }
            $take = min($overhang, $entry->remaining_units);
            $this->transferEntry($entry, $destination, $take, [], $actor);
            $overhang -= $take;
        }
    }

    private function transferEntry(StockReservation $entry, StockPallet $destination, int $quantity, array $serials, ?User $actor): void
    {
        $before = $entry->remaining_units;
        $key = 'move:'.Str::uuid();
        if ($before === $quantity) {
            $entry->update(['stock_pallet_id' => $destination->id]);
            $this->record($entry, 'relocated', $before, $key, hash('sha256', $key), $actor, 'Reparto entre ubicaciones');

            return;
        }

        $new = $entry->replicate();
        $entry->update(['remaining_units' => $before - $quantity, 'serials' => array_values(array_diff($entry->serials ?? [], $serials))]);
        $new->fill(['stock_pallet_id' => $destination->id, 'remaining_units' => $quantity, 'serials' => $serials])->save();
        $this->record($entry, 'redistributed', $before, $key, hash('sha256', $key), $actor, "Reparto a reserva {$new->id}");
        $key .= ':destination';
        $this->record($new, 'redistributed', 0, $key, hash('sha256', $key), $actor, "Reparto desde reserva {$entry->id}");
    }

    public function assertCanIdentify(StockPallet $batch, int $quantity, int $identifiedUnits, array $serials): void
    {
        $anonymous = StockReservation::query()->where('stock_pallet_id', $batch->id)->active()
            ->whereNull('logistic_unit_id')->orderBy('id')->lockForUpdate()->get();
        if ($anonymous->isEmpty()) {
            return;
        }

        $selectedSerials = $this->serialKeys($serials);
        if ($anonymous->sum('remaining_units') + $identifiedUnits + $quantity > (int) $batch->quantity_units
            || $anonymous->contains(fn (StockReservation $entry): bool => array_intersect($selectedSerials, $this->serialKeys($entry->serials ?? [])) !== [])) {
            $this->invalid('Libera la reserva de estas unidades antes de registrar su matrícula.');
        }
    }

    /** @param Collection<int, LogisticUnit> $sources */
    public function replaceUnits(Collection $sources, Collection $destinations, User $actor): void
    {
        $held = StockReservation::query()->active()->whereIn('logistic_unit_id', $sources->pluck('id'))
            ->orderBy('id')->lockForUpdate()->get();
        if ($held->isEmpty()) {
            return;
        }
        if ($held->count() !== $sources->count() || $held->pluck('merchandise_request_line_id')->unique()->count() !== 1
            || $held->map(fn (StockReservation $entry) => $entry->expires_at?->toJSON())->unique()->count() !== 1) {
            $this->invalid('Agrupa solo matrículas de la misma demanda y caducidad, o libera antes las reservas.');
        }
        if ($held->sum('remaining_units') !== $destinations->sum(fn (LogisticUnit $unit): int => $unit->quantity())) {
            $this->invalid('El cambio de matrículas debe conservar todas las unidades reservadas.');
        }

        $first = $held->first();
        if (MerchandiseRequestLine::query()->whereKey($first->merchandise_request_line_id)->whereNotNull('logistics_authorization')->exists()) {
            $this->invalid('La autorización logística exige conservar las matrículas de los palés completos.');
        }
        foreach ($held as $entry) {
            if (GuidedPicking::holdsReservation($entry->id)) {
                $this->invalid('Concilia la preparación guiada antes de sustituir la matrícula reservada.');
            }
            $this->close($entry, 'redistributed', 'repack:'.Str::uuid(), $actor, 'Sustitución de matrículas');
        }

        foreach ($destinations as $unit) {
            $new = $first->replicate();
            $new->fill([
                'logistic_unit_id' => $unit->id,
                'remaining_units' => $unit->quantity(),
                'serials' => collect($unit->contents['pieces'])->pluck('serials')->flatten()->all(),
            ])->save();
            $key = 'repack:'.Str::uuid();
            $this->record($new, 'redistributed', 0, $key, hash('sha256', $key), $actor, 'Reservas de origen: '.$held->modelKeys()[0]);
        }
    }

    public function expireDue(): int
    {
        $expired = 0;
        StockReservation::query()->active()->where('expires_at', '<=', now())->eachById(function (StockReservation $candidate) use (&$expired): void {
            $expired += (int) DB::transaction(function () use ($candidate): bool {
                MerchandiseRequest::query()->lockForUpdate()->findOrFail($candidate->merchandise_request_id);
                StockPallet::query()->lockForUpdate()->findOrFail($candidate->stock_pallet_id);
                $entry = StockReservation::query()->active()->lockForUpdate()->find($candidate->id);
                if ($entry === null || $entry->expires_at === null || $entry->expires_at->isFuture()
                    || GuidedPicking::holdsReservation($entry->id)
                    || $this->hasPreparedUnits((int) $entry->merchandise_request_line_id)) {
                    return false;
                }

                $this->close($entry, 'expired', 'expire:'.$entry->id, null, 'Caducidad de la reserva');

                return true;
            }, attempts: 5);
        });

        return $expired;
    }

    private function retainsPreparedLoad(StockPallet $batch, int $lineId, StockReservation $reservation, int $quantity, array $serials): bool
    {
        $loads = $this->availability->preparations(collect([$batch->id]))->get($batch->id, collect())->where('line_id', $lineId);
        $reservedCodes = $reservation->logisticUnit?->code;
        $loadedSerials = $this->serialKeys($loads->pluck('serials')->flatten()->all());
        $original = $this->serialKeys($reservation->serials ?? []);
        $retained = $this->serialKeys($serials);

        return $quantity >= $loads->sum('units')
            && array_diff(array_intersect($original, $loadedSerials), $retained) === []
            && ($reservedCodes === null || ! $loads->pluck('codes')->flatten()->contains($reservedCodes) || $quantity === $reservation->remaining_units);
    }

    private function hasPreparedUnits(int $lineId): bool
    {
        return GoodsDispatchLine::query()->where('source_request_line_id', $lineId)
            ->whereNotNull('confirmed_at')
            ->whereHas('dispatch', fn ($query) => $query->whereNull('stock_applied_at')->whereIn('status', [
                GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING,
            ]))
            ->with('allocations')->get()
            ->contains(fn (GoodsDispatchLine $line): bool => $line->hasActualLoadedQuantity());
    }

    public function matchesBatch(MerchandiseRequestLine $line, StockPallet $batch): bool
    {
        $lot = LotNormalizer::normalize($line->lot);

        return (int) $line->item_id === (int) $batch->item_id
            && ($lot === $batch->lot || ($lot === LotNormalizer::NO_LOT && $line->stock_pallet_id === null));
    }

    private function validateOrder(
        MerchandiseRequest $order,
        MerchandiseRequestLine $line,
        StockPallet $batch,
        StockReservation $reservation,
        int $quantity,
    ): void {
        if (! in_array($order->status, [
            MerchandiseRequest::STATUS_PENDING, MerchandiseRequest::STATUS_PREPARING,
            MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ], true)) {
            $this->invalid('El pedido no admite cambios de reserva en su estado actual.');
        }
        if ($quantity <= $reservation->remaining_units) {
            return;
        }
        if ($order->client->stock_reservations_enabled_at === null) {
            $this->invalid('Las reservas todavía no están activadas para este cliente.');
        }
        if (! $this->matchesBatch($line, $batch)) {
            $this->invalid('El artículo y el lote deben corresponder a la línea del pedido.');
        }

        $alreadyReserved = (int) StockReservation::query()->active()->where('merchandise_request_line_id', $line->id)
            ->when($reservation->exists, fn ($query) => $query->whereKeyNot($reservation->id))->sum('remaining_units');
        $alreadyShipped = GoodsDispatchLine::query()->where('source_request_line_id', $line->id)
            ->whereHas('dispatch', fn ($query) => $query->whereNotNull('stock_applied_at'))
            ->with('allocations')->get()->sum(fn (GoodsDispatchLine $dispatchLine): int => $dispatchLine->loadedUnitsTotal());
        if ($quantity + $alreadyReserved + $alreadyShipped > $line->fulfillmentTargetUnits()) {
            $this->invalid('La reserva supera la cantidad solicitada en la línea.');
        }
    }

    /** @param Collection<int, StockReservation> $other */
    private function validatePhysicalSelection(StockPallet $batch, int $lineId, Collection $other, ?int $logisticUnitId, array $serials, int $quantity): void
    {
        $otherLoads = $this->availability->preparations(collect([$batch->id]))->get($batch->id, collect())
            ->where('line_id', '!=', $lineId);
        $otherPreparedUnreserved = $otherLoads->sum('units') - $this->availability->preparedOverlap($other, $otherLoads);
        if ($quantity + $other->sum('remaining_units') + $otherPreparedUnreserved > $this->availability->eligibleUnits($batch)) {
            $this->invalid('La partida no tiene suficientes unidades elegibles y libres.');
        }

        $units = $batch->logisticUnits()->inStock()->orderBy('id')->lockForUpdate()->get();
        $serialKeys = $this->serialKeys($serials);
        if ($logisticUnitId !== null) {
            $unit = $units->find($logisticUnitId);
            if ($unit === null || $unit->quantity() !== $quantity
                || $other->contains(fn (StockReservation $entry): bool => $entry->logistic_unit_id === $logisticUnitId)
                || array_diff($this->unitSerialKeys($unit), $serialKeys) !== []) {
                $this->invalid('La matrícula debe estar libre y reservarse con todo su contenido.');
            }
        } elseif ($quantity + $other->whereNull('logistic_unit_id')->sum('remaining_units')
            > $this->availability->eligibleUnits($batch) - $units->sum(fn (LogisticUnit $unit): int => $unit->quantity())
            || $units->contains(fn (LogisticUnit $unit): bool => array_intersect($serialKeys, $this->unitSerialKeys($unit)) !== [])) {
            $this->invalid('Identifica la matrícula para reservar su contenido.');
        }

        if ($serials === [] && ! $batch->serial_tracked) {
            return;
        }

        if (! $batch->serial_tracked || count($serials) !== $quantity
            || array_diff($serialKeys, $this->serialKeys(DB::table('stock_serials')->where('stock_pallet_id', $batch->id)->lockForUpdate()->pluck('number')->all())) !== []
            || $other->contains(fn (StockReservation $entry): bool => array_intersect($serialKeys, $this->serialKeys($entry->serials ?? [])) !== [])) {
            $this->invalid('Selecciona un número de serie libre de la partida por unidad reservada.');
        }
    }

    private function record(StockReservation $reservation, string $event, int $before, string $operationKey, string $fingerprint, ?User $actor, ?string $reason, ?int $dispatchId = null, ?int $revertsEventId = null, array $consumedSerials = []): void
    {
        $reservation->events()->create([
            'merchandise_request_id' => $reservation->merchandise_request_id,
            'user_id' => $actor?->id,
            'goods_dispatch_id' => $dispatchId,
            'reverts_event_id' => $revertsEventId,
            'operation_key' => $operationKey,
            'fingerprint' => $fingerprint,
            'event' => $event,
            'before_units' => $before,
            'after_units' => $reservation->remaining_units,
            'reason' => $reason,
            'details' => [
                'client_id' => $reservation->client_id,
                'line_id' => $reservation->merchandise_request_line_id,
                'batch_id' => $reservation->stock_pallet_id,
                'logistic_unit_id' => $reservation->logistic_unit_id,
                'serials_before' => $reservation->getPrevious()['serials'] ?? $reservation->getOriginal('serials'),
                'serials_after' => $reservation->serials,
                'consumed_serials' => $consumedSerials,
                'expires_at' => $reservation->expires_at?->toJSON(),
            ],
        ]);
    }

    /** @return list<string> */
    private function unitSerialKeys(LogisticUnit $unit): array
    {
        return $this->serialKeys(array_merge(...array_map(
            fn (array $piece): array => $piece['serials'] ?? [],
            $unit->contents['pieces'],
        )));
    }

    /** @return list<string> */
    private function serialKeys(array $numbers): array
    {
        return array_map(mb_strtoupper(...), $numbers);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['reservation' => $message]);
    }
}
