<?php

namespace App\Http\Controllers\Mobile;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Locations\Pilot\PilotWriteConflict;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\Mobile\StockRelocationPrecondition;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\StockBatchRelocationService;
use App\Support\Locations\LocationCode;
use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class StockRelocationConfirmationController
{
    private const OPERATION = 'stock.relocate';

    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileAccess $mobile,
        private readonly MobileSessionService $sessions,
        private readonly TaskAccess $access,
        private readonly LocationIntegrityService $catalog,
        private readonly StockBatchRelocationService $relocations,
    ) {}

    public function confirm(Request $request, string $stockId): JsonResponse
    {
        $this->authorizeActor($request->user());
        $id = filter_var($stockId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $key = $request->header('Idempotency-Key');
        if ($key === null || ! preg_match(self::UUID_V4, $key)) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }

        $body = Validator::make(['body' => $request->json()->all()], [
            'body' => ['required', 'array:clientId,originWarehouseId,originLocationId,destinationWarehouseId,destinationLocationId,precondition'],
            'body.clientId' => ['required', 'integer', 'min:1'],
            'body.originWarehouseId' => ['required', 'integer', 'min:1'],
            'body.originLocationId' => ['present', 'nullable', 'integer', 'min:1'],
            'body.destinationWarehouseId' => ['required', 'integer', 'min:1'],
            'body.destinationLocationId' => ['required', 'integer', 'min:1'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
        ])->validate()['body'];

        $input = [
            'clientId' => (int) $body['clientId'],
            'originWarehouseId' => (int) $body['originWarehouseId'],
            'originLocationId' => $body['originLocationId'] === null ? null : (int) $body['originLocationId'],
            'destinationWarehouseId' => (int) $body['destinationWarehouseId'],
            'destinationLocationId' => (int) $body['destinationLocationId'],
            'precondition' => $body['precondition'],
        ];
        $fingerprint = hash('sha256', json_encode([self::OPERATION, $id, $input], JSON_THROW_ON_ERROR));
        $correlationId = MobileApiResponse::correlation($request);

        $result = $this->sessions->withLockedActor(
            $request, fn (User $actor): array => $this->apply($actor, $id, $key, $input, $fingerprint, $correlationId),
        );

        return response()->json($result);
    }

    public function receipt(Request $request, string $key): JsonResponse
    {
        $actor = $request->user();
        $this->authorizeActor($actor);
        abort_unless(preg_match(self::UUID_V4, $key), 404);

        return response()->json($this->recover($actor, $key));
    }

    public function history(Request $request): JsonResponse
    {
        $actor = $request->user();
        $this->authorizeActor($actor);
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'stockId' => ['sometimes', 'integer', 'min:1'],
        ]);

        $movements = InventoryMovement::query()
            ->join('mobile_operation_receipts as receipt', fn (JoinClause $join) => $join
                ->on('receipt.inventory_movement_id', '=', 'inventory_movements.id')
                ->on('receipt.client_id', '=', 'inventory_movements.client_id')
                ->on('receipt.subject_id', '=', 'inventory_movements.stock_pallet_id')
                ->on('receipt.warehouse_id', '=', 'inventory_movements.from_warehouse_id')
                ->on('receipt.actor_id', '=', 'inventory_movements.user_id')
                ->on('receipt.correlation_id', '=', 'inventory_movements.correlation_id'))
            ->where('receipt.actor_id', $actor->id)->where('receipt.operation', self::OPERATION)
            ->whereNotNull('receipt.completed_at')
            ->whereNotNull('inventory_movements.to_location_id')
            ->where('inventory_movements.movement_type', InventoryMovement::TRANSFER)
            ->when(isset($input['stockId']), fn ($query) => $query->where('receipt.subject_id', (int) $input['stockId']));

        $this->access->withinScopes($movements, $actor, 'receipt');
        $this->access->withinScopes($movements, $actor, 'inventory_movements', 'to_warehouse_id');
        $rows = $movements->orderByDesc('receipt.completed_at')->orderByDesc('inventory_movements.id')
            ->limit((int) ($input['limit'] ?? 20))->get(['inventory_movements.*', 'receipt.completed_at as receipt_completed_at']);

        return response()->json([
            'items' => $rows->map(fn (InventoryMovement $movement): array => $this->receiptDetails($movement, $movement->receipt_completed_at))->all(),
        ]);
    }

    private function apply(User $actor, int $id, string $key, array $input, string $fingerprint, string $correlationId): array
    {
        $this->authorizeActor($actor);
        $this->authorizeWarehouses($actor, $input['clientId'], $input['originWarehouseId'], $input['destinationWarehouseId'], lock: true);

        try {
            DB::table('mobile_operation_receipts')->insert([
                'operation_key' => $key,
                'actor_id' => $actor->id,
                'client_id' => $input['clientId'],
                'warehouse_id' => $input['originWarehouseId'],
                'operation' => self::OPERATION,
                'subject_id' => $id,
                'fingerprint' => $fingerprint,
                'correlation_id' => $correlationId,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->recover($actor, $key, $fingerprint);
        }

        $batch = StockPallet::query()->withPhysicalStock()->with('location')
            ->where('client_id', $input['clientId'])->findOrFail($id);
        $originWarehouse = (int) ($batch->location?->warehouse_id ?? $batch->unlocated_warehouse_id);
        abort_unless($this->access->allows($actor, $input['clientId'], $originWarehouse), 404);
        Location::query()->catalog()->where('active', true)
            ->where('warehouse_id', $input['destinationWarehouseId'])->findOrFail($input['destinationLocationId']);

        try {
            $movement = $this->relocations->relocateWhole(
                $id, $input['destinationLocationId'], $actor,
                validateLocked: fn (StockPallet $locked, Location $destination) => $this->validateLocked($actor, $locked, $destination, $input),
                mobileCorrelationId: $correlationId,
            );
        } catch (QueryException $error) {
            if (PilotWriteConflict::matches($error)) {
                throw new MobileProblem(409, 'conflict');
            }
            throw $error;
        }

        $completed = now();
        DB::table('mobile_operation_receipts')->where('operation_key', $key)->update([
            'inventory_movement_id' => $movement->id, 'completed_at' => $completed,
        ]);

        return $this->formatReceipt($key, $movement, $completed->toDateTimeString());
    }

    private function validateLocked(User $actor, StockPallet $batch, Location $destination, array $input): void
    {
        $origin = $batch->location_id === null ? null : Location::query()->sharedLock()->findOrFail($batch->location_id);
        $batch->setRelation('location', $origin);
        $originWarehouse = (int) ($origin?->warehouse_id ?? $batch->unlocated_warehouse_id);
        abort_unless((int) $batch->client_id === $input['clientId'] && (int) $batch->item?->client_id === $input['clientId']
            && (int) $destination->warehouse_id === $input['destinationWarehouseId'], 404);
        $this->authorizeWarehouses($actor, $input['clientId'], $originWarehouse, $input['destinationWarehouseId'], lock: true);
        $warehouseIds = array_unique([$originWarehouse, $input['destinationWarehouseId']]);
        $warehouses = Warehouse::query()->whereKey($warehouseIds)->orderBy('id')->sharedLock()->get();
        abort_unless($warehouses->count() === count($warehouseIds) && $warehouses->every(
            fn (Warehouse $warehouse): bool => $warehouse->active
                && ($warehouse->client_id === null || (int) $warehouse->client_id === $input['clientId']),
        ), 404);

        $originId = $origin === null ? null : (int) $origin->id;
        if ($originWarehouse !== $input['originWarehouseId'] || $originId !== $input['originLocationId']
            || ! hash_equals(StockRelocationPrecondition::for($actor, $batch, $destination, currentRead: true), $input['precondition'])) {
            throw new MobileProblem(409, 'stock_changed');
        }
        abort_if($destination->is($origin) || ($originWarehouse === (int) $destination->warehouse_id
            && LocationCode::normalize($origin?->code) === LocationCode::normalize($destination->code)), 409);
        abort_unless($this->catalog->isLocationCompatibleWithClient($destination, $input['clientId']), 404);
        abort_if(DB::table('pilot_active_locations')->whereIn('location_id', array_filter([$originId, $destination->id]))->exists(), 409);
    }

    private function recover(User $actor, string $key, ?string $fingerprint = null): array
    {
        $record = DB::table('mobile_operation_receipts')->where('operation_key', $key)
            ->when($fingerprint !== null, fn ($query) => $query->lockForUpdate())->first();
        abort_if($record === null || (int) $record->actor_id !== (int) $actor->id, 404);
        if ($record->operation !== self::OPERATION) {
            abort_if($fingerprint === null, 404);
            throw new MobileProblem(409, 'idempotency_conflict');
        }
        abort_if($record->completed_at === null || $record->inventory_movement_id === null, 404);
        $movement = InventoryMovement::query()->where('client_id', $record->client_id)
            ->where('stock_pallet_id', $record->subject_id)->where('from_warehouse_id', $record->warehouse_id)
            ->where('user_id', $actor->id)->where('movement_type', InventoryMovement::TRANSFER)
            ->where('correlation_id', $record->correlation_id)
            ->when($fingerprint !== null, fn ($query) => $query->sharedLock())->findOrFail($record->inventory_movement_id);
        $this->authorizeWarehouses(
            $actor, (int) $record->client_id, (int) $movement->from_warehouse_id, (int) $movement->to_warehouse_id,
            lock: $fingerprint !== null,
        );
        if ($fingerprint !== null && ! hash_equals($record->fingerprint, $fingerprint)) {
            throw new MobileProblem(409, 'idempotency_conflict');
        }

        return $this->formatReceipt($key, $movement, $record->completed_at);
    }

    private function authorizeActor(User $actor): void
    {
        abort_unless(config('mobile.relocations_enabled') === true, 404);
        abort_unless($this->mobile->canRelocateStock($actor), 403);
    }

    private function authorizeWarehouses(User $actor, int $clientId, int $origin, int $destination, bool $lock = false): void
    {
        $warehouses = array_unique([$origin, $destination]);
        sort($warehouses, SORT_NUMERIC);
        foreach ($warehouses as $warehouse) {
            abort_unless($this->access->allows($actor, $clientId, $warehouse, lock: $lock), 404);
        }
    }

    private function formatReceipt(string $key, InventoryMovement $movement, string $recordedAt): array
    {
        return ['key' => $key, ...$this->receiptDetails($movement, $recordedAt)];
    }

    private function receiptDetails(InventoryMovement $movement, string $recordedAt): array
    {
        return [
            'operation' => self::OPERATION,
            'state' => 'completed',
            'stockId' => (string) $movement->stock_pallet_id,
            'originWarehouseId' => (string) $movement->from_warehouse_id,
            'originLocationId' => $movement->from_location_id === null ? null : (string) $movement->from_location_id,
            'destinationWarehouseId' => (string) $movement->to_warehouse_id,
            'destinationLocationId' => (string) $movement->to_location_id,
            'movementRef' => $movement->uuid,
            'correlationId' => $movement->correlation_id,
            'recordedAt' => CarbonImmutable::parse($recordedAt)->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
