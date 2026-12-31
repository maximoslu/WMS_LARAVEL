<?php

namespace App\Services\Returns;

use App\Models\GoodsDispatch;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\LogisticUnit;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\Eligibility\LocationUse;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\ShelfLife;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ReturnStock
{
    public function __construct(
        private readonly GoodsReceiptConfirmationService $confirmation,
        private readonly ReceiptQuarantine $quarantine,
        private readonly LocationCapacityLock $locations,
        private readonly LocationAccreditation $accreditation,
    ) {}

    public function eligibleMovements(GoodsDispatch $dispatch, bool $lock = false): Builder
    {
        return InventoryMovement::query()->where('client_id', $dispatch->client_id)
            ->where('source_type', $dispatch->getMorphClass())->where('source_id', $dispatch->id)
            ->where('movement_type', InventoryMovement::DISPATCH)->where('units_delta', '<', 0)
            ->where('units_after', '>=', 0)->whereNotNull('item_id')
            // Under a Mobile session lock, an earlier read may already have established a snapshot.
            ->whereNotExists(InventoryMovement::query()->from('inventory_movements as reversals')->selectRaw('1')
                ->whereColumn('reversals.reversal_of_id', 'inventory_movements.id')->where('reversals.movement_type', InventoryMovement::REVERSAL)
                ->when($lock, fn (Builder $reversals) => $reversals->sharedLock()))
            ->orderBy('id');
    }

    /** @param Collection<int, InventoryMovement> $movements */
    public function requestableUnits(Collection $movements, bool $lock = false): Collection
    {
        $claims = ReturnLine::query()->whereIn('inventory_movement_id', $movements->pluck('id'))
            ->where(fn (Builder $query) => $query->whereNotNull('goods_receipt_id')->orWhere(fn (Builder $pending) => $pending
                ->whereIn('state', ['expected', 'pending', 'inspected'])
                ->whereHas('returnCase', fn (Builder $cases) => $cases->whereIn('state', ['requested', 'authorized', 'inspection'])
                    ->when($lock, fn (Builder $current) => $current->sharedLock()))))
            ->orderBy('id')->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->get(['id', 'inventory_movement_id', 'goods_receipt_id', 'expected_units', 'received_units', 'state'])
            ->groupBy('inventory_movement_id');

        return $movements->mapWithKeys(function (InventoryMovement $movement) use ($claims): array {
            $committed = $claims->get($movement->id, collect())->sum(
                fn (ReturnLine $line): int => $line->goods_receipt_id !== null
                    ? (int) $line->received_units
                    : max((int) $line->expected_units, (int) $line->received_units),
            );

            return [$movement->id => max(0, abs($movement->units_delta) - $committed)];
        });
    }

    public function original(ReturnCase $case, int $id, bool $lock = false): InventoryMovement
    {
        $dispatch = GoodsDispatch::query()->where('client_id', $case->client_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($case->goods_dispatch_id);
        if (! $dispatch || ! $dispatch->hasStockApplied()
            || ! in_array($dispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)) {
            $this->fail('Vincula una expedición contabilizada del cliente.');
        }

        $movement = $this->eligibleMovements($dispatch)->whereKey($id)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
        // Correction and return serialize on the same dispatch. Force a current read of reversal rows on writes.
        if (! $movement || InventoryMovement::query()->where('reversal_of_id', $id)
            ->where('movement_type', InventoryMovement::REVERSAL)->when($lock, fn ($query) => $query->lockForUpdate())->first(['id'])) {
            $this->fail('Selecciona una partida trazada de la expedición original.');
        }

        return $movement;
    }

    public function post(
        User $actor,
        ReturnCase $case,
        ReturnLine $line,
        int $locationId,
        string $reason,
        string $key,
        bool $hold,
        bool $requireAccreditedQuarantine = false,
    ): GoodsReceipt {
        if ($line->inventory_movement_id === null || $case->client_id === null) {
            $this->fail('Identifica el propietario y la partida expedida antes de contabilizar.');
        }

        $original = $this->original($case, $line->inventory_movement_id, lock: true);
        $posted = ReturnLine::query()->where('inventory_movement_id', $original->id)->whereNotNull('goods_receipt_id')
            ->orderBy('id')->lockForUpdate()->get(['id', 'received_units', 'observations']);
        if ($posted->sum('received_units') + $line->received_units > abs($original->units_delta)) {
            $this->fail('Las devoluciones contabilizadas superarían la cantidad de la partida expedida.');
        }

        $observed = $line->observations;
        if ($label = $observed['original_label'] ?? null) {
            $this->assertDispatchedLabel($original, $line, $posted, $label);
        }
        if ($observed['lot'] !== $original->lot) {
            $this->fail('El lote inspeccionado debe coincidir con la partida expedida.');
        }
        foreach ($original->metadata['shelf_life'] ?? [] as $field => $date) {
            if ($date !== ShelfLife::UNKNOWN && ($observed['dates'][$field] ?? null) !== $date) {
                $this->fail('Las fechas inspeccionadas deben conservar la trazabilidad de la expedición.');
            }
        }

        $serialKeys = array_map(mb_strtoupper(...), $observed['serials']);
        $originalSerials = array_map(mb_strtoupper(...), array_column($original->metadata['stock_serials'] ?? [], 'number'));
        $returnedSerials = $posted->flatMap(fn ($row) => $row->observations['serials'])->map(mb_strtoupper(...))->all();
        if (($originalSerials !== [] && count($serialKeys) !== $line->received_units)
            || array_diff($serialKeys, $originalSerials) !== [] || array_intersect($serialKeys, $returnedSerials) !== []) {
            $this->fail('Las series deben pertenecer a la partida expedida y estar pendientes de devolución.');
        }

        $item = Item::query()->where('client_id', $case->client_id)->find($original->item_id);
        if (! $item || ! $item->isOperational() || $item->stock_category !== Item::CATEGORY_IN_USE) {
            $this->fail('El artículo no está habilitado para volver a stock.');
        }

        $location = $this->locations->acquire([$locationId], $case->warehouse_id)->first();
        if (! $location?->active) {
            $this->fail('Selecciona una ubicación activa de la nave de recepción.');
        }
        $use = $this->accreditation->operationalUse($location, currentRead: true);
        if ($use === LocationUse::Blocked || (! $hold && $use === LocationUse::Quarantine)) {
            $this->fail('El uso operativo de la ubicación no permite esa decisión.');
        }
        if ($requireAccreditedQuarantine && $use !== LocationUse::Quarantine) {
            $this->fail('Selecciona una ubicación acreditada de cuarentena.');
        }
        if (! $hold) {
            $this->checkAvailableDates($item, $observed['dates']);
        }

        $receipt = GoodsReceipt::query()->create([
            'client_id' => $case->client_id, 'created_by' => $actor->id, 'status' => GoodsReceipt::STATUS_PENDING_REVIEW,
            'receipt_number' => "DEV-{$case->id}-{$line->id}", 'external_document_number' => $case->external_reference,
            'received_at' => $case->arrived_at->toDateString(), 'notes' => "Expediente de devolución #{$case->id}. ".$reason,
        ]);
        $receiptLine = $receipt->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description,
            'quantity_units' => $line->received_units, 'location_id' => $location->id,
            'lot' => LotNormalizer::normalize($observed['lot']), 'shelf_life' => $observed['dates'], 'serial_numbers' => $observed['serials'],
            'units_per_pallet' => $observed['units_per_pallet'],
            'pallet_count' => $observed['pallet_count'] ?? 0,
            ...collect($observed['peaks'] ?? [])->mapWithKeys(fn (int $units, int $index) => ['peak_'.($index + 1) => $units])->all(),
        ]);
        $line->update(['goods_receipt_id' => $receipt->id]);

        if ($hold) {
            if (! $line->evidence_path || ! Storage::disk('local')->exists($line->evidence_path)) {
                $this->fail('La cuarentena requiere evidencia privada de la inspección.');
            }
            $photo = new UploadedFile(Storage::disk('local')->path($line->evidence_path), 'evidencia', $line->evidence_mime, test: true);
            $this->quarantine->record($actor, $receipt, $receiptLine, $line->received_units, $reason, $photo, $key, linkedPrivatePath: $line->evidence_path);
        }

        return $this->confirmation->confirm($receipt, $actor);
    }

    public function release(User $actor, ReturnLine $line, string $reason, string $key, ?int $destination = null, bool $requireAvailableDestination = false): void
    {
        $receipt = $line->receipt()->firstOrFail();
        $case = $receipt->quarantineCases()->with('receiptLine.item')->sole();
        $this->checkAvailableDates($case->receiptLine->item, $case->receiptLine->shelf_life);
        $this->quarantine->release($actor, $receipt, $case, $reason, $key, returnDestination: $destination,
            returnWorkflow: true, requireAvailableDestination: $requireAvailableDestination);
    }

    public function discard(User $actor, ReturnLine $line, string $reason, string $key): void
    {
        $receipt = $line->receipt()->firstOrFail();
        $this->quarantine->discardReturn($actor, $receipt, $receipt->quarantineCases()->sole(), $reason, $key);
    }

    private function assertDispatchedLabel(InventoryMovement $original, ReturnLine $line, Collection $posted, string $label): void
    {
        $unit = LogisticUnit::query()->where('client_id', $original->client_id)->where('stock_pallet_id', $original->stock_pallet_id)
            ->where('code', $label)->lockForUpdate()->first();
        if (! in_array($label, $original->metadata['logistic_unit_codes'] ?? [], true)
            || $unit?->status !== LogisticUnit::DISPATCHED || $unit->quantity() !== $line->received_units
            || $posted->contains(fn (ReturnLine $part): bool => ($part->observations['original_label'] ?? null) === $label)) {
            $this->fail('Verifica que la matrícula expedida esté completa, identificada y sin devolución previa.');
        }
    }

    private function checkAvailableDates(Item $item, ?array $dates): void
    {
        if (isset($dates['expiry']) && $dates['expiry'] < today()->toDateString()) {
            $this->fail('Una partida caducada requiere retención o rechazo.');
        }
        ShelfLife::validate($item->catalog['shelf_life'] ?? [], $dates, today()->toDateString());
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['return' => $message]);
    }
}
