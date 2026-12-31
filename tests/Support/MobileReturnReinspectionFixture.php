<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\EvaluateStockAlertsJob;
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
use App\Services\Mobile\MobilePortalReturnDisposition;
use App\Services\Mobile\MobileReturnDisposition;
use App\Services\Mobile\MobileReturnReinspection;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use App\Services\Stock\StockAvailability;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileReturnReinspectionFixture
{
    public const REINSPECTION_REASON = 'Reinspección sintética confirma dos unidades conformes';

    private const HOLD_REASON = 'Retención previa de dos unidades con evidencia sintética';

    private readonly MobilePortalReturnLabFixture $portal;

    public function __construct(private readonly string $cohort)
    {
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, intake: 'reinspect');
    }

    public function queueName(): string
    {
        return 'mobile-return-reinspection-'.strtolower($this->cohort);
    }

    public function usesDedicatedQueue(): bool
    {
        return config('queue.default') === 'database'
            && config('queue.connections.database.connection') === config('database.default')
            && config('queue.connections.database.table') === 'jobs'
            && config('queue.connections.database.queue') === $this->queueName();
    }

    /** @return array{cases: array<string, ReturnCase>, actors: array, operator: User, otherOperator: User} */
    public function prepare(): array
    {
        return Queue::fakeFor(fn (): array => DB::transaction(function (): array {
            $actors = $this->portal->seed();
            $cases = $this->portal->intakeCases();
            $admin = $this->actor('administracion');
            $operator = $this->actor('almacen');
            $otherOperator = $this->actor('almacen2');
            foreach (['own' => $operator, 'other' => $otherOperator] as $side => $worker) {
                MobileReturnEvidenceFixture::prepareDamagedReturn($cases[$side], $admin, $worker);
                $this->hold($cases[$side], $admin);
            }
            $primary = $cases['own'];
            app(ReturnWorkflow::class)->execute($admin, $primary, 'close', [
                'operation_key' => (string) Str::uuid(), 'reason' => 'Cierre sintético previo con retención activa',
            ]);
            $primary->refresh();

            return compact('cases', 'actors', 'operator', 'otherOperator');
        }, 3), [EvaluateStockAlertsJob::class]);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            ['cases' => $cases, 'actors' => $actors, 'operator' => $operator, 'otherOperator' => $otherOperator] = $this->prepare();
            $primary = $cases['own'];
            $other = $cases['other'];
            $line = $primary->lines()->sole();
            $baseline = $this->baseline($cases);
            $this->audit($baseline);

            return [
                'returnId' => $primary->public_id, 'lineId' => (string) $line->id,
                'quarantineId' => (string) $line->receipt->quarantineCases()->sole()->id,
                'clientId' => (string) $primary->client_id, 'warehouseId' => (string) $primary->warehouse_id,
                'reference' => $primary->external_reference, 'dispatchReference' => $primary->dispatch->dispatchNumber(),
                'receivedUnits' => $line->received_units, 'classification' => $line->classification, 'caseState' => $primary->state,
                'reason' => self::REINSPECTION_REASON,
                'operatorLogin' => $operator->email, 'peerLogin' => $actors['peerLogin'], 'otherOperatorLogin' => $otherOperator->email,
                'otherReturnId' => $other->public_id, 'otherLineId' => (string) $other->lines()->sole()->id, 'otherReference' => $other->external_reference,
                'otherClientId' => (string) $other->client_id, 'otherWarehouseId' => (string) $other->warehouse_id,
                'ownerLogin' => $actors['ownerLogin'], 'delegateLogin' => $actors['delegateLogin'], 'otherOwnerLogin' => $actors['otherLogin'],
                'fileBytes' => MobileReturnEvidenceFixture::SIZE, 'fileSha256' => MobileReturnEvidenceFixture::SHA256,
                'baseline' => $baseline, 'queue' => $this->queueName(),
            ];
        }, 3);
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted = false): array
    {
        $cases = $this->portal->intakeCases();
        $primary = $cases['own'];
        $other = $cases['other'];
        $operator = $this->actor('almacen');
        $otherOperator = $this->actor('almacen2');
        $line = $primary->lines()->sole();
        $clients = [(int) $primary->client_id, (int) $other->client_id];
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)->orderBy('client_id')->orderBy('operation_key')->get();
        $prior = $receipts->where('operation', MobileReturnDisposition::Hold->capability());
        $new = $receipts->where('operation', MobileReturnReinspection::OPERATION);
        $events = $primary->events()->where('action', 'inspect')->get()
            ->filter(fn ($event): bool => ($event->details['held_reinspection'] ?? null) === true);
        $count = (int) $consumerStarted;
        $event = $events->first();
        $proof = $new->first();
        $hold = $line->receipt?->quarantineCases()->sole();
        $actual = $this->baseline($cases);
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'reinspeccion.evento_acuse_unicos' => $events->count() === $count && $new->count() === $count && $receipts->count() === 2 + $count,
            'retenciones.acuses_previos' => $prior->count() === 2 && $prior->pluck('client_id')->map(fn ($id): int => (int) $id)->all() === $clients,
            'inventario.movimientos_de_preparacion' => InventoryMovement::query()->whereIn('client_id', $clients)->count() === 4
                && InventoryMovement::query()->whereIn('client_id', $clients)->where('movement_type', InventoryMovement::RECEIPT)->count() === 2,
            'pares.operarios_separados' => $this->allows($operator, $primary) && ! $this->allows($operator, $other)
                && ! $this->allows($otherOperator, $primary) && $this->allows($otherOperator, $other),
            'cola.privada_vacia' => $this->usesDedicatedQueue()
                && ! DB::table('jobs')->where('queue', $this->queueName())->exists()
                && ! DB::table('failed_jobs')->where('queue', $this->queueName())->exists(),
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        if ($consumerStarted) {
            $checks += [
                'reinspeccion.evento_canonico' => $event !== null && $hold !== null
                    && (int) $event->return_line_id === $line->id && (int) $event->user_id === $operator->id
                    && $event->visibility === 'internal' && $event->message === self::REINSPECTION_REASON && $event->message === $line->defect
                    && ($event->details['evidence_retained'] ?? null) === true
                    && ($event->details['quarantine_id'] ?? null) === $hold->id
                    && ($event->details['before']['state'] ?? null) === 'held'
                    && ($event->details['before']['classification'] ?? null) === 'damaged'
                    && ($event->details['before']['observations'] ?? null) == $line->observations
                    && ($event->details['after']['state'] ?? null) === 'held'
                    && ($event->details['after']['classification'] ?? null) === 'conforming'
                    && ($event->details['after']['received_units'] ?? null) === 2,
                'reinspeccion.acuse_propio' => $proof !== null && $event !== null && $proof->completed_at !== null
                    && (int) $proof->actor_id === $operator->id && (int) $proof->subject_id === $line->id
                    && (int) $proof->client_id === $primary->client_id && (int) $proof->warehouse_id === $primary->warehouse_id
                    && $proof->operation_key === $event->operation_key && $proof->correlation_id === $event->operation_key,
            ];
        }
        foreach ($cases as $side => $case) {
            $part = $case->lines()->sole();
            $state = $side === 'own' ? 'closed' : 'inspection';
            $classification = $side === 'own' && $consumerStarted ? 'conforming' : 'damaged';
            $checks += $this->auditHeld($side, $case, $part, $state, $classification);
            $owner = User::query()->findOrFail($case->created_by);
            $detail = app(ClientReturns::class)->detail($owner, $case->public_id);
            $json = json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $checks[$side.'.portal_sin_evidencia'] = $detail['state'] === $state && ($detail['lines'][0]['state'] ?? null) === 'held'
                && is_string($part->evidence_path) && ! str_contains($json, $part->evidence_path)
                && ! str_contains($json, MobileReturnEvidenceFixture::SHA256) && ! str_contains($json, 'application/pdf')
                && ! str_contains($json, self::REINSPECTION_REASON);
            foreach (MobileReturnEvidenceFixture::audit($part, true) as $name => $valid) {
                $checks[$side.'.'.$name] = $valid;
            }
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed, 'reinspect');
        }

        return [
            'returnReinspectionConsumerStarted' => $consumerStarted, 'returnReinspectionEvents' => $count, 'returnReinspectionReceipts' => $count,
            'returnReinspectionPriorHolds' => $prior->count(), 'returnReinspectionRetainedUnits' => (int) $line->received_units,
            'returnReinspectionNewStockMovements' => 0, 'returnReinspectionNewGoodsReceipts' => 0, 'returnReinspectionNewJobs' => 0,
        ];
    }

    public function close(): array
    {
        $closed = $this->portal->close();

        return [
            'returnReinspectionClientsArchived' => $closed['retiredClients'], 'returnReinspectionAccountsRetired' => $closed['retiredAccounts'],
            'returnReinspectionSessionsRevoked' => $closed['revokedSessions'], 'returnReinspectionScopesRetired' => $closed['retiredScopes'],
        ];
    }

    private function hold(ReturnCase $case, User $admin): void
    {
        $destination = Location::query()->create([
            'warehouse_id' => $case->warehouse_id, 'code' => 'RET-CUARENTENA',
            'name' => 'Cuarentena sintética de reinspección', 'active' => true,
        ]);
        LocationCapacitySetting::query()->create([
            'location_id' => $destination->id, 'version' => 1,
            'facts' => app(LocationAccreditation::class)->attribute([
                'use' => ['status' => 'accredited', 'value' => 'quarantine'],
                'product_units' => ['status' => 'accredited', 'value' => 12],
            ], [], $admin),
        ]);
        $service = app(MobilePortalReturnDisposition::class);
        $line = $case->lines()->sole();
        $page = $service->page($admin, $case->client_id, $case->warehouse_id, 1, 25, MobileReturnDisposition::Hold);
        $candidate = $page['items'][0] ?? [];
        if (count($page['items']) !== 1 || ($candidate['caseId'] ?? null) !== $case->public_id || ($candidate['lineId'] ?? null) !== (string) $line->id) {
            throw new RuntimeException('Falta la candidatura exacta para la retención sintética.');
        }
        $service->decide($admin, $case->public_id, $line->id, (string) Str::uuid(), $candidate['precondition'],
            $destination->id, self::HOLD_REASON, MobileReturnDisposition::Hold);
    }

    /** @return array<string, bool> */
    private function auditHeld(string $side, ReturnCase $case, ReturnLine $line, string $state, string $classification): array
    {
        $receipt = $line->receipt;
        $hold = $receipt?->quarantineCases()->sole();
        $batch = $hold?->stockPallet;

        return [
            $side.'.expediente' => $case->state === $state && ($case->closed_at !== null) === ($state === 'closed')
                && $case->authorized_at !== null && $case->arrived_at !== null && $case->requires_client_decision
                && ! $case->events()->where('action', 'client_decision')->exists(),
            $side.'.composicion' => $line->state === 'held' && $line->classification === $classification
                && $line->expected_units === 3 && $line->received_units === 2 && $line->decision_reason === self::HOLD_REASON
                && ($line->observations['lot'] ?? null) === $line->movement->lot
                && ($line->observations['units_per_pallet'] ?? null) === 10
                && ($line->observations['pallet_count'] ?? null) === 0 && ($line->observations['peaks'] ?? null) === [2],
            $side.'.retencion' => $hold !== null && $hold->status === ReceiptQuarantineCase::HELD
                && $hold->released_at === null && $hold->held_at !== null && $hold->quantity_units === 2
                && $hold->evidence_path === $line->evidence_path && $hold->evidence_hash === $line->evidence_hash
                && $receipt->isConfirmed() && $receipt->hasStockApplied()
                && $batch !== null && $batch->active && $batch->status === StockPallet::STATUS_BLOCKED
                && (int) $batch->quantity_units === 2 && app(StockAvailability::class)->eligibleUnits($batch) === 0,
        ];
    }

    /** @param array<string, ReturnCase> $cases */
    private function baseline(array $cases): array
    {
        $private = Storage::disk('local');
        $files = [...$private->files('return-inspections'), ...$private->files('receipt-quarantine')];
        sort($files, SORT_STRING);
        $clients = array_map(fn (ReturnCase $case): int => (int) $case->client_id, $cases);
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)
            ->where('operation', '<>', MobileReturnReinspection::OPERATION)->orderBy('client_id')->orderBy('operation_key')->get();

        return $this->portal->intakeBaseline() + [
            'acuse_previos' => hash('sha256', json_encode($receipts, JSON_THROW_ON_ERROR)),
            'archivos_privados' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR)),
        ];
    }

    private function allows(User $actor, ReturnCase $case): bool
    {
        return OperationalTaskScope::query()->where('user_id', $actor->id)->where('client_id', $case->client_id)
            ->where('warehouse_id', $case->warehouse_id)->where('enabled', true)->exists();
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
