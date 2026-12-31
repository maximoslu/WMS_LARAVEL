<?php

namespace App\Services\Returns;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ClientReturns
{
    public function __construct(private readonly ReturnStock $stock) {}

    public function requestOptions(User $actor, int $dispatchId, ?int $page = null, int $limit = 25): array
    {
        $user = $this->actor($actor);
        $dispatch = $this->dispatch($user, $dispatchId)->load('merchandiseRequest');
        $eligible = $this->stock->eligibleMovements($dispatch)->whereIn(DB::raw('COALESCE(from_warehouse_id, warehouse_id)'),
            $this->availableWarehouses($user->client_id)->select('id'));
        $pagination = $page === null ? null : $eligible->simplePaginate($limit, page: $page);
        $movements = $pagination?->getCollection() ?? $eligible->get();
        $warehouses = $this->warehouses($user->client_id, $movements);
        $available = $this->stock->requestableUnits($movements);

        return [
            'dispatch_id' => $dispatch->id,
            'expedition' => $dispatch->dispatchNumber(),
            'order' => $dispatch->merchandiseRequest?->referenceCode(),
            'lines' => $movements->filter(fn (InventoryMovement $movement) => $warehouses->has($this->warehouseId($movement)))
                ->map(fn (InventoryMovement $movement) => [
                    'movement_id' => $movement->id, 'warehouse_id' => $this->warehouseId($movement),
                    'warehouse' => $warehouses->get($this->warehouseId($movement))->name,
                    'sku' => $movement->sku, 'lot' => $movement->lot, 'shipped_units' => abs($movement->units_delta),
                    'requestable_units' => $available->get($movement->id),
                ])->values()->all(),
        ] + ($pagination === null ? [] : ['page' => $page, 'next_page' => $page < 1000 && $pagination->hasMorePages() ? $page + 1 : null]);
    }

    /** @param list<array{movement_id:int,quantity:int}> $lines */
    public function request(User $actor, int $dispatchId, array $lines, string $reason, string $operationKey, ?string $externalReference = null): array
    {
        $case = $this->submit($actor, $dispatchId, $lines, $reason, $operationKey, $externalReference);

        return $this->detail($actor, $case->public_id);
    }

    /** @param list<array{movement_id:int,quantity:int}> $lines */
    public function requestWithReceipt(User $actor, int $dispatchId, array $lines, string $reason, string $operationKey, ?string $externalReference): array
    {
        return $this->receipt($this->submit($actor, $dispatchId, $lines, $reason, $operationKey, $externalReference, onlyCreator: true));
    }

    public function requestReceipt(User $actor, string $operationKey): array
    {
        $user = $this->actor($actor);
        $key = strtolower($operationKey);
        $case = ReturnCase::query()->where('client_id', $user->client_id)->where('created_by', $user->id)
            ->where('portal_request_key', $key)->whereNotNull('goods_dispatch_id')
            ->whereHas('events', fn (Builder $events) => $events->where('user_id', $user->id)
                ->where('operation_key', $key)->where('action', 'requested'))->firstOrFail();

        return $this->receipt($case);
    }

