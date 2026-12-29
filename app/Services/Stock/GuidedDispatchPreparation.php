<?php

namespace App\Services\Stock;

use App\Models\GoodsDispatch;
use App\Models\GuidedPickingRun;
use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\WmsLineType;
use Illuminate\Support\Facades\DB;

final class GuidedDispatchPreparation
{
    public function __construct(
        private readonly TaskAccess $access,
        private readonly GuidedPicking $picking,
        private readonly PackingStation $packing,
        private readonly GoodsDispatchWorkflowService $workflow,
    ) {}

    public function open(GuidedPickingRun $run, User $actor): int
    {
        abort_unless(GuidedPicking::enabled(), 404);

        return DB::transaction(function () use ($run, $actor): int {
            $run = GuidedPickingRun::query()->with('task')->lockForUpdate()->findOrFail($run->id);
            $order = MerchandiseRequest::query()->lockForUpdate()->findOrFail($run->merchandise_request_id);
            $task = $run->task;
            $this->access->view($this->access->actor($actor), $task);
            $warehouse = (int) $task->warehouse_id;
            $handoff = $this->picking->handoff($order->id, $warehouse, $run->preparation_uuid, verify: $run->goods_dispatch_id === null);
            $job = $this->packing->enqueue($order, $warehouse, $run->preparation_uuid, $handoff['quantities']);
            if ($run->goods_dispatch_id !== null) {
                return $job;
            }

            abort_if($order->openDispatch()->exists(), 409, 'El pedido ya tiene otro albarán abierto.');
            $dispatch = $order->goodsDispatches()->create([
                'client_id' => $order->client_id,
                'shipment_sequence' => ((int) $order->goodsDispatches()->max('shipment_sequence')) + 1,
                'type' => GoodsDispatch::TYPE_REQUEST,
                'status' => GoodsDispatch::STATUS_PREPARING,
                'created_by' => $actor->id,
                'notes' => $order->notes,
                'camion_propio' => true,
                'delivery_address_override' => $order->delivery_address_override,
                'delivery_address_text' => $order->delivery_address_text,
            ]);

            $byLine = collect($handoff['allocations'])->groupBy('line_id');
            $crossDock = app(OrderProcesses::class)->assignment($order->id)?->template === 'crossdock';
            $payload = [];
            foreach ($order->lines()->with('item')->whereKey($byLine->keys())->orderBy('id')->get() as $line) {
                $prepared = $byLine->get($line->id);
                $lineType = $line->lineType();
                $dispatchLine = $dispatch->lines()->create([
                    'item_id' => $line->item_id,
                    'line_type' => $lineType,
                    'box_package' => $line->box_package,
                    'sku' => $line->item->sku,
                    'description' => $line->item->description,
                    'lot' => $line->lot,
                    'destination_location' => $line->destination_location,
                    'units_per_pallet' => $line->units_per_pallet,
                    'units_per_peak' => $line->units_per_peak,
                    'requested_units' => $line->requestedUnitsTotal(),
                    'pallets' => $line->requestedPalletsCount(),
                    'requested_pallets' => $line->requestedPalletsCount(),
                    'requested_peaks' => $line->requestedPeaksCount(),
                    'source_request_line_id' => $line->id,
                    'notes' => $line->notes,
                ]);
                $allocations = $prepared->map(fn (array $allocation): array => $this->allocation(
                    $allocation, (int) $line->units_per_pallet, (int) $line->units_per_peak,
                ));
                if ($crossDock && $lineType === WmsLineType::UNIT && $allocations->every(fn (array $allocation) => $allocation['loaded_pallets'] === 0
                    && $allocation['selected_peaks'] === [] && $allocation['logistic_unit_codes'] === [])) {
                    // The handoff keeps the separate reservations and receipt provenance.
                    $allocations = $allocations->groupBy('stock_pallet_id')->map(fn ($batch) => array_replace($batch->first(), [
                        'loaded_partial_units' => $batch->sum('loaded_partial_units'),
                        'serial_numbers' => $batch->pluck('serial_numbers')->collapse()->all(),
                    ]))->values();
                }
                $payload[$dispatchLine->id] = [
                    'line_id' => $dispatchLine->id,
                    'loaded_pallets' => $allocations->sum('loaded_pallets'),
                    'loaded_peaks' => $allocations->sum(fn (array $row): int => count($row['selected_peaks'])),
                    'loaded_partial_units' => $allocations->sum('loaded_partial_units'),
                    'allocations' => $allocations->all(),
                ];
            }

            $this->workflow->confirmLoading($dispatch, $payload, $actor);
            $run->update(['goods_dispatch_id' => $dispatch->id]);

            return $job;
        }, 3);
    }

    private function allocation(array $source, int $palletSize, int $peakSize): array
    {
        $pallet = $source['mode'] === WmsLineType::PALLET;

        return [
            'stock_pallet_id' => $source['batch_id'],
            'lot' => $source['lot'],
            'units_per_pallet' => $pallet ? $palletSize : null,
            'loaded_pallets' => $pallet ? intdiv($source['quantity_units'], $palletSize) : 0,
            'loaded_partial_units' => $pallet ? 0 : $source['quantity_units'],
            'selected_peaks' => array_map(fn (int $index): array => ['index' => $index, 'units' => $peakSize], $source['peak_slots']),
            'serial_numbers' => $source['serials'],
            'logistic_unit_codes' => array_values(array_filter([$source['logistic_unit']])),
        ];
    }
}
