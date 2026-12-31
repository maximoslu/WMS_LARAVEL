<?php

namespace App\Services\Mobile;

use App\Models\Client;
use App\Models\Role;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\BlindStockCount;
use App\Support\Mobile\MobileProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MobileBlindInventoryStart
{
    public function __construct(private readonly BlindStockCount $counts, private readonly TaskAccess $access) {}

    public function enabled(): bool
    {
        return config('mobile.variant') === 'grouped' && config('mobile.blind_count_start') === true;
    }

    public function allowsRole(User $actor): bool
    {
        return $actor->active && $actor->portal_permissions === null && $actor->canAccessRole(Role::ADMINISTRACION);
    }

    public function scopes(User $actor): array
    {
        if (! $this->enabled() || ! $this->allowsRole($actor)) {
            return [];
        }

        $stockPairs = $this->counts->countableStock(StockPallet::query())
            ->join('locations', 'locations.id', '=', 'stock_pallets.location_id')
            ->where('locations.active', true)->where('locations.catalog_version', 0)
            ->whereNotNull('locations.zone')->whereRaw('TRIM(locations.zone) <> ?', [''])
            ->select('stock_pallets.client_id', 'locations.warehouse_id');
        $receiptPairs = StockInventorySession::query()->where('mode', StockInventorySession::MODE_BLIND)
            ->where('started_by', $actor->id)->where('scope_filters->origin', 'manual')
            ->select('client_id', 'scope_filters->warehouse_id as warehouse_id');
        $pairs = DB::query()->fromSub($stockPairs->union($receiptPairs), 'pairs');

        return $this->access->withinScopes($pairs, $actor, 'pairs')
            ->join('clients as company', 'company.id', '=', 'pairs.client_id')
            ->join('warehouses as site', 'site.id', '=', 'pairs.warehouse_id')
            ->select(['company.id as client_id', 'company.name as client_name', 'site.id as warehouse_id', 'site.name as warehouse_name'])
            ->orderBy('company.id')->orderBy('site.id')->limit(100)->get()->map(static fn (object $scope): array => [
                'clientId' => (string) $scope->client_id, 'clientName' => $scope->client_name,
                'warehouseId' => (string) $scope->warehouse_id, 'warehouseName' => $scope->warehouse_name,
            ])->all();
    }

    public function options(User $actor, int $clientId, int $warehouseId, int $zonePage, int $operatorPage, int $limit): array
    {
        $this->authorizePair($actor, $clientId, $warehouseId);
        $zones = $this->counts->zoneOptions($clientId, $warehouseId)->simplePaginate($limit, pageName: 'zonePage', page: $zonePage);
        $operators = $this->counts->availableStaff($clientId)->whereExists(DB::table('operational_task_scopes')->selectRaw('1')
            ->whereColumn('user_id', 'users.id')->where('client_id', $clientId)->where('warehouse_id', $warehouseId)
            ->where('enabled', true))->orderBy('users.name')->orderBy('users.id')->simplePaginate(
                $limit, ['users.id', 'users.name'], pageName: 'operatorPage', page: $operatorPage,
            );

        return [
            'clientId' => (string) $clientId, 'warehouseId' => (string) $warehouseId,
            'zones' => $zones->getCollection()->pluck('zone')->all(),
            'operators' => $operators->getCollection()->map(static fn (User $operator): array => [
                'id' => (string) $operator->id, 'displayName' => Str::limit($operator->name, 200, ''),
            ])->all(),
            'zonePage' => $zonePage, 'nextZonePage' => $zonePage < 1000 && $zones->hasMorePages() ? $zonePage + 1 : null,
            'operatorPage' => $operatorPage, 'nextOperatorPage' => $operatorPage < 1000 && $operators->hasMorePages() ? $operatorPage + 1 : null,
        ];
    }

    /** The caller locks the actor and session in the start transaction. */
    public function start(User $actor, int $clientId, int $warehouseId, array $input, string $key): array
    {
        $this->authorizePair($actor, $clientId, $warehouseId, lock: true, starting: true);
        $existing = StockInventorySession::query()->where('uuid', $key)->sharedLock()->first();
        if ($existing !== null) {
            return $this->repeat($existing, $actor, $clientId, $warehouseId, $input);
        }

        $zone = $this->counts->zoneOptions($clientId, $warehouseId)->where('locations.zone', $input['zone'])->first()?->zone;
        if ($zone !== $input['zone']) {
            throw ValidationException::withMessages(['zone' => 'Selecciona una zona activa con partidas positivas del cliente en esta nave.']);
        }

        $this->lockOperators($clientId, $warehouseId, (int) $input['counterId'], (int) $input['recounterId']);
        try {
            $count = $this->counts->start($actor, [
                'client_id' => $clientId, 'warehouse_id' => $warehouseId, 'zone' => $zone,
                'counter_id' => (int) $input['counterId'], 'recounter_id' => (int) $input['recounterId'],
            ], origin: 'manual', operationKey: $key);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = StockInventorySession::query()->where('uuid', $key)->sharedLock()->first();
            if ($existing === null) {
                throw $exception;
            }

            return $this->repeat($existing, $actor, $clientId, $warehouseId, $input);
        }
        if ($count === null) {
            throw ValidationException::withMessages(['zone' => 'No hay partidas positivas en el alcance seleccionado.']);
        }

        return $this->receipt($count, $actor, $clientId, $warehouseId);
    }

    /** The caller locks the actor and session while rechecking the receipt pair. */
    public function operation(User $actor, int $clientId, int $warehouseId, string $key): array
    {
        $this->authorizePair($actor, $clientId, $warehouseId, lock: true);
        $count = StockInventorySession::query()->where('uuid', $key)->where('started_by', $actor->id)
            ->where('client_id', $clientId)->where('scope_filters->warehouse_id', $warehouseId)->sharedLock()->firstOrFail();

        return $this->receipt($count, $actor, $clientId, $warehouseId);
    }

    private function authorizePair(User $actor, int $clientId, int $warehouseId, bool $lock = false, bool $starting = false): void
    {
        abort_unless($this->enabled(), 404);
        abort_unless($this->allowsRole($actor), 403);
        abort_unless($this->access->allows($actor, $clientId, $warehouseId, lock: $lock), 404);
        if ($lock) {
            $client = Client::query()->whereKey($clientId)->where('active', true)
                ->when($starting, fn (Builder $client) => $client->lockForUpdate(), fn (Builder $client) => $client->sharedLock())->first(['id']);
            $warehouse = Warehouse::query()->whereKey($warehouseId)->where('active', true)
                ->where(fn (Builder $site) => $site->whereNull('client_id')->orWhere('client_id', $clientId))->sharedLock()->first(['id']);
            abort_unless($client !== null && $warehouse !== null, 404);
        }
    }

    private function lockOperators(int $clientId, int $warehouseId, int $counter, int $recounter): void
    {
        $operators = $this->counts->availableStaff($clientId)->whereKey([$counter, $recounter])->orderBy('users.id')->lockForUpdate()->get();
        if ($operators->count() !== 2 || $operators->contains(fn (User $operator): bool => ! $this->access->allows($operator, $clientId, $warehouseId, lock: true))) {
            throw ValidationException::withMessages(['counterId' => 'Selecciona dos operarios distintos de Almacén habilitados para el cliente y la nave.']);
        }
    }

    private function repeat(StockInventorySession $count, User $actor, int $clientId, int $warehouseId, array $input): array
    {
        $receipt = $this->receipt($count, $actor, $clientId, $warehouseId);
        if ($receipt['zone'] !== $input['zone'] || $receipt['counterId'] !== $input['counterId'] || $receipt['recounterId'] !== $input['recounterId']) {
            throw new MobileProblem(409, 'idempotency_conflict');
        }

        return $receipt;
    }

    private function receipt(StockInventorySession $count, User $actor, int $clientId, int $warehouseId): array
    {
        $scope = $count->scope_filters;
        abort_unless($count->mode === StockInventorySession::MODE_BLIND && (int) $count->started_by === $actor->id
            && (int) $count->client_id === $clientId && (int) ($scope['client_id'] ?? 0) === $clientId
            && (int) ($scope['warehouse_id'] ?? 0) === $warehouseId && ($scope['origin'] ?? null) === 'manual'
            && isset($scope['zone'], $scope['counter_id'], $scope['recounter_id']), 404);

        return [
            'operationKey' => strtolower($count->uuid), 'countId' => (string) $count->id, 'clientId' => (string) $clientId,
            'warehouseId' => (string) $warehouseId, 'zone' => $scope['zone'], 'counterId' => (string) $scope['counter_id'],
            'recounterId' => (string) $scope['recounter_id'], 'state' => 'created', 'recordedAt' => $count->started_at->utc()->toIso8601ZuluString(),
        ];
    }
}
