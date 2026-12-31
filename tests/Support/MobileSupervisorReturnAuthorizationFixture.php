<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\InventoryMovement;
use App\Models\ReturnEvent;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobileSupervisorReturnAuthorizationFixture
{
    private const OPERATION = 'returns.authorize';

    private const REASON = 'Autorizacion de devolucion de tres unidades';

    private readonly MobilePortalReturnLabFixture $portal;

    public function __construct(string $cohort)
    {
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, authorization: true);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $actors = $this->portal->seed();
            $cases = $this->portal->authorizationCases();
            $primary = $cases['own'];
            $control = $cases['other'];
            $baseline = $this->portal->authorizationBaseline();
            $this->audit($baseline, false);

            return [
                'returnId' => $primary->public_id, 'reference' => $primary->external_reference,
                'dispatchReference' => $primary->dispatch->dispatchNumber(),
                'clientId' => (string) $primary->client_id, 'warehouseId' => (string) $primary->warehouse_id,
                'otherReturnId' => $control->public_id, 'otherReference' => $control->external_reference,
                'otherClientId' => (string) $control->client_id, 'otherWarehouseId' => (string) $control->warehouse_id,
                'ownerLogin' => $actors['ownerLogin'], 'otherOwnerLogin' => $actors['otherLogin'],
                'units' => $primary->lines()->sole()->expected_units, 'reason' => self::REASON, 'requiresClientDecision' => true,
                'baseline' => $baseline,
            ];
        }, 3);
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $cases = $this->portal->authorizationCases();
        $primary = $cases['own'];
        $control = $cases['other'];
        $clientIds = [$primary->client_id, $control->client_id];
        $admin = User::query()->where('email', 'administracion@mobile-lab.test')->sole();
        $events = ReturnEvent::query()->whereIn('return_case_id', [$primary->id, $control->id])->where('action', 'authorize')->get();
        $operations = DB::table('mobile_operation_receipts')->whereIn('client_id', $clientIds)->get();
        $actual = $this->portal->authorizationBaseline();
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
            $portalState = $side === 'own' && $consumerStarted ? 'authorized' : 'requested';
            $checks += [
                $side.'.solicitud_portal' => $case->portal_request_key !== null && $case->kind === 'announced'
                    && $case->events()->where('action', 'requested')->where('visibility', 'client')
                        ->where('operation_key', $case->portal_request_key)->where('user_id', $owner->id)->count() === 1,
                $side.'.origen_y_unidades' => $line->expected_units === 3 && $movement->movement_type === InventoryMovement::DISPATCH
                    && (int) $movement->client_id === (int) $case->client_id && (int) $movement->from_warehouse_id === (int) $case->warehouse_id
                    && (int) $movement->source_id === (int) $case->goods_dispatch_id && $movement->source_type === $case->dispatch->getMorphClass(),
                $side.'.sin_llegada_ni_recepcion' => $case->arrived_at === null && $case->closed_at === null
                    && $line->received_units === null && $line->goods_receipt_id === null && $line->state === 'expected',
                $side.'.lectura_portal' => $detail['state'] === $portalState && $detail['arrived_at'] === null && $detail['can_decide'] === false
                    && array_column($detail['communications'], 'kind') === ['requested'],
            ];
        }
        $checks += [
            'control.sigue_solicitada' => $control->state === 'requested' && $control->authorized_at === null && ! $control->requires_client_decision,
            'inventario.sin_recepcion' => ! DB::table('goods_receipts')->whereIn('client_id', $clientIds)->exists(),
            'inventario.solo_expediciones_iniciales' => InventoryMovement::query()->whereIn('client_id', $clientIds)->count() === 2
                && InventoryMovement::query()->whereIn('client_id', $clientIds)->where('movement_type', InventoryMovement::DISPATCH)->count() === 2,
        ];
        if ($consumerStarted) {
            $event = $events->first();
            $receipt = $operations->first();
            $checks += [
                'autorizacion.estado_y_decision' => $primary->state === 'authorized' && $primary->authorized_at !== null && $primary->requires_client_decision,
                'autorizacion.evento_unico' => $events->count() === 1,
                'autorizacion.recibo_unico' => $operations->count() === 1,
                'autorizacion.evento_canonico' => $event !== null && (int) $event->return_case_id === $primary->id
                    && $event->return_line_id === null && (int) $event->user_id === $admin->id
                    && $event->visibility === 'internal' && $event->message === self::REASON,
                'autorizacion.recibo_y_ambito' => $receipt !== null && $receipt->operation === self::OPERATION
                    && (int) $receipt->subject_id === $primary->id && (int) $receipt->actor_id === $admin->id
                    && (int) $receipt->client_id === (int) $primary->client_id && (int) $receipt->warehouse_id === (int) $primary->warehouse_id
                    && $event !== null && $receipt->completed_at !== null
                    && (string) $receipt->completed_at === (string) $event->getRawOriginal('created_at'),
                'autorizacion.correlacion' => $receipt !== null && $event !== null && Str::isUuid($receipt->operation_key)
                    && $receipt->operation_key === $event->operation_key && $receipt->correlation_id === $event->operation_key,
            ];
        } else {
            $checks += [
                'inicio.titular_solicitada' => $primary->state === 'requested' && $primary->authorized_at === null && ! $primary->requires_client_decision,
                'inicio.sin_evento_ni_recibo' => $events->isEmpty() && $operations->isEmpty(),
            ];
        }

        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed);
        }

        return [
            'supervisorReturnAuthorizationState' => $primary->state,
            'supervisorReturnAuthorizationUnits' => 3, 'supervisorReturnAuthorizationEvents' => $events->count(),
            'supervisorReturnAuthorizationReceipts' => $operations->count(), 'supervisorReturnAuthorizationNewStockMovements' => 0,
            'supervisorReturnAuthorizationGoodsReceipts' => 0, 'supervisorReturnAuthorizationRequiresClientDecision' => $primary->requires_client_decision,
        ];
    }

    public function close(): array
    {
        $closed = $this->portal->close();

        return [
            'supervisorReturnAuthorizationClientsArchived' => $closed['retiredClients'],
            'supervisorReturnAuthorizationAccountsRetired' => $closed['retiredAccounts'],
            'supervisorReturnAuthorizationSessionsRevoked' => $closed['revokedSessions'],
            'supervisorReturnAuthorizationScopesRetired' => $closed['retiredScopes'],
        ];
    }
}
