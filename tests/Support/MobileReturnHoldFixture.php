<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use App\Support\Stock\LotNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class MobileReturnHoldFixture
{
    private const REASON = 'Retencion sintetica de dos unidades con dano documentado';

    private readonly MobilePortalReturnLabFixture $portal;

    private readonly MobileReturnReintegrationStockFixture $stock;

    public function __construct(string $cohort)
    {
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, intake: 'hold');
        $this->stock = new MobileReturnReintegrationStockFixture($cohort, hold: true);
    }

    public function seed(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            $actors = $this->portal->seed();
            $cases = $this->portal->intakeCases();
            $primary = $cases['own'];
            $other = $cases['other'];
            $admin = $this->actor('administracion');
            foreach ($cases as $side => $case) {
                MobileReturnEvidenceFixture::prepareDamagedReturn($case, $admin, $this->actor($side === 'own' ? 'almacen' : 'almacen2'));
            }
            $destinations = $this->stock->seed($primary, $other, $admin);
            $line = $primary->lines()->sole();
            $baseline = $this->baseline([]);
            $this->audit($baseline, false);

            return [
                'returnId' => $primary->public_id, 'reference' => $primary->external_reference,
                'dispatchReference' => $primary->dispatch->dispatchNumber(),
                'clientId' => (string) $primary->client_id, 'warehouseId' => (string) $primary->warehouse_id,
                'lineId' => (string) $line->id, 'units' => $line->expected_units, 'receivedUnits' => $line->received_units,
                'classification' => $line->classification, 'lot' => $line->movement->lot, 'reason' => self::REASON, 'requiresClientDecision' => true,
                'otherReturnId' => $other->public_id, 'otherReference' => $other->external_reference, 'otherLineId' => (string) $other->lines()->sole()->id,
                'otherClientId' => (string) $other->client_id, 'otherWarehouseId' => (string) $other->warehouse_id,
                'ownerLogin' => $actors['ownerLogin'], 'otherOwnerLogin' => $actors['otherLogin'], 'baseline' => $baseline,
            ] + $destinations;
        }), [EvaluateStockAlertsJob::class]);
    }

    public function audit(array $expected, bool $consumerStarted): array
    {
        $cases = $this->portal->intakeCases();
        $primary = $cases['own'];
        $other = $cases['other'];
        $line = $primary->lines()->sole();
        $admin = $this->actor('administracion');
        $clients = [$primary->client_id, $other->client_id];
        $events = $primary->events()->where('action', 'decide')->get();
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)->get();
        $footprint = $this->stock->audit($primary, $other, $admin, $consumerStarted);
        $actual = $this->baseline($footprint);
        $count = (int) $consumerStarted;
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'retencion.un_evento' => $events->count() === $count,
            'retencion.un_acuse' => $receipts->count() === $count,
            'ajena.sin_decision' => ! $other->events()->where('action', 'decide')->exists(),
            'ajena.supervisor_fuera_de_ambito' => ! OperationalTaskScope::query()->where('user_id', $admin->id)
                ->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)->where('enabled', true)->exists(),
            'stock.movimientos_exactos' => InventoryMovement::query()->whereIn('client_id', $clients)->count() === 2 + $count
                && InventoryMovement::query()->whereIn('client_id', $clients)->where('movement_type', InventoryMovement::DISPATCH)->count() === 2,
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach ($cases as $side => $case) {
            $part = $case->lines()->sole();
            $state = $side === 'own' && $consumerStarted ? 'held' : 'inspected';
            $owner = User::query()->findOrFail($case->created_by);
            $detail = app(ClientReturns::class)->detail($owner, $case->public_id);
            $json = json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $checks[$side.'.expediente'] = $case->state === 'inspection' && $case->arrived_at !== null && $case->authorized_at !== null
                && $case->closed_at === null && $case->requires_client_decision && ! $case->events()->where('action', 'client_decision')->exists();
            $checks[$side.'.linea'] = $part->state === $state && $part->classification === 'damaged'
                && $part->goods_receipt_id === ($state === 'held' ? $footprint['receipt'] : null)
                && $part->expected_units === 3 && $part->received_units === 2 && $part->defect === MobileReturnEvidenceFixture::INSPECTION_REASON
                && ($part->observations['lot'] ?? null) === LotNormalizer::normalize($part->movement->lot);
            $checks[$side.'.portal'] = $detail['state'] === 'inspection' && count($detail['lines']) === 1
                && $detail['lines'][0]['state'] === $state && $detail['lines'][0]['received_units'] === 2
                && array_column($detail['communications'], 'kind') === ['requested'] && is_string($part->evidence_path)
                && ! str_contains($json, $part->evidence_path) && ! str_contains($json, MobileReturnEvidenceFixture::SHA256)
                && ! str_contains($json, self::REASON) && ! str_contains($json, 'application/pdf');
            foreach (MobileReturnEvidenceFixture::audit($part, true) as $name => $valid) {
                $checks[$side.'.'.$name] = $valid;
            }
        }
        if ($consumerStarted) {
            $event = $events->first();
            $receipt = $receipts->first();
            $hold = ReceiptQuarantineCase::query()->find($footprint['quarantine']);
            $before = $event?->details['before'] ?? [];
            $after = $event?->details['after'] ?? [];
            $checks['retencion.evento_canonico'] = $event !== null && (int) $event->return_line_id === $line->id
                && (int) $event->user_id === $admin->id && $event->visibility === 'internal'
                && $event->message === self::REASON && ($event->details['outcome'] ?? null) === 'hold'
                && ($before['state'] ?? null) === 'inspected' && ($after['state'] ?? null) === 'held'
                && ($after['classification'] ?? null) === 'damaged' && ($after['expected_units'] ?? null) === 3
                && ($after['received_units'] ?? null) === 2 && ($after['goods_receipt_id'] ?? null) === $footprint['receipt']
                && (int) $line->decided_by === $admin->id && $line->decision_reason === self::REASON;
            $checks['retencion.acuse_y_correlacion'] = $receipt !== null && $event !== null && $hold !== null && $receipt->operation === 'returns.hold'
                && (int) $receipt->subject_id === $line->id && (int) $receipt->actor_id === $admin->id
                && (int) $receipt->client_id === (int) $primary->client_id && (int) $receipt->warehouse_id === (int) $primary->warehouse_id
                && Str::isUuid($receipt->operation_key) && $receipt->operation_key === $hold->operation_key
                && $receipt->operation_key === $event->operation_key && $receipt->correlation_id === $event->operation_key
                && $receipt->completed_at !== null && (string) $receipt->completed_at === (string) $event->getRawOriginal('created_at');
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed, 'hold');
        }

        return [
            'returnHoldState' => $primary->state, 'returnHoldLineState' => $line->state, 'returnHoldClassification' => $line->classification,
            'returnHoldReceivedUnits' => $line->received_units, 'returnHoldEvents' => $events->count(),
            'returnHoldReceipts' => $receipts->count(), 'returnHoldNewStockMovements' => $count, 'returnHoldGoodsReceipts' => $count,
            'returnHoldPhysicalUnitsDelta' => $count * 2, 'returnHoldAvailableUnitsDelta' => 0, 'returnHoldEvidencePreserved' => true,
        ];
    }

    private function baseline(array $footprint): array
    {
        $private = Storage::disk('local');
        $files = [...$private->files('return-inspections'), ...$private->files('receipt-quarantine')];
        sort($files, SORT_STRING);

        return $this->portal->intakeBaseline($footprint) + ['archivos_privados' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR))];
    }

    public function close(): array
    {
        $closed = $this->portal->close();

        return [
            'returnHoldClientsArchived' => $closed['retiredClients'], 'returnHoldAccountsRetired' => $closed['retiredAccounts'],
            'returnHoldSessionsRevoked' => $closed['revokedSessions'], 'returnHoldScopesRetired' => $closed['retiredScopes'],
        ];
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
