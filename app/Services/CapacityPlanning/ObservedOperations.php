<?php

namespace App\Services\CapacityPlanning;

use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;

final class ObservedOperations
{
    public const MINIMUM_DAYS = 5;

    public function compare(Warehouse $warehouse, array $assumptions): array
    {
        $client = $assumptions['client_id'] ?? null;
        if ($client === null) {
            return ['state' => 'prospect', 'days' => 0, 'minimum_days' => self::MINIMUM_DAYS];
        }

        $lastDay = today()->startOfDay();
        $firstDay = $lastDay->copy()->subDays(30);
        $records = InventoryMovement::query()->from('inventory_movements as movement')
            ->where('movement.client_id', $client)->where('movement.warehouse_id', $warehouse->id)
            ->whereIn('movement.movement_type', [InventoryMovement::RECEIPT, InventoryMovement::DISPATCH])
            ->where('movement.source', '<>', 'backfill')->where('movement.reconstruction_confidence', 'exact')
            ->when($assumptions['item_id'] ?? null, fn (Builder $query, $item) => $query->where('movement.item_id', $item))
            ->where('movement.effective_at', '>=', $firstDay)->where('movement.effective_at', '<', $lastDay)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('inventory_movements as reversal')
                ->whereColumn('reversal.reversal_of_id', 'movement.id'))
            ->get(['movement.movement_type', 'movement.effective_at', 'movement.units_delta',
                'movement.full_pallets_delta', 'movement.warehouse_pallets_delta']);

        $byDay = $records->groupBy(fn (InventoryMovement $move) => $move->effective_at->toDateString());
        $sample = [];
        foreach ($byDay as $date => $day) {
            $inbound = $day->where('movement_type', InventoryMovement::RECEIPT);
            $outbound = $day->where('movement_type', InventoryMovement::DISPATCH);
            $amount = $assumptions['mode'] === 'units' ? 'units_delta' : 'full_pallets_delta';
            // A day with unquantified or mixed warehouse pallets is not used as a known zero.
            if ($inbound->isEmpty() || $outbound->isEmpty()
                || ($amount === 'full_pallets_delta' && $day->contains(fn (InventoryMovement $move) => (int) $move->full_pallets_delta === 0 || (float) $move->warehouse_pallets_delta !== (float) $move->full_pallets_delta))) {
                continue;
            }
            $sample[] = ['date' => $date, 'receipts' => (int) $inbound->sum($amount), 'shipments' => -(int) $outbound->sum($amount)];
        }

        $tasks = OperationalTask::query()->where('client_id', $client)->where('warehouse_id', $warehouse->id)
            ->whereNotNull('started_at')->whereBetween('closed_at', [$firstDay, $lastDay])
            ->latest('closed_at')->limit(250)->get(['started_at', 'closed_at'])
            ->map(fn (OperationalTask $task) => $task->started_at->diffInMinutes($task->closed_at, true));
        $enough = count($sample) >= self::MINIMUM_DAYS;

        return [
            'state' => $enough ? 'observed' : 'insufficient',
            'window' => [$firstDay->toDateString(), $lastDay->copy()->subDay()->toDateString()],
            'days' => count($sample),
            'minimum_days' => self::MINIMUM_DAYS,
            'samples' => $sample,
            'mae_receipts' => $enough ? round(collect($sample)->avg(fn ($day) => abs($day['receipts'] - $assumptions['receipts'])), 2) : null,
            'mae_shipments' => $enough ? round(collect($sample)->avg(fn ($day) => abs($day['shipments'] - $assumptions['shipments'])), 2) : null,
            'completed_tasks' => $tasks->count(),
            'median_elapsed_minutes' => $tasks->count() >= self::MINIMUM_DAYS ? round($tasks->median(), 1) : null,
        ];
    }
}
