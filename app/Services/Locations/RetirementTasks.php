<?php

namespace App\Services\Locations;

use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\OperationalTask;
use App\Models\User;
use App\Services\Stock\StockAvailability;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RetirementTasks
{
    private const REASON = 'Ubicación retirada. La mercancía permanece en SIN UBICAR de la misma nave. Comprueba su nueva ubicación antes de preparar.';

    public function __construct(private readonly StockAvailability $availability) {}

    public function inspect(?int $warehouseId, array $locations, array $batches): array
    {
        $guidedLines = DB::table('guided_picking_lines')->whereIn('stock_pallet_id', $batches)->orderBy('id')->lockForUpdate()->get();
        $guided = GuidedPickingRun::query()->whereKey($guidedLines->pluck('guided_picking_id')->unique())
            ->whereIn('operational_task_id', OperationalTask::query()->where('warehouse_id', $warehouseId)->select('id'))
            ->whereNull('cancelled_at')->orderBy('id')->lockForUpdate()->get();
        $dispatchIds = DB::table('goods_dispatches')->whereIn('status', [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING])
            ->whereIn('id', DB::table('goods_dispatch_lines')->where(fn (Builder $lines) => $lines
                ->whereIn('stock_pallet_id', $batches)->orWhereIn('id', DB::table('goods_dispatch_line_allocations')
                ->whereIn('stock_pallet_id', $batches)->select('goods_dispatch_line_id')))->select('goods_dispatch_id'))
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $putawayIds = DB::table('stock_putaways')->where(fn (Builder $putaways) => $putaways
            ->whereIn('origin_location_id', $locations)->orWhereIn('held_location_id', $locations)
            ->orWhereIn('preferred_location_id', $locations)->orWhereIn('replenishment_destination_id', $locations))
            ->orderBy('operational_task_id')->lockForUpdate()->pluck('operational_task_id');
        $tasks = OperationalTask::query()->where('warehouse_id', $warehouseId)->where('status', '<>', OperationalTask::CLOSED)
            ->where(fn ($query) => $query->whereIn('id', $guided->pluck('operational_task_id'))->orWhereIn('id', $putawayIds)
                ->orWhere(fn ($dispatch) => $dispatch->where('source_type', 'dispatch')->whereIn('source_id', $dispatchIds)))
            ->orderBy('id')->lockForUpdate()->get();
        $inProgress = DB::table('operational_task_steps')->whereIn('operational_task_id', $tasks->modelKeys())
            ->where('kind', 'physical')->where('status', OperationalTask::IN_PROGRESS)
            ->orderBy('id')->lockForUpdate()->get();
        $openReplenishments = DB::table('picking_replenishments')->whereNull('closed_at')
            ->whereIn('rule_id', DB::table('picking_replenishment_rules')->where('warehouse_id', $warehouseId)->select('id'))
            ->where(fn (Builder $query) => $query->whereIn('stock_pallet_id', $batches)->orWhereIn('rule_id',
                DB::table('picking_replenishment_rules')->whereIn('reserve_location_id', $locations)
                    ->orWhereIn('picking_location_id', $locations)->select('id')))
            ->orderBy('id')->lockForUpdate()->get();

        $openGuided = $guided->whereIn('operational_task_id', $tasks->modelKeys());
        $pickedOpen = DB::table('guided_picking_lines')->whereIn('guided_picking_id', $openGuided->modelKeys())
            ->where('picked_units', '>', 0)->orderBy('id')->lockForUpdate()->pluck('guided_picking_id')->unique();
        $prepared = DB::table('stock_reservations')->where('remaining_units', '>', 0)
            ->whereIn('id', $guidedLines->whereIn('guided_picking_id', $guided->whereNotNull('handed_off_at')->modelKeys())
                ->where('picked_units', '>', 0)->pluck('stock_reservation_id')->filter())
            ->orderBy('id')->lockForUpdate()->pluck('id');

        $blockers = array_filter([
            'Colocaciones guiadas pendientes que requieren conciliar el destino' => $tasks->whereIn('id', $putawayIds)->count(),
            'Pasos físicos iniciados que requieren conciliación' => $inProgress->count(),
            'Preparaciones abiertas con extracción registrada' => $pickedOpen->count(),
            'Reservas con mercancía ya extraída para entrega' => $prepared->count(),
            'Salidas con carga física confirmada' => $this->availability->preparations(collect($batches), current: true)
                ->flatten(1)->pluck('dispatch_id')->unique()->count(),
            'Reposiciones iniciadas que requieren conciliación' => $openReplenishments->whereNotNull('started_at')->count(),
        ]);

        return [
            'count' => $tasks->count() + $openReplenishments->count(),
            'guided' => $openGuided,
            'tasks' => $tasks,
            'replenishments' => $openReplenishments,
            'blockers' => $blockers,
            'fingerprint' => [
                $tasks->map(fn (OperationalTask $task): array => [$task->id, $task->version, $task->status, $task->assignment_id])->all(),
                $guided->modelKeys(), $guidedLines, $openReplenishments, $dispatchIds,
            ],
        ];
    }

    public function apply(User $actor, array $plan): void
    {
        /** @var Collection<int, GuidedPickingRun> $guided */
        $guided = $plan['guided']->keyBy('operational_task_id');
        foreach ($plan['tasks'] as $task) {
            $previous = $task->status;
            $run = $guided->get($task->id);
            $task->forgetAssignment();
            if ($run !== null) {
                $run->update(['cancelled_at' => now(), 'reviewed_by' => $actor->id, 'review_note' => self::REASON]);
                $task->fill(['status' => OperationalTask::CLOSED, 'closed_by' => $actor->id, 'closed_at' => now()]);
            } else {
                $task->status = OperationalTask::INCIDENT;
            }
            $task->version++;
            $task->save();
            $key = (string) Str::uuid();
            $task->events()->create([
                'actor_id' => $actor->id, 'operation_key' => $key, 'fingerprint' => hash('sha256', $key),
                'action' => 'location_retirement', 'previous_status' => $previous, 'new_status' => $task->status,
                'previous_assignee_id' => $task->assignee_id, 'new_assignee_id' => $task->assignee_id,
                'reason' => self::REASON, 'correlation_id' => $key,
                'result' => ['task_id' => $task->id, 'version' => $task->version, 'status' => $task->status],
                'created_at' => now(),
            ]);
        }

        DB::table('picking_replenishments')->whereIn('id', $plan['replenishments']->pluck('id'))->update([
            'closed_at' => now(), 'closed_by' => $actor->id, 'cancellation_reason' => self::REASON, 'updated_at' => now(),
        ]);
    }
}
