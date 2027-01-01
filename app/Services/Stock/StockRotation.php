<?php

namespace App\Services\Stock;

use App\Enums\StockRotationPolicy;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsDispatchLineAllocation;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\Stock\LotNormalizer;
use App\Support\WmsLineType;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class StockRotation
{
    public function __construct(
        private readonly StockRotationInventory $inventory,
        private readonly AuditLogService $audit,
    ) {}

    public function lockClient(GoodsDispatch $dispatch, bool $automaticUnits = false): ?Client
    {
        return Client::query()->whereKey($dispatch->client_id)
            ->when(! $automaticUnits && $dispatch->stock_rotation_confirmation === null, fn ($query) => $query->where(fn ($query) => $query->whereNotNull('stock_rotation_policy')->orWhere('id', 4)))
            ->lockForUpdate()->first();
    }

    public function lockForConfirmation(GoodsDispatch $dispatch, array $payload): void
    {
        $client = $this->lockClient($dispatch, in_array(true, array_column($payload, 'automatic_unit_allocation'), true));
        if ($client === null) {
            return;
        }

        $dispatch->setRelation('client', $client);
        $items = $dispatch->lines()->lockForUpdate()->pluck('item_id')
            ->merge(array_column($payload, 'item_id'))->filter()->unique();
        $this->inventory->batches($dispatch, $items, lock: true);
    }

    /** @return array<int, Collection> Ranked physical options for each dispatch line. */
    public function options(GoodsDispatch $dispatch): array
    {
        if ($dispatch->client->stock_rotation_policy === null || $dispatch->hasStockApplied()) {
            return [];
        }

        $batches = $this->inventory->batches($dispatch, $dispatch->lines->pluck('item_id'));
        $stock = $this->inventory->snapshot($batches, $dispatch->id);

        return $dispatch->lines->mapWithKeys(function (GoodsDispatchLine $line) use ($stock): array {
            $matching = collect($this->matching($stock, $line))->map(function (array $candidate) use ($line): array {
                return [
                    'batch' => $candidate['batch'],
                    'capacity' => $this->inventory->capacity($candidate, $line->source_request_line_id),
                ];
            })->filter(fn (array $option): bool => $option['capacity']['units'] > 0);

            return [$line->id => $matching->values()];
        })->all();
    }

    /**
     * Allocate the confirmed quantity using the same eligible inventory as rotation.
     * Order demand uses FIFO when the client has no configured rotation policy.
     */
    public function allocateUnits(GoodsDispatch $dispatch, GoodsDispatchLine $line): array
    {
        $remaining = $line->loadedUnitsTotal();
        if ($remaining === 0) {
            return [];
        }
        if (($line->item?->catalog['shelf_life']['serial'] ?? null) === 'required') {
            $this->invalid("La referencia {$line->sku} exige verificar números de serie.");
        }

        $batches = $this->inventory->batches($dispatch, collect([$line->item_id]), lock: true, forOrder: $line->source_request_line_id !== null);
        if ($line->source_request_line_id !== null && $dispatch->client->stock_rotation_policy === null
            && $dispatch->stock_rotation_confirmation === null) {
            $batches = $batches->sortBy(fn ($batch) => StockRotationPolicy::Fifo->priority($batch))->values();
        }
        $stock = $this->inventory->snapshot($batches, null, current: true);
        $allocations = [];

        foreach ($this->matching($stock, $line) as $candidate) {
            $units = min($remaining, $this->automaticUnitCapacity($candidate, $line));
            if ($units === 0) {
                continue;
            }

            $batch = $candidate['batch'];
            $allocations[] = [
                'stock_pallet_id' => $batch->id,
                'lot' => $batch->lot,
                'units_per_pallet' => $batch->units_per_pallet,
                'loaded_pallets' => 0,
                'loaded_partial_units' => $units,
            ];
            $remaining -= $units;
            if ($remaining === 0) {
                break;
            }
        }

        if ($remaining > 0 && ! $dispatch->client->allowsUnitStockDeficit()) {
            throw ValidationException::withMessages([
                'lines' => "No hay unidades disponibles suficientes para {$line->sku}. Revisa la cantidad a cargar.",
            ]);
        }

        return $allocations;
    }

    private function automaticUnitCapacity(array $stock, GoodsDispatchLine $line): int
    {
        $physical = $stock['physical'];
        if ($stock['batch']->serial_tracked || ! in_array($physical->state, ['partial', 'reconciled'], true)) {
            return 0;
        }

        $available = $this->inventory->capacity($stock, $line->source_request_line_id);
        $hasPhysicalClaims = $stock['loads']->contains(fn (array $load) => ! ($load['automatic_units'] ?? false));
        if ($stock['units']->isNotEmpty() || $hasPhysicalClaims) {
            // Protect registered positions when allocating anonymous units.
            return min($available['units'], max(0, $physical->unassignedUnits - $stock['loads']->sum('partial')));
        }

        return $available['units'];
    }

    public function confirm(GoodsDispatch $dispatch, User $actor, ?string $reason, string $correlationId): void
    {
        $policy = $dispatch->client->stock_rotation_policy;
        if ($policy === null) {
            if ($dispatch->stock_rotation_confirmation !== null) {
                $dispatch->update(['stock_rotation_confirmation' => null]);
            }

            return;
        }

        [$proposed, $selected] = $this->inspect($dispatch, comparePriority: true);
        $previous = $dispatch->stock_rotation_confirmation;
        $fingerprint = $this->fingerprint($selected);

        if (($previous['selection_hash'] ?? null) === $fingerprint
            && ($previous['policy'] ?? null) === $policy->value) {
            return;
        }

        $exception = $this->distribution($proposed) !== $this->distribution($selected);
        $reason = trim((string) $reason);
        if ($exception && (! $actor->canAccessRole(Role::ADMINISTRACION) || $reason === '')) {
            $this->invalid('La selección se aparta de la rotación propuesta. Administración debe autorizarla e indicar el motivo.');
        }

        $event = $exception
            ? $this->audit->record(
                event: 'stock_rotation_overridden',
                module: 'goods_dispatches',
                description: 'Excepción autorizada a la política de rotación.',
                auditable: $dispatch,
                subject: $dispatch->merchandiseRequest,
                user: $actor,
                oldValues: ['proposed' => $proposed],
                newValues: ['selected' => $selected],
                metadata: ['policy' => $policy->value, 'reason' => $reason],
                correlationId: $correlationId,
                severity: 'important',
            )
            : null;

        $dispatch->update(['stock_rotation_confirmation' => [
            'policy' => $policy->value,
            'selection_hash' => $fingerprint,
            'exception_audit_id' => $event?->id,
        ]]);
    }

    public function assertCanApply(GoodsDispatch $dispatch): void
    {
        $confirmation = $dispatch->stock_rotation_confirmation;
        $policy = $dispatch->client->stock_rotation_policy ?? StockRotationPolicy::tryFrom($confirmation['policy'] ?? '');
        if ($policy === null) {
            if ($dispatch->lines()->where('automatic_unit_allocation', true)->exists()) {
                $this->inspect($dispatch, comparePriority: false, automaticOnly: true);
            }

            return;
        }

        if (($confirmation['policy'] ?? null) !== $policy->value) {
            $this->invalid('Vuelve a confirmar la carga bajo la política de rotación vigente.');
        }

        [, $selected] = $this->inspect($dispatch, comparePriority: false);
        if ($confirmation['selection_hash'] !== $this->fingerprint($selected)) {
            $this->invalid('Las asignaciones han cambiado desde la confirmación de rotación.');
        }
    }

    private function inspect(GoodsDispatch $dispatch, bool $comparePriority, bool $automaticOnly = false): array
    {
        $dispatch->load(['lines.allocations', 'lines.sourceRequestLine']);
        $batches = $this->inventory->batches($dispatch, $dispatch->lines->pluck('item_id'), lock: true);
        $stock = $this->inventory->snapshot($batches, $dispatch->id, current: true);
        $recommended = [];
        $selected = [];

        foreach ($dispatch->lines->sortBy(fn ($line) => [(bool) $line->automatic_unit_allocation, $line->id]) as $line) {
            if ($line->automatic_unit_allocation) {
                foreach ($line->allocations as $allocation) {
                    $id = (int) $allocation->stock_pallet_id;
                    if (! isset($this->matching($stock, $line)[$id])
                        || $allocation->loadedUnits() > $this->automaticUnitCapacity($stock[$id], $line)) {
                        $this->invalid('Ha cambiado el stock disponible. Vuelve a confirmar la carga.');
                    }

                    $claim = $this->claim($line, $allocation);
                    $stock[$id]['loads']->push($claim);
                    $selected[] = $claim;
                    $recommended[] = $claim;
                }

                continue;
            }

            if ($automaticOnly) {
                foreach ($line->allocations as $allocation) {
                    ($stock[$allocation->stock_pallet_id]['loads'] ?? null)?->push($this->claim($line, $allocation));
                }

                continue;
            }

            if ($line->loadedUnitsTotal() <= 0
                || ($line->lineType() === WmsLineType::UNIT && $dispatch->client->allowsUnitStockDeficit())) {
                continue;
            }

            $matching = $this->matching($stock, $line);
            $loads = $line->allocations->sortBy(['stock_pallet_id', 'id'])->values();
            if ($loads->isEmpty() || $loads->sum(fn (GoodsDispatchLineAllocation $allocation): int => $allocation->loadedUnits()) !== $line->loadedUnitsTotal()) {
                $this->invalid('Selecciona partidas concretas para toda la carga.');
            }

            if ($comparePriority) {
                $recommended = [...$recommended, ...$this->propose($line, $loads, $matching)];
            }

            foreach ($loads as $allocation) {
                $id = (int) $allocation->stock_pallet_id;
                if (! isset($matching[$id])) {
                    $this->invalid('La partida no concuerda con el cliente, artículo o lote de la demanda.');
                }

                $claim = $this->claim($line, $allocation);
                $this->assertFits($stock[$id], $claim);
                $stock[$id]['loads']->push($claim);
                $selected[] = $claim;
            }
        }

        return [$recommended, $selected];
    }

    private function matching(array $stock, GoodsDispatchLine $line): array
    {
        $request = $line->sourceRequestLine;
        $lot = LotNormalizer::normalize($request?->lot ?? ($line->automatic_unit_allocation ? $line->lot : null));
        $restrictLot = $lot !== LotNormalizer::NO_LOT || $request?->stock_pallet_id !== null;

        return array_filter($stock, fn (array $row): bool => (int) $row['batch']->item_id === (int) $line->item_id
            && (! $restrictLot || $row['batch']->lot === $lot));
    }

    private function claim(GoodsDispatchLine $line, GoodsDispatchLineAllocation $allocation): array
    {
        $peaks = $allocation->selectedPeakUnitsByIndex();
        $serials = $this->inventory->serialKeys($allocation->serial_numbers ?? []);
        $codes = $allocation->logistic_unit_codes ?? [];
        ksort($peaks);
        sort($serials);
        sort($codes);

        return [
            'dispatch_id' => (int) $line->goods_dispatch_id,
            'dispatch_line_id' => (int) $line->id,
            'line_id' => $line->source_request_line_id,
            'batch_id' => (int) $allocation->stock_pallet_id,
            'line_type' => $line->lineType(),
            'units' => $allocation->loadedUnits(),
            'pallets' => $allocation->loadedPallets(),
            'pallet_units' => $allocation->actualUnitsPerPallet(),
            'peaks' => array_keys($peaks),
            'peak_units' => $peaks,
            'partial' => $allocation->loadedPartialUnits(),
            ...($line->automatic_unit_allocation ? ['automatic_units' => true] : []),
            'codes' => $codes,
            'serials' => $serials,
        ];
    }

    private function assertFits(array $stock, array $claim): void
    {
        $free = $this->inventory->capacity($stock, $claim['line_id']);
        if ($claim['units'] > $free['units'] || $claim['pallets'] > $free['pallets']
            || ($claim['pallets'] > 0 && $claim['pallet_units'] !== $stock['physical']->batchIdentity->unitsPerPallet)
            || array_diff_assoc($claim['peak_units'], $free['peaks']) !== []) {
            $this->invalid('La carga incluye unidades bloqueadas, caducadas, comprometidas o sin composición física disponible.');
        }

        $selectedCodes = $claim['codes'];
        if ($selectedCodes !== []) {
            $units = $free['codes']->only($selectedCodes);
            $pieces = $units->flatMap(fn ($unit) => $unit->contents['pieces']);
            $peaks = $pieces->where('slot', '>', 0)->pluck('quantity', 'slot')->all();
            ksort($peaks);
            $serials = $this->inventory->serialKeys($pieces->pluck('serials')->flatten()->all());
            sort($serials);
            if ($units->count() !== count($selectedCodes) || $claim['pallets'] !== $pieces->where('slot', 0)->count()
                || $claim['peak_units'] !== $peaks || $claim['partial'] !== array_sum($peaks) || $claim['serials'] !== $serials) {
                $this->invalid('La matrícula debe estar libre y coincidir con todos los palés, picos y series de la asignación.');
            }
        } else {
            $plainPallets = $free['unlabelled_pallets'] - $claim['pallets'];
            $plainUnits = max(0, $plainPallets) * $stock['physical']->batchIdentity->unitsPerPallet + array_sum($free['unlabelled_peaks']);
            if ($claim['line_type'] === WmsLineType::UNIT) {
                $plainUnits += $stock['physical']->unassignedUnits;
            }
            $labelledSerials = $this->inventory->serialKeys($stock['units']->flatMap(fn ($unit) => $unit->contents['pieces'])
                ->pluck('serials')->flatten()->all());
            $manualPartial = $claim['partial'] - array_sum($claim['peak_units']);
            if ($manualPartial > 0 && $stock['loads']->isNotEmpty()) {
                $this->invalid('Identifica los picos cuando otra carga ya tiene unidades preparadas en esta partida.');
            }
            if ($plainPallets < 0 || $claim['partial'] > $plainUnits || array_diff_assoc($claim['peak_units'], $free['unlabelled_peaks']) !== []
                || array_intersect($labelledSerials, $claim['serials']) !== []) {
                $this->invalid('Identifica las matrículas de las posiciones seleccionadas.');
            }
        }

        $serials = $claim['serials'];
        if (count($serials) !== ($stock['batch']->serial_tracked ? $claim['units'] : 0)
            || count($serials) !== count(array_unique($serials)) || array_diff($serials, $free['serials']) !== []) {
            $this->invalid('Identifica un número de serie libre de la partida por cada unidad serializada.');
        }
    }

    private function propose(GoodsDispatchLine $line, Collection $loads, array $matching): array
    {
        $pallets = $loads->groupBy(fn (GoodsDispatchLineAllocation $allocation) => $allocation->actualUnitsPerPallet())
            ->map(fn (Collection $size) => $size->sum(fn (GoodsDispatchLineAllocation $allocation) => $allocation->loadedPallets()))->all();
        $partial = $loads->sum(fn (GoodsDispatchLineAllocation $allocation) => $allocation->loadedPartialUnits());
        $proposed = [];

        foreach ($matching as $id => $stock) {
            $free = $this->inventory->capacity($stock, $line->source_request_line_id);
            $size = $stock['physical']->batchIdentity->unitsPerPallet;
            $left = $free['units'];
            $selectedPallets = 0;
            $selectedPartial = 0;
            $codes = [];
            $peaks = [];

            foreach ($free['codes'] as $unit) {
                $pieces = collect($unit->contents['pieces']);
                $full = $pieces->where('slot', 0)->count();
                $tails = $pieces->where('slot', '>', 0);
                if ($full > ($pallets[$size] ?? 0) || $tails->sum('quantity') > $partial || $unit->quantity() > $left) {
                    continue;
                }

                $codes[] = $unit->code;
                $peaks += $tails->pluck('quantity', 'slot')->all();
                $pallets[$size] = ($pallets[$size] ?? 0) - $full;
                $partial -= $tails->sum('quantity');
                $selectedPallets += $full;
                $selectedPartial += $tails->sum('quantity');
                $left -= $unit->quantity();
            }

            $plain = $size > 0 ? min($free['unlabelled_pallets'], $pallets[$size] ?? 0, intdiv($left, $size)) : 0;
            if ($plain > 0) {
                $pallets[$size] -= $plain;
                $selectedPallets += $plain;
                $left -= $plain * $size;
            }

            $plainUnits = ($free['unlabelled_pallets'] - $plain) * $size + array_sum($free['unlabelled_peaks']);
            if ($line->lineType() === WmsLineType::UNIT) {
                $plainUnits += $stock['physical']->unassignedUnits;
            }

            $loose = min($partial, $left, $plainUnits);
            $partial -= $loose;
            $selectedPartial += $loose;
            if ($selectedPallets > 0 || $selectedPartial > 0) {
                $proposed[] = [
                    'dispatch_line_id' => (int) $line->id, 'batch_id' => $id,
                    'units' => $selectedPallets * $size + $selectedPartial,
                    'pallets' => $selectedPallets, 'pallet_units' => $size, 'partial' => $selectedPartial,
                    'codes' => $codes, 'peak_units' => $peaks,
                ];
            }
        }

        return $proposed;
    }

    private function distribution(array $allocations): array
    {
        $totals = [];
        foreach ($allocations as $row) {
            $key = $row['dispatch_line_id'].':'.$row['batch_id'];
            $totals[$key] ??= ['pallets' => 0, 'partial' => 0];
            $totals[$key]['pallets'] += $row['pallets'];
            $totals[$key]['partial'] += $row['partial'];
        }
        ksort($totals);

        return $totals;
    }

    private function fingerprint(array $rows): string
    {
        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['stock_rotation' => $message]);
    }
}
