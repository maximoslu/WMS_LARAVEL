<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\InventoryMovement;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Mobile\MobileReceiptQuarantineRelease;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class MobileReceiptQuarantineReleaseFixture
{
    private const EVENT = 'receipt_quarantine_released';

    private const REASON = 'Inspeccion de la partida y conformidad documentada';

    private readonly MobileReceiptQuarantineFixture $fixture;

    public function __construct(string $cohort)
    {
        $this->fixture = new MobileReceiptQuarantineFixture($cohort, release: true);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $this->fixture->seedRelease();
            $cases = $this->fixture->releaseCases();
            $primary = $cases['primary'];
            $control = $cases['control'];
            $stock = StockPallet::query()->with('location')->findOrFail($primary->stock_pallet_id);
            $baseline = $this->snapshot($cases);
            $this->audit($baseline, false);

            return [
                'caseId' => (string) $primary->id, 'receiptId' => 'entrada-'.$primary->goods_receipt_id,
                'reference' => $primary->receipt->receipt_number, 'clientId' => (string) $primary->receipt->client_id,
                'warehouseId' => (string) $primary->warehouse_id, 'stockId' => (string) $stock->id,
                'sku' => $primary->receiptLine->sku, 'lot' => $stock->lot, 'location' => $stock->location->code,
                'units' => $primary->quantity_units, 'reason' => self::REASON, 'baseline' => $baseline,
                'otherCaseId' => (string) $control->id, 'otherReceiptId' => 'entrada-'.$control->goods_receipt_id,
                'otherReference' => $control->receipt->receipt_number, 'otherStockId' => (string) $control->stock_pallet_id,
                'otherClientId' => (string) $control->receipt->client_id, 'otherWarehouseId' => (string) $control->warehouse_id,
                'protectedCaseId' => (string) $cases['protected']->id,
            ];
        }, 3);
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $cases = $this->fixture->releaseCases();
        $target = $cases['primary'];
        $batch = StockPallet::query()->findOrFail($target->stock_pallet_id);
        $clients = $this->clientIds($cases);
        $admin = User::query()->where('email', 'administracion@mobile-lab.test')->sole();
        $movements = InventoryMovement::query()->whereIn('client_id', $clients)->where('movement_type', InventoryMovement::UNBLOCK)->get();
        $events = AuditLog::query()->whereIn('client_id', $clients)->where('event', self::EVENT)->get();
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)
            ->where('operation', MobileReceiptQuarantineRelease::OPERATION)->get();

        $current = $this->snapshot($cases);
        $checks = ['base.campos' => count($expected) === count($current)];
        foreach ($current as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach ($cases as $side => $case) {
            $stock = StockPallet::query()->findOrFail($case->stock_pallet_id);
            $checks[$side.'.albaran_confirmado'] = $case->receipt->isConfirmed() && $case->receipt->hasStockApplied();
            $checks[$side.'.evidencia'] = $this->evidenceIntact($case);
            $checks[$side.'.partida_exacta'] = $stock->active && (int) $stock->quantity_units === $case->quantity_units
                && (int) $stock->goods_receipt_id === (int) $case->goods_receipt_id
                && (int) $stock->item_id === (int) $case->receiptLine->item_id && $stock->lot === $case->receiptLine->lot
                && $stock->location_id !== null && (int) $stock->location_id === (int) $case->receiptLine->location_id;
            if ($side !== 'primary' || ! $consumerStarted) {
                $checks[$side.'.retencion_vigente'] = $case->status === ReceiptQuarantineCase::HELD
                    && $stock->status === StockPallet::STATUS_BLOCKED && $stock->blocked_reason === $case->batchMarker()
                    && $case->release_operation_key === null;
            }
        }
        if ($consumerStarted) {
            $movement = $movements->first();
            $event = $events->first();
            $receipt = $receipts->first();
            $checks += [
                'liberacion.caso_y_supervisor' => $target->status === ReceiptQuarantineCase::RELEASED
                    && (int) $target->released_by === $admin->id && $target->released_at !== null && $target->release_reason === self::REASON
                    && is_string($target->release_operation_key) && Str::isUuid($target->release_operation_key),
                'liberacion.partida_disponible' => $batch->status === StockPallet::STATUS_AVAILABLE
                    && $batch->stock_category === StockPallet::CATEGORY_IN_USE && $batch->blocked_reason === null,
                'liberacion.movimiento_unico' => $movements->count() === 1,
                'liberacion.evento_unico' => $events->count() === 1,
                'liberacion.recibo_unico' => $receipts->count() === 1,
                'movimiento.delta_cero' => $movement !== null && (int) $movement->units_delta === 0
                    && (int) $movement->units_before === $target->quantity_units && (int) $movement->units_after === $target->quantity_units
                    && (int) $movement->full_pallets_delta === 0 && (float) $movement->warehouse_pallets_delta === 0.0
                    && array_filter($movement->peaks_delta ?? []) === [],
                'movimiento.origen_y_destino' => $movement !== null && (int) $movement->client_id === (int) $target->receipt->client_id
                    && (int) $movement->stock_pallet_id === $batch->id && $movement->lot === $batch->lot
                    && (int) $movement->from_warehouse_id === (int) $target->warehouse_id && (int) $movement->to_warehouse_id === (int) $target->warehouse_id
                    && (int) $movement->from_location_id === (int) $batch->location_id && (int) $movement->to_location_id === (int) $batch->location_id,
                'movimiento.albaran_y_caso' => $movement !== null && (int) $movement->user_id === $admin->id
                    && $movement->source_type === $target->receipt->getMorphClass() && (int) $movement->source_id === (int) $target->goods_receipt_id
                    && $movement->source_line_type === $target->receiptLine->getMorphClass()
                    && (int) $movement->source_line_id === (int) $target->goods_receipt_line_id
                    && $movement->idempotency_key === 'receipt-quarantine:'.$target->id.':release'
                    && (int) ($movement->metadata['quarantine_case_id'] ?? 0) === $target->id
                    && ($movement->metadata['operation_key'] ?? null) === $target->release_operation_key,
                'auditoria.cambio_canonico' => $event !== null && (int) $event->user_id === $admin->id
                    && $event->auditable_type === $target->getMorphClass() && (int) $event->auditable_id === $target->id
                    && $event->subject_type === $target->receipt->getMorphClass() && (int) $event->subject_id === (int) $target->goods_receipt_id
                    && ($event->old_values['status'] ?? null) === ReceiptQuarantineCase::HELD
                    && ($event->new_values['status'] ?? null) === ReceiptQuarantineCase::RELEASED
                    && ($event->new_values['reason'] ?? null) === self::REASON
                    && ($event->metadata['operation_key'] ?? null) === $target->release_operation_key,
                'recibo.caso_y_ambito' => $receipt !== null && (int) $receipt->actor_id === $admin->id
                    && (int) $receipt->client_id === (int) $target->receipt->client_id && (int) $receipt->warehouse_id === (int) $target->warehouse_id
                    && (int) $receipt->subject_id === $target->id && $receipt->completed_at !== null
                    && (string) $receipt->completed_at === (string) $target->getRawOriginal('released_at')
                    && $movement !== null && (int) $receipt->inventory_movement_id === $movement->id,
                'recibo.correlacion' => $receipt !== null && $movement !== null && $event !== null
                    && $receipt->operation_key === $target->release_operation_key && $event->correlation_id === $movement->correlation_id
                    && $receipt->correlation_id === $movement->correlation_id,
            ];
        } else {
            $checks += [
                'liberacion.sin_movimiento' => $movements->isEmpty(),
                'liberacion.sin_evento' => $events->isEmpty(),
                'liberacion.sin_recibo' => $receipts->isEmpty(),
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileReceiptQuarantineReleaseAuditException($failed);
        }

        return [
            'quarantineReleaseState' => $target->status, 'quarantineReleaseUnits' => $target->quantity_units,
            'quarantineReleaseUnblocks' => $movements->count(), 'quarantineReleaseEvents' => $events->count(),
            'quarantineReleaseReceipts' => $receipts->count(), 'quarantineReleaseUnitsDelta' => (int) $movements->sum('units_delta'),
            'quarantineReleaseControlsHeld' => 2,
        ];
    }

    private function evidenceIntact(ReceiptQuarantineCase $case): bool
    {
        $disk = Storage::disk('local');

        return str_starts_with($case->evidence_path, 'receipt-quarantine/') && $disk->exists($case->evidence_path)
            && hash_equals($case->evidence_hash, hash('sha256', $disk->get($case->evidence_path)));
    }

    /** @param array<string, ReceiptQuarantineCase> $cases */
    private function clientIds(array $cases): array
    {
        return array_values(array_unique(array_map(fn (ReceiptQuarantineCase $case): int => (int) $case->receipt->client_id, $cases)));
    }

    /** @param array<string, ReceiptQuarantineCase> $cases */
    private function snapshot(array $cases): array
    {
        $clients = $this->clientIds($cases);
        $rows = ['clients' => DB::table('clients')->whereIn('id', $clients)->orderBy('clients.id')->get()];
        foreach (['warehouses', 'operational_task_scopes', 'goods_receipts', 'inbound_notices', 'stock_reservations'] as $table) {
            $rows[$table] = DB::table($table)->whereIn('client_id', $clients)->orderBy($table.'.id')->get();
        }
        $receiptIds = $rows['goods_receipts']->pluck('id');
        $noticeIds = $rows['inbound_notices']->pluck('id');
        $locations = DB::table('locations')->whereIn('warehouse_id', $rows['warehouses']->pluck('id'))->orderBy('locations.id')->get();
        $rows += [
            'locations' => $locations,
            'location_capacity_settings' => DB::table('location_capacity_settings')->whereIn('location_id', $locations->pluck('id'))
                ->orderBy('location_capacity_settings.location_id')->get(),
            'goods_receipt_lines' => DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', $receiptIds)->orderBy('goods_receipt_lines.id')->get(),
            'inbound_notice_lines' => DB::table('inbound_notice_lines')->whereIn('inbound_notice_id', $noticeIds)->orderBy('inbound_notice_lines.id')->get(),
            'inbound_notice_alerts' => DB::table('inbound_notice_alerts')->whereIn('inbound_notice_id', $noticeIds)->orderBy('inbound_notice_alerts.id')->get(),
        ];
        $rows['cases'] = DB::table('receipt_quarantine_cases')->whereIn('goods_receipt_id', $receiptIds)->orderBy('receipt_quarantine_cases.id')->get()
            ->map(static function (object $case) use ($cases): array {
                $data = (array) $case;
                if ((int) $case->id === $cases['primary']->id) {
                    unset($data['status'], $data['release_reason'], $data['release_operation_key'], $data['released_at'], $data['released_by'], $data['updated_at']);
                }

                return $data;
            });
        $rows['stock_pallets'] = DB::table('stock_pallets')->whereIn('client_id', $clients)->orderBy('stock_pallets.id')->get()
            ->map(static function (object $stock) use ($cases): array {
                $data = (array) $stock;
                if ((int) $stock->id === (int) $cases['primary']->stock_pallet_id) {
                    unset($data['status'], $data['stock_category'], $data['blocked_reason'], $data['updated_at']);
                }

                return $data;
            });
        $rows['movimientos_previos'] = DB::table('inventory_movements')->whereIn('client_id', $clients)
            ->where('movement_type', '<>', InventoryMovement::UNBLOCK)->orderBy('inventory_movements.id')->get();
        $rows['auditoria_previa'] = DB::table('audit_logs')->whereIn('client_id', $clients)
            ->where('event', '<>', self::EVENT)->orderBy('audit_logs.id')->get();
        $rows['recibos_previos'] = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)
            ->where('operation', '<>', MobileReceiptQuarantineRelease::OPERATION)->orderBy('mobile_operation_receipts.operation_key')->get();

        return array_map(fn (mixed $rows): string => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)), $rows);
    }

    public function close(): array
    {
        $closed = $this->fixture->close();

        return [
            'quarantineReleaseScopesRetired' => $closed['quarantineReadScopesRetired'],
            'quarantineReleaseClientsArchived' => $closed['quarantineReadClientsArchived'],
        ];
    }
}
