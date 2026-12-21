<?php

namespace App\Services\Pda;

use App\Models\DispatchManifestUnit;
use App\Models\InventoryMovement;
use App\Models\LogisticUnit;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\PickingReplenishment;
use App\Models\StockInventorySession;
use App\Services\GoodsDispatches\DispatchManifestWorkflow;
use App\Services\GoodsDispatches\ManifestLoadSource;
use App\Services\OperationalTasks\TaskOrigin;
use App\Services\Stock\StockAvailability;
use App\Services\Stock\StockInventorySessionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class PdaWarehouseWork
{
    public function __construct(
        private readonly TaskOrigin $origins,
        private readonly DispatchManifestWorkflow $loading,
        private readonly StockInventorySessionService $inventory,
        private readonly StockAvailability $availability,
    ) {}

    public static function uses(OperationalTask $task): bool
    {
        return in_array($task->source_type, ['order_review', 'receipt_labels', 'manifest_load', 'replenishment_job', 'inventory_count'], true)
            || ($task->source_type === 'inventory' && $task->occurrence === 'om019');
    }

    public function details(Model $origin, OperationalTask $task, OperationalTaskStep $step, array $context): array
    {
        if ($origin instanceof PickingReplenishment) {
            abort_unless((int) $origin->operator_id === (int) $context['user']->id, 404);

            return ['job_url' => route('pda.replenishments.show', $origin->id), 'job_label' => 'Abrir traslado guiado',
                'sku' => $origin->rule->item->sku, 'quantity' => $origin->quantity_units.' uds.'];
        }
        if ($origin instanceof StockInventorySession) {
            if ($task->source_type === 'inventory_count') {
                [, $owner] = $this->countRound($origin, $task);
                abort_unless((int) $owner === (int) $context['user']->id, 404);

                return ['job_url' => route('pda.inventory.show', $origin->id), 'job_label' => 'Abrir recuento ciego'];
            }
            $location = $this->inventoryLocation($origin, $task, $step);
            $review = $this->inventory->viewData($context['user'], $origin, ['warehouse_id' => $task->warehouse_id])['locations']
                ->first(fn ($row) => $row['model']->id === $location->id);
            abort_unless($review, 404);

            return ['locations' => [['location' => $location->location_label ?? $location->location_code]], 'codes' => [$location->location_code],
                'inventory' => [
                    'signature' => $review['observation_signature'],
                    'rows' => $review['rows']->map(fn ($row) => [
                        'id' => $row['id'], 'sku' => $row['sku'], 'lot' => $row['lot'],
                        'expected' => (int) $row['quantity_units'],
                    ])->all(),
                ]];
        }

        $line = $this->origins->operationalLine($origin, $task, $step);
        if ($line instanceof DispatchManifestUnit) {
            return ['sku' => $line->code, 'quantity' => $line->quantity_units.' uds.', 'codes' => [$line->code]];
        }
        if ($line instanceof LogisticUnit) {
            return ['sku' => $line->code, 'quantity' => $line->quantity().' uds.', 'codes' => [$line->code],
                'locations' => [['location' => $line->stockPallet->location->fullDisplayLabel()]],
                'label_url' => route('pda.tasks.label', ['task' => $task->id, 'step' => $step->id])];
        }

        $location = $line->stockPallet->location;

        return [
            'sku' => $line->sku ?? $line->item?->sku, 'description' => $line->description,
            'quantity' => $line->requestedUnitsTotal().' uds. solicitadas',
            'locations' => [['location' => implode(' · ', array_unique([$location->code, $location->fullDisplayLabel()])), 'lot' => $line->stockPallet->lot]],
            'codes' => [$location->code],
        ];
    }

    public function confirm(Model $origin, OperationalTask $task, OperationalTaskStep $step, array $context, ?string $code, array $observations): array
    {
        if ($origin instanceof PickingReplenishment) {
            abort_unless((int) $origin->operator_id === (int) $context['user']->id && $origin->closed_at && $origin->inventory_movement_id, 409,
                'Confirma primero el traslado desde su recorrido de reubicación.');
            $move = InventoryMovement::query()->where('client_id', $task->client_id)->where('movement_type', InventoryMovement::TRANSFER)
                ->where('from_warehouse_id', $task->warehouse_id)->where('to_warehouse_id', $task->warehouse_id)
                ->where('from_location_id', $origin->assessment['origin_id'])->where('to_location_id', $origin->assessment['destination_id'])
                ->findOrFail($origin->inventory_movement_id);

            return [null, ['mode' => 'relocation', 'movement_id' => $move->id, 'location' => $origin->rule->picking->code]];
        }
        $locationCode = $observations['location'] ?? $code;
        if ($origin instanceof StockInventorySession) {
            if ($task->source_type === 'inventory_count') {
                [$round, $owner] = $this->countRound($origin, $task);
                abort_unless((int) $owner === (int) $context['user']->id, 404);
                abort_if($origin->countLines()->where('state', $round === 1 ? 'first' : 'second')->exists(), 409,
                    'Quedan lecturas de esta ronda en el recuento ciego.');
                abort_unless($origin->countLines()->whereHas('readings', fn ($query) => $query->where('round', $round)
                    ->where('user_id', $owner))->exists(), 409, 'Todavía no figura un comprobante de esta ronda.');

                return [null, ['mode' => 'blind_inventory', 'round' => $round, 'inventory_id' => $origin->id]];
            }
            $location = $this->inventoryLocation($origin, $task, $step);
            $this->match($locationCode, $location->location_code);
            $capture = $observations['inventory'] ?? null;
            abort_unless(is_array($capture), 422, 'Introduce las cantidades físicas.');
            $checked = $this->inventory->check($context['user'], $origin, $location, $capture['notes'] ?? null,
                $capture['counted'] ?? [], expectedSignature: $capture['signature'], fromPda: true);

            return [null, ['mode' => 'inventory', 'location' => $location->location_code, 'inventory_location_id' => $checked->id,
                'inventory_difference' => $checked->check_state === $checked::STATUS_NEEDS_REVIEW]];
        }

        $line = $this->origins->operationalLine($origin, $task, $step);
        if ($line instanceof DispatchManifestUnit) {
            $this->match($code, $line->code);
            $this->loading->scan($line->shipment->manifest, $line->code, $context['user'], $context['device']);

            return [null, ['mode' => 'load_verified', 'manifest_unit_id' => $line->id, 'quantity_units' => $line->quantity_units]];
        }
        if ($line instanceof LogisticUnit) {
            $this->match($code, $line->code);

            return [null, ['mode' => 'label_verified', 'logistic_unit_id' => $line->id, 'location' => $line->stockPallet->location->code]];
        }

        $batch = $line->stockPallet;
        $this->match($locationCode, $batch->location->code);
        abort_unless($this->availability->eligibleUnits($batch) > 0, 409, 'La partida ya no está disponible. Informa al encargado.');

        return [null, ['mode' => 'order_review', 'location' => $batch->location->code, 'item_id' => $line->item_id]];
    }

    private function countRound(StockInventorySession $inventory, OperationalTask $task): array
    {
        return $task->occurrence === 'om019-first' ? [1, $inventory->counter_id] : [2, $inventory->recounter_id];
    }

    private function inventoryLocation(StockInventorySession $inventory, OperationalTask $task, OperationalTaskStep $step): Model
    {
        return $inventory->locations()->where('client_id', $task->client_id)->where('warehouse_id', $task->warehouse_id)
            ->whereNotNull('location_code')->findOrFail($step->source_ref);
    }

    private function match(?string $code, ?string $expected): void
    {
        if (! filled($code) || ! filled($expected) || ManifestLoadSource::scanCode($code) !== ManifestLoadSource::scanCode($expected)) {
            throw ValidationException::withMessages(['code' => 'El código no corresponde a este paso.']);
        }
    }
}
