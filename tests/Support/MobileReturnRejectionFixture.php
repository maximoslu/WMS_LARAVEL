<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\GoodsReceipt;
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
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Stock\LotNormalizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileReturnRejectionFixture
{
    private const REASON = 'Rechazo sintetico de dos unidades con dano documentado';

    private const INSPECTION = 'Dano sintetico acreditado en las dos unidades inspeccionadas';

    private readonly MobilePortalReturnLabFixture $portal;

    public function __construct(string $cohort)
    {
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, intake: 'reject');
    }

    public function seed(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            $actors = $this->portal->seed();
            $cases = $this->portal->intakeCases();
            $admin = $this->actor('administracion');
            foreach ($cases as $side => $case) {
                $this->prepare($case, $admin, $this->actor($side === 'other' ? 'almacen2' : 'almacen'));
            }
            $primary = $cases['own'];
            $other = $cases['other'];
            $held = $cases['held'];
            $line = $primary->lines()->sole();
            $heldLine = $held->lines()->sole();
            $this->hold($held, $heldLine, $admin);
            OperationalTaskScope::query()->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)
                ->where('user_id', $admin->id)->sole()->update(['enabled' => false]);
            $baseline = $this->portal->intakeBaseline();
            $this->audit($baseline, false);

            return [
                'returnId' => $primary->public_id, 'reference' => $primary->external_reference,
                'dispatchReference' => $primary->dispatch->dispatchNumber(),
                'clientId' => (string) $primary->client_id, 'warehouseId' => (string) $primary->warehouse_id,
                'lineId' => (string) $line->id, 'units' => $line->expected_units, 'receivedUnits' => $line->received_units,
                'classification' => $line->classification, 'lot' => $line->movement->lot, 'reason' => self::REASON,
                'requiresClientDecision' => true,
                'otherReturnId' => $other->public_id, 'otherReference' => $other->external_reference, 'otherLineId' => (string) $other->lines()->sole()->id,
                'otherClientId' => (string) $other->client_id, 'otherWarehouseId' => (string) $other->warehouse_id,
                'heldReturnId' => $held->public_id, 'heldLineId' => (string) $heldLine->id,
                'ownerLogin' => $actors['ownerLogin'], 'otherOwnerLogin' => $actors['otherLogin'], 'baseline' => $baseline,
            ];
        }), [EvaluateStockAlertsJob::class]);
    }

    private function prepare(ReturnCase $case, User $admin, User $operator): void
    {
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($admin, $case, 'authorize', [
            'operation_key' => (string) Str::uuid(), 'reason' => 'Autorizacion de devolucion de tres unidades', 'requires_client_decision' => true,
        ]);
        $workflow->execute($operator, $case, 'arrive', [
            'operation_key' => (string) Str::uuid(), 'reason' => 'Llegada sintetica de devolucion de tres unidades',
        ]);
        $line = $case->lines()->sole();
        $workflow->execute($operator, $case, 'receive', [
            'operation_key' => (string) Str::uuid(), 'line_id' => $line->id, 'received' => 2, 'reason' => 'Cotejo de dos unidades presentadas',
        ]);
        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('No se pudo preparar el PDF temporal de la cohorte.');
        }
        try {
            if (fwrite($file, MobileReturnEvidenceFixture::bytes()) !== MobileReturnEvidenceFixture::SIZE || ! fflush($file)) {
                throw new RuntimeException('El PDF temporal de la cohorte no está completo.');
            }
            $evidence = new UploadedFile(stream_get_meta_data($file)['uri'], 'inspeccion.pdf', 'application/pdf', test: true);
            $workflow->execute($operator, $case, 'inspect', [
                'operation_key' => (string) Str::uuid(), 'line_id' => $line->id,
                'classification' => 'damaged', 'lot' => $line->movement->lot, 'reason' => self::INSPECTION,
                'units_per_pallet' => 10, 'pallet_count' => 0, 'peak_quantities' => '2',
            ], $evidence);
        } finally {
            fclose($file);
        }
    }

    private function hold(ReturnCase $case, ReturnLine $line, User $admin): void
    {
        $location = Location::query()->create([
            'warehouse_id' => $case->warehouse_id, 'code' => 'RET-CUARENTENA', 'name' => 'Cuarentena sintética de devoluciones', 'active' => true,
        ]);
        $accreditation = app(LocationAccreditation::class);
        LocationCapacitySetting::query()->create([
            'location_id' => $location->id, 'version' => 1,
            'facts' => $accreditation->attribute([
                'use' => ['status' => 'accredited', 'value' => 'quarantine'],
                'product_units' => ['status' => 'accredited', 'value' => 12],
            ], [], $admin),
        ]);
        app(ReturnWorkflow::class)->execute($admin, $case, 'decide', [
            'operation_key' => (string) Str::uuid(), 'line_id' => $line->id,
            'outcome' => 'hold', 'location_id' => $location->id, 'reason' => 'Retencion sintetica de control',
        ]);
    }

    public function audit(array $expected, bool $consumerStarted): array
    {
        $cases = $this->portal->intakeCases();
        $primary = $cases['own'];
        $other = $cases['other'];
        $held = $cases['held'];
        $lines = array_map(fn (ReturnCase $case): ReturnLine => $case->lines()->sole(), $cases);
        $line = $lines['own'];
        $retained = $lines['held'];
        $admin = $this->actor('administracion');
        $clients = [$primary->client_id, $other->client_id];
        $events = $primary->events()->where('action', 'decide')->get();
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)->get();
        $hold = ReceiptQuarantineCase::query()->where('warehouse_id', $held->warehouse_id)->get();
        $quarantine = $hold->first();
        $receipt = $retained->receipt;
        $actual = $this->portal->intakeBaseline();
        $count = (int) $consumerStarted;
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'rechazo.un_evento' => $events->count() === $count,
            'rechazo.un_acuse' => $receipts->count() === $count,
            'ajena.sin_decision' => ! $other->events()->where('action', 'decide')->exists(),
            'ajena.supervisor_fuera_de_ambito' => ! OperationalTaskScope::query()->where('user_id', $admin->id)
                ->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)->where('enabled', true)->exists(),
            'stock.solo_entrada_previa_retenida' => GoodsReceipt::query()->whereIn('client_id', $clients)->count() === 1
                && $receipt !== null && $receipt->isConfirmed() && $receipt->hasStockApplied() && $line->goods_receipt_id === null,
            'stock.sin_movimientos_nuevos' => InventoryMovement::query()->whereIn('client_id', $clients)->count() === 3,
            'stock.retencion_previa' => $hold->count() === 1 && $quarantine->status === ReceiptQuarantineCase::HELD
                && (int) $quarantine->goods_receipt_id === $receipt?->id && $quarantine->quantity_units === 2
                && $quarantine->evidence_path === $retained->evidence_path && $quarantine->evidence_hash === MobileReturnEvidenceFixture::SHA256,
            'stock.solo_saldo_bloqueado' => (int) StockPallet::query()->whereIn('client_id', $clients)->sum('quantity_units') === 2
                && $quarantine !== null && StockPallet::query()->whereKey($quarantine->stock_pallet_id)
                    ->where('status', StockPallet::STATUS_BLOCKED)->where('quantity_units', 2)->where('lot', $retained->movement->lot)->exists(),
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach ($cases as $side => $case) {
            $part = $lines[$side];
            $state = match ($side) {
                'own' => $consumerStarted ? 'rejected' : 'inspected',
                'other' => 'inspected',
                'held' => 'held',
            };
            $owner = User::query()->findOrFail($case->created_by);
            $detail = app(ClientReturns::class)->detail($owner, $case->public_id);
            $detailJson = json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $checks[$side.'.expediente'] = $case->state === 'inspection' && $case->arrived_at !== null && $case->authorized_at !== null
                && $case->closed_at === null && $case->requires_client_decision && ! $case->events()->where('action', 'client_decision')->exists();
            $checks[$side.'.linea'] = $part->state === $state && $part->classification === 'damaged'
                && $part->expected_units === 3 && $part->received_units === 2 && $part->defect === self::INSPECTION
                && ($part->observations['lot'] ?? null) === LotNormalizer::normalize($part->movement->lot);
            $checks[$side.'.portal'] = $detail['state'] === 'inspection' && count($detail['lines']) === 1
                && $detail['lines'][0]['state'] === $state && $detail['lines'][0]['received_units'] === 2
                && array_column($detail['communications'], 'kind') === ['requested'] && is_string($part->evidence_path)
                && ! str_contains($detailJson, $part->evidence_path) && ! str_contains($detailJson, MobileReturnEvidenceFixture::SHA256)
                && ! str_contains($detailJson, self::REASON) && ! str_contains($detailJson, self::INSPECTION)
                && ! str_contains($detailJson, 'application/pdf');
            foreach (MobileReturnEvidenceFixture::audit($part, true) as $name => $valid) {
                $checks[$side.'.'.$name] = $valid;
            }
        }
        if ($consumerStarted) {
            $event = $events->first();
            $receipt = $receipts->first();
            $before = $event?->details['before'] ?? [];
            $after = $event?->details['after'] ?? [];
            $checks['rechazo.evento_canonico'] = $event !== null && (int) $event->return_line_id === $line->id
                && (int) $event->user_id === $admin->id && $event->visibility === 'internal'
                && $event->message === self::REASON && ($event->details['outcome'] ?? null) === 'reject'
                && ($before['state'] ?? null) === 'inspected' && ($after['state'] ?? null) === 'rejected'
                && ($after['classification'] ?? null) === 'damaged' && ($after['expected_units'] ?? null) === 3
                && ($after['received_units'] ?? null) === 2 && array_key_exists('goods_receipt_id', $after) && $after['goods_receipt_id'] === null
                && (int) $line->decided_by === $admin->id && $line->decision_reason === self::REASON;
            $checks['rechazo.acuse_y_correlacion'] = $receipt !== null && $event !== null && $receipt->operation === 'returns.reject'
                && (int) $receipt->subject_id === $line->id && (int) $receipt->actor_id === $admin->id
                && (int) $receipt->client_id === (int) $primary->client_id && (int) $receipt->warehouse_id === (int) $primary->warehouse_id
                && $receipt->inventory_movement_id === null && Str::isUuid($receipt->operation_key)
                && $receipt->operation_key === $event->operation_key && $receipt->correlation_id === $event->operation_key
                && $receipt->completed_at !== null && (string) $receipt->completed_at === (string) $event->getRawOriginal('created_at');
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed, 'reject');
        }

        return [
            'returnRejectionState' => $primary->state, 'returnRejectionLineState' => $line->state, 'returnRejectionClassification' => $line->classification,
            'returnRejectionReceivedUnits' => $line->received_units, 'returnRejectionEvents' => $events->count(),
            'returnRejectionReceipts' => $receipts->count(), 'returnRejectionNewStockMovements' => 0, 'returnRejectionGoodsReceipts' => 0,
            'returnRejectionHeldControl' => $retained->state, 'returnRejectionEvidencePreserved' => true,
        ];
    }

    public function close(): array
    {
        $closed = $this->portal->close();

        return [
            'returnRejectionClientsArchived' => $closed['retiredClients'], 'returnRejectionAccountsRetired' => $closed['retiredAccounts'],
            'returnRejectionSessionsRevoked' => $closed['revokedSessions'], 'returnRejectionScopesRetired' => $closed['retiredScopes'],
        ];
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
