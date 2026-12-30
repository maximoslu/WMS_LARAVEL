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
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\Mobile\MobilePickingExecution;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\StockReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobilePickingLabFixture
{
    private const UNITS = 9;

    private const SHORTAGE_PICKED = 6;

    private const SHORTAGE_REASON = 'Solo seis unidades encontradas';

    private readonly string $prefix;

    public function __construct(string $cohort, private readonly bool $execute = false, private readonly bool $shortage = false)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1 || ($execute && $shortage)) {
            throw new RuntimeException('Cohorte sintética de picking inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.match (true) {
            $shortage => '-PICK-SHORT',
            $execute => '-PICK-EXEC',
            default => '-PICK',
        };
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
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
            $operator = $this->actor('almacen');
            foreach ([$admin, $operator, $this->actor('almacen2')] as $actor) {
                OperationalTaskScope::query()->create([
                    'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
                ]);
            }
            $item = Item::query()->create([
                'client_id' => $client->id, 'sku' => $this->prefix, 'description' => 'SKU sintético de picking',
                'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
                'active' => true, 'status' => Item::STATUS_ACTIVE, 'default_location_id' => $location->id,
            ]);
            $receipt = GoodsReceipt::query()->create([
                'receipt_number' => $this->prefix.'-ENT', 'client_id' => $client->id, 'created_by' => $admin->id,
                'status' => GoodsReceipt::STATUS_DRAFT, 'received_at' => today()->toDateString(), 'notify_on_confirmation' => false,
            ]);
            $receipt->lines()->create([
                'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'location_id' => $location->id,
                'lot' => $this->prefix, 'quantity_units' => self::UNITS, 'units_per_pallet' => 0,
            ]);
            app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
            $batch = StockPallet::query()->where('goods_receipt_id', $receipt->id)->where('item_id', $item->id)->sole();
            $order = MerchandiseRequest::query()->create([
                'client_id' => $client->id, 'requested_by' => $admin->id, 'status' => MerchandiseRequest::STATUS_PENDING,
                'requested_date' => today()->toDateString(), 'notes' => $this->prefix, 'camion_propio' => false,
            ]);
            $line = $order->lines()->create([
                'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'line_type' => 'unit',
                'units_per_pallet' => 0, 'requested_units' => self::UNITS, 'requested_pallets' => 0, 'requested_peaks' => 0,
            ]);
            app(StockReservations::class)->revise($order, $line->id, $batch->id, self::UNITS, (string) Str::uuid(), $admin);
            $run = app(GuidedPicking::class)->create($admin, $order->id, $warehouse->id, $operator->id, (string) Str::uuid());
            if ($this->execute || $this->shortage) {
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
                'pickingShortageAuditSha256' => $this->shortageSnapshot($run),
            ] : []);
        }, 3);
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

    public function auditShortage(string $expected, bool $consumerStarted): array
    {
        $run = $this->run();
        $task = $run->task;
        $line = $run->lines()->sole();
        $shortages = DB::table('guided_picking_shortages')->where('order_id', $run->merchandise_request_id);
        if (! $this->shortage || ! hash_equals($expected, $this->shortageSnapshot($run))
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

    private function shortageSnapshot(GuidedPickingRun $run): string
    {
        $order = $run->order;
        $holds = StockReservation::query()->where('merchandise_request_id', $order->id)->orderBy('id')->get();
        $stock = StockPallet::query()->where('client_id', $order->client_id);
        $movements = InventoryMovement::query()->where('client_id', $order->client_id);

        return hash('sha256', json_encode([
            'order' => $order->getRawOriginal(),
            'orderLines' => $order->lines()->orderBy('id')->get()->map->getRawOriginal()->all(),
            'holds' => $holds->map->getRawOriginal()->all(),
            'holdEvents' => $holds->map(fn (StockReservation $hold) => $hold->events()->orderBy('id')->get()->map->getRawOriginal()->all())->all(),
            'stock' => $stock->orderBy('id')->get()->map->getRawOriginal()->all(),
            'movements' => $movements->orderBy('id')->get()->map->getRawOriginal()->all(),
        ], JSON_THROW_ON_ERROR));
    }

    public function close(): array
    {
        $run = $this->run();
        $client = $run->order->client;
        $retired = OperationalTaskScope::query()->where('client_id', $client->id)
            ->where('warehouse_id', $run->task->warehouse_id)->where('enabled', true)->update(['enabled' => false]);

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

    private function run(): GuidedPickingRun
    {
        return GuidedPickingRun::query()->whereHas('order', fn ($query) => $query->where('notes', $this->prefix)
            ->whereHas('client', fn ($client) => $client->where('code', $this->prefix)))->sole();
    }
}
