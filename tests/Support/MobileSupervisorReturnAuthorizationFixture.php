<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\InventoryMovement;
use App\Models\ReturnEvent;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use App\Support\Stock\LotNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class MobileSupervisorReturnAuthorizationFixture
{
    private const REASON = 'Autorizacion de devolucion de tres unidades';

    private const DECLINE_REASON = 'Denegacion sintetica antes de recibir las tres unidades solicitadas';

    private const ARRIVAL_REASON = 'Llegada sintetica de devolucion de tres unidades';

    private const RECEIVING_REASON = 'Recibidas dos de tres unidades en la devolucion sintetica';

    private const RECEIVED_UNITS = 2;

    private const INSPECTION_REASON = 'Inspeccion conforme de las dos unidades de ensayo';

    private const EVIDENCE_REASON = 'Dano sintetico acreditado en las dos unidades inspeccionadas';

    private const UNITS_PER_PALLET = 10;

    private const DECISION_REASON = 'Conformidad sintetica del titular tras inspeccion';

    private const REINTEGRATION_REASON = 'Reincorporacion sintetica de dos unidades conformes';

    private readonly string $reason;

    private readonly string $metricPrefix;

    private readonly MobilePortalReturnLabFixture $portal;

    private readonly ?MobileReturnReintegrationStockFixture $reintegration;

    public function __construct(string $cohort, private readonly string $action = 'authorize')
    {
        [$this->reason, $this->metricPrefix] = match ($action) {
            'authorize' => [self::REASON, 'supervisorReturnAuthorization'],
            'decline' => [self::DECLINE_REASON, 'returnDecline'],
            'arrive' => [self::ARRIVAL_REASON, 'returnArrival'],
            'receive' => [self::RECEIVING_REASON, 'returnReceiving'],
            'inspect' => [self::INSPECTION_REASON, 'returnInspection'],
            'inspect_evidence' => [self::EVIDENCE_REASON, 'returnInspectionEvidence'],
            'client_decision' => [self::DECISION_REASON, 'portalReturnDecision'],
            'decide' => [self::REINTEGRATION_REASON, 'returnReintegration'],
            default => throw new InvalidArgumentException('Acción de prueba de devolución inválida.'),
        };
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, intake: $action);
        $this->reintegration = $action === 'decide' ? new MobileReturnReintegrationStockFixture($cohort) : null;
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $actors = $this->portal->seed();
            $cases = $this->portal->intakeCases();
            $destinations = [];
            if (! in_array($this->action, ['authorize', 'decline'], true)) {
                $admin = User::query()->where('email', 'administracion@mobile-lab.test')->sole();
                foreach ($cases as $side => $case) {
                    app(ReturnWorkflow::class)->execute($admin, $case, 'authorize', [
                        'operation_key' => (string) Str::uuid(), 'reason' => self::REASON, 'requires_client_decision' => true,
                    ]);
                    if (in_array($this->action, ['receive', 'inspect', 'inspect_evidence', 'client_decision', 'decide'], true)) {
                        $operator = $this->warehouseActor($side);
                        app(ReturnWorkflow::class)->execute($operator, $case, 'arrive', [
                            'operation_key' => (string) Str::uuid(), 'reason' => self::ARRIVAL_REASON,
                        ]);
                        if ($this->action !== 'receive') {
                            $line = $case->lines()->sole();
                            app(ReturnWorkflow::class)->execute($operator, $case, 'receive', [
                                'operation_key' => (string) Str::uuid(), 'line_id' => $line->id,
                                'received' => self::RECEIVED_UNITS, 'reason' => self::RECEIVING_REASON,
                            ]);
                        }
                        if ($this->action === 'client_decision' || $this->reintegration !== null) {
                            app(ReturnWorkflow::class)->execute($operator, $case, 'inspect', [
                                'operation_key' => (string) Str::uuid(), 'line_id' => $line->id,
                                'classification' => 'conforming', 'lot' => $line->movement->lot, 'reason' => self::INSPECTION_REASON,
                            ] + ($this->reintegration === null ? [] : [
                                'units_per_pallet' => self::UNITS_PER_PALLET, 'pallet_count' => 0, 'peak_quantities' => (string) self::RECEIVED_UNITS,
                            ]));
                        }
                        if ($this->reintegration !== null) {
                            $owner = User::query()->findOrFail($case->created_by);
                            app(ClientReturns::class)->respond($owner, $case->public_id, 'approved', self::DECISION_REASON, (string) Str::uuid());
                        }
                    }
                }
                $destinations = $this->reintegration?->seed($cases['own'], $cases['other'], $admin) ?? [];
            }
            $primary = $cases['own'];
            $control = $cases['other'];
            $line = $primary->lines()->sole();
            $baseline = $this->portal->intakeBaseline();
            $this->audit($baseline, false);

            return [
                'returnId' => $primary->public_id, 'reference' => $primary->external_reference,
                'dispatchReference' => $primary->dispatch->dispatchNumber(),
                'clientId' => (string) $primary->client_id, 'warehouseId' => (string) $primary->warehouse_id,
                'otherReturnId' => $control->public_id, 'otherReference' => $control->external_reference,
                'otherClientId' => (string) $control->client_id, 'otherWarehouseId' => (string) $control->warehouse_id,
                'ownerLogin' => $actors['ownerLogin'], 'otherOwnerLogin' => $actors['otherLogin'],
                'units' => $line->expected_units, 'reason' => $this->reason, 'requiresClientDecision' => $this->action !== 'decline',
                'baseline' => $baseline,
            ] + (in_array($this->action, ['receive', 'inspect', 'inspect_evidence', 'decide'], true) ? [
                'lineId' => (string) $line->id, 'otherLineId' => (string) $control->lines()->sole()->id, 'receivedUnits' => self::RECEIVED_UNITS,
            ] : []) + ($this->action === 'client_decision' ? [
                'delegateLogin' => $actors['delegateLogin'], 'outcome' => 'approved', 'receivedUnits' => self::RECEIVED_UNITS,
            ] : []) + (in_array($this->action, ['inspect', 'inspect_evidence', 'decide'], true) ? [
                'lot' => $line->movement->lot, 'unitsPerPallet' => self::UNITS_PER_PALLET, 'palletCount' => 0, 'peakQuantities' => (string) self::RECEIVED_UNITS,
            ] : []) + ($this->action === 'inspect_evidence' ? [
                'classification' => 'damaged',
            ] : []) + ($this->action === 'decline' ? ['lineCount' => $primary->lines()->count()] : []) + $destinations;
        }, 3);
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $cases = $this->portal->intakeCases();
        $primary = $cases['own'];
        $control = $cases['other'];
        $clientIds = [$primary->client_id, $control->client_id];
        $admin = User::query()->where('email', 'administracion@mobile-lab.test')->sole();
        $decision = $this->action === 'client_decision';
        $evidence = $this->action === 'inspect_evidence';
        $inspection = $this->action === 'inspect' || $evidence;
        $reintegration = $this->reintegration !== null;
        $actor = match ($this->action) {
            'authorize', 'decline', 'decide' => $admin,
            'client_decision' => User::query()->findOrFail($primary->created_by),
            default => $this->warehouseActor('own'),
        };
        $primaryLine = $this->action === 'receive' || $inspection || $reintegration ? $primary->lines()->sole() : null;
        $events = ReturnEvent::query()->whereIn('return_case_id', [$primary->id, $control->id])->where('action', $evidence ? 'inspect' : $this->action)->get();
        $operations = DB::table('mobile_operation_receipts')->whereIn('client_id', $clientIds)->get();
        $footprint = $this->reintegration?->audit($primary, $control, $admin, $consumerStarted) ?? [];
        $actual = $this->portal->intakeBaseline($footprint);
        $checks = ['base.campos' => count($expected) === count($actual)];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach ($cases as $side => $case) {
            $line = $case->lines()->sole();
            $movement = InventoryMovement::query()->findOrFail($line->inventory_movement_id);
            $owner = User::query()->findOrFail($case->created_by);
            $portal = app(ClientReturns::class);
            $detail = $portal->detail($owner, $case->public_id);
            $changed = $side === 'own' && $consumerStarted;
            $portalState = match ($this->action) {
                'authorize' => $changed ? 'authorized' : 'requested',
                'decline' => $changed ? 'declined' : 'requested',
                'arrive' => $changed ? 'inspection' : 'authorized',
                'receive', 'inspect', 'inspect_evidence', 'client_decision', 'decide' => 'inspection',
            };
            $arrived = $portalState === 'inspection';
            $authorized = in_array($portalState, ['authorized', 'inspection'], true);
            $declined = $portalState === 'declined';
            $received = $decision || $inspection || $reintegration || ($this->action === 'receive' && $changed) ? self::RECEIVED_UNITS : null;
            $inspected = $decision || $reintegration || ($inspection && $changed);
            $accepted = $reintegration && $changed;
            $lineState = match (true) {
                $accepted => 'accepted',
                $inspected => 'inspected',
                $received !== null => 'pending',
                default => 'expected',
            };
            $hasDecision = ($decision && $changed) || $reintegration;
            $visibleEvents = $hasDecision ? ['requested', 'client_decision'] : ['requested'];
            $response = $detail['communications'][1] ?? [];
            $checks += [
                $side.'.solicitud_portal' => $case->portal_request_key !== null && $case->kind === 'announced'
                    && $case->events()->where('action', 'requested')->where('visibility', 'client')
                        ->where('operation_key', $case->portal_request_key)->where('user_id', $owner->id)->count() === 1,
                $side.'.origen_y_unidades' => $line->expected_units === 3 && $movement->movement_type === InventoryMovement::DISPATCH
                    && (int) $movement->client_id === (int) $case->client_id && (int) $movement->from_warehouse_id === (int) $case->warehouse_id
                    && (int) $movement->source_id === (int) $case->goods_dispatch_id && $movement->source_type === $case->dispatch->getMorphClass(),
                $side.'.linea' => ($case->arrived_at !== null) === $arrived && ($case->closed_at !== null) === $declined
                    && $line->received_units === $received && $line->goods_receipt_id === ($accepted ? $footprint['receipt'] : null)
                    && $line->state === $lineState
                    && $line->classification === ($inspected ? ($evidence ? 'damaged' : 'conforming') : null),
                $side.'.estado' => $case->state === $portalState && ($case->authorized_at !== null) === $authorized
                    && $case->requires_client_decision === $authorized,
                $side.'.lectura_portal' => $detail['state'] === $portalState && ($detail['arrived_at'] !== null) === $arrived
                    && $detail['can_decide'] === ($inspected && ! $accepted)
                    && count($detail['lines']) === 1 && $detail['lines'][0]['expected_units'] === 3 && $detail['lines'][0]['received_units'] === $received
                    && $detail['lines'][0]['state'] === $lineState
                    && array_column($detail['communications'], 'kind') === $visibleEvents,
            ];
            if ($this->action === 'decline') {
                $checks[$side.'.sin_llegada_ni_autorizacion'] = ! $case->events()->whereIn('action', ['authorize', 'arrive', 'receive'])->exists()
                    && ($detail['closed_at'] !== null) === $declined;
            }
            if (! in_array($this->action, ['authorize', 'decline'], true)) {
                $checks[$side.'.autorizacion_wms'] = $case->events()->where('action', 'authorize')->where('visibility', 'internal')
                    ->where('user_id', $admin->id)->where('message', self::REASON)->count() === 1;
            }
            if ($this->action === 'receive' || $inspection || $decision || $reintegration) {
                $checks[$side.'.llegada_wms'] = $case->events()->where('action', 'arrive')->where('visibility', 'internal')
                    ->where('user_id', $this->warehouseActor($side)->id)->where('message', self::ARRIVAL_REASON)->count() === 1;
            }
            if ($inspection || $decision || $reintegration) {
                $operator = $this->warehouseActor($side);
                $checks[$side.'.recepcion_wms'] = $case->events()->where('action', 'receive')->where('return_line_id', $line->id)->where('visibility', 'internal')
                    ->where('user_id', $operator->id)->where('message', self::RECEIVING_REASON)->count() === 1;
            }
            if ($decision || $reintegration) {
                $checks[$side.'.inspeccion_wms'] = (int) $line->inspected_by === $operator->id
                    && $case->events()->where('action', 'inspect')->where('return_line_id', $line->id)->where('visibility', 'internal')
                        ->where('user_id', $operator->id)->where('message', self::INSPECTION_REASON)->count() === 1;
                $checks[$side.'.decision_visible'] = $hasDecision
                    ? ($response['outcome'] ?? null) === 'approved' && ($response['message'] ?? null) === self::DECISION_REASON
                    : $response === [];
            }
            if ($evidence) {
                foreach (MobileReturnEvidenceFixture::audit($line, $changed) as $name => $valid) {
                    $checks[$side.'.'.$name] = $valid;
                }
            }
        }
        $checks += [
            'inventario.entradas' => DB::table('goods_receipts')->whereIn('client_id', $clientIds)->count() === (int) isset($footprint['receipt']),
            'inventario.movimientos' => InventoryMovement::query()->whereIn('client_id', $clientIds)->count() === 2 + (int) isset($footprint['movement'])
                && InventoryMovement::query()->whereIn('client_id', $clientIds)->where('movement_type', InventoryMovement::DISPATCH)->count() === 2,
        ];
        if ($consumerStarted) {
            $event = $events->first();
            $receipt = $operations->first();
            $checks += [
                'operacion.evento_unico' => $events->count() === 1,
                'operacion.recibo_unico' => $operations->count() === 1,
                'operacion.evento_canonico' => $event !== null && (int) $event->return_case_id === $primary->id
                    && $event->return_line_id === $primaryLine?->id && (int) $event->user_id === $actor->id
                    && $event->visibility === ($decision ? 'client' : 'internal') && $event->message === $this->reason,
                'operacion.recibo_y_ambito' => $receipt !== null && $receipt->operation === match ($this->action) {
                    'client_decision' => 'portal.returns.decide',
                    'decide' => 'returns.reintegrate',
                    'inspect_evidence' => 'returns.inspect.evidence',
                    default => 'returns.'.$this->action,
                }
                    && (int) $receipt->subject_id === ($primaryLine?->id ?? $primary->id) && (int) $receipt->actor_id === $actor->id
                    && (int) $receipt->client_id === (int) $primary->client_id && (int) $receipt->warehouse_id === (int) $primary->warehouse_id
                    && ($receipt->inventory_movement_id === null
                        || ($reintegration && (int) $receipt->inventory_movement_id === $footprint['movement']))
                    && $event !== null && $receipt->completed_at !== null
                    && (string) $receipt->completed_at === (string) $event->getRawOriginal('created_at'),
                'operacion.correlacion' => $receipt !== null && $event !== null && Str::isUuid($receipt->operation_key)
                    && $receipt->operation_key === $event->operation_key && $receipt->correlation_id === $event->operation_key,
            ];
            if ($primaryLine !== null && ! $reintegration) {
                $before = $event?->details['before'] ?? [];
                $after = $event?->details['after'] ?? [];
                $checks['operacion.conteo'] = ($before['state'] ?? null) === ($inspection ? 'pending' : 'expected')
                    && array_key_exists('received_units', $before) && $before['received_units'] === ($inspection ? self::RECEIVED_UNITS : null)
                    && ($after['state'] ?? null) === ($inspection ? 'inspected' : 'pending')
                    && ($after['expected_units'] ?? null) === 3 && ($after['received_units'] ?? null) === self::RECEIVED_UNITS
                    && array_key_exists('goods_receipt_id', $after) && $after['goods_receipt_id'] === null;
                if ($inspection) {
                    $observations = $primaryLine->observations ?? [];
                    $checks['operacion.inspeccion'] = ($after['classification'] ?? null) === ($evidence ? 'damaged' : 'conforming')
                        && (int) $primaryLine->inspected_by === $actor->id && $primaryLine->defect === $this->reason;
                    $checks['operacion.lote'] = ($observations['lot'] ?? null) === LotNormalizer::normalize($primaryLine->movement->lot);
                    if ($evidence) {
                        $checks['operacion.evidencia'] = ($event?->details['evidence_recorded'] ?? null) === true;
                    } else {
                        $checks['operacion.composicion'] = ($observations['units_per_pallet'] ?? null) === self::UNITS_PER_PALLET
                            && ($observations['pallet_count'] ?? null) === 0 && ($observations['peaks'] ?? null) === [self::RECEIVED_UNITS];
                    }
                }
            }
            if ($reintegration) {
                $before = $event?->details['before'] ?? [];
                $after = $event?->details['after'] ?? [];
                $checks['operacion.reincorporada'] = ($event?->details['outcome'] ?? null) === 'accept'
                    && ($before['state'] ?? null) === 'inspected' && ($after['state'] ?? null) === 'accepted'
                    && ($after['classification'] ?? null) === 'conforming' && ($after['received_units'] ?? null) === self::RECEIVED_UNITS
                    && ($after['goods_receipt_id'] ?? null) === $footprint['receipt'] && (int) $primaryLine->decided_by === $admin->id
                    && $primaryLine->decision_reason === self::REINTEGRATION_REASON;
            }
            if ($decision) {
                $checks['operacion.conformidad'] = ($event?->details['outcome'] ?? null) === 'approved'
                    && ($event?->details['channel'] ?? null) === 'portal';
            }
        } else {
            $checks['inicio.sin_evento_ni_recibo'] = $events->isEmpty() && $operations->isEmpty();
        }

        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed, $this->action);
        }

        return [
            $this->metricPrefix.'State' => $primary->state,
            $this->metricPrefix.'Units' => 3, $this->metricPrefix.'Events' => $events->count(),
            $this->metricPrefix.'Receipts' => $operations->count(), $this->metricPrefix.'NewStockMovements' => (int) isset($footprint['movement']),
            $this->metricPrefix.'GoodsReceipts' => (int) isset($footprint['receipt']), $this->metricPrefix.'RequiresClientDecision' => $primary->requires_client_decision,
        ] + ($this->action === 'decline' ? ['returnDeclineClosed' => $primary->closed_at !== null] : []) + ($primaryLine === null ? [] : [$this->metricPrefix.'ReceivedUnits' => $primaryLine->received_units])
            + ($inspection ? [$this->metricPrefix.'LineState' => $primaryLine->state, $this->metricPrefix.'Classification' => $primaryLine->classification] : [])
            + ($evidence ? ['returnInspectionEvidenceStored' => $consumerStarted] : [])
            + ($reintegration ? ['returnReintegrationLineState' => $primaryLine->state, 'returnReintegrationUnitsDelta' => isset($footprint['movement']) ? self::RECEIVED_UNITS : 0] : [])
            + ($decision ? ['portalReturnDecisionOutcome' => $consumerStarted ? 'approved' : null] : []);
    }

    public function close(): array
    {
        $closed = $this->portal->close();

        return [
            $this->metricPrefix.'ClientsArchived' => $closed['retiredClients'],
            $this->metricPrefix.'AccountsRetired' => $closed['retiredAccounts'],
            $this->metricPrefix.'SessionsRevoked' => $closed['revokedSessions'],
            $this->metricPrefix.'ScopesRetired' => $closed['retiredScopes'],
        ];
    }

    private function warehouseActor(string $side): User
    {
        $name = $side === 'own' ? 'almacen' : 'almacen2';

        return User::query()->where('email', $name.'@mobile-lab.test')->sole();
    }
}
