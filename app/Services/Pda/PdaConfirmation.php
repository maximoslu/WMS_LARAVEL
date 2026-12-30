<?php

namespace App\Services\Pda;

use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceiptLine;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\LogisticUnit;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\StockReservationEvent;
use App\Services\OperationalTasks\TaskOrigin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class PdaConfirmation
{
    public function __construct(private readonly TaskOrigin $origins) {}

    /** Called under the task lock, after session, assignment and step sequence checks. */
    public function validate(Model $origin, OperationalTask $task, OperationalTaskStep $step, ?int $evidenceId, ?string $code, array $observations): array
    {
        $this->origins->validateStep($origin, $task, $step);
        $physical = $step->kind === 'physical';
        abort_if($physical && $step->status !== OperationalTask::IN_PROGRESS, 409, 'Inicia el paso físico antes de confirmar su resultado.');

        if ($step->source_ref === null) {
            $this->match($code, $observations, [], collect(), $task->warehouse_id);

            return [$evidenceId, ['mode' => 'instruction']];
        }

        if ($origin instanceof StockInventorySession) {
            $location = $origin->locations()->where('client_id', $task->client_id)
                ->where('warehouse_id', $task->warehouse_id)->findOrFail($step->source_ref);
            if ($step->kind === 'check' && $location->location_code && $code === null && ! isset($observations['location'])) {
                $this->invalid('code', 'Escanea o escribe el código de ubicación.');
            }
            $rows = collect([$this->row($location->location?->code ?? $location->location_code, locationId: $location->location_id)]);
            $this->match($code, $observations, [], $rows, $task->warehouse_id);

            return [$evidenceId ?? ($physical ? $location->id : null), ['mode' => 'inventory', 'observations' => $this->observed($code, $observations)]];
        }

        $line = $origin->lines()->with('item.codes')->findOrFail($step->source_ref);
        abort_if($line->item && (int) $line->item->client_id !== (int) $task->client_id, 404);
        $article = collect([$line->sku, $line->item?->sku])
            ->concat($line->item?->codes->where('client_id', $task->client_id)->pluck('value') ?? [])
            ->filter(fn ($value) => is_string($value) && $value !== '')->unique()->values()->all();

        $automatic = $origin instanceof GoodsDispatch && $line->automatic_unit_allocation;
        $movements = collect();
        if ($physical) {
            abort_unless($origin->hasStockApplied(), 422, 'El origen todavía no registra el resultado físico. Compruébalo antes de continuar.');
            $movements = $this->origins->physicalMovements($origin, $task, $step)->orderBy('id')->lockForUpdate()->get();
            if ($evidenceId !== null && ! $movements->contains('id', $evidenceId)) {
                $this->invalid('evidence_id', 'El comprobante no pertenece a este paso.');
            }
            $rows = $this->movementRows($task, $line, $automatic || $evidenceId === null
                ? $movements : $movements->where('id', $evidenceId));
            if ($automatic && $rows->isNotEmpty()) {
                // All retries and competing tasks for this automatic line claim the same unique source proof.
                $evidenceId = $movements->first()->id;
            }
        } else {
            $rows = $this->plannedRows($task, $line);
            if ($step->kind === 'reservation') {
                $proof = $this->origins->evidence($origin, $task, $step, $evidenceId);
                $event = StockReservationEvent::query()->findOrFail($proof['id']);
                $unit = LogisticUnit::query()->where('client_id', $task->client_id)->find($event->details['logistic_unit_id'] ?? null);
                $rows = $rows->where('batch', (int) ($event->details['batch_id'] ?? 0))->map(fn (array $row) => array_replace($row, [
                    'quantity_units' => $event->before_units - $event->after_units,
                    'logistic_unit' => $unit && in_array($unit->code, $row['logistic_unit'], true) ? [$unit->code] : [],
                ]))->values();
                $automatic = false;
            }
            if ($step->kind === 'check' && $code === null && array_intersect(['article', 'location', 'lot', 'logistic_unit'], array_keys($observations)) === []
                && ($article !== [] || $rows->contains(fn (array $row) => $row['location'] !== null))) {
                $this->invalid('code', 'Escanea o escribe el código del paso.');
            }
        }

        $quantity = $physical ? $rows->sum('quantity_units')
            : ($line instanceof GoodsDispatchLine ? $line->requestedUnitsTotal() : $line->quantity_units);
        if (! $physical && $step->kind === 'check' && $automatic && $rows->isEmpty()) {
            // An automatic unit line can be checked before the warehouse allocates its batches.
            $rows = collect([$this->row()]);
        }
        if ($rows->isEmpty()) {
            $this->invalid('evidence_id', 'No hay un resultado del paso acreditado para el cliente y la nave.');
        }
        $hasBatchReading = array_intersect(['location', 'lot', 'logistic_unit'], array_keys($observations)) !== []
            || ($code !== null && ! in_array($code, $article, true));
        $aggregate = $automatic && ! $hasBatchReading;
        $matched = $this->match($code, $observations, $article, $rows, $task->warehouse_id, $aggregate ? $quantity : null);
        if ($physical && $evidenceId === null) {
            if ($matched->count() !== 1) {
                $this->invalid('evidence_id', 'Identifica el comprobante del paso o escanea su ubicación, lote o matrícula.');
            }
            $evidenceId = $matched->first()['evidence_id'];
        }

        $confirmation = [
            'mode' => $automatic ? 'automatic_units' : $step->kind,
            'item_id' => $line->item_id,
            'observations' => $this->observed($code, $observations),
        ];
        if ($physical && $automatic) {
            $confirmation['movement_ids'] = $rows->pluck('evidence_id')->all();
            $confirmation['quantity_units'] = $quantity;
        }

        return [$evidenceId, $confirmation];
    }

    private function plannedRows(OperationalTask $task, GoodsDispatchLine|GoodsReceiptLine $line): Collection
    {
        if ($line instanceof GoodsReceiptLine) {
            $location = $line->location;
            abort_if($location && (int) $location->warehouse_id !== (int) $task->warehouse_id, 404);

            return collect([$this->row($location?->code, $line->lot, $line->quantity_units, locationId: $location?->id)]);
        }
        $line->loadMissing(['stockPallet.location', 'allocations.stockPallet.location']);
        if ($line->allocations->isNotEmpty()) {
            return $line->allocations->filter(fn ($allocation) => $this->ownsBatch($task, $line, $allocation->stockPallet))
                ->map(fn ($allocation) => $this->row($allocation->stockPallet->location?->code,
                    $allocation->lot ?? $allocation->stockPallet->lot, $allocation->loadedUnits(),
                    $allocation->logistic_unit_codes ?? [], batch: $allocation->stock_pallet_id, locationId: $allocation->stockPallet->location_id))->values();
        }
        if ($line->stock_pallet_id !== null && ! $this->ownsBatch($task, $line, $line->stockPallet)) {
            return collect();
        }

        return collect([$this->row($line->stockPallet?->location?->code, $line->lot ?? $line->stockPallet?->lot,
            $line->requestedUnitsTotal(), batch: $line->stock_pallet_id, locationId: $line->stockPallet?->location_id)]);
    }

    private function ownsBatch(OperationalTask $task, GoodsDispatchLine $line, ?StockPallet $batch): bool
    {
        return $batch !== null && (int) $batch->client_id === (int) $task->client_id && (int) $batch->item_id === (int) $line->item_id
            && ($batch->location === null || (int) $batch->location->warehouse_id === (int) $task->warehouse_id);
    }

    private function movementRows(OperationalTask $task, GoodsDispatchLine|GoodsReceiptLine $line, Collection $movements): Collection
    {
        $locations = Location::query()->where('warehouse_id', $task->warehouse_id)->whereIn('id', $movements->pluck('location_id')
            ->merge($movements->pluck('from_location_id'))->merge($movements->pluck('to_location_id'))->filter()->unique())->pluck('code', 'id');

        return $movements->map(function (InventoryMovement $movement) use ($line, $locations): array {
            abort_unless((int) $movement->item_id === (int) $line->item_id, 422, 'El comprobante corresponde a otro artículo.');
            $locationId = $movement->location_id ?? ($line instanceof GoodsDispatchLine ? $movement->from_location_id : $movement->to_location_id);
            abort_if($locationId !== null && ! $locations->has($locationId), 422, 'El comprobante corresponde a otra nave.');

            return $this->row($locations->get($locationId), $movement->lot, abs($movement->units_delta),
                $movement->metadata['logistic_unit_codes'] ?? [], $movement->id, locationId: $locationId);
        })->values();
    }

    private function row(?string $location = null, ?string $lot = null, ?int $units = null, array $codes = [], ?int $evidenceId = null, ?int $batch = null, ?int $locationId = null): array
    {
        return ['location' => $location, 'location_id' => $locationId, 'lot' => $lot, 'quantity_units' => $units,
            'logistic_unit' => $codes, 'evidence_id' => $evidenceId, 'batch' => $batch];
    }

    private function match(?string $code, array $observations, array $article, Collection $rows, int $warehouseId, ?int $aggregateUnits = null): Collection
    {
        if (isset($observations['article']) && ! in_array($observations['article'], $article, true)) {
            $this->invalid('article', 'El código no corresponde al artículo del paso.');
        }
        if ($code !== null && ! in_array($code, $article, true)) {
            $aliasOwner = LocationCodeAlias::owner($warehouseId, $code);
            $rows = $rows->filter(fn (array $row) => $code === $row['location'] || $code === $row['lot']
                || in_array($code, $row['logistic_unit'], true) || ($aliasOwner !== null && $aliasOwner === $row['location_id']));
            if ($rows->isEmpty()) {
                $this->invalid('code', 'El código no coincide con el artículo, ubicación, lote o matrícula del paso.');
            }
        }
        $messages = [
            'location' => 'La ubicación no corresponde al paso y al comprobante.',
            'lot' => 'El lote no corresponde a la ubicación y al comprobante.',
            'logistic_unit' => 'La matrícula no corresponde al lote y al comprobante.',
            'quantity_units' => 'La cantidad no coincide con las unidades acreditadas.',
        ];
        foreach ($messages as $field => $message) {
            if (! isset($observations[$field])) {
                continue;
            }
            $value = $observations[$field];
            $aliasOwner = $field === 'location' ? LocationCodeAlias::owner($warehouseId, $value) : null;
            $rows = $rows->filter(fn (array $row) => match ($field) {
                'logistic_unit' => in_array($value, $row[$field], true),
                'location' => $value === $row[$field] || ($aliasOwner !== null && $aliasOwner === $row['location_id']),
                'quantity_units' => $value === ($aggregateUnits ?? $row[$field]),
                default => $value === $row[$field],
            });
            if ($rows->isEmpty()) {
                $this->invalid($field, $message);
            }
        }

        return $rows;
    }

    private function observed(?string $code, array $observations): array
    {
        return $code === null ? $observations : ['code' => $code, ...$observations];
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field === 'code' || $field === 'evidence_id' ? $field : 'observations.'.$field => $message]);
    }
}
