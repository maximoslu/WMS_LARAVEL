<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\InventoryMovement;
use App\Models\ReturnEvent;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class MobileSupervisorReturnAuthorizationFixture
{
    private const REASON = 'Autorizacion de devolucion de tres unidades';

    private const ARRIVAL_REASON = 'Llegada sintetica de devolucion de tres unidades';

    private const RECEIVING_REASON = 'Recibidas dos de tres unidades en la devolucion sintetica';

    private const RECEIVED_UNITS = 2;

    private readonly string $reason;

    private readonly string $metricPrefix;

    private readonly MobilePortalReturnLabFixture $portal;

    public function __construct(string $cohort, private readonly string $action = 'authorize')
    {
        [$this->reason, $this->metricPrefix] = match ($action) {
            'authorize' => [self::REASON, 'supervisorReturnAuthorization'],
            'arrive' => [self::ARRIVAL_REASON, 'returnArrival'],
            'receive' => [self::RECEIVING_REASON, 'returnReceiving'],
            default => throw new InvalidArgumentException('Acción de prueba de devolución inválida.'),
        };
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, intake: $action);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $actors = $this->portal->seed();
            $cases = $this->portal->intakeCases();
            if ($this->action !== 'authorize') {
                $admin = User::query()->where('email', 'administracion@mobile-lab.test')->sole();
                foreach ($cases as $side => $case) {
                    app(ReturnWorkflow::class)->execute($admin, $case, 'authorize', [
                        'operation_key' => (string) Str::uuid(), 'reason' => self::REASON, 'requires_client_decision' => true,
                    ]);
                    if ($this->action === 'receive') {
                        $operator = $this->warehouseActor($side);
                        app(ReturnWorkflow::class)->execute($operator, $case, 'arrive', [
                            'operation_key' => (string) Str::uuid(), 'reason' => self::ARRIVAL_REASON,
                        ]);
                    }
                }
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
                'units' => $line->expected_units, 'reason' => $this->reason, 'requiresClientDecision' => true,
                'baseline' => $baseline,
            ] + ($this->action === 'receive' ? [
                'lineId' => (string) $line->id, 'otherLineId' => (string) $control->lines()->sole()->id, 'receivedUnits' => self::RECEIVED_UNITS,
            ] : []);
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
        $actor = $this->action === 'authorize' ? $admin : $this->warehouseActor('own');
        $primaryLine = $this->action === 'receive' ? $primary->lines()->sole() : null;
        $events = ReturnEvent::query()->whereIn('return_case_id', [$primary->id, $control->id])->where('action', $this->action)->get();
        $operations = DB::table('mobile_operation_receipts')->whereIn('client_id', $clientIds)->get();
        $actual = $this->portal->intakeBaseline();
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
                'arrive' => $changed ? 'inspection' : 'authorized',
                'receive' => 'inspection',
            };
            $arrived = $portalState === 'inspection';
            $authorized = $portalState !== 'requested';
            $received = $this->action === 'receive' && $changed ? self::RECEIVED_UNITS : null;
            $checks += [
                $side.'.solicitud_portal' => $case->portal_request_key !== null && $case->kind === 'announced'
                    && $case->events()->where('action', 'requested')->where('visibility', 'client')
                        ->where('operation_key', $case->portal_request_key)->where('user_id', $owner->id)->count() === 1,
                $side.'.origen_y_unidades' => $line->expected_units === 3 && $movement->movement_type === InventoryMovement::DISPATCH
                    && (int) $movement->client_id === (int) $case->client_id && (int) $movement->from_warehouse_id === (int) $case->warehouse_id
                    && (int) $movement->source_id === (int) $case->goods_dispatch_id && $movement->source_type === $case->dispatch->getMorphClass(),
                $side.'.linea' => ($case->arrived_at !== null) === $arrived && $case->closed_at === null
                    && $line->received_units === $received && $line->goods_receipt_id === null && $line->state === ($received === null ? 'expected' : 'pending'),
                $side.'.estado' => $case->state === $portalState && ($case->authorized_at !== null) === $authorized
                    && $case->requires_client_decision === $authorized,
                $side.'.lectura_portal' => $detail['state'] === $portalState && ($detail['arrived_at'] !== null) === $arrived && $detail['can_decide'] === false
                    && count($detail['lines']) === 1 && $detail['lines'][0]['expected_units'] === 3 && $detail['lines'][0]['received_units'] === $received
                    && array_column($detail['communications'], 'kind') === ['requested'],
            ];
            if ($this->action !== 'authorize') {
                $checks[$side.'.autorizacion_wms'] = $case->events()->where('action', 'authorize')->where('visibility', 'internal')
                    ->where('user_id', $admin->id)->where('message', self::REASON)->count() === 1;
            }
            if ($this->action === 'receive') {
                $checks[$side.'.llegada_wms'] = $case->events()->where('action', 'arrive')->where('visibility', 'internal')
                    ->where('user_id', $this->warehouseActor($side)->id)->where('message', self::ARRIVAL_REASON)->count() === 1;
            }
        }
        $checks += [
            'inventario.sin_recepcion' => ! DB::table('goods_receipts')->whereIn('client_id', $clientIds)->exists(),
            'inventario.solo_expediciones_iniciales' => InventoryMovement::query()->whereIn('client_id', $clientIds)->count() === 2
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
                    && $event->visibility === 'internal' && $event->message === $this->reason,
                'operacion.recibo_y_ambito' => $receipt !== null && $receipt->operation === 'returns.'.$this->action
                    && (int) $receipt->subject_id === ($primaryLine?->id ?? $primary->id) && (int) $receipt->actor_id === $actor->id
                    && (int) $receipt->client_id === (int) $primary->client_id && (int) $receipt->warehouse_id === (int) $primary->warehouse_id
                    && $receipt->inventory_movement_id === null
                    && $event !== null && $receipt->completed_at !== null
                    && (string) $receipt->completed_at === (string) $event->getRawOriginal('created_at'),
                'operacion.correlacion' => $receipt !== null && $event !== null && Str::isUuid($receipt->operation_key)
                    && $receipt->operation_key === $event->operation_key && $receipt->correlation_id === $event->operation_key,
            ];
            if ($primaryLine !== null) {
                $before = $event?->details['before'] ?? [];
                $after = $event?->details['after'] ?? [];
                $checks['operacion.conteo'] = ($before['state'] ?? null) === 'expected' && array_key_exists('received_units', $before)
                    && $before['received_units'] === null && ($after['state'] ?? null) === 'pending'
                    && ($after['expected_units'] ?? null) === 3 && ($after['received_units'] ?? null) === self::RECEIVED_UNITS
                    && array_key_exists('goods_receipt_id', $after) && $after['goods_receipt_id'] === null;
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
            $this->metricPrefix.'Receipts' => $operations->count(), $this->metricPrefix.'NewStockMovements' => 0,
            $this->metricPrefix.'GoodsReceipts' => 0, $this->metricPrefix.'RequiresClientDecision' => $primary->requires_client_decision,
        ] + ($primaryLine === null ? [] : ['returnReceivingReceivedUnits' => $primaryLine->received_units]);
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
