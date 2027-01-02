<?php

namespace App\Services\Activity;

use App\Models\AuditLog;
use App\Models\DispatchManifest;
use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OperatorActivity
{
    public const CATEGORIES = [
        'receipt' => 'Entradas',
        'relocation' => 'Reubicaciones',
        'inventory' => 'Inventarios',
        'picking' => 'Preparación',
        'assignment' => 'Asignaciones',
        'scan' => 'Lecturas',
        'dispatch' => 'Cargas y expediciones',
        'adjustment' => 'Regularizaciones',
        'incident' => 'Incidencias y excepciones',
        'management' => 'Gestión de cuentas',
    ];

    private const AUDIT_EVENTS = [
        'receipt' => ['goods_receipt_created', 'goods_receipt_updated', 'goods_receipt_confirmed', 'inbound_notice_receipt_linked'],
        'inventory' => ['stock_inventory_started', 'stock_inventory_location_checked', 'stock_inventory_location_rechecked', 'stock_inventory_completed', 'stock_count_started', 'stock_count_completed'],
        'scan' => ['operational_task_confirm_step', 'dispatch_manifest_unit_scanned', 'stock_count_read'],
        'dispatch' => ['goods_dispatch_loading_confirmed', 'goods_dispatch_status_changed', 'dispatch_manifest_signed', 'dispatch_manifest_delivered'],
        'assignment' => ['operational_task_assign', 'operational_task_reassign', 'operational_task_acquire', 'stock_reserved', 'stock_released', 'dispatch_manifest_assigned', 'dispatch_manifest_carrier_assigned', 'picking_replenishment_assigned'],
        'incident' => ['operational_task_incident', 'stock_inventory_difference_reported', 'stock_count_stale', 'receipt_damage_recorded', 'goods_receipt_cancelled', 'goods_dispatch_corrected_after_sent', 'goods_dispatch_stock_repaired', 'stock_rotation_overridden', 'putaway_redirected'],
    ];

    public function query(array $filters = [], ?int $clientScope = null): Builder
    {
        $audit = $this->auditRows();
        $movement = $this->movementRows();

        if (isset($filters['date_from'], $filters['date_to'])) {
            $from = Carbon::parse($filters['date_from'], 'Europe/Madrid')->utc();
            $until = Carbon::parse($filters['date_to'], 'Europe/Madrid')->addDay()->utc();
            $audit->where('log.occurred_at', '>=', $from)->where('log.occurred_at', '<', $until);
            $movement->where('move.recorded_at', '>=', $from)->where('move.recorded_at', '<', $until);
        }

        return DB::query()->fromSub($audit->unionAll($movement), 'activity')
            ->when($clientScope !== null, fn (Builder $query) => $query->where('client_id', $clientScope))
            ->when(isset($filters['worker_id']), fn (Builder $query) => $query->where(fn (Builder $worker) => $worker
                ->where('actor_id', (int) $filters['worker_id'])->orWhere('managed_user_id', (int) $filters['worker_id'])))
            ->when(isset($filters['client_id']), fn (Builder $query) => $query->where('client_id', (int) $filters['client_id']))
            ->when(isset($filters['category']), fn (Builder $query) => $query->where('category', $filters['category']))
            ->when(isset($filters['warehouse_id']), fn (Builder $query) => $query->where(function (Builder $site) use ($filters): void {
                $id = (int) $filters['warehouse_id'];
                $site->where('warehouse_id', $id)->orWhere('origin_warehouse_id', $id)
                    ->orWhereExists(fn (Builder $audit) => $audit->selectRaw('1')->from('audit_logs as context_log')
                        ->where('activity.record_source', 'audit')->whereColumn('context_log.id', 'activity.id')
                        ->whereJsonContains('context_log.metadata->warehouse_ids', $id))
                    ->orWhereExists(fn (Builder $move) => $move->selectRaw('1')->from('inventory_movements as evidence')
                        ->whereColumn('evidence.correlation_id', 'activity.correlation_id')
                        ->whereColumn('evidence.client_id', 'activity.client_id')
                        ->where(fn (Builder $warehouse) => $warehouse->where('evidence.warehouse_id', $id)
                            ->orWhere('evidence.from_warehouse_id', $id)->orWhere('evidence.to_warehouse_id', $id)));
            }))
            ->when(filled($filters['reference'] ?? null), function (Builder $query) use ($filters): void {
                $term = '%'.$filters['reference'].'%';
                $query->where(fn (Builder $reference) => $reference->where('reference', 'like', $term)->orWhere('document', 'like', $term)
                    ->orWhere('order_code', 'like', $term)->orWhereExists(fn (Builder $move) => $move->selectRaw('1')->from('inventory_movements as evidence')
                    ->whereColumn('evidence.correlation_id', 'activity.correlation_id')
                    ->whereColumn('evidence.client_id', 'activity.client_id')
                    ->where('evidence.sku', 'like', $term)));
            })
            ->when(filled($filters['document'] ?? null), function (Builder $query) use ($filters): void {
                $term = '%'.$filters['document'].'%';
                $query->where(fn (Builder $document) => $document->where('document', 'like', $term)->orWhere('order_code', 'like', $term));
            });
    }

    public function summary(Builder $activity): Collection
    {
        return (clone $activity)->whereNotNull('actor_id')->whereNotIn('category', ['assignment', 'management'])
            ->select('actor_id')->selectRaw('MAX(actor_name) as actor_name')
            ->selectRaw("COUNT(DISTINCT CASE WHEN category = 'receipt' AND event_code IN ('goods_receipt_created', 'goods_receipt_updated', 'goods_receipt_confirmed') THEN entity_id END) as receipts")
            ->selectRaw("COALESCE(SUM(CASE WHEN category = 'relocation' THEN pallets ELSE 0 END), 0) as pallets")
            ->selectRaw("COUNT(DISTINCT CASE WHEN category = 'picking' THEN line_id END) as picked_lines")
            ->selectRaw("COUNT(DISTINCT CASE WHEN category IN ('picking', 'dispatch') THEN order_id END) as orders")
            ->selectRaw("COUNT(DISTINCT CASE WHEN event_code IN ('stock_inventory_location_checked', 'stock_inventory_location_rechecked', 'stock_inventory_difference_reported', 'stock_inventory_completed', 'stock_count_read', 'stock_count_completed') THEN entity_id END) as inventories")
            ->selectRaw("SUM(CASE WHEN category = 'incident' THEN 1 ELSE 0 END) as incidents")
            ->groupBy('actor_id')->orderBy('actor_id')->get();
    }

    public function detail(object $activity): array
    {
        if ($activity->record_source === 'movement') {
            $record = InventoryMovement::query()->findOrFail($activity->id);

            return [
                'Antes' => $this->movementState($record, 'before'),
                'Después' => $this->movementState($record, 'after'),
                'Datos operativos' => array_filter([
                    'Unidades movidas' => $activity->units,
                    'Palés completos movidos' => $activity->pallets,
                    'Referencia' => $record->sku,
                    'Lote' => $record->lot,
                    'Partida' => $record->stock_pallet_id,
                    'Ubicación de origen' => $record->from_location_id,
                    'Ubicación de destino' => $record->to_location_id,
                ], fn ($value) => $value !== null),
            ];
        }

        $log = AuditLog::query()->findOrFail($activity->id);
        $fields = [
            'Estado' => 'status', 'Cantidad' => 'quantity_units', 'Unidades físicas' => 'physical_units',
            'Líneas registradas' => 'line_count', 'Observación de ubicación' => 'confirmation.observations.location',
            'Ubicación' => 'location_id', 'Nave' => 'warehouse_id', 'Lote' => 'lot',
            'Partida' => 'stock_pallet_id', 'Matrícula logística' => 'logistic_unit_code',
            'Matrícula del vehículo' => 'vehicle_plate', 'Documento' => 'receipt_number',
            'Activo' => 'active', 'Unidades preparadas' => 'confirmation.quantity_units',
        ];
        $display = fn (?array $values): array => collect($fields)
            ->map(fn (string $path) => Arr::get($values ?? [], $path))
            ->filter(fn ($value) => is_scalar($value))->all();
        $details = [
            'Antes' => $display($log->old_values),
            'Después' => $display($log->new_values),
            'Datos operativos' => $display($log->metadata),
        ];
        $details['Movimientos acreditados'] = InventoryMovement::query()
            ->where('correlation_id', $log->correlation_id)->where('client_id', $log->client_id)
            ->orderBy('id')->limit(50)
            ->get(['sku', 'lot', 'stock_pallet_id', 'units_before', 'units_delta', 'units_after'])
            ->map(fn (InventoryMovement $move): string => collect([
                $move->sku, $move->lot, $move->stock_pallet_id === null ? null : 'Partida #'.$move->stock_pallet_id,
                $move->units_before.' → '.$move->units_after.' uds.',
            ])->filter()->implode(' · '))->all();

        return $details;
    }

    private function auditRows(): Builder
    {
        $query = DB::table('audit_logs as log')
            ->leftJoin('goods_receipts as receipt', fn (JoinClause $join) => $join
                ->on('receipt.id', '=', 'log.auditable_id')->where('log.auditable_type', (new GoodsReceipt)->getMorphClass()))
            ->leftJoin('goods_dispatches as dispatch', fn (JoinClause $join) => $join
                ->on('dispatch.id', '=', 'log.auditable_id')->where('log.auditable_type', (new GoodsDispatch)->getMorphClass()))
            ->leftJoin('dispatch_manifests as manifest', fn (JoinClause $join) => $join
                ->on('manifest.id', '=', 'log.auditable_id')->where('log.auditable_type', (new DispatchManifest)->getMorphClass()))
            ->leftJoin('goods_dispatches as manifest_dispatch', fn (JoinClause $join) => $join
                ->on('manifest_dispatch.id', '=', 'log.subject_id')->where('log.subject_type', (new GoodsDispatch)->getMorphClass()))
            ->leftJoin('operational_tasks as task', fn (JoinClause $join) => $join
                ->on('task.id', '=', 'log.auditable_id')->where('log.auditable_type', (new OperationalTask)->getMorphClass()))
            ->leftJoin('operational_task_steps as step', fn (JoinClause $join) => $join
                ->on('step.id', '=', 'log.subject_id')->on('step.operational_task_id', '=', 'task.id'))
            ->leftJoin('goods_receipts as task_receipt', fn (JoinClause $join) => $join
                ->on('task_receipt.id', '=', 'task.source_id')->whereIn('task.source_type', ['receipt', 'putaway']))
            ->leftJoin('goods_dispatches as task_dispatch', fn (JoinClause $join) => $join
                ->on('task_dispatch.id', '=', 'task.source_id')->where('task.source_type', 'dispatch'))
            ->leftJoin('merchandise_requests as audit_order', fn (JoinClause $join) => $join
                ->on('audit_order.id', '=', 'log.auditable_id')->where('log.auditable_type', (new MerchandiseRequest)->getMorphClass()))
            ->leftJoin('merchandise_requests as order_ref', fn (JoinClause $join) => $join
                ->on('order_ref.id', '=', DB::raw("COALESCE(audit_order.id, dispatch.merchandise_request_id, manifest_dispatch.merchandise_request_id, task_dispatch.merchandise_request_id, CASE WHEN task.source_type = 'picking' THEN task.source_id END)")))
            ->where(fn (Builder $events) => $events->whereIn('log.event', array_merge(...array_values(self::AUDIT_EVENTS)))
                ->orWhere('log.module', 'warehouse_operators'));

        $wrap = fn (string $column): string => 'NULLIF('.$query->getGrammar()->wrap($column).", 'null')";
        $case = ["WHEN log.module = 'warehouse_operators' THEN 'management'",
            "WHEN log.event = 'operational_task_confirm_step' AND task.source_type = 'picking' AND step.kind = 'physical' THEN 'picking'"];
        $bindings = [];
        foreach (self::AUDIT_EVENTS as $category => $events) {
            $placeholders = implode(', ', array_fill(0, count($events), '?'));
            $case[] = "WHEN log.event IN ({$placeholders}) THEN '{$category}'";
            $bindings = [...$bindings, ...$events];
        }
        $category = 'CASE '.implode(' ', $case).' END';
        $warehouse = $wrap('log.metadata->warehouse_id');
        $sku = $wrap('log.metadata->sku');
        $units = $wrap('log.new_values->quantity_units');
        $physical = $wrap('log.new_values->physical_units');
        $confirmed = $wrap('log.new_values->confirmation->quantity_units');
        $reference = $wrap('log.new_values->receipt_number');
        $total = $wrap('log.metadata->quantity_units');
        $prefix = "CASE WHEN order_ref.status = 'draft' THEN 'BOR' ELSE 'SOL' END";
        $orderNumber = DB::getDriverName() === 'sqlite'
            ? "{$prefix} || '-' || printf('%06d', order_ref.id)"
            : "CONCAT({$prefix}, '-', LPAD(order_ref.id, GREATEST(6, CHAR_LENGTH(order_ref.id)), '0'))";

        return $query->selectRaw(
            "'audit' as record_source, log.id, log.occurred_at as happened_at, log.user_id as actor_id, log.user_name as actor_name, log.source as channel,
            CASE WHEN log.module = 'warehouse_operators' THEN log.auditable_id END as managed_user_id,
            log.client_id, COALESCE(task.warehouse_id, manifest.warehouse_id, {$warehouse}) as warehouse_id, null as origin_warehouse_id,
            {$category} as category, log.event as event_code, log.description, {$sku} as reference,
            COALESCE({$reference}, receipt.receipt_number, task_receipt.receipt_number, dispatch.dispatch_number, manifest_dispatch.dispatch_number, task_dispatch.dispatch_number) as document,
            CASE WHEN order_ref.id IS NOT NULL THEN {$orderNumber} END as order_code,
            order_ref.id as order_id, log.auditable_id as entity_id,
            CASE WHEN task.source_type = 'picking' THEN step.source_ref END as line_id,
            log.correlation_id, COALESCE({$units}, {$physical}, {$confirmed}, {$total}) as units, null as pallets",
            $bindings,
        );
    }

    private function movementRows(): Builder
    {
        $query = DB::table('inventory_movements as move')->whereIn('move.movement_type', [
            InventoryMovement::TRANSFER, InventoryMovement::MANUAL_ADJUSTMENT,
            InventoryMovement::CORRECTION, InventoryMovement::BLOCK, InventoryMovement::UNBLOCK,
        ]);
        $wrap = fn (string $column): string => 'NULLIF('.$query->getGrammar()->wrap($column).", 'null')";
        $units = $wrap('move.metadata->units_moved');
        $pallets = $wrap('move.metadata->pallets_moved');

        return $query->selectRaw(
            "'movement' as record_source, move.id, move.recorded_at as happened_at, move.user_id as actor_id, move.user_name as actor_name, move.source as channel,
            null as managed_user_id, move.client_id, COALESCE(move.to_warehouse_id, move.warehouse_id) as warehouse_id,
            move.from_warehouse_id as origin_warehouse_id,
            CASE WHEN move.movement_type = 'transfer' THEN 'relocation' ELSE 'adjustment' END as category,
            move.movement_type as event_code, move.description, move.sku as reference,
            null as document, null as order_code, null as order_id, move.stock_pallet_id as entity_id, null as line_id,
            move.correlation_id,
            CASE WHEN move.movement_type = 'transfer' THEN COALESCE({$units}, move.units_after) ELSE move.units_delta END as units,
            CASE WHEN move.movement_type = 'transfer' THEN COALESCE({$pallets}, move.full_pallets_after) END as pallets"
        );
    }

    private function movementState(InventoryMovement $record, string $suffix): array
    {
        return array_filter([
            'Unidades' => $record->{'units_'.$suffix},
            'Palés completos' => $record->{'full_pallets_'.$suffix},
            'Estado' => $record->metadata['status_'.$suffix] ?? null,
        ], fn ($value) => $value !== null);
    }
}
