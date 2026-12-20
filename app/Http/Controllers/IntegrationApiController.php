<?php

namespace App\Http\Controllers;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\DispatchManifestShipment;
use App\Models\GoodsDispatch;
use App\Models\IntegrationCarrierLabel;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\ReturnCase;
use App\Models\Warehouse;
use App\Services\Integrations\IntegrationDomainRequests;
use App\Services\Integrations\IntegrationQueue;
use App\Services\Integrations\IntegrationStock;
use App\Support\WmsLineType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class IntegrationApiController extends Controller
{
    private const IDENTIFIER = 'regex:/\A[A-Za-z0-9._-]{1,100}\z/';

    public function items(Request $request): JsonResponse
    {
        $items = Item::query()->where('client_id', $this->connection($request)->client_id)
            ->select(['id', 'sku', 'description', 'lot', 'status', 'units_per_pallet']);

        return $this->page($request, $items, fn (Item $item): array => $item->toArray());
    }

    public function stock(Request $request, int $item, IntegrationStock $stock): JsonResponse
    {
        $item = Item::query()->where('client_id', $this->connection($request)->client_id)->findOrFail($item);

        return response()->json(['item_id' => $item->id, 'units' => $stock->forItem($item)]);
    }

    public function orders(Request $request): JsonResponse
    {
        $orders = MerchandiseRequest::query()->where('client_id', $this->connection($request)->client_id)
            ->where('status', '!=', MerchandiseRequest::STATUS_DRAFT);

        return $this->page($request, $orders, $this->orderData(...));
    }

    public function externalOrder(Request $request, string $external): JsonResponse
    {
        $connection = $this->connection($request);
        $operation = $connection->operations()->where('kind', IntegrationOperation::ORDER)
            ->where('external_id', strtolower($external))->whereNotNull('order_id')->firstOrFail();
        $order = MerchandiseRequest::query()->where('client_id', $connection->client_id)->findOrFail($operation->order_id);

        return response()->json(['external_id' => $operation->external_id, ...$this->orderData($order)]);
    }

    public function submit(Request $request, IntegrationQueue $queue): JsonResponse
    {
        abort_if($this->connection($request)->provider === 'shop_lab', 409, 'Usa el contrato de pedidos de tienda.');

        $data = $request->validate([
            'client_id' => ['missing'],
            'external_id' => ['required', 'string', self::IDENTIFIER],
            'service_level' => ['required', Rule::enum(MerchandiseRequestServiceLevel::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:item_id,line_type,quantity,stock_pallet_id,stock_peak_index'],
            'lines.*.item_id' => ['required', 'integer', 'min:1'],
            'lines.*.line_type' => ['required', Rule::in(WmsLineType::values())],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.stock_pallet_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.stock_peak_index' => ['nullable', 'integer', 'min:1'],
        ]);
        $lines = array_map(fn (array $line): array => [
            'item_id' => (int) $line['item_id'],
            'line_type' => $line['line_type'],
            'quantity' => (int) $line['quantity'],
            'stock_pallet_id' => isset($line['stock_pallet_id']) ? (int) $line['stock_pallet_id'] : null,
            'stock_peak_index' => isset($line['stock_peak_index']) ? (int) $line['stock_peak_index'] : null,
        ], $data['lines']);

        $operation = $queue->enqueue(
            $this->connection($request), IntegrationOperation::ORDER, $this->key($request), strtolower($data['external_id']),
            ['service_level' => $data['service_level'], 'notes' => $data['notes'] ?? null, 'lines' => $lines],
        );

        return $this->queued($operation);
    }

    public function warehouses(Request $request, IntegrationDomainRequests $domain): JsonResponse
    {
        $scope = $domain->warehouses($this->connection($request))->select(['id', 'code', 'name']);

        return $this->page($request, $scope, fn (Warehouse $warehouse): array => $warehouse->only(['id', 'code', 'name']));
    }

    public function returnOptions(Request $request, int $dispatch, IntegrationDomainRequests $domain): JsonResponse
    {
        $filter = $request->validate(['after_id' => ['sometimes', 'integer', 'min:0'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return response()->json($domain->returnOptions($this->connection($request), $dispatch, (int) ($filter['after_id'] ?? 0), (int) ($filter['limit'] ?? 50)));
    }

    public function submitReceiptNotice(Request $request, IntegrationQueue $queue): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['missing'],
            'external_id' => ['required', 'string', self::IDENTIFIER],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:item_id,expected_units'],
            'lines.*.item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.expected_units' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $lines = collect($data['lines'])->map(fn (array $line): array => [
            'item_id' => (int) $line['item_id'], 'expected_units' => (int) $line['expected_units'],
        ])->sortBy('item_id')->values()->all();

        return $this->queued($queue->enqueue(
            $this->connection($request), IntegrationOperation::RECEIPT_NOTICE, $this->key($request), strtolower($data['external_id']),
            ['warehouse_id' => (int) $data['warehouse_id'], 'expected_on' => $data['expected_on'] ?? null, 'lines' => $lines],
        ));
    }

    public function submitReturnRequest(Request $request, IntegrationQueue $queue): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['missing'],
            'external_id' => ['required', 'string', self::IDENTIFIER],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'dispatch_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:movement_id,quantity'],
            'lines.*.movement_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $lines = collect($data['lines'])->map(fn (array $line): array => [
            'movement_id' => (int) $line['movement_id'], 'quantity' => (int) $line['quantity'],
        ])->sortBy('movement_id')->values()->all();

        return $this->queued($queue->enqueue(
            $this->connection($request), IntegrationOperation::RETURN_REQUEST, $this->key($request), strtolower($data['external_id']),
            ['warehouse_id' => (int) $data['warehouse_id'], 'dispatch_id' => (int) $data['dispatch_id'], 'reason' => $data['reason'], 'lines' => $lines],
        ));
    }

    public function shipments(Request $request): JsonResponse
    {
        $filter = $request->validate(['order_id' => ['sometimes', 'integer', 'min:1']]);
        $shipments = GoodsDispatch::query()->where('client_id', $this->connection($request)->client_id)
            ->when(isset($filter['order_id']), fn (Builder $query) => $query->where('merchandise_request_id', $filter['order_id']))
            ->addSelect(['manifest_delivery_at' => DispatchManifestShipment::query()
                ->select('delivered_at')->whereColumn('goods_dispatch_id', 'goods_dispatches.id')
                ->whereNotNull('delivered_at')->latest('delivered_at')->limit(1)])
            ->withCasts(['manifest_delivery_at' => 'datetime']);

        return $this->page($request, $shipments, $this->shipmentData(...));
    }

    public function label(Request $request, int $dispatch, IntegrationQueue $queue): JsonResponse
    {
        $connection = $this->connection($request);
        GoodsDispatch::query()->where('client_id', $connection->client_id)->findOrFail($dispatch);
        $operation = $queue->enqueue($connection, IntegrationOperation::LABEL, $this->key($request), (string) $dispatch, ['dispatch_id' => $dispatch]);

        return $this->queued($operation);
    }

    public function cancelLabel(Request $request, int $dispatch, IntegrationQueue $queue): JsonResponse
    {
        $connection = $this->connection($request);
        GoodsDispatch::query()->where('client_id', $connection->client_id)->findOrFail($dispatch);

        return $this->queued($queue->enqueue($connection, IntegrationOperation::LABEL_CANCEL, $this->key($request),
            (string) $dispatch, ['dispatch_id' => $dispatch]));
    }

    public function returnLabel(Request $request, int $dispatch, IntegrationQueue $queue): JsonResponse
    {
        $connection = $this->connection($request);
        GoodsDispatch::query()->where('client_id', $connection->client_id)->findOrFail($dispatch);
        $data = $request->validate(['return_reference' => ['required', 'uuid']]);
        $reference = strtolower($data['return_reference']);

        return $this->queued($queue->enqueue($connection, IntegrationOperation::RETURN_LABEL, $this->key($request), $reference,
            ['dispatch_id' => $dispatch, 'return_reference' => $reference]));
    }

    public function tracking(Request $request, int $dispatch): JsonResponse
    {
        $connection = $this->connection($request);
        $shipment = GoodsDispatch::query()->where('client_id', $connection->client_id)->findOrFail($dispatch);
        $filters = $request->validate(['return_reference' => ['sometimes', 'uuid']]);
        $returnId = isset($filters['return_reference'])
            ? ReturnCase::query()->where('client_id', $connection->client_id)->where('goods_dispatch_id', $dispatch)
                ->where('public_id', $filters['return_reference'])->firstOrFail()->id
            : null;
        $label = IntegrationCarrierLabel::query()->where('connection_id', $connection->id)->where('goods_dispatch_id', $dispatch)
            ->where('target_key', $returnId === null ? 'outbound' : 'return-'.$returnId)->firstOrFail();
        $delivery = DispatchManifestShipment::query()->where('goods_dispatch_id', $dispatch)->whereNotNull('delivered_at')->latest('delivered_at')->first();
        $shipment->setAttribute('manifest_delivery_at', $delivery?->delivered_at);

        return response()->json([
            'provider' => 'maximo_lab', 'simulated' => true, 'tracking' => $label->tracking,
            'label_status' => $label->cancelled_at ? 'cancelled' : 'active',
            ...$this->shipmentData($shipment),
        ]);
    }

    public function operation(Request $request, int $operation): JsonResponse
    {
        $connection = $this->connection($request);
        $entry = $connection->operations()->findOrFail($operation);
        abort_unless($connection->permits(IntegrationOperation::SCOPES[$entry->kind]), 403);

        return response()->json($this->operationData($entry));
    }

    public function events(Request $request): JsonResponse
    {
        $events = $this->connection($request)->operations()->getQuery()->where('kind', IntegrationOperation::WEBHOOK);

        return $this->page($request, $events, $this->operationData(...));
    }

    private function connection(Request $request): IntegrationConnection
    {
        return $request->attributes->get(IntegrationConnection::class);
    }

    private function key(Request $request): string
    {
        $headers = Validator::make(['idempotency_key' => $request->header('Idempotency-Key')], [
            'idempotency_key' => ['required', 'string', self::IDENTIFIER],
        ])->validate();

        return strtolower($headers['idempotency_key']);
    }

    private function queued(IntegrationOperation $operation): JsonResponse
    {
        return response()->json($this->operationData($operation), $operation->status === IntegrationOperation::PENDING ? 202 : 200,
            ['Location' => url('/api/v1/operations/'.$operation->id), 'Cache-Control' => 'no-store']);
    }

    private function page(Request $request, Builder $query, callable $serialize): JsonResponse
    {
        $filter = $request->validate(['after_id' => ['sometimes', 'integer', 'min:0'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $limit = (int) ($filter['limit'] ?? 50);
        $rows = $query->where('id', '>', $filter['after_id'] ?? 0)->orderBy('id')->limit($limit + 1)->get();
        $page = $rows->take($limit);

        return response()->json([
            'data' => $page->map($serialize)->values(),
            'next_after_id' => $rows->count() > $limit ? $page->last()->id : null,
        ]);
    }

    private function orderData(MerchandiseRequest $order): array
    {
        return ['id' => $order->id, 'reference' => $order->referenceCode(), 'status' => $order->status, 'updated_at' => $order->updated_at?->toISOString()];
    }

    private function shipmentData(GoodsDispatch $shipment): array
    {
        return [
            'id' => $shipment->id, 'reference' => $shipment->dispatchNumber(),
            'order_id' => $shipment->merchandise_request_id, 'status' => $shipment->status,
            'sent_at' => $shipment->sent_at?->toISOString(), 'delivered_at' => $shipment->manifest_delivery_at?->toISOString(),
            'updated_at' => $shipment->updated_at?->toISOString(),
        ];
    }

    private function operationData(IntegrationOperation $operation): array
    {
        return [
            'id' => $operation->id, 'kind' => $operation->kind, 'external_id' => $operation->external_id,
            'status' => $operation->status, 'attempts' => $operation->attempts,
            'next_attempt_at' => $operation->status === IntegrationOperation::PENDING ? $operation->available_at->toISOString() : null,
            'error' => $operation->last_error, 'result' => $operation->result,
        ];
    }
}
