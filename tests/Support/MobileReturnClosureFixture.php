<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\ReturnEvent;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MobileReturnClosureFixture
{
    private const REASON = 'Cierre sintetico tras resolver el rechazo y el faltante';

    private readonly MobilePortalReturnLabFixture $portal;

    public function __construct(string $cohort)
    {
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, intake: 'close');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $actors = $this->portal->seed();
            $cases = $this->portal->intakeCases();
            $admin = $this->actor('administracion');
            foreach ($cases as $side => $case) {
                $this->prepare($case, $admin, $this->actor($side === 'other' ? 'almacen2' : 'almacen'), resolved: $side !== 'pending');
            }
            $primary = $cases['own'];
            $other = $cases['other'];
            $pending = $cases['pending'];
            OperationalTaskScope::query()->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)
                ->where('user_id', $admin->id)->sole()->update(['enabled' => false]);
            $baseline = $this->portal->intakeBaseline();
            $this->audit($baseline, false);

            return [
                'returnId' => $primary->public_id, 'reference' => $primary->external_reference,
                'dispatchReference' => $primary->dispatch->dispatchNumber(),
                'clientId' => (string) $primary->client_id, 'warehouseId' => (string) $primary->warehouse_id,
                'otherReturnId' => $other->public_id, 'otherReference' => $other->external_reference,
                'otherClientId' => (string) $other->client_id, 'otherWarehouseId' => (string) $other->warehouse_id,
                'pendingReturnId' => $pending->public_id, 'pendingReference' => $pending->external_reference,
                'ownerLogin' => $actors['ownerLogin'], 'otherOwnerLogin' => $actors['otherLogin'], 'reason' => self::REASON,
                'lineCount' => 2, 'acceptedLines' => 0, 'heldLines' => 0, 'rejectedLines' => 1, 'missingLines' => 1,
                'baseline' => $baseline,
            ];
        }, 3);
    }

    private function prepare(ReturnCase $case, User $admin, User $operator, bool $resolved): void
    {
        $workflow = app(ReturnWorkflow::class);
        $workflow->execute($admin, $case, 'authorize', [
            'operation_key' => (string) Str::uuid(), 'reason' => 'Autorizacion de la devolucion sintetica',
        ]);
        $workflow->execute($operator, $case, 'arrive', [
            'operation_key' => (string) Str::uuid(), 'reason' => 'Llegada de la devolucion sintetica',
        ]);
        $line = $case->lines()->sole();
        if ($resolved) {
            $workflow->execute($operator, $case, 'split', [
                'operation_key' => (string) Str::uuid(), 'line_id' => $line->id, 'expected' => 1, 'received' => 0,
            ]);
        }
        $workflow->execute($operator, $case, 'receive', [
            'operation_key' => (string) Str::uuid(), 'line_id' => $line->id, 'received' => 2,
            'reason' => 'Cotejo de dos unidades presentadas',
        ]);
        if (! $resolved) {
            return;
        }
        $workflow->execute($operator, $case, 'inspect', [
            'operation_key' => (string) Str::uuid(), 'line_id' => $line->id, 'classification' => 'conforming',
            'lot' => $line->movement->lot, 'reason' => 'Inspeccion conforme sin incidencias fisicas',
        ]);
        $workflow->execute($admin, $case, 'decide', [
            'operation_key' => (string) Str::uuid(), 'line_id' => $line->id, 'outcome' => 'reject',
            'reason' => 'Rechazo administrativo sintetico de las dos unidades presentadas',
        ]);
        $missing = $case->lines()->whereKeyNot($line->id)->sole();
        $workflow->execute($operator, $case, 'receive', [
            'operation_key' => (string) Str::uuid(), 'line_id' => $missing->id, 'received' => 0,
            'reason' => 'Una unidad no presentada en la devolucion sintetica',
        ]);
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted): array
    {
        $cases = $this->portal->intakeCases();
        $primary = $cases['own'];
        $other = $cases['other'];
        $clients = [$primary->client_id, $other->client_id];
        $caseIds = array_map(fn (ReturnCase $case): int => $case->id, $cases);
        $admin = $this->actor('administracion');
        $events = ReturnEvent::query()->whereIn('return_case_id', $caseIds)->where('action', 'close')->get();
        $receipts = DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)->get();
        $actual = $this->portal->intakeBaseline();
        $count = (int) $consumerStarted;
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'cierre.evento_unico' => $events->count() === $count,
            'cierre.acuse_unico' => $receipts->count() === $count,
            'control.supervisor_fuera_de_ambito' => ! OperationalTaskScope::query()->where('user_id', $admin->id)
                ->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)->where('enabled', true)->exists(),
            'inventario.sin_entradas' => ! DB::table('goods_receipts')->whereIn('client_id', $clients)->exists(),
            'inventario.sin_retenciones' => ! DB::table('receipt_quarantine_cases')->whereIn('warehouse_id', [$primary->warehouse_id, $other->warehouse_id])->exists(),
            'inventario.solo_expediciones_iniciales' => InventoryMovement::query()->whereIn('client_id', $clients)->count() === 2
                && InventoryMovement::query()->whereIn('client_id', $clients)->where('movement_type', InventoryMovement::DISPATCH)->count() === 2,
            'inventario.saldo_cero' => (int) StockPallet::query()->whereIn('client_id', $clients)->sum('quantity_units') === 0,
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach ($cases as $side => $case) {
            $closed = $side === 'own' && $consumerStarted;
            $status = $closed ? 'closed' : 'inspection';
            $pending = $side === 'pending';
            $lines = $case->lines()->with('movement')->get();
            $summary = $lines->map(fn ($line): array => [$line->state, $line->expected_units, $line->received_units, $line->goods_receipt_id])->all();
            $expectedLines = $pending ? [['pending', 3, 2, null]] : [['rejected', 2, 2, null], ['missing', 1, 0, null]];
            $owner = User::query()->findOrFail($case->created_by);
            $detail = app(ClientReturns::class)->detail($owner, $case->public_id);
            $historicalActions = $pending ? ['requested', 'authorize', 'arrive', 'receive']
                : ['requested', 'authorize', 'arrive', 'split', 'receive', 'inspect', 'decide', 'receive'];
            $checks += [
                $side.'.solicitud_portal' => $case->portal_request_key !== null && $case->kind === 'announced'
                    && $case->events()->where('action', 'requested')->where('visibility', 'client')
                        ->where('operation_key', $case->portal_request_key)->where('user_id', $owner->id)->count() === 1,
                $side.'.estado' => $case->state === $status && ($case->closed_at !== null) === $closed
                    && $case->authorized_at !== null && $case->arrived_at !== null && ! $case->requires_client_decision,
                $side.'.lineas' => $summary === $expectedLines,
                $side.'.origen' => $lines->every(fn ($line): bool => $line->movement?->movement_type === InventoryMovement::DISPATCH
                    && (int) $line->movement->source_id === (int) $case->goods_dispatch_id && (int) $line->movement->client_id === (int) $case->client_id
                    && (int) $line->movement->from_warehouse_id === (int) $case->warehouse_id),
                $side.'.operaciones_previas' => $case->events()->where('action', '<>', 'close')->pluck('action')->all() === $historicalActions,
                $side.'.lectura_portal' => $detail['state'] === $status && ($detail['closed_at'] !== null) === $closed
                    && $detail['can_decide'] === false && array_column($detail['communications'], 'kind') === ['requested']
                    && array_column($detail['lines'], 'state') === array_column($expectedLines, 0)
                    && array_column($detail['lines'], 'expected_units') === array_column($expectedLines, 1)
                    && array_column($detail['lines'], 'received_units') === array_column($expectedLines, 2),
            ];
        }
        if ($consumerStarted) {
            $event = $events->first();
            $receipt = $receipts->first();
            $checks += [
                'cierre.evento_canonico' => $event !== null && (int) $event->return_case_id === $primary->id
                    && $event->return_line_id === null && (int) $event->user_id === $admin->id
                    && $event->visibility === 'internal' && $event->message === self::REASON,
                'cierre.acuse_y_pareja' => $receipt !== null && $receipt->operation === 'returns.close'
                    && (int) $receipt->subject_id === $primary->id && (int) $receipt->actor_id === $admin->id
                    && (int) $receipt->client_id === (int) $primary->client_id && (int) $receipt->warehouse_id === (int) $primary->warehouse_id
                    && $receipt->inventory_movement_id === null && $event !== null && $receipt->completed_at !== null
                    && (string) $receipt->completed_at === (string) $event->getRawOriginal('created_at'),
                'cierre.correlacion' => $receipt !== null && $event !== null && Str::isUuid($receipt->operation_key)
                    && $receipt->operation_key === $event->operation_key && $receipt->correlation_id === $event->operation_key,
            ];
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed, 'close');
        }

        return [
            'returnClosureState' => $primary->state, 'returnClosureEvents' => $events->count(), 'returnClosureReceipts' => $receipts->count(),
            'returnClosureRejectedLines' => 1, 'returnClosureMissingLines' => 1, 'returnClosurePendingControlPreserved' => true,
            'returnClosureForeignCasePreserved' => true, 'returnClosureGoodsReceipts' => 0, 'returnClosureNewStockMovements' => 0,
        ];
    }

    public function close(): array
    {
        $closed = $this->portal->close();

        return [
            'returnClosureClientsArchived' => $closed['retiredClients'], 'returnClosureAccountsRetired' => $closed['retiredAccounts'],
            'returnClosureSessionsRevoked' => $closed['revokedSessions'], 'returnClosureScopesRetired' => $closed['retiredScopes'],
        ];
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
