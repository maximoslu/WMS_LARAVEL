<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\GuidedPickingRun;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskScope;
use App\Models\OperationalTaskStep;
use App\Models\StockInventorySchedule;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\Mobile\MobilePickingExecution;
use App\Services\OperationalTasks\TaskCommands;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\PickingShortageCounts;
use App\Services\Stock\StockReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobilePickingLabFixture
{
    private const UNITS = 9;

    private const MULTI_SECOND_UNITS = 4;

    private const SHORTAGE_PICKED = 6;

    private const SHORTAGE_REASON = 'Solo seis unidades encontradas';

    private readonly string $prefix;

    public function __construct(
        string $cohort, private readonly bool $execute = false, private readonly bool $shortage = false,
        string $shortageSuffix = 'PICK-SHORT', private readonly bool $multi = false, string $multiSuffix = 'PICK-MULTI',
        string $executionSuffix = 'PICK-EXEC',
    ) {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1 || (int) $execute + (int) $shortage + (int) $multi > 1
            || ! in_array($shortageSuffix, ['PICK-SHORT', 'PICK-REVIEW', 'PICK-REVIEW-CONTROL'], true)
            || ! in_array($executionSuffix, ['PICK-EXEC', 'PICK-REL', 'PICK-REL-B'], true)
            || ! in_array($multiSuffix, [
                'PICK-MULTI', 'PACK-MULTI', 'PACK-LABEL', 'PACK-LABEL-B', 'PACK-HANDOFF',
                'PACK-AUDIT', 'PACK-AUDIT-B', 'PACK-VOID', 'PACK-VOID-B', 'PACK-REOPEN', 'PACK-REOPEN-B',
            ], true)) {
            throw new RuntimeException('Cohorte sintética de picking inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.match (true) {
            $shortage => '-'.$shortageSuffix,
            $execute => '-'.$executionSuffix,
            $multi => '-'.$multiSuffix,
            default => '-PICK',
        };
    }

    public function seed(string $operatorName = 'almacen'): array
    {
        if (! in_array($operatorName, ['almacen', 'almacen2'], true)) {
            throw new RuntimeException('Operario sintético de picking inválido.');
        }

        return DB::transaction(function () use ($operatorName): array {
            if (Client::query()->where('code', $this->prefix)->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para el ensayo de picking.');
            }
            $client = new Client;
            $client->forceFill([
                'name' => 'Cliente sintético de picking', 'code' => $this->prefix, 'active' => true,
                'stock_reservations_enabled_at' => now(),
            ])->save();
            $warehouse = Warehouse::query()->create([
                'client_id' => $client->id, 'name' => 'Nave de picking '.$this->prefix, 'code' => $this->prefix, 'active' => true,
            ]);
            $location = Location::query()->create([
                'warehouse_id' => $warehouse->id, 'code' => $this->prefix.'-A', 'name' => 'Ubicación de picking',
                'zone' => 'PICK-A', 'active' => true,
            ]);
            $admin = $this->actor('administracion');
            $operator = $this->actor($operatorName);
            foreach ([$admin, $this->actor('almacen'), $this->actor('almacen2')] as $actor) {
                OperationalTaskScope::query()->create([
                    'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                ]);
            }
            $order = MerchandiseRequest::query()->create([
                'client_id' => $client->id, 'requested_by' => $admin->id, 'status' => MerchandiseRequest::STATUS_PENDING,
                'requested_date' => today()->toDateString(), 'notes' => $this->prefix, 'camion_propio' => false,
            ]);
            $item = $this->reserveUnits($admin, $order, $location, $this->prefix, self::UNITS);
            if ($this->multi) {
                $destination = Location::query()->create([
                    'warehouse_id' => $warehouse->id, 'code' => $this->prefix.'-B', 'name' => 'Segunda ubicación de picking',
                    'zone' => 'PICK-B', 'active' => true,
                ]);
                $this->reserveUnits($admin, $order, $destination, $this->prefix.'-B', self::MULTI_SECOND_UNITS);
            }
            $run = app(GuidedPicking::class)->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
            if ($this->execute || $this->shortage || $this->multi) {
                DB::table('packing_profiles')->insert([
                    'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                ]);
            }

            return [
                'pickingId' => (string) $run->id, 'pickingOrderReference' => $order->referenceCode(),
                'pickingClientId' => (string) $client->id, 'pickingWarehouseId' => (string) $warehouse->id,
                'pickingWarehouse' => $warehouse->name, 'pickingLocation' => $location->code, 'pickingUnits' => self::UNITS,
                'pickingSku' => $item->sku, 'pickingLot' => $this->prefix,
            ] + ($this->shortage ? [
                'pickingPickedUnits' => self::SHORTAGE_PICKED,
                'pickingShortageReason' => self::SHORTAGE_REASON,
                'pickingShortageAuditSha256' => $this->inventorySnapshot($run),
            ] : []) + ($this->multi ? [
                'pickingMultiSteps' => $this->multiSteps($run),
                'pickingMultiAuditSha256' => $this->inventorySnapshot($run),
            ] : []);
        }, 3);
    }

    private function reserveUnits(User $admin, MerchandiseRequest $order, Location $location, string $code, int $units): Item
    {
        $item = Item::query()->create([
            'client_id' => $order->client_id, 'sku' => $code, 'description' => 'SKU sintético de picking',
            'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
            'active' => true, 'status' => Item::STATUS_ACTIVE, 'default_location_id' => $location->id,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'receipt_number' => $code.'-ENT', 'client_id' => $order->client_id, 'created_by' => $admin->id,
            'status' => GoodsReceipt::STATUS_DRAFT, 'received_at' => today()->toDateString(), 'notify_on_confirmation' => false,
        ]);
        $receipt->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'location_id' => $location->id,
            'lot' => $code, 'quantity_units' => $units, 'units_per_pallet' => 0,
        ]);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
        $batch = StockPallet::query()->where('goods_receipt_id', $receipt->id)->where('item_id', $item->id)->sole();
        $line = $order->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'line_type' => 'unit',
            'units_per_pallet' => 0, 'requested_units' => $units, 'requested_pallets' => 0, 'requested_peaks' => 0,
        ]);
        app(StockReservations::class)->revise($order, $line->id, $batch->id, $units, (string) Str::uuid(), $admin);

        return $item;
    }

    private function multiSteps(GuidedPickingRun $run): array
    {
        return $run->lines()->orderBy('operational_task_step_id')->get()->map(fn ($line): array => [
            'stepId' => (string) $line->operational_task_step_id, 'article' => $line->plan['sku'],
            'location' => $line->plan['location'], 'lot' => $line->plan['lot'], 'units' => $line->planned_units,
        ])->all();
    }

    public function audit(): array
    {
        $run = $this->run();
        $line = $run->lines()->sole();
        $hold = StockReservation::query()->where('merchandise_request_id', $run->merchandise_request_id)->sole();
        $move = InventoryMovement::query()->where('stock_pallet_id', $hold->stock_pallet_id)->sole();
        if ($run->task->status !== OperationalTask::PENDING || $run->task->hasActiveAssignment()
            || $run->handed_off_at !== null || $run->cancelled_at !== null || $line->picked_units !== null
            || $line->planned_units !== self::UNITS || $hold->remaining_units !== self::UNITS
            || $hold->batch->quantity_units !== self::UNITS || $hold->events()->count() !== 1
            || $move->movement_type !== InventoryMovement::RECEIPT || (int) $move->units_delta !== self::UNITS
            || $run->order->goodsDispatches()->exists()) {
            throw new RuntimeException('La preparación, la reserva o el saldo sintéticos cambiaron.');
        }

        return ['pickingPlans' => 1, 'pickingUnits' => self::UNITS, 'pickingReservedUnits' => self::UNITS, 'pickingWrites' => 0];
    }

    public function auditExecution(): array
    {
        $run = $this->run();
        $line = $run->lines()->sole();
        $task = $run->task;
        $step = $task->steps()->sole();
        $hold = StockReservation::query()->where('merchandise_request_id', $run->merchandise_request_id)->sole();
        $movement = InventoryMovement::query()->where('stock_pallet_id', $hold->stock_pallet_id)->sole();
        $event = $task->events()->where('action', 'confirm_step')->sole();
        $close = $task->events()->where('action', 'close')->sole();
        $job = DB::table('packing_jobs')->where('preparation_key', $run->preparation_uuid)->sole();
        $packing = json_decode($job->lines, true, flags: JSON_THROW_ON_ERROR);
        $audit = DB::table('audit_logs')->where('event', 'operational_task_confirm_step')
            ->where('correlation_id', $event->correlation_id)->count();
        if ($task->status !== OperationalTask::CLOSED || $task->hasActiveAssignment() || $run->cancelled_at !== null
            || $run->handed_off_at === null || $line->picked_units !== self::UNITS || $line->planned_units !== self::UNITS
            || (int) $step->evidence_id !== $line->id || (int) $event->actor_id !== $this->actor('almacen')->id
            || (int) $event->result['confirmation']['picking_line_id'] !== $line->id
            || (int) $event->result['confirmation']['quantity_units'] !== self::UNITS || $audit !== 1
            || (int) $close->actor_id !== $this->actor('almacen')->id
            || ($run->handoff['operation_key'] ?? null) !== $close->operation_key
            || $hold->remaining_units !== self::UNITS || $hold->batch->quantity_units !== self::UNITS || $hold->events()->count() !== 1
            || $movement->movement_type !== InventoryMovement::RECEIPT || (int) $movement->units_delta !== self::UNITS
            || $job->state !== 'pending' || $job->goods_dispatch_id !== null || count($packing) !== 1
            || (int) $packing[0]['line_id'] !== (int) $line->merchandise_request_line_id || (int) $packing[0]['quantity'] !== self::UNITS
            || $run->order->goodsDispatches()->exists()) {
            throw new RuntimeException('La preparación no concilia con el recibo, la reserva y su entrega a packing.');
        }

        return ['pickingExecutions' => 1, 'pickingConfirmationReceipts' => 1, 'pickingExecutionReservedUnits' => self::UNITS,
            'pickingJobsCreated' => 1, 'pickingExecutionStockMoves' => 0, 'pickingExecutionDispatches' => 0];
    }

    public function packingJob(): object
    {
        return DB::table('packing_jobs')->where('preparation_key', $this->run()->preparation_uuid)->sole();
    }

    public function packingBaseline(): array
    {
        $run = $this->run();
        $job = $this->packingJob();
        $records = $this->inventoryFacts($run) + [
            'entrega' => $run->getRawOriginal(),
            'tarea' => $run->task->getRawOriginal(),
            'pasos' => $run->task->steps()->get()->map->getRawOriginal()->all(),
            'recibos_picking' => $run->task->events()->orderBy('id')->get()->map->getRawOriginal()->all(),
            'plan_packing' => [$job->id, $job->preparation_key, $job->client_id, $job->warehouse_id, $job->lines],
        ];

        return array_map(fn (array $facts): string => hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR)), $records);
    }

    public function auditMulti(string $expected, bool $consumerStarted): array
    {
        $run = $this->run();
        $task = $run->task;
        $jobs = DB::table('packing_jobs')->where('client_id', $task->client_id);
        $confirmations = $task->events()->where('action', 'confirm_step')->orderBy('id')->get();
        if (! $this->multi || ! hash_equals($expected, $this->inventorySnapshot($run)) || $run->cancelled_at !== null
            || DB::table('guided_picking_shortages')->where('order_id', $run->merchandise_request_id)->exists()
            || GoodsDispatch::query()->where('client_id', $task->client_id)->exists()) {
            throw new RuntimeException('Cambió el inventario, las reservas o el circuito de picking sucesivo.');
        }
        if (! $consumerStarted) {
            if ($jobs->exists() || $confirmations->isNotEmpty() || $task->status !== OperationalTask::PENDING
                || $task->hasActiveAssignment() || $run->handed_off_at !== null) {
                throw new RuntimeException('La preparación sucesiva cambió antes de abrir el consumidor.');
            }

            return ['pickingMultiConfirmedSteps' => 0];
        }

        $operator = $this->actor('almacen');
        $issued = $task->events()->where('action', 'start_step')->orderBy('id')->get();
        $close = $task->events()->where('action', 'close')->sole();
        $job = $jobs->sole();
        $expectedPacking = [];
        $lines = $run->lines()->with('step')->orderBy('operational_task_step_id')->get();
        if ($lines->count() !== 2 || $issued->count() !== 2 || $confirmations->count() !== 2) {
            throw new RuntimeException('Se requieren exactamente dos instrucciones y dos comprobantes.');
        }
        foreach ($lines as $index => $line) {
            $event = $confirmations[$index];
            $issue = $issued[$index];
            $expectedPacking[$line->merchandise_request_line_id] = $line->planned_units;
            if ($line->picked_units !== $line->planned_units || $line->step->status !== OperationalTaskStep::CONFIRMED
                || (int) $line->step->evidence_id !== $line->id || $issue->id >= $event->id
                || (int) $issue->operational_task_step_id !== $line->step->id || (int) $event->operational_task_step_id !== $line->step->id
                || $event->actor_id !== $operator->id || $issue->actor_id !== $operator->id
                || (int) ($event->result['confirmation']['picking_line_id'] ?? 0) !== $line->id
                || ($event->result['confirmation']['quantity_units'] ?? null) !== $line->planned_units
                || ($event->result['confirmation']['pending_units'] ?? null) !== 0
                || DB::table('audit_logs')->where('event', 'operational_task_confirm_step')->where('correlation_id', $event->correlation_id)->count() !== 1) {
                throw new RuntimeException('No concilia la instrucción o el comprobante de una línea de picking.');
            }
        }
        $packing = array_column(json_decode($job->lines, true, flags: JSON_THROW_ON_ERROR), 'quantity', 'line_id');
        ksort($expectedPacking);
        ksort($packing);
        if ($task->status !== OperationalTask::CLOSED || $task->hasActiveAssignment() || $run->handed_off_at === null
            || $confirmations[0]->id >= $issued[1]->id || $confirmations[1]->id >= $close->id
            || $close->actor_id !== $operator->id || ($run->handoff['operation_key'] ?? null) !== $close->operation_key
            || ($run->handoff['pending'] ?? null) !== [] || $job->preparation_key !== $run->preparation_uuid
            || (int) $job->merchandise_request_id !== $run->merchandise_request_id || (int) $job->warehouse_id !== $task->warehouse_id
            || $job->state !== 'pending' || $job->goods_dispatch_id !== null || $packing !== $expectedPacking) {
            throw new RuntimeException('La única entrega a packing no concilia con el cierre del picking sucesivo.');
        }

        return [
            'pickingMultiConfirmedSteps' => 2, 'pickingMultiReservedUnits' => array_sum($expectedPacking),
            'pickingMultiPackingJobs' => 1, 'pickingMultiMovements' => 0, 'pickingMultiDispatches' => 0,
        ];
    }

    public function auditShortage(string $expected, bool $consumerStarted): array
    {
        $run = $this->run();
        $task = $run->task;
        $line = $run->lines()->sole();
        $shortages = DB::table('guided_picking_shortages')->where('order_id', $run->merchandise_request_id);
        if (! $this->shortage || ! hash_equals($expected, $this->inventorySnapshot($run))
            || DB::table('packing_jobs')->where('client_id', $task->client_id)->exists()
            || GoodsDispatch::query()->where('client_id', $task->client_id)->exists()
            || $run->handoff !== null || $run->handed_off_at !== null
            || $run->cancelled_at !== null || $task->events()->where('action', 'close')->exists()) {
            throw new RuntimeException('El faltante sintético alteró el perímetro de preparación, reserva, inventario o salida.');
        }

        if (! $consumerStarted) {
            if ($shortages->exists() || $task->events()->whereIn('action', ['acquire', 'start', 'start_step', 'confirm_step'])->exists()) {
                throw new RuntimeException('Se encontró una escritura de picking antes de abrir el consumidor.');
            }

            return $this->audit() + ['pickingShortageReceipts' => 0];
        }

        $operator = $this->actor('almacen');
        $step = $task->steps()->sole();
        $event = $task->events()->where('action', 'confirm_step')->sole();
        $shortage = $shortages->sole();
        $confirmation = $event->result['confirmation'];
        $missing = self::UNITS - self::SHORTAGE_PICKED;
        $context = app(MobilePickingExecution::class)->show($operator, (string) $run->id, 'fixture-audit');
        $audits = DB::table('audit_logs')->where('event', 'operational_task_confirm_step')
            ->where('correlation_id', $event->operation_key)->where('user_id', $operator->id)->count();

        if ($context['phase'] !== 'review_required' || $task->status !== OperationalTask::IN_PROGRESS
            || $line->planned_units !== self::UNITS || $line->picked_units !== self::SHORTAGE_PICKED
            || $step->status !== OperationalTaskStep::CONFIRMED || (int) $step->evidence_id !== $line->id
            || (int) $event->operational_task_step_id !== $step->id || (int) $event->actor_id !== $operator->id
            || ($event->result['mobile_picking_shortage'] ?? false) !== true || $event->result['version'] !== $task->version
            || $event->correlation_id !== $event->operation_key || $audits !== 1
            || ($confirmation['picking_line_id'] ?? null) !== $line->id || ($confirmation['quantity_units'] ?? null) !== self::SHORTAGE_PICKED
            || ($confirmation['pending_units'] ?? null) !== $missing || (int) $shortage->guided_picking_line_id !== $line->id
            || $shortage->reference !== 'PICK-SHORT-'.$line->id || (int) $shortage->missing_units !== $missing
            || $shortage->reason !== self::SHORTAGE_REASON || (int) $shortage->confirmed_by !== $operator->id
            || (int) $shortage->client_id !== $task->client_id || (int) $shortage->warehouse_id !== $task->warehouse_id
            || (int) $shortage->stock_pallet_id !== $line->stock_pallet_id || (int) $shortage->location_id !== $line->plan['location_id']
            || (int) $shortage->item_id !== $line->plan['item_id'] || (int) $shortage->order_line_id !== $line->merchandise_request_line_id
            || (int) $shortage->released_units !== 0 || $shortage->reconciled_at !== null) {
            throw new RuntimeException('No concilian el comprobante, el paso en revisión y el faltante PICK-SHORT.');
        }

        return [
            'pickingShortageReceipts' => 1, 'pickingShortageRows' => 1, 'pickingShortageReview' => true,
            'pickingShortagePickedUnits' => self::SHORTAGE_PICKED, 'pickingShortageMissingUnits' => $missing,
            'pickingShortageReservedUnits' => self::UNITS, 'pickingShortageStockMoves' => 0,
            'pickingShortagePackingJobs' => 0, 'pickingShortageDispatches' => 0,
        ];
    }

    public function reportShortage(): object
    {
        if (! $this->shortage) {
            throw new RuntimeException('La preparación no pertenece a una cohorte de faltante.');
        }
        $run = $this->run();
        $task = $run->task;
        $line = $run->lines()->sole();
        $actor = $this->actor('almacen');
        $commands = app(TaskCommands::class);
        $family = 'fixture-family';
        $assignment = (string) Str::uuid();
        $commands->acquire($actor, $task->id, ['version' => $task->version, 'operation_key' => $assignment], $family);
        foreach (['start', 'start_step', 'confirm_step'] as $action) {
            $commands->execute($actor, $task->id, [
                'action' => $action, 'version' => $task->fresh()->version, 'operation_key' => (string) Str::uuid(),
                'assignment_id' => $assignment, 'step_id' => $line->operational_task_step_id,
            ] + ($action === 'confirm_step' ? ['observations' => [
                'quantity_units' => self::SHORTAGE_PICKED, 'article' => $line->plan['sku'], 'location' => $line->plan['location'],
                'lot' => $line->plan['lot'], 'shortage' => self::SHORTAGE_REASON,
            ]] : []), $family, guidedPickingConfirmation: $action === 'confirm_step');
        }

        return DB::table('guided_picking_shortages')->where('order_id', $run->merchandise_request_id)->sole();
    }

    public function reviewSnapshot(string $state): string
    {
        $run = $this->run();
        $task = $run->task;
        $shortage = DB::table('guided_picking_shortages')->where('order_id', $run->merchandise_request_id)->sole();
        $confirmation = $task->events()->where('action', 'confirm_step')->sole();
        $cursor = DB::table('inventory_shortage_cursors')->where('reference', $shortage->reference)->first();
        $count = $cursor?->stock_inventory_session_id === null ? null : StockInventorySession::query()->findOrFail($cursor->stock_inventory_session_id);
        $review = app(PickingShortageCounts::class);
        $clientId = $task->client_id;
        $audit = DB::table('audit_logs')->where('client_id', $clientId)->orderBy('id')->get()->all();

        if (! $this->shortage || $review->reviewState($shortage) !== $state || (int) $shortage->missing_units !== self::UNITS - self::SHORTAGE_PICKED
            || $run->lines()->sole()->picked_units !== self::SHORTAGE_PICKED || $task->status !== OperationalTask::IN_PROGRESS
            || $run->handoff !== null || $run->handed_off_at !== null || $run->cancelled_at !== null
            || $confirmation->result['confirmation']['quantity_units'] !== self::SHORTAGE_PICKED
            || DB::table('packing_jobs')->where('client_id', $clientId)->exists()
            || GoodsDispatch::query()->where('client_id', $clientId)->exists()
            || ($state === 'reconciled' && ($cursor?->result !== 'reconciled' || $count?->status !== StockInventorySession::STATUS_COMPLETED))) {
            throw new RuntimeException('El expediente de lectura de faltante no conserva su estado sintético acreditado.');
        }

        return hash('sha256', json_encode([
            'ledger' => $this->inventorySnapshot($run), 'run' => $run->getRawOriginal(),
            'lines' => $run->lines()->orderBy('id')->get()->map->getRawOriginal()->all(),
            'task' => $task->getRawOriginal(), 'events' => $task->events()->orderBy('id')->get()->map->getRawOriginal()->all(),
            'steps' => $task->steps()->orderBy('id')->get()->map->getRawOriginal()->all(),
            'shortage' => $shortage, 'cursor' => $cursor, 'count' => $count?->getRawOriginal(),
            'readings' => $count?->countLines()->orderBy('id')->with('readings')->get()->toArray(),
            'schedules' => StockInventorySchedule::query()->where('scope->client_id', (int) $clientId)
                ->orderBy('id')->get()->map->getRawOriginal()->all(),
            'audit' => $audit,
        ], JSON_THROW_ON_ERROR));
    }

    private function inventorySnapshot(GuidedPickingRun $run): string
    {
        return hash('sha256', json_encode($this->inventoryFacts($run), JSON_THROW_ON_ERROR));
    }

    public function cohortInventorySnapshot(): string
    {
        return $this->inventorySnapshot($this->run());
    }

    private function inventoryFacts(GuidedPickingRun $run): array
    {
        $order = $run->order;
        $holds = StockReservation::query()->where('merchandise_request_id', $order->id)->orderBy('id')->get();
        $stock = StockPallet::query()->where('client_id', $order->client_id);
        $movements = InventoryMovement::query()->where('client_id', $order->client_id);

        return [
            'order' => $order->getRawOriginal(),
            'orderLines' => $order->lines()->orderBy('id')->get()->map->getRawOriginal()->all(),
            'holds' => $holds->map->getRawOriginal()->all(),
            'holdEvents' => $holds->map(fn (StockReservation $hold) => $hold->events()->orderBy('id')->get()->map->getRawOriginal()->all())->all(),
            'stock' => $stock->orderBy('id')->get()->map->getRawOriginal()->all(),
            'movements' => $movements->orderBy('id')->get()->map->getRawOriginal()->all(),
        ];
    }

    public function close(): array
    {
        $run = $this->run();
        $client = $run->order->client;
        $retired = OperationalTaskScope::query()->where('client_id', $client->id)
            ->where('warehouse_id', $run->task->warehouse_id)->where('enabled', true)->update(['enabled' => false]);

        if ($this->multi) {
            $client->update(['active' => false]);

            return ['pickingMultiScopesRetired' => $retired, 'pickingMultiArchived' => true];
        }
        if ($this->shortage) {
            $client->update(['active' => false]);
            if ($retired !== 3) {
                throw new RuntimeException('La cohorte de faltante queda aislada para conciliar su ámbito.');
            }

            return ['pickingShortageScopesRetired' => $retired, 'pickingShortageArchived' => true];
        }

        if ($this->execute) {
            $client->update(['active' => false]);
            if ($retired !== 3 || $run->task->status !== OperationalTask::CLOSED || $run->handed_off_at === null) {
                throw new RuntimeException('La preparación sintética queda aislada para revisión de su resultado físico.');
            }

            return ['pickingExecutionScopesRetired' => $retired, 'pickingExecutionArchived' => true];
        }

        try {
            DB::transaction(function () use ($run): void {
                $task = OperationalTask::query()->lockForUpdate()->findOrFail($run->operational_task_id);
                if ($task->status !== OperationalTask::PENDING || $task->hasActiveAssignment()
                    || $run->lines()->whereNotNull('picked_units')->exists()) {
                    throw new RuntimeException('La preparación requiere conciliación antes de cerrar.');
                }
                $admin = $this->actor('administracion');
                $run->update(['cancelled_at' => now(), 'reviewed_by' => $admin->id, 'review_note' => 'Cierre del fixture de picking.']);
                $task->forgetAssignment();
                $task->update([
                    'status' => OperationalTask::CLOSED, 'closed_by' => $admin->id, 'closed_at' => now(),
                    'version' => $task->version + 1,
                ]);
                app(MerchandiseRequestCancellationService::class)->cancel($run->order, $admin);
            }, 3);
        } finally {
            $client->update(['active' => false]);
        }

        return ['pickingScopesRetired' => $retired, 'pickingPlanClosed' => true, 'pickingOrderCancelled' => true];
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }

    public function run(): GuidedPickingRun
    {
        return GuidedPickingRun::query()->whereHas('order', fn ($query) => $query->where('notes', $this->prefix)
            ->whereHas('client', fn ($client) => $client->where('code', $this->prefix)))->sole();
    }
}
