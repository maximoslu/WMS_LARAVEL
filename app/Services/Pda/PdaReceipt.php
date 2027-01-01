<?php

namespace App\Services\Pda;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\ReceiptQuarantineCase;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Locations\Eligibility\OperationalCapacity;
use App\Services\Locations\Eligibility\PalletCapacity;
use App\Services\Locations\LocationIntegrityService;
use App\Services\OperationalTasks\TaskOrigin;
use App\Support\Locations\LocationCode;
use App\Support\Stock\LotNormalizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class PdaReceipt
{
    public function __construct(
        private readonly InboundNotices $notices,
        private readonly GoodsReceiptConfirmationService $confirmation,
        private readonly TaskOrigin $origins,
        private readonly ReceiptQuarantine $quarantine,
        private readonly GoodsReceiptStockApplicationService $stock,
        private readonly OperationalCapacity $capacity,
        private readonly LocationIntegrityService $locations,
    ) {}

    public function guided(GoodsReceipt $receipt, OperationalTaskStep $step): bool
    {
        return config('wms.pda_guided_receipts') && $step->kind === 'physical'
            && $receipt->inbound_notice_id !== null && ! $receipt->hasStockApplied()
            && in_array($receipt->status, [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_PENDING_REVIEW], true);
    }

    public function details(User $actor, GoodsReceipt $receipt, OperationalTask $task): array
    {
        $notice = $this->notices->findFor($actor, $task->client_id, $task->warehouse_id, $receipt->inbound_notice_id);
        $lines = $this->lines($receipt);
        $summary = $this->notices->summary($notice)->keyBy('item_id');
        $pending = $this->pendingQuarantine($receipt);

        return [
            'notice' => $notice->referenceCode(),
            'receipt' => $receipt->receipt_number,
            'received_on' => $receipt->received_at?->toDateString(),
            'block' => $this->block($receipt),
            'lines' => $lines->map(function (GoodsReceiptLine $line) use ($summary, $task, $pending): array {
                $policy = $line->item?->catalog['shelf_life'] ?? [];
                $location = $line->location;

                return [
                    'id' => $line->id,
                    'sku' => $line->item?->sku ?? $line->sku,
                    'description' => $line->item?->description ?? $line->description,
                    'location' => $location?->fullDisplayLabel(),
                    'pending_retention' => $pending->get($line->id),
                    'articleCodes' => $this->codes($line, $task),
                    'quantity' => $line->quantity_units,
                    'physical_pallet_count' => $line->physical_pallet_count,
                    'lot' => LotNormalizer::isNoLotAlias($line->lot) ? null : $line->lot,
                    'shelf_life' => $line->shelf_life,
                    'serials' => $line->serial_numbers ?? [],
                    'requirements' => [
                        'lot' => ! LotNormalizer::isNoLotAlias($line->lot),
                        'expiry' => ($policy['expiry'] ?? 'off') === 'required',
                        'bestBefore' => ($policy['best_before'] ?? 'off') === 'required',
                        'serial' => $policy['serial'] ?? 'off',
                    ],
                    'summary' => $summary->get($line->item_id),
                ];
            })->all(),
        ];
    }

    public function recommend(User $actor, GoodsReceipt $receipt, OperationalTask $task, OperationalTaskStep $step, int $lineId, int $quantity, ?int $pallets = null): array
    {
        abort_unless($this->guided($receipt, $step) && $step->status === OperationalTask::IN_PROGRESS, 409);
        $this->origins->validateStep($receipt, $task, $step);
        $this->notices->findFor($actor, $task->client_id, $task->warehouse_id, $receipt->inbound_notice_id);
        if ($block = $this->block($receipt)) {
            $this->invalid('receipt_lines', $block);
        }

        $line = $receipt->lines()->with(['item', 'location'])->findOrFail($lineId);
        abort_unless((int) $line->location?->warehouse_id === (int) $task->warehouse_id
            && (int) $line->item?->client_id === (int) $task->client_id, 404);
        if ($this->pendingQuarantine($receipt)->has($lineId)) {
            $this->invalid('receipt_lines', 'Mantén la ubicación de la línea segregada.');
        }

        $warehouse = Warehouse::query()->where('active', true)->findOrFail($task->warehouse_id);
        $unitsPerPallet = $this->stock->receiptCapacity($line->item, $line);
        if ($pallets !== null) {
            $line->physical_pallet_count = $pallets;
        }
        $load = $this->capacity->receiptLoad(
            $line->item,
            $quantity,
            unitHandled: $unitsPerPallet <= 0,
            pallets: PalletCapacity::declaredReceiptPallets($line, $unitsPerPallet, $quantity),
        );
        $choices = $this->capacity->recommend(
            $warehouse,
            $line->item,
            $load,
            candidateIds: $this->destinations($task)->pluck('id')->all(),
        );

        return collect($choices)->groupBy('status')
            ->flatMap(fn ($group, string $status) => $group->take($status === 'eligible' ? 3 : 1))
            ->map(fn (array $candidate) => [
                'code' => $candidate['code'],
                'status' => $candidate['status'],
                'message' => $candidate['message'],
            ])->values()->all();
    }

    public function recordDamage(User $actor, GoodsReceipt $receipt, OperationalTask $task, array $data, UploadedFile $evidence): ReceiptQuarantineCase
    {
        $this->notices->findFor($actor, $task->client_id, $task->warehouse_id, $receipt->inbound_notice_id);
        if ($block = $this->block($receipt)) {
            $this->invalid('evidence', $block);
        }

        $line = $receipt->lines()->with(['item', 'location'])->findOrFail($data['line_id']);
        abort_unless((int) $line->location?->warehouse_id === (int) $task->warehouse_id, 404);

        return $this->quarantine->record($actor, $receipt, $line, (int) $data['quantity'], $data['reason'], $evidence, $data['operation_key']);
    }

    /** Runs within the PDA command transaction, after assignment and UUID verification. */
    public function record(User $actor, GoodsReceipt $receipt, OperationalTask $task, OperationalTaskStep $step, array $captured, bool $admit): array
    {
        $this->origins->validateStep($receipt, $task, $step);
        abort_unless($step->status === OperationalTask::IN_PROGRESS, 409, 'Inicia el paso físico antes de registrar la recepción.');
        $this->notices->findFor($actor, $task->client_id, $task->warehouse_id, $receipt->inbound_notice_id);

        if ($block = $this->block($receipt)) {
            $this->invalid('receipt_lines', $block);
        }

        $lines = $this->lines($receipt, lock: true);
        $input = collect($captured)->keyBy('id');
        $pending = $this->pendingQuarantine($receipt, lock: true);
        if ($input->count() !== $lines->count() || $lines->pluck('id')->diff($input->keys())->isNotEmpty()) {
            $this->invalid('receipt_lines', 'Revisa todas las líneas de este albarán antes de confirmar.');
        }

        $destinations = null;
        $destinationCodes = null;
        foreach ($lines as $line) {
            $data = $input->get($line->id);
            $retained = $pending->get($line->id);
            if (($data['condition'] === 'damaged') !== ($retained !== null)) {
                $this->invalid('receipt_lines', 'Coteja la línea segregada y registra la evidencia de cuarentena antes de confirmar.');
            }
            if (! in_array($data['article'], $this->codes($line, $task), true)) {
                $this->invalid('receipt_lines', 'El código leído no corresponde al artículo de la línea.');
            }
            if ((int) $line->location?->warehouse_id !== (int) $task->warehouse_id) {
                $this->invalid('receipt_lines', 'Corrige la ubicación del albarán. Debe pertenecer a la nave de la tarea.');
            }
            $locationCode = LocationCode::normalize($data['location_code'] ?? null);
            if ($retained !== null) {
                if ($locationCode !== '') {
                    $this->invalid('receipt_lines', 'Mantén la ubicación de la línea segregada.');
                }
                if ($data['quantity'] !== $retained || $line->quantity_units !== $retained) {
                    $this->invalid('receipt_lines', 'La cantidad dañada debe coincidir con la línea segregada registrada.');
                }

                continue;
            }

            $lot = LotNormalizer::normalize($data['lot'] ?? null);
            if (! LotNormalizer::isNoLotAlias($line->lot) && LotNormalizer::isNoLotAlias($lot)) {
                $this->invalid('receipt_lines', 'Indica el lote de la mercancía.');
            }
            if ($data['quantity'] !== $line->quantity_units && ($line->pallet_count || $line->peakUnits() !== [] || $line->pico_units !== null)) {
                $this->invalid('receipt_lines', 'Ajusta en Entradas la composición física de palés y picos antes de cambiar esta cantidad.');
            }
            if ($locationCode !== '') {
                $destinations ??= $this->destinations($task)->keyBy('id');
                $destinationCodes ??= $destinations->keyBy(fn (Location $location): string => LocationCode::normalize($location->code));
                $aliasOwner = LocationCodeAlias::owner($task->warehouse_id, $locationCode);
                $destination = $aliasOwner === null ? $destinationCodes->get($locationCode) : $destinations->get($aliasOwner);
                if ($destination === null) {
                    $this->invalid('receipt_lines', 'El código de destino no corresponde a una ubicación activa de esta nave y cliente.');
                }
                $line->location_id = $destination->id;
            }
            $line->fill([
                'quantity_units' => $data['quantity'],
                'lot' => $lot,
                'shelf_life' => array_filter(['expiry' => $data['expiry'] ?? null, 'best_before' => $data['best_before'] ?? null]) ?: null,
                'serial_numbers' => $data['serials'] ?? [],
            ]);
            if (array_key_exists('physical_pallet_count', $data)) {
                $line->physical_pallet_count = $data['physical_pallet_count'];
                if ($line->physical_pallet_count !== null) {
                    $line->observed_pallet_count = null;
                }
            }
            if ($line->physical_pallet_count !== null && PalletCapacity::declaredReceiptPallets($line,
                $this->stock->receiptCapacity($line->item, $line), $data['quantity']) === null) {
                $this->invalid('receipt_lines', 'El recuento debe corresponder a los soportes de la distribución. Revisa los palés y picos en Entradas.');
            }
            $line->save();
        }

        $result = ['goods_receipt_id' => $receipt->id, 'quantity_units' => $lines->sum('quantity_units')];
        if (! $admit) {
            $this->notices->validateLinkedReceipt($actor, $receipt);
            $receipt->update(['status' => GoodsReceipt::STATUS_PENDING_REVIEW]);

            return [null, ['mode' => 'receipt_review', ...$result]];
        }

        $confirmed = $this->confirmation->confirm($receipt, $actor);
        $receipt->refresh();
        $proof = $this->origins->physicalMovements($receipt, $task, $step)->orderBy('id')->value('id');
        abort_unless($proof, 422, 'El albarán no tiene comprobante físico para la línea de la tarea.');

        return [(int) $proof, [
            'mode' => 'guided_receipt',
            ...$result,
            'confirmed_by' => $confirmed->confirmed_by,
            'confirmed_at' => $confirmed->confirmed_at->toJSON(),
        ]];
    }

    private function destinations(OperationalTask $task): Collection
    {
        return $this->locations->compatibleLocationOptionsForClient((int) $task->client_id)
            ->where('warehouse_id', $task->warehouse_id)->reject->retired();
    }

    private function pendingQuarantine(GoodsReceipt $receipt, bool $lock = false): Collection
    {
        return $receipt->quarantineCases()->where('status', ReceiptQuarantineCase::PENDING)->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->pluck('quantity_units', 'goods_receipt_line_id');
    }

    private function block(GoodsReceipt $receipt): ?string
    {
        if ($receipt->ai_status !== null && $receipt->ai_status !== GoodsReceipt::AI_STATUS_REVIEWED) {
            return 'Revisa y aplica la propuesta de importación antes de confirmar en PDA.';
        }

        return $receipt->has_incident ? 'El albarán tiene una incidencia. Resuélvela antes de admitir mercancía.' : null;
    }

    /** @return Collection<int, GoodsReceiptLine> */
    private function lines(GoodsReceipt $receipt, bool $lock = false): Collection
    {
        return $receipt->lines()->with(['item.codes', 'location.warehouse'])->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
    }

    private function codes(GoodsReceiptLine $line, OperationalTask $task): array
    {
        if (! $line->item || (int) $line->item->client_id !== (int) $task->client_id) {
            return [];
        }

        return collect([$line->item->sku])->concat($line->item->codes->where('client_id', $task->client_id)->pluck('value'))
            ->filter(fn ($code) => is_string($code) && $code !== '')->unique()->values()->all();
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
