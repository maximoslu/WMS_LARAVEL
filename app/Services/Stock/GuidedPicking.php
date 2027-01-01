<?php

namespace App\Services\Stock;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Enums\StockRotationPolicy;
use App\Models\GoodsDispatch;
use App\Models\GuidedPickingLine;
use App\Models\GuidedPickingRun;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockPhysicalComposition;
use App\Support\WmsLineType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GuidedPicking
{
    public const SOURCE = 'picking';

    public function __construct(private readonly TaskAccess $access, private readonly StockAvailability $availability) {}

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing') && config('wms.picking_laboratory');
    }

    public static function pendingStates(): array
    {
        return [MerchandiseRequest::STATUS_PENDING, MerchandiseRequest::STATUS_PREPARING];
    }

    public static function activeForOrder(int $orderId): bool
    {
        return GuidedPickingRun::query()->where('merchandise_request_id', $orderId)->whereNull('cancelled_at')->exists();
    }

    public static function assertOrderEditable(int $orderId): void
    {
        if (self::activeForOrder($orderId)) {
            throw ValidationException::withMessages(['request' => 'El pedido tiene una preparación guiada. Revisa el trabajo físico antes de modificarlo o generar una carga.']);
        }
    }

    public static function holdsReservation(int $reservationId): bool
    {
        return GuidedPickingLine::query()->where('stock_reservation_id', $reservationId)
            ->whereHas('picking', fn ($query) => $query->whereNull('cancelled_at'))->exists();
    }

    public static function assertBatchRelocatable(int $batchId, string $field): void
    {
        if (GuidedPickingLine::query()->where('stock_pallet_id', $batchId)
            ->whereHas('picking', fn ($query) => $query->whereNull('cancelled_at'))->lockForUpdate()->first()) {
            throw ValidationException::withMessages([$field => 'Concilia la preparación guiada antes de reubicar esta partida.']);
        }
    }

    public static function priority(MerchandiseRequest $order): string
    {
        return $order->service_level === MerchandiseRequestServiceLevel::SAME_DAY || $order->requested_date?->isToday()
            || ($order->requested_date && $order->requested_date->lt(today())) ? 'urgent' : 'normal';
    }

    public function create(User $actor, int $orderId, int $warehouseId, int $operatorId, string $key, ?GuidedPickingRun $from = null, bool $logicalRoute = false): GuidedPickingRun
    {
        abort_unless(self::enabled(), 404);

        return DB::transaction(function () use ($actor, $orderId, $warehouseId, $operatorId, $key, $from, $logicalRoute): GuidedPickingRun {
            $order = MerchandiseRequest::query()->with('client')->lockForUpdate()->findOrFail($orderId);
            abort_unless($this->access->allows($actor, $order->client_id, $warehouseId, lock: true), 404);
            $previous = GuidedPickingRun::query()->with('task')->where('preparation_uuid', strtolower($key))->first();
            if ($previous) {
                abort_unless((int) $previous->merchandise_request_id === $orderId
                    && (int) $previous->task->warehouse_id === $warehouseId
                    && $previous->continued_from_id === $from?->id
                    && (int) $previous->task->events()->where('action', 'assign')->oldest('id')->value('new_assignee_id') === $operatorId
                    && (int) $previous->task->created_by === (int) $actor->id, 409);

                return $previous;
            }

            if ($from === null) {
                self::assertOrderEditable($orderId);
                app(CommercialHandling::class)->guardPreparation($order);
            }
            $states = $from ? [...self::pendingStates(), MerchandiseRequest::STATUS_PARTIALLY_FULFILLED] : self::pendingStates();
            abort_unless($order->client->stock_reservations_enabled_at !== null && ! $order->client->allowsUnitStockDeficit()
                && in_array($order->status, $states, true) && $order->remainder_closed_at === null
                && ($from || ! $order->goodsDispatches()->where('status', '<>', GoodsDispatch::STATUS_CANCELLED)->exists()),
                409, 'El pedido no está disponible para preparación guiada en este laboratorio.');
            $process = app(OrderProcesses::class)->assignment($orderId);
            $crossDock = $process?->template === 'crossdock';
            if ($crossDock) {
                abort_unless(OrderProcesses::enabled() && $process->warehouse_id === $warehouseId, 404);
                abort_unless(app(PackingStation::class)->profile($order->client_id, $warehouseId)?->enabled, 409,
                    'Habilita packing en esta nave antes de emitir una instrucción de cross-docking.');
            }
            $latest = $crossDock ? CrossDocking::readyForNextBatch($order, $warehouseId)
                : GuidedPickingRun::query()->where('merchandise_request_id', $orderId)
                    ->whereNull('cancelled_at')->latest('id')->lockForUpdate()->first();
            abort_unless($latest?->id === $from?->id, 409, 'Actualiza el pedido y revisa la última preparación.');
            $remaining = $latest?->handoff['pending'] ?? [];
            abort_if($latest && (! $latest->handed_off_at || $remaining === []
                || (int) $latest->task->warehouse_id !== $warehouseId), 409, 'La preparación debe estar cerrada con saldo pendiente en la misma nave.');
            $history = $latest ? $this->history($orderId) : collect();
            $replan = app(GuidedPickingReplan::class);
            if ($latest) {
                $replan->protectAndRelease($order, $latest, $history, $actor);
            }
            $plans = $this->plan($order, $warehouseId, $latest ? $remaining : null, $history, $crossDock,
                $logicalRoute && $latest === null && $process === null);
            $alternatives = $latest && ! $crossDock ? $replan->reserveAlternatives($order, $latest, $plans, $actor) : [];
            if ($alternatives !== []) {
                $plans = $this->plan($order, $warehouseId, $remaining, $history);
                foreach ($alternatives as $hold => $quantity) {
                    if ($plans->where('stock_reservation_id', $hold)->sum('planned_units') !== $quantity) {
                        $this->invalid('La composición de la partida alternativa cambió. Vuelve a consultar la propuesta.');
                    }
                }
            }
            if ($plans->isEmpty() || ($latest && $plans->every(fn (array $plan) => $plan['stock_reservation_id'] === null))) {
                $this->invalid('Todavía no hay una partida apta para continuar. El saldo pendiente se conserva.');
            }

            $commands = app(TaskCommands::class);
            $created = $commands->create($actor, [
                'client_id' => $order->client_id, 'warehouse_id' => $warehouseId,
                'kind' => 'preparacion', 'source_type' => self::SOURCE, 'source_id' => $orderId,
                'occurrence' => strtolower($key), 'priority' => self::priority($order), 'operation_key' => $key,
                'steps' => $plans->map(fn (array $plan) => [
                    'kind' => $plan['stock_reservation_id'] === null ? 'check' : 'physical',
                    'source_ref' => $plan['merchandise_request_line_id'], 'required' => true,
                    'instruction' => match (true) {
                        $plan['stock_reservation_id'] === null => 'Registra el saldo pendiente sin reserva apta.',
                        $plan['plan']['pending_placement'] ?? false => 'Identifica la partida en SIN UBICAR y confirma la cantidad antes de entregar a packing.',
                        default => 'Coteja ubicación, artículo y cantidad antes de entregar a packing.',
                    },
                ])->all(),
            ]);

            $task = OperationalTask::query()->with('steps')->findOrFail($created['task_id']);
            $run = GuidedPickingRun::query()->create([
                'merchandise_request_id' => $orderId, 'operational_task_id' => $task->id, 'preparation_uuid' => strtolower($key),
                'continued_from_id' => $latest?->id,
            ]);
            $steps = $task->steps->sortBy('position')->values();
            foreach ($plans as $index => $plan) {
                $run->lines()->create($plan + ['operational_task_step_id' => $steps[$index]->id]);
            }

            $commands->execute($actor, $task->id, [
                'action' => 'assign', 'assignee_id' => $operatorId, 'version' => $task->version,
                'operation_key' => (string) Str::uuid(),
            ]);

            return $run;
        }, 3);
    }

    public function history(int $orderId): Collection
    {
        return GuidedPickingLine::query()->whereHas('picking', fn ($query) => $query
            ->where('merchandise_request_id', $orderId)->whereNotNull('handed_off_at')->whereNull('cancelled_at'))->get();
    }

    private function plan(MerchandiseRequest $order, int $warehouse, ?array $pending, Collection $history, bool $crossDock = false, bool $logicalRoute = false): Collection
    {
        $pickedByReservation = $history->where('picked_units', '>', 0)->groupBy('stock_reservation_id');
        $preservedHolds = $history->pluck('stock_reservation_id')->filter()->unique()->values();
        $usable = fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now())->orWhereIn('id', $preservedHolds);
        $reserved = StockReservation::query()->active()->where('merchandise_request_id', $order->id)
            ->when($crossDock, fn ($query) => $query->whereIn('id', DB::table('cross_dock_links')->select('stock_reservation_id')))
            ->where($usable)->orderBy('id')->get();
        $batches = StockPallet::query()->with(['item', 'location.warehouse'])->where('client_id', $order->client_id)
            ->forGuidedPicking($warehouse)
            ->whereKey($reserved->pluck('stock_pallet_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $units = LogisticUnit::query()->inStock()->where('client_id', $order->client_id)
            ->whereKey($reserved->pluck('logistic_unit_id')->filter())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $reserved = StockReservation::query()->active()->whereKey($reserved->modelKeys())
            ->where($usable)->orderBy('id')->lockForUpdate()->get();
        $stepClaims = GuidedPickingLine::query()->whereIn('stock_pallet_id', $batches->keys())
            ->where(fn ($query) => $query->whereNull('picked_units')->orWhere('picked_units', '>', 0))
            ->orderBy('id')->lockForUpdate()->get();
        // A newly committed line must count even if the consistent read predates its preparation.
        $cancelled = GuidedPickingRun::query()->whereKey($stepClaims->pluck('guided_picking_id')->unique())
            ->whereNotNull('cancelled_at')->pluck('id');
        $claimedPeaks = $stepClaims->whereNotIn('guided_picking_id', $cancelled)->groupBy('stock_pallet_id')->map(fn ($rows) => $rows
            ->flatMap(fn ($row) => $row->picked_units === null ? $row->plan['peak_slots']
                : array_slice($row->plan['peak_slots'], 0, intdiv($row->picked_units, $row->plan['size'])))->all())->all();
        $plans = collect();
        $rotation = $order->client->stock_rotation_policy ?? StockRotationPolicy::Fifo;
        $disputed = DB::table('guided_picking_shortages')->where('order_id', $order->id)
            ->whereNotNull('stock_pallet_id')->whereNull('reconciled_at')->get(['order_line_id', 'stock_pallet_id'])->groupBy('order_line_id');

        foreach ($order->lines()->with('item')->orderBy('id')->get() as $line) {
            if ($line->logistics_authorization !== null) {
                $this->invalid('Prepara los palés autorizados desde el albarán ordinario del pedido.');
            }
            $target = $crossDock ? $line->fulfillmentTargetUnits() : $line->requestedUnitsTotal();
            $remaining = $pending === null ? $target : ($pending[$line->id] ?? 0);
            if ($remaining <= 0) {
                continue;
            }
            $size = match ($line->lineType()) {
                WmsLineType::PALLET => (int) $line->units_per_pallet,
                WmsLineType::PEAK => (int) $line->units_per_peak,
                default => 1,
            };
            $base = [
                'sku' => $line->sku ?? $line->item?->sku, 'description' => $line->description ?? $line->item?->description,
                'item_id' => (int) $line->item_id,
                'mode' => $line->lineType(), 'size' => $size,
            ];
            $lineHolds = $reserved->where('merchandise_request_line_id', $line->id)
                ->filter(fn ($hold) => $batches->has($hold->stock_pallet_id))
                ->reject(fn ($hold) => $disputed->get($line->id, collect())->contains('stock_pallet_id', $hold->stock_pallet_id))
                ->sortBy(fn ($hold) => [$rotation->priority($batches[$hold->stock_pallet_id]), $hold->id]);

            foreach ($lineHolds as $hold) {
                if ($remaining <= 0 || $size <= 0) {
                    break;
                }
                $batch = $batches[$hold->stock_pallet_id];
                if (! app(StockReservations::class)->matchesBatch($line, $batch)
                    || ($line->stock_pallet_id !== null && (int) $line->stock_pallet_id !== (int) $batch->id)
                    || $batch->hasReceiptQuarantine() || $this->availability->eligibleUnits($batch) < $hold->remaining_units) {
                    continue;
                }

                $unit = $units->get($hold->logistic_unit_id);
                if ($hold->logistic_unit_id !== null && (! $unit || (int) $unit->stock_pallet_id !== (int) $batch->id)) {
                    continue;
                }
                $alreadyPicked = $crossDock ? collect() : $pickedByReservation->get($hold->id, collect());
                $quantity = intdiv(min($remaining, max(0, $hold->remaining_units - $alreadyPicked->sum('picked_units'))), $size) * $size;
                $pickedSerials = $alreadyPicked->flatMap(fn ($row) => $row->observation['serials'] ?? [])->all();
                $serials = array_values(array_diff($hold->serials ?? [], $pickedSerials));
                $composition = StockPhysicalComposition::fromStockPallet($batch);
                if (in_array($composition->state, ['historical', 'deficit', 'unreconciled'], true)) {
                    continue;
                }
                $peakSlots = [];
                if ($line->isPalletLine()) {
                    $quantity = min($quantity, $composition->fullPallets * $size);
                    if ((int) $batch->units_per_pallet !== $size || ($unit && collect($unit->contents['pieces'])->contains(fn ($piece) => (int) $piece['slot'] !== 0))) {
                        continue;
                    }
                }
                if ($line->isPeakLine()) {
                    $peaks = collect($composition->peaksBySlot)->filter(fn ($value, $slot) => $value === $size
                        && ! in_array($slot, $claimedPeaks[$batch->id] ?? [], true)
                        && ($line->stock_peak_index === null || (int) $line->stock_peak_index === $slot)
                        && (! $unit || in_array($slot, array_column($unit->contents['pieces'], 'slot'), true)));
                    $peakSlots = $peaks->take(intdiv($quantity, $size))->keys()->all();
                    $quantity = count($peakSlots) * $size;
                }
                if ($quantity < 1 || ($unit && $unit->quantity() !== $quantity)
                    || ($batch->serial_tracked && count($serials) !== $quantity)) {
                    continue;
                }

                $claimedPeaks[$batch->id] = [...($claimedPeaks[$batch->id] ?? []), ...$peakSlots];
                $plans->push([
                    'merchandise_request_line_id' => $line->id, 'stock_reservation_id' => $hold->id,
                    'stock_pallet_id' => $batch->id, 'planned_units' => $quantity,
                    'plan' => $base + [
                        'location_id' => $batch->location_id, 'location' => $batch->location?->code,
                        ...($batch->isPendingPlacement() ? ['pending_placement' => true] : []),
                        'location_label' => $batch->fullLocationLabel(), 'lot' => $batch->lot,
                        'logistic_unit_id' => $unit?->id, 'logistic_unit' => $unit?->code,
                        'serials' => $serials, 'peak_slots' => $peakSlots,
                    ],
                ]);
                $remaining -= $quantity;
            }
            if ($remaining > 0 && ! $crossDock) {
                $plans->push([
                    'merchandise_request_line_id' => $line->id, 'stock_reservation_id' => null,
                    'stock_pallet_id' => null, 'planned_units' => $remaining, 'plan' => $base,
                ]);
            }
        }

        return $logicalRoute ? app(GuidedPickingRoute::class)->improve($plans, $batches->pluck('location')->filter()->keyBy('id')) : $plans;
    }

    public function step(OperationalTask $task, OperationalTaskStep $step): GuidedPickingLine
    {
        return GuidedPickingLine::query()->where('operational_task_step_id', $step->id)
            ->whereHas('picking', fn ($query) => $query->where('operational_task_id', $task->id)->whereNull('cancelled_at'))
            ->firstOrFail();
    }

    public function confirm(OperationalTask $task, OperationalTaskStep $step, array $observation, User $actor): array
    {
        $line = $this->step($task, $step);
        $plan = $line->plan;
        $quantity = (int) ($observation['quantity_units'] ?? -1);
        $reason = $observation['shortage'] ?? null;
        $invalid = $quantity < 0 || $quantity > $line->planned_units
            || ($quantity < $line->planned_units && blank($reason))
            || ($quantity > 0 && ($line->stock_reservation_id === null || $quantity % $plan['size'] !== 0
                || ($plan['logistic_unit'] && $quantity !== $line->planned_units)));
        if ($invalid) {
            $this->invalid('Indica una cantidad válida y un motivo para el faltante. Las matrículas reservadas se preparan completas.');
        }

        if ($quantity === 0 && $line->stock_reservation_id !== null) {
            if ($plan['pending_placement'] ?? false) {
                $batch = StockPallet::query()->where('client_id', $task->client_id)->forGuidedPicking((int) $task->warehouse_id)
                    ->pendingPlacement()->sharedLock()->find($line->stock_pallet_id);
                if ($batch === null || filled($observation['location'] ?? null)) {
                    $this->invalid('Comprueba el faltante en SIN UBICAR de la nave indicada.');
                }
            } else {
                $location = Location::query()->catalog()->whereKey($plan['location_id'])->where('warehouse_id', $task->warehouse_id)
                    ->where('active', true)->sharedLock()->first();
                if ($location === null || ! LocationCodeAlias::matches($location, $plan['location'])
                    || ! LocationCodeAlias::matches($location, $observation['location'] ?? null)) {
                    $this->invalid('Lee la ubicación donde comprobaste el faltante.');
                }
            }
        }

        if ($quantity > 0) {
            $batch = $this->verifyReservation($task, $line, $quantity);
            $codes = $batch->item->codes()->where('client_id', $task->client_id)->pluck('value')
                ->push($batch->item->sku)->all();
            $article = $observation['article'] ?? null;
            $lot = $observation['lot'] ?? null;
            $plate = $observation['logistic_unit'] ?? null;
            $byLabel = $line->canConfirmByLabel() && ! $batch->serial_tracked && $plate === $plan['logistic_unit'];
            $matchesLocation = $batch->isPendingPlacement()
                ? blank($observation['location'] ?? null)
                : LocationCodeAlias::matches($batch->location, $observation['location'] ?? null);
            if ((! ($byLabel && $article === null) && ! in_array($article, $codes, true))
                || ! $matchesLocation
                || ($plan['lot'] !== LotNormalizer::NO_LOT && ! ($byLabel && $lot === null) && $lot !== $plan['lot'])
                || $plate !== $plan['logistic_unit']) {
                $this->invalid('La lectura de artículo, ubicación, lote o matrícula no coincide con la partida reservada.');
            }
            $serials = $observation['serials'] ?? [];
            if (($batch->serial_tracked && count($serials) !== $quantity)
                || count($serials) !== count(array_unique($serials))
                || array_diff($serials, $plan['serials']) !== []) {
                $this->invalid('Las series deben coincidir con la reserva y con la cantidad preparada.');
            }
            if ($byLabel) {
                $observation += ['article' => $batch->item->sku, 'lot' => $batch->lot];
            }
        }

        $line->update(['picked_units' => $quantity, 'observation' => $observation]);
        if ($quantity < $line->planned_units) {
            DB::table('guided_picking_shortages')->insert([
                'guided_picking_line_id' => $line->id, 'reference' => 'PICK-SHORT-'.$line->id,
                'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id, 'order_id' => $task->source_id,
                'order_line_id' => $line->merchandise_request_line_id, 'item_id' => $plan['item_id'],
                'location_id' => $plan['location_id'] ?? null, 'stock_pallet_id' => $line->stock_pallet_id,
                'missing_units' => $line->planned_units - $quantity, 'reason' => $reason,
                'confirmed_by' => $actor->id, 'created_at' => now(),
            ]);
        }

        return ['mode' => 'picking', 'picking_line_id' => $line->id, 'quantity_units' => $quantity,
            'pending_units' => $line->planned_units - $quantity];
    }

    private function verifyReservation(OperationalTask $task, GuidedPickingLine $line, int $quantity): StockPallet
    {
        $plan = $line->plan;
        $batch = StockPallet::query()->with(['location', 'item'])->where('client_id', $task->client_id)
            ->forGuidedPicking((int) $task->warehouse_id)->lockForUpdate()->find($line->stock_pallet_id);
        $hold = StockReservation::query()->active()->where('client_id', $task->client_id)
            ->where('merchandise_request_id', $task->source_id)->where('merchandise_request_line_id', $line->merchandise_request_line_id)
            ->where('stock_pallet_id', $line->stock_pallet_id)->lockForUpdate()->find($line->stock_reservation_id);
        abort_unless($batch && $hold && (int) $batch->item_id === $plan['item_id']
            && (int) $batch->location_id === (int) $plan['location_id'] && $batch->lot === $plan['lot']
            && (($plan['pending_placement'] ?? false) ? $batch->isPendingPlacement()
                : LocationCodeAlias::matches($batch->location, $plan['location']))
            && $hold->remaining_units >= $quantity
            && $this->availability->eligibleUnits($batch) >= $quantity
            && array_diff($plan['serials'], $hold->serials ?? []) === []
            && $hold->logistic_unit_id === $plan['logistic_unit_id'], 409, 'La partida o su reserva cambió. Comprueba el faltante antes de continuar.');
        $batch->assertOutsideReceiptQuarantine('observations');
        abort_if($batch->location_id !== null && DB::table('pilot_location_write_guards')->where('location_id', $batch->location_id)->sharedLock()->first(), 409,
            'La ubicación pertenece a un perímetro protegido.');
        $unit = $hold->logistic_unit_id === null ? null : LogisticUnit::query()->inStock()->where('client_id', $task->client_id)
            ->where('stock_pallet_id', $batch->id)->lockForUpdate()->find($hold->logistic_unit_id);
        abort_if($hold->logistic_unit_id !== null && (! $unit || $unit->code !== $plan['logistic_unit']
            || $unit->quantity() !== $quantity), 409, 'La matrícula reservada cambió.');
        $physical = StockPhysicalComposition::fromStockPallet($batch);
        abort_if(in_array($physical->state, ['historical', 'deficit', 'unreconciled'], true)
            || ($plan['mode'] === WmsLineType::PALLET && ((int) $batch->units_per_pallet !== $plan['size']
            || $physical->fullPallets * $plan['size'] < $quantity))
            || ($plan['mode'] === WmsLineType::PEAK && collect($plan['peak_slots'])->take(intdiv($quantity, $plan['size']))
                ->contains(fn ($slot) => ($physical->peaksBySlot[$slot] ?? null) !== $plan['size'])), 409, 'La composición física de la partida cambió.');

        return $batch;
    }

    public function finish(OperationalTask $task, string $key): array
    {
        $run = GuidedPickingRun::query()->where('operational_task_id', $task->id)->whereNull('cancelled_at')->lockForUpdate()->firstOrFail();
        $quantities = [];
        $pending = [];
        $allocations = [];
        foreach ($run->lines()->orderBy('stock_pallet_id')->orderBy('id')->get() as $line) {
            abort_if($line->picked_units === null, 409, 'Quedan cantidades sin comprobar.');
            $id = $line->merchandise_request_line_id;
            if ($line->picked_units > 0) {
                $this->verifyReservation($task, $line, $line->picked_units);
                $quantities[$id] = ($quantities[$id] ?? 0) + $line->picked_units;
                $allocations[] = [
                    'line_id' => (int) $id, 'batch_id' => (int) $line->stock_pallet_id,
                    'reservation_id' => (int) $line->stock_reservation_id, 'quantity_units' => $line->picked_units,
                    'location_id' => $line->plan['location_id'], 'lot' => $line->plan['lot'],
                    'mode' => $line->plan['mode'], 'logistic_unit' => $line->plan['logistic_unit'],
                    'logistic_unit_id' => $line->plan['logistic_unit_id'], 'serials' => $line->observation['serials'] ?? [],
                    'peak_slots' => array_slice($line->plan['peak_slots'], 0, intdiv($line->picked_units, $line->plan['size'])),
                ];
            }
            $short = $line->planned_units - $line->picked_units;
            if ($short > 0) {
                $pending[$id] = ($pending[$id] ?? 0) + $short;
            }
        }

        if (app(OrderProcesses::class)->assignment($run->merchandise_request_id)?->template === 'crossdock') {
            $demand = $run->previous ? $run->previous->handoff['pending'] : $run->order->lines()->get()
                ->mapWithKeys(fn ($line) => [$line->id => $line->fulfillmentTargetUnits()])->all();
            $pending = collect($demand)->map(fn (int $units, int $lineId) => $units - ($quantities[$lineId] ?? 0))
                ->filter(fn (int $units) => $units > 0)->all();
        }

        $handoff = [
            'order_id' => (int) $task->source_id, 'client_id' => (int) $task->client_id,
            'warehouse_id' => (int) $task->warehouse_id, 'preparation_uuid' => $run->preparation_uuid,
            'operation_key' => $key, 'quantities' => $quantities, 'pending' => $pending, 'allocations' => $allocations,
        ];
        $run->update(['handoff' => $handoff, 'handed_off_at' => now()]);

        return $handoff;
    }

    public function handoff(int $orderId, int $warehouseId, string $preparationUuid, bool $verify = false): array
    {
        abort_unless(self::enabled(), 404);
        $run = GuidedPickingRun::query()->where('merchandise_request_id', $orderId)
            ->whereHas('task', fn ($query) => $query->where('warehouse_id', $warehouseId)->where('status', OperationalTask::CLOSED))
            ->where('preparation_uuid', strtolower($preparationUuid))->whereNotNull('handed_off_at')->whereNull('cancelled_at')->firstOrFail();
        abort_if($run->handoff['quantities'] === [], 409, 'La preparación no tiene mercancía lista para packing.');

        if ($verify) {
            foreach ($run->lines()->where('picked_units', '>', 0)->orderBy('stock_pallet_id')->orderBy('id')->get() as $line) {
                $this->verifyReservation($run->task, $line, $line->picked_units);
            }
        }

        return $run->handoff;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['observations' => $message]);
    }
}
