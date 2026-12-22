<?php

namespace App\Services\WarehouseVisual;

use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\OperationalTaskStep;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class VisualActivity
{
    private const HEAT_LIMIT = 5000;

    private const REPLAY_LIMIT = 300;

    public function __construct(private readonly VisualAccess $access, private readonly TaskAccess $tasks) {}

    public function data(User $actor, Warehouse $warehouse, array $filters): array
    {
        $zone = config('app.timezone');
        $until = CarbonImmutable::parse($filters['until'] ?? 'today', $zone)->startOfDay();
        $from = CarbonImmutable::parse($filters['from'] ?? $until->subDays(6)->toDateString(), $zone)->startOfDay();
        abort_if($from > $until || $from->diffInDays($until) > 30, 422, 'El período debe abarcar entre 1 y 31 días.');
        $end = $until->addDay();
        $ids = Location::query()->where('warehouse_id', $warehouse->id)->pluck('id')->map(fn ($id) => (int) $id);
        $local = $ids->flip();
        $metric = $filters['metric'] ?? 'events';

        $movements = InventoryMovement::query()
            ->whereIn('client_id', $this->access->clients($actor, $warehouse)->select('id'))
            ->where('source', '<>', 'backfill')
            ->where('effective_at', '>=', $from)->where('effective_at', '<', $end)
            ->where(function (Builder $query) use ($ids): void {
                $query->whereIntegerInRaw('location_id', $ids->all())
                    ->orWhereIntegerInRaw('from_location_id', $ids->all())->orWhereIntegerInRaw('to_location_id', $ids->all());
            })
            ->when(! empty($filters['abc']), fn (Builder $query) => $query->whereIn('item_id', Item::query()->where('inventory_abc', $filters['abc'])->select('id')))
            ->orderByDesc('effective_at')->orderByDesc('id')
            ->limit(self::HEAT_LIMIT + 1)
            ->get(['id', 'location_id', 'from_location_id', 'to_location_id', 'effective_at', 'movement_type', 'sku', 'units_delta']);

        $heat = [];
        foreach ($movements->take(self::HEAT_LIMIT) as $movement) {
            $value = $metric === 'units' ? abs((int) $movement->units_delta) : 1;
            foreach (array_unique([$movement->location_id, $movement->from_location_id, $movement->to_location_id]) as $id) {
                if ($id !== null && $local->has((int) $id)) {
                    $heat[$id] = ($heat[$id] ?? 0) + $value;
                }
            }
        }

        $taskEvidence = OperationalTaskStep::query()->from('operational_task_steps as step')
            ->join('inventory_movements as move', 'move.id', '=', 'step.evidence_id')
            ->join('operational_tasks as task', 'task.id', '=', 'step.operational_task_id')
            ->where('step.evidence_type', 'inventory_movement')->where('step.status', OperationalTaskStep::CONFIRMED)
            ->whereColumn('move.client_id', 'task.client_id')
            ->whereIn('task.id', $this->tasks->visible($actor)->where('warehouse_id', $warehouse->id)->select('id'))
            ->where('step.confirmed_at', '>=', $from)->where('step.confirmed_at', '<', $end)
            ->select(['step.operational_task_id', 'step.confirmed_at', 'move.to_location_id', 'move.location_id', 'move.from_location_id'])
            ->selectRaw('row_number() over (partition by step.operational_task_id order by step.confirmed_at desc, step.id desc) as evidence_rank');
        $tasks = OperationalTaskStep::query()->fromSub($taskEvidence, 'known_task_locations')
            ->where('evidence_rank', 1)->orderByDesc('confirmed_at')->orderByDesc('operational_task_id')->limit(20)->get()
            ->map(function (OperationalTaskStep $step) use ($local): array {
                $location = $step->to_location_id ?? $step->location_id ?? $step->from_location_id;

                return ['task' => $step->operational_task_id, 'at' => $step->confirmed_at->toIso8601String(),
                    'location' => $location !== null && $local->has((int) $location) ? (int) $location : null];
            })->values();

        return [
            'from' => $from->toDateString(),
            'until' => $until->toDateString(),
            'timezone' => $zone,
            'metric' => $metric,
            'heat' => (object) $heat,
            'heat_limited' => $movements->count() > self::HEAT_LIMIT,
            'replay_limited' => $movements->count() > self::REPLAY_LIMIT,
            'events' => $movements->take(self::REPLAY_LIMIT)->reverse()->values()->map(fn (InventoryMovement $move) => [
                'id' => $move->id,
                'type' => $move->movement_type,
                'at' => $move->effective_at->toIso8601String(),
                'units' => (int) $move->units_delta,
                'sku' => $move->sku,
                'from' => $local->has((int) $move->from_location_id) ? (int) $move->from_location_id : null,
                'to' => $local->has((int) $move->to_location_id) ? (int) $move->to_location_id : null,
                'location' => $local->has((int) $move->location_id) ? (int) $move->location_id : null,
            ]),
            'tasks' => $tasks,
        ];
    }
}
