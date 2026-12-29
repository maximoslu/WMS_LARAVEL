<?php

namespace App\Services\Stock;

use App\Models\InventoryMovement;
use App\Models\LogisticUnit;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Inventory\InventoryMovementService;
use App\Support\Stock\StockPhysicalComposition;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LogisticUnits
{
    public function issue(StockPallet $batch, int $slot, array $serials, string $key, User $user, ?string $observedComposition = null): LogisticUnit
    {
        return DB::transaction(function () use ($batch, $slot, $serials, $key, $user, $observedComposition): LogisticUnit {
            $batch = StockPallet::query()->lockForUpdate()->findOrFail($batch->id);
            $serialKeys = array_map(self::serialKey(...), $serials);
            sort($serialKeys);
            $fingerprint = $this->fingerprint(['issue', $batch->id, $slot, $serialKeys, $observedComposition]);
            $existing = $this->replay($batch, $key, $fingerprint)->first();
            if ($existing) {
                return $existing;
            }

            $composition = StockPhysicalComposition::fromStockPallet($batch);
            if ($observedComposition !== null && $composition->reference !== $observedComposition) {
                $this->invalid('La composición de la partida ha cambiado. Comprueba de nuevo la posición física.');
            }
            $occupied = $this->active($batch)->flatMap(fn (LogisticUnit $unit) => $unit->contents['pieces']);
            $full = $slot === 0;
            $quantity = $full ? $composition->batchIdentity->unitsPerPallet : ($composition->peaksBySlot[$slot] ?? 0);

            if ($quantity < 1 || ($full && $occupied->where('slot', 0)->count() >= $composition->fullPallets)
                || (! $full && $occupied->contains('slot', $slot))) {
                $this->invalid('La posición seleccionada no está disponible para matricular.');
            }

            $available = collect($batch->serialNumbers())->keyBy(self::serialKey(...));
            $used = $occupied->flatMap(fn (array $piece) => $piece['serials'])->map(self::serialKey(...));
            if (count($serialKeys) !== count(array_unique($serialKeys))
                || count($serialKeys) !== ($batch->serial_tracked ? $quantity : 0)
                || collect($serialKeys)->diff($available->keys())->isNotEmpty()
                || $used->intersect($serialKeys)->isNotEmpty()) {
                $this->invalid('Identifica las series de esta posición sin repetir las ya matriculadas.');
            }

            app(StockReservations::class)->assertCanIdentify($batch, $quantity, $occupied->sum('quantity'), $serials);
            $unit = $this->create($batch, [[
                'slot' => $slot,
                'quantity' => $quantity,
                'serials' => $available->only($serialKeys)->values()->all(),
            ]], $key, $fingerprint);
            $this->record($unit, 'registrada', $user, [
                'batch_id' => $batch->id,
                'location' => $batch->pickingLocationLabel(),
                'receipt_scope' => $batch->serial_tracked ? 'serials' : 'batch',
                'receipt_ids' => $batch->serial_tracked
                    ? DB::table('stock_serials')->where('stock_serials.stock_pallet_id', $batch->id)
                        ->whereIn('stock_serials.number_key', $serialKeys)
                        ->join('goods_receipt_lines', 'goods_receipt_lines.id', '=', 'stock_serials.goods_receipt_line_id')
                        ->distinct()->pluck('goods_receipt_lines.goods_receipt_id')->all()
                    : InventoryMovement::query()
                        ->where('stock_pallet_id', $batch->id)
                        ->where('movement_type', InventoryMovement::RECEIPT)
                        ->whereNotNull('source_id')->distinct()->pluck('source_id')->all(),
            ]);

            return $unit;
        }, 3);
    }

    public function regroup(StockPallet $batch, array $codes, bool $split, string $key, User $user): Collection
    {
        return DB::transaction(function () use ($batch, $codes, $split, $key, $user): Collection {
            $batch = StockPallet::query()->lockForUpdate()->findOrFail($batch->id);
            sort($codes);
            $fingerprint = $this->fingerprint(['regroup', $batch->id, $split, $codes]);
            $existing = $this->replay($batch, $key, $fingerprint);
            if ($existing->isNotEmpty()) {
                return $existing;
            }

            $this->assertCovered($batch);
            $sources = $this->active($batch)->whereIn('code', $codes)->values();
            if ($sources->count() !== count($codes) || ($split ? $sources->count() !== 1 : $sources->count() < 2)) {
                $this->invalid('Selecciona matrículas activas de esta partida.');
            }

            $pieces = $sources->flatMap(fn (LogisticUnit $unit) => $unit->contents['pieces'])->all();
            if (count($pieces) < 2) {
                $this->invalid('La división logística requiere un bulto con varias posiciones físicas registradas.');
            }

            $groups = $split ? array_map(fn (array $piece) => [$piece], $pieces) : [$pieces];
            $destinations = new Collection;
            foreach ($groups as $index => $group) {
                $destinations->push($this->create($batch, $group, $key, $fingerprint, $index));
            }
            $event = $split ? 'dividida' : 'agrupada';
            $history = ['from' => $sources->pluck('code')->all(), 'to' => $destinations->pluck('code')->all()];

            app(StockReservations::class)->replaceUnits($sources, $destinations, $user);
            foreach ($sources as $source) {
                $source->update(['status' => LogisticUnit::RETIRED]);
                $this->record($source, $event, $user, $history);
            }
            foreach ($destinations as $destination) {
                $this->record($destination, $event, $user, $history);
            }

            return $destinations;
        }, 3);
    }

    public function splitPiece(StockPallet $batch, string $code, int $firstQuantity, array $firstSerials, string $key, User $user): Collection
    {
        return DB::transaction(function () use ($batch, $code, $firstQuantity, $firstSerials, $key, $user): Collection {
            $batch = StockPallet::query()->lockForUpdate()->findOrFail($batch->id);
            $keys = array_map(self::serialKey(...), $firstSerials);
            sort($keys);
            $fingerprint = $this->fingerprint(['split_piece', $batch->id, $code, $firstQuantity, $keys]);
            $existing = $this->replay($batch, $key, $fingerprint);
            if ($existing->isNotEmpty()) {
                return $existing;
            }

            $this->assertCovered($batch);
            $source = $this->selected($batch, [$code])->sole();
            $pieces = $source->contents['pieces'];
            if (count($pieces) !== 1 || $firstQuantity < 1 || $firstQuantity >= $source->quantity() || $batch->warehouse_pallets === null) {
                $this->invalid('Selecciona una sola posición registrada e informa una cantidad inferior a la original.');
            }
            $piece = $pieces[0];
            $series = collect($piece['serials'])->keyBy(self::serialKey(...));
            if (count($keys) !== ($batch->serial_tracked ? $firstQuantity : 0)
                || count($keys) !== count(array_unique($keys))
                || collect($keys)->diff($series->keys())->isNotEmpty()) {
                $this->invalid('Las series de la primera parte deben coincidir con las unidades que separas.');
            }

            $slots = array_values(array_filter(range(1, StockPallet::MAX_PEAK_COLUMNS),
                fn (int $slot) => $slot === $piece['slot'] || (int) $batch->{'peak_'.$slot} === 0));
            if (count($slots) < 2) {
                $this->invalid('No hay dos posiciones de pico disponibles para separar la unidad.');
            }

            $ledger = app(InventoryMovementService::class);
            $before = $ledger->snapshot($batch);
            $source->update(['status' => LogisticUnit::RETIRED]);
            if ($piece['slot'] > 0) {
                $batch->{'peak_'.$piece['slot']} = 0;
            }
            $parts = [
                ['slot' => $slots[0], 'quantity' => $firstQuantity, 'serials' => $series->only($keys)->values()->all()],
                ['slot' => $slots[1], 'quantity' => $piece['quantity'] - $firstQuantity, 'serials' => $series->except($keys)->values()->all()],
            ];
            foreach ($parts as $part) {
                $batch->{'peak_'.$part['slot']} = $part['quantity'];
            }
            $batch->save();
            $destinations = new Collection;
            foreach ($parts as $index => $part) {
                $destinations->push($this->create($batch, [$part], $key, $fingerprint, $index));
            }
            $this->assertCovered($batch);

            app(StockReservations::class)->replaceUnits(new Collection([$source]), $destinations, $user);

            $history = ['from' => [$source->code], 'to' => $destinations->pluck('code')->all()];
            $movement = $ledger->record(
                before: $before, after: $ledger->snapshot($batch->fresh()),
                movementType: InventoryMovement::MANUAL_ADJUSTMENT,
                idempotencyKey: "logistic-split:{$batch->id}:{$key}", correlationId: $key,
                source: $batch, user: $user, metadata: $history,
            );
            $history['movement_id'] = $movement->id;
            foreach ([$source, ...$destinations] as $unit) {
                $this->record($unit, 'dividida', $user, $history);
            }

            return $destinations;
        }, 3);
    }

    public function record(LogisticUnit $unit, string $event, ?User $user, array $detail): void
    {
        $unit->events()->create(['event' => $event, 'user_id' => $user?->id, 'detail' => $detail]);
    }

    public function active(StockPallet $batch): Collection
    {
        return $batch->logisticUnits()->inStock()->lockForUpdate()->orderBy('id')->get();
    }

    public function assertCovered(StockPallet $batch): void
    {
        $units = $this->active($batch);
        if ($units->isEmpty()) {
            return;
        }

        $composition = StockPhysicalComposition::fromStockPallet($batch);
        $pieces = $units->flatMap(fn (LogisticUnit $unit) => $unit->contents['pieces']);
        $peakSlots = $pieces->where('slot', '>', 0)->pluck('slot');
        $serialKeys = $pieces->flatMap(fn (array $piece) => $piece['serials'])->map(self::serialKey(...));
        $availableSerials = collect($batch->serialNumbers())->map(self::serialKey(...));
        if ($pieces->where('slot', 0)->count() > $composition->fullPallets
            || $peakSlots->unique()->count() !== $peakSlots->count()
            || $serialKeys->unique()->count() !== $serialKeys->count()
            || $pieces->contains(fn (array $piece) => $piece['slot'] !== 0
                ? ($composition->peaksBySlot[$piece['slot']] ?? 0) !== $piece['quantity']
                : $composition->batchIdentity->unitsPerPallet !== $piece['quantity'])
            || $serialKeys->diff($availableSerials)->isNotEmpty()
            || $units->contains(fn (LogisticUnit $unit) => (int) $unit->client_id !== (int) $batch->client_id
                || (int) $unit->contents['item_id'] !== (int) $batch->item_id
                || $unit->contents['lot'] !== $batch->lot
                || ($unit->contents['shelf_life'] ?? []) != ($batch->shelf_life ?? []))) {
            $this->invalid('Identifica las matrículas afectadas para conservar las unidades, posiciones, fechas y series de esta partida.');
        }
    }

    public static function codes(?string $text): array
    {
        $codes = preg_split('/\s+/', strtoupper(trim($text ?? '')), flags: PREG_SPLIT_NO_EMPTY);
        if (count($codes) !== count(array_unique($codes))
            || preg_grep('/\A'.LogisticUnit::CODE_PATTERN.'\z/', $codes, PREG_GREP_INVERT) !== []) {
            throw ValidationException::withMessages(['logistic_units' => 'Indica matrículas internas válidas y distintas.']);
        }

        return $codes;
    }

    /** @param array<int, int> $selectedPeaks
     * @return array{pallets: int, peaks: array<int, int>}
     */
    public function boxCompositionForDispatch(StockPallet $batch, array $codes, int $units, array $selectedPeaks): array
    {
        $this->assertCovered($batch);
        $pieces = $this->selected($batch, $codes)->flatMap(fn (LogisticUnit $unit) => $unit->contents['pieces']);
        $peaks = $pieces->where('slot', '>', 0)->pluck('quantity', 'slot')->all();
        ksort($peaks);
        ksort($selectedPeaks);
        if ($pieces->sum('quantity') !== $units || ($selectedPeaks !== [] && $selectedPeaks !== $peaks)) {
            $this->invalid('Las matrículas deben cubrir todas las unidades de las cajas y coincidir con los picos elegidos.');
        }

        return ['pallets' => $pieces->where('slot', 0)->count(), 'peaks' => $peaks];
    }

    public function dispatch(StockPallet $batch, array $codes, int $pallets, array $peaks, int $partial, array $serials): void
    {
        if ($codes === []) {
            return;
        }

        $units = $this->selected($batch, $codes);
        $pieces = $units->flatMap(fn (LogisticUnit $unit) => $unit->contents['pieces']);
        $labelledPeaks = $pieces->where('slot', '>', 0)->pluck('quantity', 'slot')->all();
        ksort($peaks);
        ksort($labelledPeaks);
        if ($pallets !== $pieces->where('slot', 0)->count() || $labelledPeaks !== $peaks
            || $partial !== array_sum($labelledPeaks)) {
            $this->invalid('Las matrículas deben coincidir con todos los palés y picos de esta asignación.');
        }
        $this->assertSerialSelection($pieces->flatMap(fn (array $piece) => $piece['serials'])->all(), $serials);

        foreach ($units as $unit) {
            $unit->update(['status' => LogisticUnit::DISPATCHED]);
        }
    }

    public function relocate(StockPallet $source, StockPallet $destination, array $codes, int $pallets, array $serials): void
    {
        if ($codes === []) {
            return;
        }

        $units = $this->selected($source, $codes);
        $pieces = $units->flatMap(fn (LogisticUnit $unit) => $unit->contents['pieces']);
        if ($pallets !== $pieces->count() || $pieces->contains(fn (array $piece) => $piece['slot'] !== 0)) {
            $this->invalid('El reparto exige matrículas correspondientes a todos los palés completos de cada destino.');
        }
        $this->assertSerialSelection($pieces->flatMap(fn (array $piece) => $piece['serials'])->all(), $serials);
        foreach ($units as $unit) {
            $unit->update(['stock_pallet_id' => $destination->id]);
        }
        $this->assertCovered($destination);
    }

    private function selected(StockPallet $batch, array $codes): Collection
    {
        $units = $this->active($batch)->whereIn('code', $codes)->values();
        if ($units->count() !== count($codes)) {
            $this->invalid('Las matrículas seleccionadas deben estar activas en la partida indicada.');
        }

        return $units;
    }

    private function assertSerialSelection(array $expected, array $actual): void
    {
        $expected = array_map(self::serialKey(...), $expected);
        $actual = array_map(self::serialKey(...), $actual);
        sort($expected);
        sort($actual);
        if ($expected !== $actual) {
            $this->invalid('Las series de la operación deben coincidir con el contenido de las matrículas.');
        }
    }

    public function recordMovement(InventoryMovement $movement, ?User $user): void
    {
        if (! in_array($movement->movement_type, [InventoryMovement::DISPATCH, InventoryMovement::TRANSFER, InventoryMovement::REVERSAL], true)) {
            return;
        }
        $codes = $movement->metadata['logistic_unit_codes'] ?? [];
        $wholeTransfer = $movement->movement_type === InventoryMovement::TRANSFER
            && $movement->from_location_id !== $movement->to_location_id
            && ! isset($movement->metadata['destination_stock_pallet_id']);
        if ($codes === [] && ! $wholeTransfer) {
            return;
        }

        $units = LogisticUnit::query()->where('client_id', $movement->client_id)
            ->when($wholeTransfer, fn ($query) => $query->where('stock_pallet_id', $movement->stock_pallet_id)->inStock(),
                fn ($query) => $query->whereIn('code', $codes))
            ->get();
        $event = match ($movement->movement_type) {
            InventoryMovement::DISPATCH => 'expedida',
            InventoryMovement::REVERSAL => 'reintegrada',
            default => 'reubicada',
        };
        foreach ($units as $unit) {
            $this->record($unit, $event, $user, [
                'movement_id' => $movement->id,
                'source_id' => $movement->source_id,
                'units_delta' => $movement->units_delta,
                'from_location_id' => $movement->from_location_id,
                'to_location_id' => $movement->to_location_id,
            ]);
        }
    }

    public function restoreDispatched(StockPallet $batch, array $codes): void
    {
        if ($codes === []) {
            return;
        }
        $query = $batch->logisticUnits()->where('status', LogisticUnit::DISPATCHED)->whereIn('code', $codes);
        if ($query->update(['status' => LogisticUnit::ACTIVE]) !== count($codes)) {
            $this->invalid('La salida contiene matrículas cuyo estado ya ha cambiado.');
        }
    }

    private function replay(StockPallet $batch, string $key, string $fingerprint): Collection
    {
        $existing = LogisticUnit::query()->where('client_id', $batch->client_id)
            ->where('operation_key', $key)->orderBy('operation_index')->get();
        if ($existing->first() && $existing->first()->operation_fingerprint !== $fingerprint) {
            $this->invalid('La clave de operación ya está asociada a otros datos.');
        }

        return $existing;
    }

    private function create(StockPallet $batch, array $pieces, string $key, string $fingerprint, int $index = 0): LogisticUnit
    {
        try {
            return $batch->logisticUnits()->create([
                'code' => 'WMS-'.strtoupper(bin2hex(random_bytes(10))),
                'client_id' => $batch->client_id,
                'status' => LogisticUnit::ACTIVE,
                'kind' => count($pieces) === 1 && $pieces[0]['slot'] === 0 ? 'pallet' : 'bundle',
                'contents' => [
                    'batch_id' => $batch->id,
                    'item_id' => $batch->item_id,
                    'sku' => $batch->item?->sku,
                    'lot' => $batch->lot,
                    'shelf_life' => $batch->shelf_life,
                    'pieces' => $pieces,
                ],
                'operation_key' => $key,
                'operation_index' => $index,
                'operation_fingerprint' => $fingerprint,
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->invalid('La operación coincide con un registro concurrente. Vuelve a consultar la partida.');
        }
    }

    private function fingerprint(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private static function serialKey(string $serial): string
    {
        return hash('sha256', mb_strtoupper($serial));
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['logistic_units' => $message]);
    }
}
