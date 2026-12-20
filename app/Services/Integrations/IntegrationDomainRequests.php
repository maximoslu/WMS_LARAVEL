<?php

namespace App\Services\Integrations;

use App\Models\GoodsDispatch;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\InventoryMovement;
use App\Models\OperationalTaskScope;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\Returns\ReturnStock;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IntegrationDomainRequests
{
    public function __construct(
        private readonly InboundNotices $inbound,
        private readonly ReturnWorkflow $returns,
        private readonly ReturnStock $stock,
    ) {}

    public function warehouses(IntegrationConnection $connection): Builder
    {
        $query = Warehouse::query()->where('active', true)
            ->where(fn (Builder $allowed) => $allowed->whereNull('client_id')->orWhere('client_id', $connection->client_id));

        return $query->when(! $connection->actor->isSuperAdmin(), fn (Builder $scope) => $scope->whereIn('id',
            OperationalTaskScope::query()->select('warehouse_id')->where('enabled', true)
                ->where('user_id', $connection->actor_id)->where('client_id', $connection->client_id)));
    }

    public function returnOptions(IntegrationConnection $connection, int $dispatchId, int $after, int $limit): array
    {
        $shipments = GoodsDispatch::query();
        $warehouses = $this->warehouses($connection)->select('id');
        $originWarehouse = DB::raw('COALESCE(from_warehouse_id, warehouse_id)');
        $tracedOrigin = InventoryMovement::query()->selectRaw('1')
            ->where('client_id', $connection->client_id)
            ->where('source_type', $shipments->getModel()->getMorphClass())
            ->whereColumn('source_id', 'goods_dispatches.id')
            ->where('movement_type', InventoryMovement::DISPATCH)
            ->whereIn($originWarehouse, $warehouses);

        $dispatch = $shipments->where('client_id', $connection->client_id)
            ->whereNotNull('stock_applied_at')->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
            ->whereExists($tracedOrigin)->findOrFail($dispatchId);
        $rows = $this->stock->eligibleMovements($dispatch)->where('id', '>', $after)
            ->whereIn($originWarehouse, $warehouses)->limit($limit + 1)->get();
        $page = $rows->take($limit);
        $available = $this->stock->requestableUnits($page);

        return [
            'data' => $page->map(fn (InventoryMovement $row): array => [
                'movement_id' => $row->id, 'warehouse_id' => $row->from_warehouse_id ?? $row->warehouse_id,
                'sku' => $row->sku, 'lot' => $row->lot, 'requestable_units' => $available->get($row->id),
            ])->values(),
            'next_after_id' => $rows->count() > $limit ? $page->last()->id : null,
        ];
    }

    public function receive(IntegrationOperation $operation): array
    {
        $connection = $operation->connection;
        $notice = $this->inbound->create($connection->actor, [
            ...$operation->payload, 'client_id' => $connection->client_id,
            'external_source' => 'u10_connection_'.$connection->id, 'external_id' => $operation->external_id,
        ]);

        return ['notice_reference' => $notice->referenceCode()];
    }

    public function requestReturn(IntegrationOperation $operation): array
    {
        $connection = $operation->connection;
        $payload = $operation->payload;
        $actor = $connection->actor;
        $case = $this->returns->create($actor, [
            'client_id' => $connection->client_id, 'warehouse_id' => $payload['warehouse_id'],
            'dispatch_id' => $payload['dispatch_id'], 'kind' => 'announced', 'reason' => $payload['reason'],
            'external_reference' => $operation->external_id, 'operation_key' => (string) Str::uuid(),
        ]);
        $warehouseId = $case->warehouse_id;
        $lines = $payload['lines'];
        $eligible = $this->stock->eligibleMovements($case->dispatch)
            ->whereKey(array_column($lines, 'movement_id'))
            ->whereRaw('COALESCE(from_warehouse_id, warehouse_id) = ?', [$warehouseId])
            ->count();
        if ($eligible !== count($lines)) {
            throw ValidationException::withMessages(['lines' => 'Selecciona partidas trazadas de la nave de origen de la expedición.']);
        }

        foreach ($lines as $line) {
            $this->returns->execute($actor, $case, 'add_line', [
                'movement_id' => $line['movement_id'], 'expected' => $line['quantity'],
                'operation_key' => (string) Str::uuid(),
            ]);
        }

        return ['return_reference' => $case->public_id, 'state' => $case->state];
    }
}
