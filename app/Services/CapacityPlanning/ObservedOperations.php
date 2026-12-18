<?php

namespace App\Services\CapacityPlanning;

use App\Models\DispatchManifestShipment;
use App\Models\InventoryMovement;
use App\Models\OperationalTask;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;

final class ObservedOperations
{
    public const MINIMUM_DAYS = 5;

    private const TIMEZONE = 'Europe/Madrid';

    public function compare(Warehouse $warehouse, array $assumptions): array
    {
        $client = $assumptions['client_id'] ?? null;
        if ($client === null) {
            return ['state' => 'prospect', 'days' => 0, 'minimum_days' => self::MINIMUM_DAYS];
        }

        $lastDay = today(self::TIMEZONE);
        $firstDay = $lastDay->copy()->subDays(30);
        $fromUtc = $firstDay->copy()->utc();
        $untilUtc = $lastDay->copy()->utc();
        $records = InventoryMovement::query()->from('inventory_movements as movement')
            ->where('movement.client_id', $client)->where('movement.warehouse_id', $warehouse->id)
            ->whereIn('movement.movement_type', [InventoryMovement::RECEIPT, InventoryMovement::DISPATCH])
            ->where('movement.source', '<>', 'backfill')->where('movement.reconstruction_confidence', 'exact')
            ->when($assumptions['item_id'] ?? null, fn (Builder $query, $item) => $query->where('movement.item_id', $item))
            ->where('movement.effective_at', '>=', $fromUtc)->where('movement.effective_at', '<', $untilUtc)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('inventory_movements as reversal')
                ->whereColumn('reversal.reversal_of_id', 'movement.id')->where('reversal.effective_at', '<', $untilUtc))
            ->get(['movement.movement_type', 'movement.effective_at', 'movement.units_delta',
                'movement.full_pallets_delta', 'movement.warehouse_pallets_delta']);

        $byDay = $records->groupBy(fn (InventoryMovement $move) => $move->effective_at->copy()->setTimezone(self::TIMEZONE)->toDateString());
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
            ->whereNotNull('started_at')->where('closed_at', '>=', $fromUtc)->where('closed_at', '<', $untilUtc)
            ->whereColumn('closed_at', '>=', 'started_at')->latest('closed_at')->limit(250)->get(['started_at', 'closed_at'])
            ->map(fn (OperationalTask $task) => $task->started_at->diffInMinutes($task->closed_at, true));
        $shipments = DispatchManifestShipment::query()->from('dispatch_manifest_shipments as shipment')
            ->join('dispatch_manifests as manifest', 'manifest.id', '=', 'shipment.dispatch_manifest_id')
            ->join('goods_dispatches as dispatch', 'dispatch.id', '=', 'shipment.goods_dispatch_id')
            ->where('manifest.client_id', $client)->where('manifest.warehouse_id', $warehouse->id)
            ->whereColumn('dispatch.client_id', 'manifest.client_id')
            ->where('dispatch.sent_at', '>=', $fromUtc)->where('dispatch.sent_at', '<', $untilUtc)
            ->selectRaw('count(*) as total, sum(case when dispatch.sent_at > manifest.cutoff_at then 1 else 0 end) as late')
            ->first();
        $enough = count($sample) >= self::MINIMUM_DAYS;

        return [
            'state' => $enough ? 'observed' : 'insufficient',
            'window' => [$firstDay->toDateString(), $lastDay->copy()->subDay()->toDateString()],
            'timezone' => self::TIMEZONE,
            'days' => count($sample),
            'shipments_with_cutoff' => (int) $shipments->total,
            'shipments_after_cutoff' => (int) $shipments->late,
            'minimum_days' => self::MINIMUM_DAYS,
            'samples' => $sample,
            'mae_receipts' => $enough ? round(collect($sample)->avg(fn ($day) => abs($day['receipts'] - $assumptions['receipts'])), 2) : null,
            'mae_shipments' => $enough ? round(collect($sample)->avg(fn ($day) => abs($day['shipments'] - $assumptions['shipments'])), 2) : null,
            'completed_tasks' => $tasks->count(),
            'median_elapsed_minutes' => $tasks->count() >= self::MINIMUM_DAYS ? round($tasks->median(), 1) : null,
        ];
    }
}