    /** @param list<array{movement_id:int,quantity:int}> $lines */
    private function submit(User $actor, int $dispatchId, array $lines, string $reason, string $operationKey, ?string $externalReference, bool $onlyCreator = false): ReturnCase
    {
        $user = $this->actor($actor);
        $reason = trim($reason);
        $operationKey = strtolower($operationKey);
        $externalReference = filled($externalReference) ? trim($externalReference) : null;
        Validator::make(
            ['lines' => $lines, 'reason' => $reason, 'operation_key' => $operationKey, 'external_reference' => $externalReference],
            [
                'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
                'lines.*' => ['required', 'array:movement_id,quantity'],
                'lines.*.movement_id' => ['required', 'integer', 'min:1', 'distinct'],
                'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
                'reason' => ['required', 'string', 'max:1000'], 'operation_key' => ['required', 'uuid'],
                'external_reference' => ['nullable', 'string', 'max:120'],
            ],
        )->validate();
        $quantities = collect($lines)->mapWithKeys(fn (array $line) => [(int) $line['movement_id'] => (int) $line['quantity']])->sortKeys();
        $hash = hash('sha256', json_encode([$user->id, $dispatchId, $quantities->all(), $reason, $externalReference], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($user, $dispatchId, $quantities, $reason, $externalReference, $operationKey, $hash, $onlyCreator): ReturnCase {
            // Serialize request keys for the tenant, and serialize quantities against staff changes on the dispatch.
            abort_unless(Client::query()->where('active', true)->lockForUpdate()->find($user->client_id), 403);
            $previous = ReturnCase::query()->where('client_id', $user->client_id)->where('portal_request_key', $operationKey)
                ->lockForUpdate()->first();
            if ($previous) {
                abort_if($onlyCreator && (int) $previous->created_by !== $user->id, 404);
                abort_unless(hash_equals($previous->creation_hash, $hash), 409, 'Esa solicitud ya se registró con otros datos.');

                return $previous;
            }

            $dispatch = $this->dispatch($user, $dispatchId, lock: true);
            $movements = $this->stock->eligibleMovements($dispatch, lock: true)->whereKey($quantities->keys()->all())->lockForUpdate()->get();
            if ($movements->count() !== $quantities->count()) {
                throw ValidationException::withMessages(['lines' => 'Selecciona partidas trazadas de esa expedición.']);
            }
            $warehouses = $this->warehouses($user->client_id, $movements, lock: true);
            if ($warehouses->count() !== 1 || $movements->contains(fn (InventoryMovement $movement) => ! $warehouses->has($this->warehouseId($movement)))) {
                throw ValidationException::withMessages(['lines' => 'Selecciona partidas de una sola nave de origen activa.']);
            }
            $available = $this->stock->requestableUnits($movements, lock: true);
            foreach ($quantities as $id => $quantity) {
                if ($quantity > $available->get($id)) {
                    throw ValidationException::withMessages(['lines' => 'Las unidades solicitadas superan el saldo de la expedición disponible para devolución.']);
                }
            }

            $case = ReturnCase::query()->create([
                'public_id' => (string) Str::uuid(), 'portal_request_key' => $operationKey, 'creation_hash' => $hash,
                'client_id' => $user->client_id, 'warehouse_id' => $warehouses->keys()->sole(),
                'goods_dispatch_id' => $dispatch->id, 'created_by' => $user->id, 'kind' => 'announced',
                'state' => 'requested', 'external_reference' => $externalReference, 'reason' => $reason,
            ]);
            foreach ($movements as $movement) {
                $case->lines()->create([
                    'description' => $movement->sku.' · '.$movement->lot, 'inventory_movement_id' => $movement->id,
                    'expected_units' => $quantities->get($movement->id), 'operation_key' => (string) Str::uuid(), 'creation_hash' => $hash,
                ]);
            }
            $case->events()->create([
                'user_id' => $user->id, 'operation_key' => $operationKey, 'fingerprint' => $hash,
                'action' => 'requested', 'visibility' => 'client', 'message' => $reason,
                'details' => ['dispatch_id' => $dispatch->id, 'quantities' => $quantities->all()],
            ]);

            return $case;
        }, 5);
    }

    public function respond(User $actor, string $publicId, string $outcome, string $reason, string $operationKey): array
    {
        $user = $this->actor($actor);
        abort_unless(Str::isUuid($publicId), 404);
        $reason = trim($reason);
        $key = strtolower($operationKey);
        Validator::make(['outcome' => $outcome, 'reason' => $reason, 'operation_key' => $key], [
            'outcome' => ['required', 'in:approved,declined'], 'reason' => ['required', 'string', 'max:1000'],
            'operation_key' => ['required', 'uuid'],
        ])->validate();
        $hash = hash('sha256', json_encode([$user->id, 'client_response', $outcome, $reason], JSON_THROW_ON_ERROR));

        DB::transaction(function () use ($user, $publicId, $outcome, $reason, $key, $hash): void {
            $case = ReturnCase::query()->where('client_id', $user->client_id)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $previous = $case->events()->where('operation_key', $key)->lockForUpdate()->first();
            if ($previous) {
                abort_unless(hash_equals($previous->fingerprint, $hash), 409, 'Esa decisión ya se registró con otros datos.');

                return;
            }
            $case->setRelation('lines', $case->lines()->lockForUpdate()->get(['id', 'state']));
            abort_unless($this->canRespond($case), 409, 'El expediente no tiene una decisión del cliente pendiente de registrar.');
            $case->events()->create([
                'user_id' => $user->id, 'operation_key' => $key, 'fingerprint' => $hash, 'action' => 'client_decision',
                'visibility' => 'client', 'message' => $reason, 'details' => ['outcome' => $outcome, 'channel' => 'portal'],
            ]);
        }, 5);

        return $this->detail($actor, $publicId);
    }

    /** @return LengthAwarePaginator<int, array> */
    public function list(User $actor, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        return $this->query($actor)->with(['dispatch.merchandiseRequest'])->withCount('lines')
            ->latest('id')->paginate(max(1, min(50, $perPage)), page: $page)->through(fn (ReturnCase $case) => $this->summary($case));
    }

    public function detail(User $actor, string $publicId): array
    {
        $query = $this->query($actor);
        abort_unless(Str::isUuid($publicId), 404);
        $case = $query->where('public_id', $publicId)->with([
            'dispatch.merchandiseRequest', 'lines.movement',
            'events' => fn ($events) => $events->where('visibility', 'client'),
        ])->firstOrFail();

        return $this->summary($case) + [
            'can_decide' => $this->canRespond($case),
            'lines' => $case->lines->map(fn (ReturnLine $line) => [
                'description' => $line->movement?->sku ?? 'Mercancía por identificar',
                'expected_units' => $line->expected_units,
                'received_units' => $line->received_units,
                'state' => $line->state, 'state_label' => ReturnLine::STATES[$line->state],
            ])->all(),
            'communications' => $case->events->map(fn ($event) => [
                'kind' => $event->action, 'message' => $event->message,
                'outcome' => $event->details['outcome'] ?? null,
                'created_at' => $event->created_at->toISOString(),
            ])->all(),
        ];
    }

    private function canRespond(ReturnCase $case): bool
    {
        return $case->requires_client_decision && $case->authorized_at !== null && $case->arrived_at !== null
            && in_array($case->state, ['inspection', 'closed'], true)
            && $case->lines->contains(fn (ReturnLine $line): bool => in_array($line->state, ['inspected', 'held'], true));
    }

    private function actor(User $actor): User
    {
        $user = User::query()->with(['role', 'client'])->find($actor->id);
        abort_unless($user?->active && $user->hasRole(Role::CLIENTE) && $user->client?->active, 403);

        return $user;
    }

    private function query(User $actor): Builder
    {
        return ReturnCase::query()->where('client_id', $this->actor($actor)->client_id);
    }

    private function dispatch(User $actor, int $dispatchId, bool $lock = false): GoodsDispatch
    {
        return GoodsDispatch::query()->where('client_id', $actor->client_id)->whereNotNull('stock_applied_at')
            ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
            ->where(fn (Builder $query) => $query->whereNull('merchandise_request_id')
                ->orWhereHas('merchandiseRequest', fn (Builder $order) => $order->where('client_id', $actor->client_id)))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($dispatchId);
    }

    private function warehouseId(InventoryMovement $movement): ?int
    {
        return $movement->from_warehouse_id ?? $movement->warehouse_id;
    }

    private function availableWarehouses(int $clientId): Builder
    {
        return Warehouse::query()->where('active', true)
            ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $clientId));
    }

    private function warehouses(int $clientId, Collection $movements, bool $lock = false): Collection
    {
        return $this->availableWarehouses($clientId)->whereKey($movements->map($this->warehouseId(...))->filter()->unique()->all())
            ->when($lock, fn (Builder $query) => $query->sharedLock())->get()->keyBy('id');
    }

    private function receipt(ReturnCase $case): array
    {
        return [
            'key' => $case->portal_request_key,
            'dispatch_id' => $case->goods_dispatch_id,
            'public_id' => $case->public_id,
            'reference' => $this->reference($case),
            'requested_at' => $case->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    private function reference(ReturnCase $case): string
    {
        return $case->external_reference ?? 'DEV-'.str_pad((string) $case->id, 6, '0', STR_PAD_LEFT);
    }

    private function summary(ReturnCase $case): array
    {
        $dispatch = $case->dispatch;

        return [
            'public_id' => $case->public_id,
            'reference' => $this->reference($case),
            'state' => $case->state, 'state_label' => ReturnCase::STATES[$case->state],
            'kind' => $case->kind,
            'expedition' => $dispatch?->dispatchNumber(),
            'order' => $dispatch?->merchandiseRequest?->referenceCode(),
            'lines_count' => $case->lines_count ?? $case->lines->count(),
            'created_at' => $case->created_at->toISOString(),
            'arrived_at' => $case->arrived_at?->toISOString(),
            'closed_at' => $case->closed_at?->toISOString(),
        ];
    }
}
