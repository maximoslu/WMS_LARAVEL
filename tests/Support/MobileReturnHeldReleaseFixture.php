<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\AuditLog;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\Eligibility\LocationUse;
use App\Services\Mobile\MobileReturnReinspection;
use App\Services\Returns\ClientReturns;
use App\Services\Stock\StockAvailability;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileReturnHeldReleaseFixture
{
    private const REASON = 'Liberacion sintetica de dos unidades con conformidad del titular';

    private const DESTINATION = 'RET-LIBRE';

    private readonly MobilePortalReturnLabFixture $portal;

    public function __construct(private readonly string $cohort)
    {
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, intake: 'reinspect');
    }

    public function queueName(): string
    {
        return 'mobile-return-held-release-'.strtolower($this->cohort);
    }

    public function usesDedicatedQueue(): bool
    {
        return config('queue.default') === 'database'
            && config('queue.connections.database.connection') === config('database.default')
            && config('queue.connections.database.table') === 'jobs'
            && config('queue.connections.database.queue') === $this->queueName();
    }

    public function seed(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            ['cases' => $cases, 'actors' => $actors, 'operator' => $operator, 'otherOperator' => $otherOperator] =
                (new MobileReturnReinspectionFixture($this->cohort))->prepare();
            $primary = $cases['own'];
            $other = $cases['other'];
            $admin = $this->supervisor();
            foreach (['own' => $operator, 'other' => $otherOperator] as $side => $worker) {
                $case = $cases[$side];
                $this->recordConformity($case, $worker);
            }
            OperationalTaskScope::query()->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)
                ->where('user_id', $admin->id)->sole()->update(['enabled' => false]);
            $destination = Location::query()->create([
                'warehouse_id' => $primary->warehouse_id, 'code' => self::DESTINATION, 'name' => 'Destino sintético de liberación', 'active' => true,
            ]);
            LocationCapacitySetting::query()->create([
                'location_id' => $destination->id, 'version' => 1,
                'facts' => app(LocationAccreditation::class)->attribute([
                    'use' => ['status' => 'accredited', 'value' => 'available'],
                    'product_units' => ['status' => 'accredited', 'value' => 12],
                ], [], $admin),
            ]);
            $line = $primary->lines()->sole();
            $hold = $line->receipt->quarantineCases()->sole();
            $source = Location::query()->findOrFail(StockPallet::query()->findOrFail($hold->stock_pallet_id)->location_id);
            $baseline = $this->baseline($primary, $other, $line, $hold);
            $this->audit($baseline, false);

            return [
                'returnId' => $primary->public_id, 'lineId' => (string) $line->id, 'reference' => $primary->external_reference,
                'dispatchReference' => $primary->dispatch->dispatchNumber(),
                'clientId' => (string) $primary->client_id, 'warehouseId' => (string) $primary->warehouse_id,
                'units' => $line->expected_units, 'receivedUnits' => $line->received_units, 'lot' => $line->movement->lot,
                'requiresClientDecision' => true, 'reason' => self::REASON, 'caseState' => $primary->state,
                'destinationId' => (string) $destination->id, 'destinationCode' => $destination->code, 'sourceCode' => $source->code,
                'quarantineId' => (string) $hold->id, 'receiptId' => 'entrada-'.$hold->goods_receipt_id,
                'holdOperationKey' => $hold->operation_key, 'fileSha256' => MobileReturnEvidenceFixture::SHA256,
                'otherReturnId' => $other->public_id, 'otherLineId' => (string) $other->lines()->sole()->id, 'otherReference' => $other->external_reference,
                'otherClientId' => (string) $other->client_id, 'otherWarehouseId' => (string) $other->warehouse_id,
                'ownerLogin' => $actors['ownerLogin'], 'otherOwnerLogin' => $actors['otherLogin'], 'queue' => $this->queueName(), 'baseline' => $baseline,
            ];
        }, 3), [EvaluateStockAlertsJob::class]);
    }

    private function recordConformity(ReturnCase $case, User $operator): void
    {
        $service = app(MobileReturnReinspection::class);
        $line = $case->lines()->sole();
        $page = $service->page($operator, $case->client_id, $case->warehouse_id, 1, 25);
        $candidate = $page['items'][0] ?? [];
        if (count($page['items']) !== 1 || ($candidate['caseId'] ?? null) !== $case->public_id
            || ($candidate['lineId'] ?? null) !== (string) $line->id) {
            throw new RuntimeException('Falta la candidatura exacta para la reinspección previa a liberar.');
        }
        $service->reinspect($operator, $case->public_id, (string) $line->id, (string) Str::uuid(), $candidate['precondition'],
            'Reinspeccion sintetica conforme de dos unidades retenidas');
        $owner = User::query()->findOrFail($case->created_by);
        app(ClientReturns::class)->respond($owner, $case->public_id, 'approved', 'Conformidad sintetica para reingreso', (string) Str::uuid());
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $cases = $this->portal->intakeCases();
        $primary = $cases['own'];
        $other = $cases['other'];
        $part = $primary->lines()->sole();
        $entry = $part->receipt()->sole();
        $hold = $entry->quarantineCases()->sole();
        $source = Location::query()->findOrFail($hold->receiptLine->location_id);
        $destination = Location::query()->where('warehouse_id', $primary->warehouse_id)->where('code', self::DESTINATION)->sole();
        $admin = $this->supervisor();
        $clients = [(int) $primary->client_id, (int) $other->client_id];
        $events = $primary->events()->where('action', 'decide')->where('details->outcome', 'accept')->get();
        $event = $events->first();
        $operations = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)->orderBy('operation_key')->get();
        $receipts = $operations->where('operation', 'returns.release-hold');
        $receipt = $receipts->first();
        $batch = StockPallet::query()->findOrFail($hold->stock_pallet_id);
        $ledger = InventoryMovement::query()->where('source_type', $entry->getMorphClass())->where('source_id', $entry->id)
            ->whereIn('movement_type', [InventoryMovement::TRANSFER, InventoryMovement::UNBLOCK])->orderBy('id')->get();
        $transfer = $ledger->firstWhere('movement_type', InventoryMovement::TRANSFER);
        $unblock = $ledger->firstWhere('movement_type', InventoryMovement::UNBLOCK);
        $audits = AuditLog::query()->where('event', 'receipt_quarantine_released')->where('auditable_type', $hold->getMorphClass())
            ->where('auditable_id', $hold->id)->get();
        $audit = $audits->first();
        $jobs = DB::table('jobs')->where('queue', $this->queueName())->get();
        $job = $jobs->first();
        $count = (int) $consumerStarted;
        $actual = $this->baseline($primary, $other, $part, $hold, $ledger, $event?->operation_key, $receipt?->operation_key, $audit?->id, $job?->id);
        $availability = app(StockAvailability::class);
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'liberacion.evento_acuse_unicos' => $events->count() === $count && $receipts->count() === $count && $operations->count() === 4 + $count,
            'liberacion.acuses_previos' => $operations->where('operation', 'returns.hold')->count() === 2
                && $operations->where('operation', 'returns.reinspect')->count() === 2
                && $operations->where('operation', 'returns.hold')->contains('operation_key', $hold->operation_key),
            'inventario.delta_asientos' => $ledger->count() === 2 * $count && $audits->count() === $count
                && InventoryMovement::query()->whereIn('client_id', $clients)->count() === 4 + 2 * $count,
            'inventario.saldo_fisico_y_disponible' => (int) StockPallet::query()->whereIn('client_id', $clients)->sum('quantity_units') === 4
                && $availability->eligibleUnits($batch) === 2 * $count,
            'inventario.destinos_acreditados' => $source->id !== $destination->id && $source->active && $destination->active
                && app(LocationAccreditation::class)->operationalUse($source) === LocationUse::Quarantine
                && app(LocationAccreditation::class)->operationalUse($destination) === LocationUse::Available,
            'inventario.entrada_y_partida_originales' => $entry->isConfirmed() && $entry->hasStockApplied()
                && (int) $hold->goods_receipt_id === $entry->id && (int) $batch->goods_receipt_id === $entry->id
                && (int) $batch->client_id === (int) $primary->client_id && (int) $batch->item_id === (int) $part->movement->item_id
                && (int) $batch->quantity_units === 2 && $batch->active && $batch->lot === $part->movement->lot
                && (int) $batch->location_id === ($consumerStarted ? $destination->id : $source->id)
                && $batch->status === ($consumerStarted ? StockPallet::STATUS_AVAILABLE : StockPallet::STATUS_BLOCKED)
                && $batch->blocked_reason === ($consumerStarted ? null : $hold->batchMarker()),
            'ajena.supervisor_fuera_de_ambito' => ! OperationalTaskScope::query()->where('user_id', $admin->id)
                ->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)->where('enabled', true)->exists(),
            'cola.privada' => $this->usesDedicatedQueue() && $jobs->count() === $count
                && ! DB::table('failed_jobs')->where('queue', $this->queueName())->exists(),
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach ($cases as $side => $case) {
            $line = $case->lines()->sole();
            $lineHold = $line->receipt?->quarantineCases()->sole();
            $owner = User::query()->findOrFail($case->created_by);
            $detail = app(ClientReturns::class)->detail($owner, $case->public_id);
            $json = json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $released = $side === 'own' && $consumerStarted;
            $state = $side === 'own' ? 'closed' : 'inspection';
            $status = $released ? 'accepted' : 'held';
            $decision = $case->events()->where('action', 'client_decision')->sole();
            $checks[$side.'.expediente'] = $case->state === $state && ($case->closed_at !== null) === ($state === 'closed')
                && $case->authorized_at !== null && $case->arrived_at !== null && $case->requires_client_decision
                && (int) $decision->user_id === $owner->id && ($decision->details['outcome'] ?? null) === 'approved';
            $checks[$side.'.linea_y_retencion'] = $line->state === $status && $line->classification === 'conforming'
                && $line->expected_units === 3 && $line->received_units === 2 && ($line->observations['lot'] ?? null) === $line->movement->lot
                && $lineHold !== null && $lineHold->status === ($released ? ReceiptQuarantineCase::RELEASED : ReceiptQuarantineCase::HELD)
                && $lineHold->quantity_units === 2 && ($lineHold->released_at !== null) === $released && $lineHold->held_at !== null
                && $lineHold->evidence_path === $line->evidence_path && $lineHold->evidence_hash === $line->evidence_hash
                && $lineHold->evidence_mime === $line->evidence_mime;
            $checks[$side.'.portal'] = $detail['state'] === $state && ($detail['lines'][0]['state'] ?? null) === $status
                && array_column($detail['communications'], 'kind') === ['requested', 'client_decision']
                && is_string($line->evidence_path) && ! str_contains($json, $line->evidence_path) && ! str_contains($json, self::REASON)
                && ! str_contains($json, MobileReturnEvidenceFixture::SHA256) && ! str_contains($json, 'application/pdf');
            foreach (MobileReturnEvidenceFixture::audit($line, true) as $name => $valid) {
                $checks[$side.'.'.$name] = $valid;
            }
        }
        if ($consumerStarted) {
            $after = $event?->details['after'] ?? [];
            $checks += [
                'liberacion.evento_canonico' => $event !== null && (int) $event->return_line_id === $part->id
                    && (int) $event->user_id === $admin->id && $event->visibility === 'internal' && $event->message === self::REASON
                    && ($event->details['before']['state'] ?? null) === 'held' && ($after['state'] ?? null) === 'accepted'
                    && ($after['goods_receipt_id'] ?? null) === $entry->id && ($after['received_units'] ?? null) === 2
                    && (int) $part->decided_by === $admin->id && $part->decision_reason === self::REASON
                    && $hold->release_operation_key === $event->operation_key && (int) $hold->released_by === $admin->id
                    && $hold->release_reason === self::REASON,
                'liberacion.acuse_y_correlacion' => $receipt !== null && $event !== null && (int) $receipt->subject_id === $part->id
                    && (int) $receipt->actor_id === $admin->id && (int) $receipt->client_id === (int) $primary->client_id
                    && (int) $receipt->warehouse_id === (int) $primary->warehouse_id
                    && Str::isUuid($receipt->operation_key) && $receipt->operation_key === $event->operation_key
                    && $receipt->correlation_id === $event->operation_key && $receipt->completed_at !== null
                    && (string) $receipt->completed_at === (string) $event->getRawOriginal('created_at'),
                'inventario.asientos_trazados' => $transfer !== null && $unblock !== null && $transfer->id < $unblock->id
                    && $ledger->every(fn (InventoryMovement $move): bool => (int) $move->units_delta === 0 && (int) $move->units_before === 2
                        && (int) $move->units_after === 2 && (int) $move->stock_pallet_id === $batch->id && (int) $move->client_id === (int) $primary->client_id
                        && (int) $move->item_id === (int) $batch->item_id && (int) $move->source_line_id === (int) $hold->goods_receipt_line_id
                        && (int) $move->from_warehouse_id === (int) $primary->warehouse_id && (int) $move->to_warehouse_id === (int) $primary->warehouse_id
                        && (int) $move->to_location_id === $destination->id && $move->lot === $batch->lot
                        && ($move->metadata['quarantine_case_id'] ?? null) === $hold->id && $move->correlation_id === $unblock->correlation_id)
                    && (int) $transfer->from_location_id === $source->id && (int) $unblock->from_location_id === $destination->id
                    && ($transfer->metadata['status_before'] ?? null) === StockPallet::STATUS_BLOCKED
                    && ($transfer->metadata['status_after'] ?? null) === StockPallet::STATUS_BLOCKED
                    && ($unblock->metadata['status_before'] ?? null) === StockPallet::STATUS_BLOCKED
                    && ($unblock->metadata['status_after'] ?? null) === StockPallet::STATUS_AVAILABLE,
                'inventario.auditoria_liberacion' => $audit !== null && $event !== null && $unblock !== null
                    && $audit->correlation_id === $unblock->correlation_id && (int) $audit->user_id === $admin->id
                    && ($audit->metadata['operation_key'] ?? null) === $event->operation_key
                    && ($unblock->metadata['operation_key'] ?? null) === $event->operation_key,
                'cola.evaluacion_stock' => $this->isExpectedJob($job, (int) $primary->client_id, (int) $batch->item_id),
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed, 'release_hold');
        }

        return [
            'returnHeldReleaseState' => $primary->state, 'returnHeldReleaseLineState' => $part->state,
            'returnHeldReleaseEvents' => $events->count(), 'returnHeldReleaseReceipts' => $receipts->count(),
            'returnHeldReleaseNewStockMovements' => $ledger->count(), 'returnHeldReleaseGoodsReceipts' => 0,
            'returnHeldReleasePhysicalUnitsDelta' => 0, 'returnHeldReleaseAvailableUnitsDelta' => 2 * $count,
            'returnHeldReleaseEvidencePreserved' => true,
        ];
    }

    private function isExpectedJob(?object $job, int $clientId, int $itemId): bool
    {
        if ($job === null || (int) $job->attempts !== 0 || $job->reserved_at !== null) {
            return false;
        }
        $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);

        return ($payload['data']['commandName'] ?? null) === EvaluateStockAlertsJob::class
            && ($payload['data']['command'] ?? null) === serialize(new EvaluateStockAlertsJob($clientId, $itemId));
    }

    private function baseline(
        ReturnCase $primary, ReturnCase $other, ReturnLine $line, ReceiptQuarantineCase $hold,
        ?Collection $ledger = null, ?string $event = null, ?string $receipt = null, ?int $audit = null, ?int $job = null,
    ): array {
        $clients = [(int) $primary->client_id, (int) $other->client_id];
        $caseIds = [$primary->id, $other->id];
        $scoped = fn (string $table) => DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        $masked = static fn (Collection $rows, int $id, array $fields): Collection => $rows->map(
            fn (object $row): array => (int) $row->id === $id ? array_diff_key((array) $row, array_flip($fields)) : (array) $row,
        );
        $entries = $scoped('goods_receipts');
        $dispatches = $scoped('goods_dispatches');
        $dispatchLines = DB::table('goods_dispatch_lines')->whereIn('goods_dispatch_id', $dispatches->pluck('id'))->orderBy('id')->get();
        $locations = DB::table('locations')->whereIn('warehouse_id', [$primary->warehouse_id, $other->warehouse_id])->orderBy('id')->get();
        $private = Storage::disk('local');
        $files = [...$private->files('return-inspections'), ...$private->files('receipt-quarantine')];
        sort($files, SORT_STRING);
        $batches = $scoped('stock_pallets');
        $rows = [
            'expedientes' => $scoped('return_cases'),
            'lineas' => $masked(DB::table('return_lines')->whereIn('return_case_id', $caseIds)->orderBy('id')->get(), $line->id,
                ['state', 'decided_by', 'decision_reason', 'updated_at']),
            'eventos_previos' => DB::table('return_events')->whereIn('return_case_id', $caseIds)->when($event !== null,
                fn ($query) => $query->where('operation_key', '<>', $event))->orderBy('id')->get(),
            'acuses_previos' => DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)
                ->when($receipt !== null, fn ($query) => $query->where('operation_key', '<>', $receipt))->orderBy('operation_key')->get(),
            'auditoria_previa' => DB::table('audit_logs')->whereIn('client_id', $clients)
                ->when($audit !== null, fn ($query) => $query->where('id', '<>', $audit))->whereNotIn('event', [
                    'mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked',
                ])->orderBy('id')->get(),
            'movimientos_previos' => $scoped('inventory_movements')->whereNotIn('id', $ledger?->modelKeys() ?? [])->values(),
            'partidas' => $masked($batches, (int) $hold->stock_pallet_id,
                ['status', 'stock_category', 'blocked_reason', 'location_id', 'location_text', 'updated_at']),
            'cuarentenas' => $masked(DB::table('receipt_quarantine_cases')->whereIn('goods_receipt_id', $entries->pluck('id'))->orderBy('id')->get(),
                $hold->id, ['status', 'release_reason', 'release_operation_key', 'released_at', 'released_by', 'updated_at']),
            'entradas' => $entries,
            'lineas_entrada' => DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', $entries->pluck('id'))->orderBy('id')->get(),
            'expediciones' => $dispatches,
            'lineas_expedicion' => $dispatchLines,
            'asignaciones_expedicion' => DB::table('goods_dispatch_line_allocations')->whereIn('goods_dispatch_line_id', $dispatchLines->pluck('id'))->orderBy('id')->get(),
            'manifiestos' => $scoped('dispatch_manifests'), 'reservas' => $scoped('stock_reservations'), 'ambitos' => $scoped('operational_task_scopes'),
            'ubicaciones' => $locations,
            'capacidad' => DB::table('location_capacity_settings')->whereIn('location_id', $locations->pluck('id'))->orderBy('location_id')->get(),
            'unidades_logisticas' => $scoped('logistic_units'),
            'empleos_previos' => DB::table('jobs')->when($job !== null, fn ($query) => $query->where('id', '<>', $job))->orderBy('id')->get(),
            'avisos' => DB::table('notifications')->orderBy('id')->get(),
            'entregas' => DB::table('notification_deliveries')->orderBy('id')->get(),
            'archivos_privados' => $files,
        ];

        return array_map(fn (mixed $rows): string => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)), $rows);
    }

    public function close(): array
    {
        $closed = $this->portal->close();

        return [
            'returnHeldReleaseClientsArchived' => $closed['retiredClients'], 'returnHeldReleaseAccountsRetired' => $closed['retiredAccounts'],
            'returnHeldReleaseSessionsRevoked' => $closed['revokedSessions'], 'returnHeldReleaseScopesRetired' => $closed['retiredScopes'],
        ];
    }

    private function supervisor(): User
    {
        return User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)->sole();
    }
}
