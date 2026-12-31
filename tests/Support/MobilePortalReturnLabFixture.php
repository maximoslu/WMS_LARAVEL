<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MobileSession;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Returns\ClientReturns;
use App\Support\WmsLineType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobilePortalReturnLabFixture
{
    private const GRANTS = ['owner' => null, 'delegate' => ['returns'], 'control' => ['reports'], 'other' => null];

    private readonly string $prefix;

    public function __construct(
        private readonly string $cohort,
        private readonly bool $pilot,
        private readonly bool $request = false,
        private readonly bool $race = false,
        private readonly ?string $intake = null,
    ) {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1 || ($pilot && $request) || ($race && ! $request)
            || ($intake !== null && (! in_array($intake, ['authorize', 'arrive', 'receive', 'inspect', 'inspect_evidence', 'client_decision', 'decide', 'close', 'reject', 'hold', 'decline', 'evidence_read', 'reinspect'], true) || $pilot || $request || $race))) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.match ($intake) {
            'close' => '-RET-C',
            'decline' => '-RET-D',
            'inspect_evidence' => '-RET-E',
            'evidence_read' => '-RET-V',
            'reinspect' => '-RET-I',
            'reject' => '-RET-X',
            'hold' => '-RET-H',
            'decide' => '-RET-R',
            'client_decision' => '-RET-DEC',
            'inspect' => '-RET-INSP',
            'receive' => '-RET-REC',
            'arrive' => '-RET-ARR',
            'authorize' => '-RET-AUTH',
            default => '-RET',
        };
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $codes = $this->codes();
            $logins = $this->logins();
            if (Client::query()->whereIn('code', $codes)->exists() || User::query()->whereIn('email', $logins)->exists()) {
                throw new RuntimeException('Conserva el resultado existente y usa una cohorte nueva de devoluciones.');
            }
            $prototype = User::query()->where('email', 'aurora@mobile-lab.test')->where('active', true)
                ->whereNull('portal_permissions')->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))
                ->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA')->where('active', true))->sole();
            $staff = User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)
                ->whereHas('role', fn ($query) => $query->where('slug', Role::ADMINISTRACION))->sole();

            $clients = [];
            foreach ($codes as $side => $code) {
                $client = Client::query()->create(['code' => $code, 'name' => 'Cliente sintético de devoluciones '.$code, 'active' => true]);
                if ($this->pilot && $side === 'own') {
                    $client->forceFill(['portal_self_service_pilot_enabled' => true])->save();
                }
                $clients[$side] = $client;
            }
            $actors = [];
            foreach ($this->grants() as $name => $grants) {
                $actors[$name] = User::query()->create([
                    'name' => 'Cuenta sintética devoluciones '.$name.' '.$this->cohort, 'email' => $logins[$name],
                    'client_id' => $clients[$name === 'other' ? 'other' : 'own']->id, 'role_id' => $prototype->role_id,
                    'active' => true, 'portal_permissions' => $grants, 'password' => $prototype->getAuthPassword(),
                ]);
            }

            $manifest = [
                'ownerLogin' => $logins['owner'], 'delegateLogin' => $logins['delegate'],
                'controlLogin' => $logins['control'], 'otherLogin' => $logins['other'],
                'clientId' => (string) $clients['own']->id, 'otherClientId' => (string) $clients['other']->id,
            ];
            if ($this->intake === 'reinspect') {
                $operator = User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)
                    ->whereHas('role', fn ($query) => $query->where('slug', Role::ALMACEN))->sole();
                $actors['peer'] = User::query()->create([
                    'name' => 'Cuenta sintética de reinspección '.$this->cohort, 'email' => $logins['peer'],
                    'client_id' => $clients['own']->id, 'role_id' => $operator->role_id,
                    'active' => true, 'portal_permissions' => null, 'password' => $operator->getAuthPassword(),
                ]);
                $manifest['peerLogin'] = $logins['peer'];
            }
            if ($this->intake !== null) {
                $this->requestForIntake($clients, $actors, $staff);

                return $manifest;
            }
            if ($this->request) {
                [$dispatch, $movement] = $this->createExpedition($clients['own'], $staff);
                $snapshot = $this->snapshot($clients['own'], $clients['other']);
                $this->checkRequest($clients['own'], $snapshot, false);

                return $manifest + [
                    'shipmentId' => 'expedicion-'.$dispatch->id, 'shipmentReference' => $dispatch->dispatchNumber(),
                    'article' => $movement->sku, 'lot' => $movement->lot, 'availableUnits' => 8, 'sha256' => $snapshot['sha256'],
                ];
            }

            $references = $this->createReturns($clients['own'], $actors['owner'], $staff, 7);
            [$otherReference] = $this->createReturns($clients['other'], $actors['other'], $staff, 1);
            $detail = ReturnCase::query()->where('client_id', $clients['own']->id)->where('external_reference', end($references))->sole();
            $detail->events()->create([
                'user_id' => $staff->id, 'operation_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('a', 64),
                'action' => 'recorded', 'visibility' => 'internal', 'message' => 'Nota interna sintética de devolución',
            ]);
            $snapshot = $this->snapshot($clients['own'], $clients['other']);
            if ($snapshot['returns'] !== 8 || $snapshot['lines'] !== 8 || $snapshot['events'] !== 9
                || $snapshot['stockMovements'] !== 2 || $snapshot['dispatches'] !== 2 || $snapshot['receipts'] !== 0
                || $snapshot['reservations'] !== 0 || $snapshot['notices'] !== 0 || $snapshot['deliveries'] !== 0) {
                throw new RuntimeException('La cohorte de devoluciones no corresponde a las dos expediciones sintéticas acreditadas.');
            }

            return $manifest + [
                'references' => array_reverse($references), 'otherReference' => $otherReference,
                'detailId' => $detail->public_id, 'sha256' => $snapshot['sha256'],
            ];
        }, 3);
    }

    private function requestForIntake(array $clients, array $actors, User $staff): void
    {
        $returns = app(ClientReturns::class);
        $operator = User::query()->where('email', 'almacen@mobile-lab.test')->where('active', true)->sole();
        $control = User::query()->where('email', 'almacen2@mobile-lab.test')->where('active', true)->sole();
        $outsideWorkers = in_array($this->intake, ['authorize', 'decline'], true) ? [$control] : [$staff, $control];
        $ownWorkers = $this->intake === 'reinspect' ? [$staff, $operator, $actors['peer']] : [$staff, $operator];
        foreach (['own' => [$actors['owner'], $ownWorkers], 'other' => [$actors['other'], $outsideWorkers]] as $side => [$owner, $workers]) {
            $client = $clients[$side];
            [$dispatch, $movement] = $this->createExpedition($client, $staff);
            $returns->request($owner, $dispatch->id, [['movement_id' => $movement->id, 'quantity' => 3]],
                'Devolución sintética de tres unidades', (string) Str::uuid(), $client->code.'-SOLICITUD');
            if ($side === 'own' && in_array($this->intake, ['close', 'reject'], true)) {
                [$message, $suffix] = $this->intake === 'close'
                    ? ['Devolución sintética pendiente de resolver', '-PENDIENTE']
                    : ['Devolución sintética para el control de retención', '-RETENIDA'];
                $returns->request($owner, $dispatch->id, [['movement_id' => $movement->id, 'quantity' => 3]],
                    $message, (string) Str::uuid(), $client->code.$suffix);
            }
            foreach ($workers as $worker) {
                OperationalTaskScope::query()->create([
                    'user_id' => $worker->id, 'client_id' => $client->id,
                    'warehouse_id' => $movement->from_warehouse_id, 'enabled' => true,
                ]);
            }
        }
    }

    /** @return array<string, ReturnCase> */
    public function intakeCases(): array
    {
        $codes = $this->codes();
        $cases = array_map(fn (string $code): ReturnCase => ReturnCase::query()
            ->whereHas('client', fn ($query) => $query->where('code', $code))
            ->when(in_array($this->intake, ['close', 'reject'], true), fn ($query) => $query->where('external_reference', $code.'-SOLICITUD'))
            ->with(['client', 'warehouse', 'dispatch'])->sole(), $codes);
        if (in_array($this->intake, ['close', 'reject'], true)) {
            [$key, $suffix] = $this->intake === 'close' ? ['pending', '-PENDIENTE'] : ['held', '-RETENIDA'];
            $cases[$key] = ReturnCase::query()->where('client_id', $cases['own']->client_id)
                ->where('external_reference', $codes['own'].$suffix)->with(['client', 'warehouse', 'dispatch'])->sole();
        }

        return $cases;
    }

    /** @return array<string, string> */
    public function intakeBaseline(array $footprint = []): array
    {
        $clients = Client::query()->whereIn('code', $this->codes())->get()->keyBy('code');

        return $this->snapshot($clients[$this->codes()['own']], $clients[$this->codes()['other']], $footprint)['intakeHashes'];
    }

    public function audit(string $expected, bool $submitted = false): array
    {
        $clients = Client::query()->whereIn('code', $this->codes())->where('active', true)->get()->keyBy('code');
        $own = $clients->get($this->codes()['own']);
        $snapshot = $this->snapshot($own, $clients->get($this->codes()['other']));
        if (preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1 || ! hash_equals($expected, $snapshot['sha256'])) {
            throw new RuntimeException('La consulta modificó las devoluciones, la trazabilidad, las expediciones o los avisos de la cohorte.');
        }

        if ($this->request) {
            $this->checkRequest($own, $snapshot, $submitted);
        }

        return [
            'returns' => $snapshot['returns'], 'lines' => $snapshot['lines'],
            'newStockWrites' => 0, 'newCaseWrites' => $this->request ? $snapshot['returns'] : 0,
            'newNotices' => 0, 'sha256' => $expected,
        ];
    }

    public function auditRace(string $expected, string $serverUuid): array
    {
        if (! $this->race) {
            throw new RuntimeException('El ensayo de dos conexiones exige una cohorte propia.');
        }
        $this->audit($expected);
        $client = Client::query()->where('code', $this->codes()['own'])->where('active', true)->sole();
        $logins = $this->logins();
        $users = User::query()->where('client_id', $client->id)->whereIn('email', [$logins['owner'], $logins['control']])
            ->get()->keyBy('email');
        $dispatch = GoodsDispatch::query()->where('client_id', $client->id)->sole();
        $result = app(MobilePortalReturnLabRace::class)->run($users[$logins['owner']], $users[$logins['control']], $dispatch, $serverUuid);

        return $result + $this->audit($expected, submitted: true);
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = Client::query()->whereIn('code', $this->codes())->orderBy('id')->lockForUpdate()->get();
            if ($clients->count() !== 2) {
                throw new RuntimeException('Falta la pareja de clientes sintéticos de devoluciones.');
            }
            $accounts = User::query()->whereIn('client_id', $clients->modelKeys())->whereIn('email', $this->logins());
            $actors = $accounts->orderBy('id')->lockForUpdate()->get(['id'])->modelKeys();
            $revoked = MobileSession::query()->whereIn('user_id', $actors)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            User::query()->whereIn('id', $actors)->update(['active' => false]);
            Client::query()->whereIn('id', $clients->modelKeys())->update(['active' => false, 'portal_self_service_pilot_enabled' => false]);

            $result = ['retiredClients' => 2, 'retiredAccounts' => count($actors), 'revokedSessions' => $revoked];
            if ($this->intake !== null) {
                $result['retiredScopes'] = OperationalTaskScope::query()->whereIn('client_id', $clients->modelKeys())
                    ->where('enabled', true)->update(['enabled' => false]);
            }

            return $result;
        }, 3);
    }

    /** @return array{GoodsDispatch, InventoryMovement} */
    private function createExpedition(Client $client, User $staff): array
    {
        $warehouse = Warehouse::factory()->for($client)->create(['code' => $client->code, 'name' => 'Nave sintética '.$client->code]);
        $location = Location::factory()->for($warehouse)->create(['code' => 'DEV-01', 'active' => true]);
        $item = Item::factory()->for($client)->create([
            'sku' => $client->code, 'description' => 'Artículo sintético de devolución', 'active' => true,
            'stock_category' => Item::CATEGORY_IN_USE, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
        ]);
        $stock = StockPallet::query()->create([
            'client_id' => $client->id, 'item_id' => $item->id, 'location_id' => $location->id,
            'quantity_units' => 0, 'lot' => $client->code, 'units_per_pallet' => 0, 'active' => true,
        ]);
        $dispatch = GoodsDispatch::factory()->for($client)->create([
            'created_by' => $staff->id, 'dispatch_number' => 'SAL-'.$client->code, 'status' => GoodsDispatch::STATUS_SENT,
            'stock_applied_at' => now(), 'sent_at' => now(),
        ]);
        $line = $this->request || $this->intake !== null ? $dispatch->lines()->create([
            'item_id' => $item->id, 'stock_pallet_id' => $stock->id, 'line_type' => WmsLineType::UNIT,
            'sku' => $item->sku, 'description' => $item->description, 'lot' => $stock->lot,
            'pallets' => 0, 'requested_units' => 8, 'loaded_partial_units' => 8,
        ]) : null;
        $ledger = app(InventoryMovementService::class);
        $after = $ledger->snapshot($stock);
        $movement = $ledger->record(
            before: array_replace($after, ['units' => 8]), after: $after, movementType: InventoryMovement::DISPATCH,
            idempotencyKey: (string) Str::uuid(), correlationId: (string) Str::uuid(), source: $dispatch, user: $staff,
            sourceLine: $line, sourceLabel: 'mobile_lab',
        );

        return [$dispatch, $movement];
    }

    private function createReturns(Client $client, User $owner, User $staff, int $count): array
    {
        [$dispatch, $movement] = $this->createExpedition($client, $staff);
        $returns = app(ClientReturns::class);
        $references = [];
        for ($position = 1; $position <= $count; $position++) {
            $reference = $client->code.'-0'.$position;
            $case = $returns->request(
                $owner, $dispatch->id, [['movement_id' => $movement->id, 'quantity' => 1]],
                'Devolución sintética de una unidad', (string) Str::uuid(), $reference,
            );
            $references[] = $case['reference'];
        }

        return $references;
    }

    private function checkRequest(Client $own, array $snapshot, bool $submitted): void
    {
        $expected = $submitted ? 1 : 0;
        if ($snapshot['returns'] !== $expected || $snapshot['lines'] !== $expected || $snapshot['events'] !== $expected
            || $snapshot['stock'] !== 1 || $snapshot['stockMovements'] !== 1 || $snapshot['dispatches'] !== 1 || $snapshot['dispatchLines'] !== 1
            || $snapshot['receipts'] !== 0 || $snapshot['reservations'] !== 0 || $snapshot['notices'] !== 0 || $snapshot['deliveries'] !== 0) {
            throw new RuntimeException('La solicitud sintética no dejó la huella exacta esperada.');
        }

        $owner = User::query()->where('client_id', $own->id)->where('email', $this->logins()['owner'])->sole();
        $dispatch = GoodsDispatch::query()->where('client_id', $own->id)->sole();
        $returns = app(ClientReturns::class);
        $quantity = $this->race ? 6 : 1;
        $lines = $returns->requestOptions($owner, $dispatch->id)['lines'];
        if (count($lines) !== 1 || $lines[0]['shipped_units'] !== 8 || $lines[0]['requestable_units'] !== 8 - $expected * $quantity) {
            throw new RuntimeException('La partida sintética debe conservar el cupo exacto del escenario.');
        }
        if (! $submitted) {
            return;
        }

        $case = ReturnCase::query()->where('client_id', $own->id)->where('created_by', $owner->id)
            ->where('goods_dispatch_id', $dispatch->id)->where('kind', 'announced')->where('state', 'requested')->sole();
        $line = $case->lines()->sole();
        $event = $case->events()->where('user_id', $owner->id)->where('action', 'requested')->where('visibility', 'client')->sole();
        $receipt = $returns->requestReceipt($owner, $case->portal_request_key);
        if ((int) $line->inventory_movement_id !== $lines[0]['movement_id'] || (int) $line->expected_units !== $quantity
            || (int) $case->warehouse_id !== $lines[0]['warehouse_id'] || $line->goods_receipt_id !== null || $line->received_units !== null
            || $event->operation_key !== $case->portal_request_key || ! hash_equals($case->creation_hash, $event->fingerprint)
            || $receipt['public_id'] !== $case->public_id) {
            throw new RuntimeException('El comprobante y el expediente de devolución deben acreditar la misma partida y solicitud.');
        }
    }

    private function snapshot(Client $own, Client $other, array $footprint = []): array
    {
        $clients = [$own->id, $other->id];
        $logins = $this->logins();
        $accounts = User::query()->whereIn('client_id', $clients)->whereIn('email', $logins)->with('role')->get()->keyBy('email');
        foreach ($this->grants() as $name => $grants) {
            $actor = $accounts->get($logins[$name]);
            if (! $actor?->active || ! $actor->hasRole(Role::CLIENTE) || $actor->portal_permissions !== $grants
                || $actor->client_id !== ($name === 'other' ? $other->id : $own->id)) {
                throw new RuntimeException('Cambió el ámbito de las cuentas sintéticas de devolución.');
            }
        }
        if ((bool) $own->portal_self_service_pilot_enabled !== $this->pilot || $other->portal_self_service_pilot_enabled) {
            throw new RuntimeException('Cambió la acreditación piloto de la cohorte.');
        }
        $actorIds = $accounts->modelKeys();
        $scoped = fn (string $table) => DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        $returns = $scoped('return_cases');
        $caseIds = $returns->pluck('id');
        $dispatches = $scoped('goods_dispatches');
        $dispatchLines = DB::table('goods_dispatch_lines')->whereIn('goods_dispatch_id', $dispatches->pluck('id'))->orderBy('id')->get();
        $recipients = [...$logins, ...array_map(fn (int $id): string => 'user:'.$id, $actorIds)];
        $rows = [
            'returns' => $returns,
            'lines' => DB::table('return_lines')->whereIn('return_case_id', $caseIds)->orderBy('id')->get(),
            'events' => DB::table('return_events')->whereIn('return_case_id', $caseIds)->orderBy('id')->get(),
            'stock' => $scoped('stock_pallets'),
            'stockMovements' => $scoped('inventory_movements'),
            'dispatches' => $dispatches,
            'dispatchLines' => $dispatchLines,
            'dispatchAllocations' => DB::table('goods_dispatch_line_allocations')->whereIn('goods_dispatch_line_id', $dispatchLines->pluck('id'))->orderBy('id')->get(),
            'receipts' => $scoped('goods_receipts'),
            'reservations' => $scoped('stock_reservations'),
            'supportCases' => $scoped('portal_cases'),
            'auditEvents' => DB::table('audit_logs')->whereIn('client_id', $clients)->whereNotIn('event', [
                'mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked',
            ])->orderBy('id')->get(),
            'notices' => DB::table('notifications')->where(fn ($query) => $query->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $actorIds))->orWhere('data', 'like', '%'.$this->prefix.'%')->orderBy('id')->get(),
            'deliveries' => DB::table('notification_deliveries')
                ->whereIn('recipient_hash', array_map(fn (string $recipient): string => hash('sha256', $recipient), $recipients))
                ->orderBy('id')->get(),
            'jobs' => DB::table('jobs')->orderBy('id')->get(),
        ];

        $stable = $this->request ? array_diff_key($rows, array_flip(['returns', 'lines', 'events'])) : $rows;
        if ($this->intake !== null) {
            if (in_array($this->intake, ['receive', 'inspect', 'inspect_evidence', 'decide', 'reject', 'hold', 'reinspect'], true)) {
                $primaryCase = $returns->firstWhere('external_reference', $own->code.'-SOLICITUD');
                $masked = match ($this->intake) {
                    'inspect' => ['state', 'classification', 'defect', 'observations', 'inspected_by', 'updated_at'],
                    'inspect_evidence' => ['state', 'classification', 'defect', 'observations', 'inspected_by', 'evidence_path', 'evidence_mime', 'evidence_hash', 'updated_at'],
                    'reinspect' => ['classification', 'defect', 'inspected_by', 'updated_at'],
                    'decide', 'hold' => ['state', 'goods_receipt_id', 'decided_by', 'decision_reason', 'updated_at'],
                    'reject' => ['state', 'decided_by', 'decision_reason', 'updated_at'],
                    'receive' => ['state', 'received_units', 'updated_at'],
                };
                $stable['lines'] = $rows['lines']->map(static fn (object $line): array => (int) $line->return_case_id === (int) $primaryCase->id
                    ? array_diff_key((array) $line, array_flip($masked)) : (array) $line);
            } elseif (! in_array($this->intake, ['client_decision', 'evidence_read'], true)) {
                $closing = $this->intake === 'close';
                $masked = match ($this->intake) {
                    'arrive' => ['state', 'updated_at', 'arrived_at'],
                    'close', 'decline' => ['state', 'updated_at', 'closed_at'],
                    'authorize' => ['state', 'updated_at', 'authorized_at', 'requires_client_decision'],
                };
                $stable['returns'] = $returns->map(static fn (object $case): array => (int) $case->client_id === $own->id
                    && (! $closing || $case->external_reference === $own->code.'-SOLICITUD')
                    ? array_diff_key((array) $case, array_flip($masked)) : (array) $case);
            }
            if ($this->intake === 'reinspect') {
                $primaryId = $returns->firstWhere('external_reference', $own->code.'-SOLICITUD')->id;
                $stable['events'] = $rows['events']->reject(fn (object $row): bool => $row->action === 'inspect'
                    && (int) $row->return_case_id === (int) $primaryId
                    && (json_decode((string) $row->details, true, flags: JSON_THROW_ON_ERROR)['held_reinspection'] ?? null) === true)->values();
            } elseif (in_array($this->intake, ['reject', 'hold'], true)) {
                $primaryId = $returns->firstWhere('external_reference', $own->code.'-SOLICITUD')->id;
                $stable['events'] = $rows['events']->reject(fn (object $row): bool => $row->action === 'decide'
                    && (int) $row->return_case_id === (int) $primaryId)->values();
            } elseif ($this->intake !== 'evidence_read') {
                $event = $this->intake === 'inspect_evidence' ? 'inspect' : $this->intake;
                $stable['events'] = $rows['events']->where('action', '<>', $event)->values();
            }
            $stable['scopes'] = $scoped('operational_task_scopes');
            $stable['clients'] = DB::table('clients')->whereIn('id', $clients)->orderBy('clients.id')->get();
            $stable['warehouses'] = $scoped('warehouses');
            if (in_array($this->intake, ['reject', 'hold', 'evidence_read', 'reinspect'], true)) {
                $stable['receiptLines'] = DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', $rows['receipts']->pluck('id'))->orderBy('id')->get();
                $stable['quarantine'] = DB::table('receipt_quarantine_cases')->whereIn('warehouse_id', $stable['warehouses']->pluck('id'))->orderBy('id')->get();
                $stable['logisticUnits'] = $scoped('logistic_units');
                $stable['stockAlerts'] = $scoped('stock_alert_events');
            }
            if (in_array($this->intake, ['decide', 'reject', 'hold', 'evidence_read', 'reinspect'], true)) {
                $stable['locations'] = DB::table('locations')->whereIn('warehouse_id', $stable['warehouses']->pluck('id'))->orderBy('id')->get();
                $stable['locationCapacity'] = DB::table('location_capacity_settings')->whereIn('location_id', $stable['locations']->pluck('id'))
                    ->orderBy('location_id')->get();
                $stable['dispatchManifests'] = $scoped('dispatch_manifests');
                foreach (['stock' => 'batch', 'stockMovements' => 'movement', 'receipts' => 'receipt', 'auditEvents' => 'confirmation', 'jobs' => 'job'] as $name => $id) {
                    if (isset($footprint[$id])) {
                        $stable[$name] = $rows[$name]->where('id', '<>', $footprint[$id])->values();
                    }
                }
            }
        }

        if ($this->intake === 'hold' && $footprint !== []) {
            $stable['auditEvents'] = $stable['auditEvents']->whereNotIn('id', [$footprint['damageAudit'], $footprint['holdAudit']])->values();
            $stable['receiptLines'] = $stable['receiptLines']->where('id', '<>', $footprint['receiptLine'])->values();
            $stable['quarantine'] = $stable['quarantine']->where('id', '<>', $footprint['quarantine'])->values();
        }

        $summary = array_map(fn ($items): int => $items->count(), $rows) + ['sha256' => hash('sha256', json_encode($stable, JSON_THROW_ON_ERROR))];
        if ($this->intake !== null) {
            $summary['intakeHashes'] = array_map(
                fn ($items): string => hash('sha256', json_encode($items, JSON_THROW_ON_ERROR)),
                $stable,
            );
        }

        return $summary;
    }

    private function grants(): array
    {
        return $this->race ? array_replace(self::GRANTS, ['control' => null]) : self::GRANTS;
    }

    private function logins(): array
    {
        $prefix = match ($this->intake) {
            'close' => 'returns-close-',
            'decline' => 'returns-decline-',
            'reject' => 'returns-reject-',
            'hold' => 'returns-hold-',
            'inspect_evidence' => 'returns-evidence-',
            'evidence_read' => 'returns-file-',
            'reinspect' => 'returns-reinspect-',
            'decide' => 'returns-stock-',
            'client_decision' => 'returns-dec-',
            'inspect' => 'returns-insp-',
            'receive' => 'returns-rec-',
            'arrive' => 'returns-arr-',
            'authorize' => 'returns-auth-',
            default => 'returns-',
        };
        $prefix .= strtolower($this->cohort);
        $names = array_keys(self::GRANTS + ($this->intake === 'reinspect' ? ['peer' => null] : []));

        return array_combine($names, array_map(fn (string $name): string => $prefix.'-'.$name.'@mobile-lab.test', $names));
    }

    private function codes(): array
    {
        return ['own' => $this->prefix.'-A', 'other' => $this->prefix.'-B'];
    }
}
