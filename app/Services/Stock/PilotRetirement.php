<?php

namespace App\Services\Stock;

use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditLogService;
use App\Services\Locations\Eligibility\LocationCapacityLock;
use App\Services\Locations\LocationIntegrityService;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PilotRetirement
{
    public const ROLES = [
        'request' => Role::ADMINISTRACION,
        'count' => Role::ALMACEN,
        'review' => Role::ADMINISTRACION,
        'authorize' => Role::SUPERADMIN,
        'retire' => Role::ADMINISTRACION,
        'reopen' => Role::ADMINISTRACION,
        'cancel' => Role::ADMINISTRACION,
        'incident' => Role::ADMINISTRACION,
        'recover' => Role::SUPERADMIN,
    ];

    public function __construct(
        private readonly PutawayPilot $pilot,
        private readonly TaskAccess $access,
        private readonly LocationCapacityLock $locations,
        private readonly LocationIntegrityService $integrity,
        private readonly PilotRetirementInventory $inventory,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(User $user, int $client, int $warehouse): array
    {
        $actor = $this->actor($user, $client, $warehouse);
        $site = Warehouse::query()->where('client_id', $client)->findOrFail($warehouse);
        $members = $this->members($client, $warehouse);
        $case = $this->current($client, $warehouse);
        $history = $case === null ? collect() : DB::table('pilot_retirement_events')->where('pilot_retirement_id', $case->id)
            ->latest('id')->paginate(20)->through(fn ($event) => [
                'id' => $event->id, 'action' => $event->action, 'user_id' => $event->user_id,
                'at' => $event->created_at, 'result' => $this->decode($event->result),
            ]);

        return [
            'warehouse' => $site, 'clientId' => $client, 'actor' => $actor, 'case' => $case,
            'members' => Location::with('warehouse')->whereKey($members->all())->orderBy('id')->get(),
            'history' => $history,
            'scope' => $case === null ? [] : $this->decode($case->scope),
            'actions' => $this->actions($actor, $case),
        ];
    }

    public function countTemplate(User $user, int $client, int $warehouse): array
    {
        $this->actor($user, $client, $warehouse);

        return DB::transaction(function () use ($client, $warehouse): array {
            Warehouse::query()->where('client_id', $client)->lockForUpdate()->findOrFail($warehouse);
            $case = $this->current($client, $warehouse, lock: true);
            abort_unless($case !== null && ! in_array($case->state, ['cancelled', 'reopened'], true), 409);

            return $this->inventory->capture($this->lockedScope($case))['physical'];
        });
    }

    private function actions(User $actor, ?object $case): array
    {
        $actions = match ($case?->state) {
            null, 'cancelled' => ['request'],
            'requested' => ['count', 'cancel', 'incident'],
            'counted' => ['count', 'review', 'cancel', 'incident'],
            'reviewed' => ['count', 'authorize', 'cancel', 'incident'],
            'prepared' => ['count', 'retire', 'cancel', 'incident'],
            'retired' => ['count', 'incident'],
            'recounted' => ['count', 'review', 'incident'],
            'rechecked' => ['count', 'authorize', 'incident'],
            'authorized' => ['count', 'reopen', 'incident'],
            'incident' => ['incident', 'recover'],
            default => [],
        };

        return array_values(array_filter($actions, fn ($action) => $actor->hasRole(self::ROLES[$action])));
    }

    public function event(User $user, int $client, int $warehouse, string $key): array
    {
        $this->actor($user, $client, $warehouse);
        $event = DB::table('pilot_retirement_events as e')->join('pilot_retirements as r', 'r.id', '=', 'e.pilot_retirement_id')
            ->where('r.client_id', $client)->where('r.warehouse_id', $warehouse)->where('e.operation_key', strtolower($key))
            ->firstOrFail(['e.action', 'e.result', 'e.evidence', 'e.user_id', 'e.created_at']);

        return ['action' => $event->action, 'result' => $this->decode($event->result), 'evidence' => $this->decode($event->evidence),
            'user_id' => $event->user_id, 'at' => $event->created_at];
    }

    public function execute(User $user, int $client, int $warehouse, string $action, string $key, array $data): array
    {
        $actor = $this->actor($user, $client, $warehouse);
        abort_unless(isset(self::ROLES[$action]) && $actor->hasRole(self::ROLES[$action]), 403);
        $key = strtolower($key);
        $fingerprint = hash('sha256', $this->json([$client, $warehouse, $actor->id, $action, Arr::sortRecursive($data)]));
        try {
            return DB::transaction(function () use ($client, $warehouse, $action, $key, $data, $actor, $fingerprint): array {
                abort_unless($this->access->allows($actor, $client, $warehouse, lock: true), 403);
                $site = Warehouse::query()->where('client_id', $client)->where('active', true)->lockForUpdate()->findOrFail($warehouse);
                $previous = $this->replay($key, $fingerprint, lock: true);
                if ($previous !== null) {
                    return $previous;
                }

                $case = $this->current($client, $warehouse, lock: true);
                $before = $case?->state;
                if ($action === 'request') {
                    abort_unless($case === null || $case->state === 'cancelled', 409, 'El ámbito ya tiene un expediente vigente.');
                    $closure = $this->pilot->assertClosedAndClear($client, $warehouse);
                    $scope = $this->validatedScope($client, $warehouse, $data['scope']);
                    $case = $this->request($client, $warehouse, $scope);
                    $evidence = ['scope' => $scope, 'closure_operation_key' => $closure->operation_key];
                    $state = 'requested';
                } else {
                    abort_unless($case !== null && (int) $case->id === ($data['retirement_id'] ?? null)
                        && (int) $case->version === ($data['version'] ?? null), 409, 'Actualiza el expediente de retirada.');
                    [$state, $evidence] = $this->transition($case, $actor, $action, $data);
                }

                $version = $case->version + 1;
                $result = ['retirement_id' => $case->id, 'state' => $state, 'version' => $version, 'operation_key' => $key]
                    + Arr::only($evidence, ['rejected']);
                $event = DB::table('pilot_retirement_events')->insertGetId([
                    'pilot_retirement_id' => $case->id, 'user_id' => $actor->id, 'operation_key' => $key, 'action' => $action,
                    'fingerprint' => $fingerprint, 'evidence' => $this->json(['submitted' => $data, ...$evidence]), 'result' => $this->json($result),
                    'created_at' => now(),
                ]);
                $changes = match (true) {
                    isset($evidence['rejected']) => ['count_event_id' => null, 'review_event_id' => null, 'approval_event_id' => null],
                    $action === 'count' => ['count_event_id' => $event, 'review_event_id' => null, 'approval_event_id' => null],
                    $action === 'review' => ['review_event_id' => $event],
                    $action === 'authorize' => ['approval_event_id' => $event],
                    $action === 'retire' => ['retired_at' => now(), 'count_event_id' => null, 'review_event_id' => null, 'approval_event_id' => null],
                    $action === 'reopen' => ['reopened_at' => now()],
                    in_array($action, ['cancel', 'recover'], true) => ['count_event_id' => null, 'review_event_id' => null, 'approval_event_id' => null],
                    default => [],
                };
                DB::table('pilot_retirements')->where('id', $case->id)->update([
                    'state' => $state, 'version' => $version, 'updated_at' => now(), ...$changes,
                ]);
                $this->audit->record('putaway_retirement_'.$action, 'stock', 'Actuación sobre el expediente de retirada del piloto.',
                    auditable: $site, user: $actor, clientId: $client, oldValues: ['state' => $before],
                    newValues: $result + ['event_id' => $event], correlationId: $key);

                return $result;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->replay($key, $fingerprint) ?? throw $exception;
        }
    }

    private function transition(object $case, User $actor, string $action, array $data): array
    {
        $retired = $case->retired_at !== null;
        if ($action === 'incident') {
            $this->requireState($case, ['requested', 'counted', 'reviewed', 'prepared', 'retired', 'recounted', 'rechecked', 'authorized', 'incident']);

            return ['incident', ['last_committed_act' => $retired ? 'retired' : 'closed_protected']];
        }
        if ($action === 'cancel') {
            $this->requireState($case, ['requested', 'counted', 'reviewed', 'prepared']);

            return ['cancelled', []];
        }
        if ($action === 'recover') {
            $this->requireState($case, ['incident']);
            $closure = $this->pilot->assertClosedAndClear($case->client_id, $case->warehouse_id);
            $locations = $this->lockedScope($case);
            $evidence = ['last_committed_act' => $retired ? 'retired' : 'closed_protected'];
            if ($retired) {
                $evidence['snapshot'] = $this->inventory->capture($locations) + ['closure_operation_key' => $closure->operation_key];
            }

            return [$retired ? 'retired' : 'cancelled', $evidence];
        }
        $this->requireState($case, match ($action) {
            'count' => $retired ? ['retired', 'recounted', 'rechecked', 'authorized'] : ['requested', 'counted', 'reviewed', 'prepared'],
            'review' => [$retired ? 'recounted' : 'counted'],
            'authorize' => [$retired ? 'rechecked' : 'reviewed'],
            'retire' => ['prepared'],
            'reopen' => ['authorized'],
        });
        $closure = $this->pilot->assertClosedAndClear($case->client_id, $case->warehouse_id);
        $locations = $this->lockedScope($case);
        $snapshot = $this->inventory->capture($locations);
        $snapshot['closure_operation_key'] = $closure->operation_key;
        $snapshot = $this->decode($this->json($snapshot));

        if ($action === 'count') {
            $this->verifyCount($case, $data, $snapshot['physical']);
            if ($retired) {
                $reference = DB::table('pilot_retirement_events')->where('pilot_retirement_id', $case->id)
                    ->whereIn('action', ['retire', 'recover'])->orderByDesc('id')->get(['id', 'evidence', 'result'])
                    ->first(fn ($event) => $this->decode($event->result)['state'] === 'retired');
                abort_unless($reference !== null, 409, 'El expediente no tiene un comprobante de retirada recuperable.');
                if (Arr::sortRecursive($this->decode($reference->evidence)['snapshot']) !== Arr::sortRecursive($snapshot)) {
                    return ['incident', ['rejected' => 'La foto posterior difiere del último comprobante. Reconcilia antes de reabrir.',
                        'reference_event_id' => (int) $reference->id, 'actual_snapshot' => $snapshot, 'last_committed_act' => 'retired']];
                }
            }

            return [$retired ? 'recounted' : 'counted', ['snapshot' => $snapshot]];
        }
        $count = $this->evidence($case->count_event_id);
        if (Arr::sortRecursive($count['snapshot']) !== Arr::sortRecursive($snapshot)) {
            return ['incident', ['rejected' => 'El inventario o sus compromisos cambiaron desde el recuento.',
                'count_event_id' => (int) $case->count_event_id, 'actual_snapshot' => $snapshot,
                'last_committed_act' => $retired ? 'retired' : 'closed_protected']];
        }
        $signed = ['count_event_id' => (int) $case->count_event_id, 'snapshot' => $snapshot];
        if ($action === 'review') {
            return [$retired ? 'rechecked' : 'reviewed', $signed];
        }
        $signed['review_event_id'] = (int) $case->review_event_id;
        if ($action === 'authorize') {
            $this->validatedWindow($case, $data);

            return [$retired ? 'authorized' : 'prepared', $signed];
        }

        $approval = $this->evidence($case->approval_event_id)['submitted'];
        abort_unless((int) $approval['executor_id'] === $actor->id, 403, 'La autorización identifica a otro ejecutor.');
        if (now()->gt(Carbon::parse($approval['ends_at']))) {
            return [$retired ? 'retired' : 'cancelled', ['rejected' => 'La ventana autorizada ha vencido. Registra un nuevo cotejo.',
                'approval_event_id' => (int) $case->approval_event_id]];
        }
        abort_unless(now()->betweenIncluded(Carbon::parse($approval['starts_at']), Carbon::parse($approval['ends_at'])), 409,
            'La ventana autorizada todavía no está vigente o ha vencido.');

        return [$action === 'reopen' ? 'reopened' : 'retired', $signed + ['approval_event_id' => (int) $case->approval_event_id]];
    }

    private function actor(User $user, int $client, int $warehouse): User
    {
        abort_unless($this->pilot->enabled(), 404);
        $actor = $this->access->actor($user);
        abort_unless($this->access->allows($actor, $client, $warehouse), 404);

        return $actor;
    }

    private function members(int $client, int $warehouse, bool $current = false): Collection
    {
        return DB::table('pilot_protected_locations')->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->orderBy('location_id')->when($current, fn ($query) => $query->sharedLock())
            ->pluck('location_id')->map(fn ($id) => (int) $id);
    }

    private function validatedScope(int $client, int $warehouse, array $scope): array
    {
        $locations = $this->members($client, $warehouse, current: true);
        $actual = collect($scope)->pluck('location_id')->sort()->values()->all();
        abort_unless($locations->isNotEmpty() && $locations->all() === $actual, 422,
            'Incluye todos los IDs protegidos del ámbito una sola vez.');
        $this->checkLocations($warehouse, $actual);
        $knownOrigins = DB::table('stock_putaways as p')->join('operational_tasks as t', 't.id', '=', 'p.operational_task_id')
            ->where('t.client_id', $client)->where('t.warehouse_id', $warehouse)->whereNull('p.replenishment_destination_id')
            ->whereIn('p.origin_location_id', $actual)->pluck('p.origin_location_id')->merge(
                DB::table('pilot_replenishment_routes')->whereIn('destination_location_id', $actual)->pluck('destination_location_id')
            )->map(fn ($id) => (int) $id);
        abort_if(collect($scope)->contains(fn ($entry) => $entry['role'] === 'destination' && $knownOrigins->contains($entry['location_id'])),
            422, 'Un origen receptor acreditado debe figurar como origen en el expediente.');

        return collect($scope)->sortBy('location_id')->values()->all();
    }

    private function checkLocations(int $warehouse, array $ids): Collection
    {
        $locked = $this->locations->acquire($ids, $warehouse);
        abort_unless($locked->count() === count($ids) && $locked->every($this->integrity->isCanonicalActiveLocation(...))
            && ! DB::table('pilot_replenishment_routes')->whereIn('waiting_location_id', $ids)->sharedLock()->first(), 409,
            'El alcance incluye una ubicación incompatible con la retirada.');

        return $locked->load('warehouse');
    }

    private function lockedScope(object $case): Collection
    {
        $ids = $this->members($case->client_id, $case->warehouse_id, current: true)->all();
        abort_unless($ids === array_column($this->decode($case->scope), 'location_id')
            && $ids === DB::table('pilot_retirement_locations')->where('pilot_retirement_id', $case->id)
                ->orderBy('location_id')->pluck('location_id')->map(fn ($id) => (int) $id)->all(),
            409, 'El perímetro ya no coincide con los IDs del expediente.');

        return $this->checkLocations($case->warehouse_id, $ids);
    }

    private function verifyCount(object $case, array $data, array $physical): void
    {
        $time = Carbon::parse($data['counted_at']);
        abort_if($time->isFuture() || ($case->retired_at && $time->lt(Carbon::parse($case->retired_at))), 422,
            'La hora del recuento debe corresponder al acto en curso.');
        abort_unless(Arr::sortRecursive($data['physical']) === Arr::sortRecursive($physical), 409,
            'El recuento no coincide por ubicación, partida, matrícula o cantidad.');
        $origins = collect($this->decode($case->scope))->whereIn('role', ['origin', 'both'])->pluck('location_id');
        $needed = collect($physical)->whereIn('location_id', $origins)->flatMap(
            fn ($location) => collect($location['batches'])->map(fn ($batch) => [$batch['batch_id'], $location['location_id']])
        )->sort()->values()->all();
        $custody = collect($data['custody'])->map(fn ($row) => [$row['batch_id'], $row['location_id']])->sort()->values()->all();
        abort_unless($needed === $custody, 422, 'Identifica la custodia ordinaria de todas las partidas que permanecen en origen.');
    }

    private function validatedWindow(object $case, array $data): void
    {
        $executor = User::query()->with('role')->find($data['executor_id']);
        abort_unless($executor?->hasRole(Role::ADMINISTRACION)
            && $this->access->allows($executor, $case->client_id, $case->warehouse_id), 422, 'El ejecutor debe ser de Administración del ámbito.');
        abort_unless(Carbon::parse($data['starts_at'])->lt(Carbon::parse($data['ends_at']))
            && Carbon::parse($data['ends_at'])->isFuture(), 422, 'Indica una ventana vigente o futura.');
    }

    private function request(int $client, int $warehouse, array $scope): object
    {
        $id = DB::table('pilot_retirements')->insertGetId([
            'client_id' => $client, 'warehouse_id' => $warehouse, 'state' => 'requested', 'version' => 0,
            'scope' => $this->json($scope), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pilot_retirement_locations')->insert(array_map(fn ($entry) => [
            'pilot_retirement_id' => $id, 'location_id' => $entry['location_id'],
        ], $scope));

        return (object) ['id' => $id, 'version' => 0];
    }

    private function requireState(object $case, array $states): void
    {
        abort_unless(in_array($case->state, $states, true), 409, 'El estado del expediente no admite esta actuación.');
    }

    private function current(int $client, int $warehouse, bool $lock = false): ?object
    {
        return DB::table('pilot_retirements')->where('client_id', $client)->where('warehouse_id', $warehouse)
            ->latest('id')->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    private function replay(string $key, string $fingerprint, bool $lock = false): ?array
    {
        $entry = DB::table('pilot_retirement_events')->where('operation_key', $key)
            ->when($lock, fn ($query) => $query->sharedLock())->first();
        if ($entry === null) {
            return null;
        }
        abort_unless(hash_equals($entry->fingerprint, $fingerprint), 409, 'El UUID ya corresponde a otra actuación.');

        return $this->decode($entry->result);
    }

    private function evidence(int $id): array
    {
        return $this->decode(DB::table('pilot_retirement_events')->where('id', $id)->firstOrFail(['evidence'])->evidence);
    }

    private function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    private function decode(string $data): array
    {
        return json_decode($data, true, flags: JSON_THROW_ON_ERROR);
    }
}
