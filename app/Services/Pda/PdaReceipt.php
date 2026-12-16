<?php

namespace App\Services\Pda;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\ReceiptQuarantineCase;
use App\Models\User;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\OperationalTasks\TaskOrigin;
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
            if ($retained !== null) {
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
            $line->fill([
                'quantity_units' => $data['quantity'],
                'lot' => $lot,
                'shelf_life' => array_filter(['expiry' => $data['expiry'] ?? null, 'best_before' => $data['best_before'] ?? null]) ?: null,
                'serial_numbers' => $data['serials'] ?? [],
            ])->save();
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
