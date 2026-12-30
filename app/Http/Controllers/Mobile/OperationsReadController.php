<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\InboundNoticeAlert;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ClientExperience\PortalExperience;
use App\Services\Executive\ExecutiveOperations;
use App\Services\Executive\ExecutiveOrders;
use App\Services\Executive\ExecutiveReceipts;
use App\Services\Executive\ExecutiveScope;
use App\Services\GoodsReceipts\InboundNoticeAlerts;
use App\Services\Mobile\MobileAccess;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\ClientPortalActivity;
use App\Support\ClientPortalDashboard;
use App\Support\MerchandiseRequestProgress;
use App\Support\Mobile\MobileProblem;
use App\Support\Stock\StockOverviewBuilder;
use App\Support\TodayDashboard;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class OperationsReadController
{
    public function __construct(private readonly MobileAccess $access) {}

    public function overview(Request $request, ClientPortalDashboard $portal): JsonResponse
    {
        $actor = $request->user();
        $this->requireAllowed($this->access->portalOwner($actor));
        $overview = $portal->forUser($actor, CarbonImmutable::today(TodayDashboard::TIMEZONE));

        return response()->json([
            'orderCount' => $overview['orderCount'],
            'arrivalCount' => $overview['arrivalCount'],
            'incidentCount' => $overview['incidentCount'],
            'storedPallets' => $overview['storedPallets'],
        ]);
    }

    public function experience(Request $request, PortalExperience $portal): JsonResponse
    {
        $actor = $request->user();
        $this->requireAllowed($portal->availableFor($actor));
        $result = $portal->forUser($actor);

        return response()->json([
            'points' => isset($result['progress']['points']) ? (int) $result['progress']['points'] : null,
            'level' => $result['progress']['level']['label'] ?? null,
            'academyCompleted' => (int) ($result['academy']['completed'] ?? 0),
            'academyTotal' => (int) ($result['academy']['total'] ?? 0),
        ]);
    }

    public function stock(Request $request, StockOverviewBuilder $stock, TaskAccess $tasks): JsonResponse
    {
        $actor = $request->user();
        $portal = $this->access->portalOwner($actor);
        $root = $this->access->globalExecutive($actor);
        $this->requireAllowed($portal || $this->access->hasOperationalScope($actor));

        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', Rule::in([25, 50, 100])],
            'query' => ['sometimes', 'required', 'string', 'max:120'],
            'lot' => ['sometimes', 'required', 'string', 'max:100'],
            'clientId' => ['sometimes', 'integer', 'min:1'],
            'warehouseId' => ['sometimes', 'integer', 'min:1'],
            'availability' => ['sometimes', Rule::in(array_keys(StockOverviewBuilder::CLIENT_AVAILABILITY_FILTERS))],
        ]);
        [$client, $warehouse] = $this->stockScope($actor, $tasks, $input, $portal, $root);

        $data = $stock->build($actor, [
            'client_id' => $client,
            'warehouse_id' => $warehouse,
            'search' => $input['query'] ?? '',
            'lot' => $input['lot'] ?? '',
            'per_page' => $input['limit'] ?? 25,
            'availability_state' => $input['availability'] ?? '',
        ]);

        $paginator = $data['paginator'];
        $rows = $data['rows']->map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'sku' => $row['sku'],
            'description' => $row['description'],
            'lot' => $row['lot'],
            'registeredUnits' => $row['quantity_units'],
            'availableUnits' => $row['available_units'],
            'reservedUnits' => $row['reserved_units'],
            'preparedUnits' => $row['prepared_units'],
            'pallets' => $row['full_pallets'],
            'peaks' => $row['peaks_count'],
            'state' => $row['stock_category'],
        ])->all();

        return response()->json($this->page($paginator, $rows) + [
            'scope' => [
                'clientId' => $client === null ? null : (string) $client,
                'warehouseId' => $warehouse === null ? null : (string) $warehouse,
            ],
        ]);
    }

    private function stockScope(User $actor, TaskAccess $tasks, array $input, bool $portal, bool $root): array
    {
        $client = isset($input['clientId']) ? (int) $input['clientId'] : null;
        $warehouse = isset($input['warehouseId']) ? (int) $input['warehouseId'] : null;
        if ($portal) {
            $this->requireAllowed($warehouse === null && ($client === null || $client === (int) $actor->client_id));

            return [(int) $actor->client_id, null];
        }

        if (! $root && $client === null && $warehouse === null) {
            $first = $this->access->firstOperationalScope($actor);
            $client = $first?->client_id;
            $warehouse = $first?->warehouse_id;
        }

        if (! $root || ($client !== null && $warehouse !== null)) {
            $this->requireAllowed($client !== null && $warehouse !== null && $tasks->allows($actor, $client, $warehouse));
        } elseif ($client !== null) {
            $this->requireAllowed(Client::query()->whereKey($client)->where('active', true)->exists());
        } elseif ($warehouse !== null) {
            $this->requireAllowed(Warehouse::query()->whereKey($warehouse)->where('active', true)->exists());
        }

        return [$client, $warehouse];
    }

    public function orders(Request $request, MerchandiseRequestProgress $progress): JsonResponse
    {
        $query = $this->visibleOrders($request->user());
        $input = $this->filters($request, array_keys(MerchandiseRequest::statusOptions()));
        $columns = ['portal_reference', 'delivery_reference'];
        if (isset($input['query'])) {
            if (Schema::hasColumn('merchandise_requests', 'request_code')) {
                $columns[] = 'request_code';
            } elseif (preg_match('/\A(BOR|SOL)-(\d{6,18})\z/iD', $input['query'], $reference)) {
                // referenceCode() derives the displayed reference from the ID on this schema.
                $query->whereKey((int) $reference[2]);
                $draft = MerchandiseRequest::STATUS_DRAFT;
                $query->where('status', strtoupper($reference[1]) === 'BOR' ? '=' : '<>', $draft);
                unset($input['query']);
            }
        }
        $paginator = $this->listing($query, $input, $columns);
        $balances = $progress->forOrders($paginator->items());
        $items = $paginator->getCollection()->map(fn (MerchandiseRequest $order): array => $this->entry(
            'pedido-'.$order->id, $order->referenceCode(), $order->status, $order->statusLabel(), $order->created_at,
        ) + [
            'progress' => collect($balances->get($order->id, []))->only([
                'requested_units', 'target_units', 'reserved_units', 'prepared_units', 'served_units',
                'pending_units', 'unserved_units', 'sent_shipments', 'delivered_shipments',
            ])->all(),
        ])->all();

        return response()->json($this->page($paginator, $items));
    }

    public function orderDetail(Request $request, string $orderId, MerchandiseRequestProgress $progress): JsonResponse
    {
        $order = $this->visibleOrders($request->user(), submittedOnly: true)
            ->findOrFail(substr($orderId, strlen('pedido-')));
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $page = (int) ($input['page'] ?? 1);
        $lines = $order->lines()->with(['item' => fn (BelongsTo $items) => $items
            ->where('client_id', $order->client_id)->select('id', 'sku', 'description')])
            ->orderBy('id')->simplePaginate((int) ($input['limit'] ?? 25), page: $page);

        // The progress service uses all dispatches and reservations, but only needs the selected order lines here.
        $order->setRelation('lines', $lines->getCollection());
        $balances = $lines->isEmpty() ? collect() : $progress->forOrders([$order])->get($order->id)['lines'];
        $items = $lines->getCollection()->map(function (MerchandiseRequestLine $line) use ($balances): array {
            $units = $balances->get($line->id);

            return [
                'id' => (string) $line->id,
                'sku' => $line->item?->sku,
                'description' => $line->item?->description,
                'lineTypeLabel' => $line->lineTypeLabel(),
                'requestedLot' => $line->lot,
                'requestedUnits' => $units['requested_units'],
                'targetUnits' => $units['target_units'],
                'reservedUnits' => $units['reserved_units'],
                'preparedUnits' => $units['prepared_units'],
                'servedUnits' => $units['served_units'],
                'pendingUnits' => $units['pending_units'],
                'unservedUnits' => $units['unserved_units'],
            ];
        })->all();

        return response()->json([
            'order' => $this->entry(
                $orderId, $order->referenceCode(), $order->status, $order->statusLabel(), $order->created_at,
            ),
            'items' => $items,
            'page' => $page,
            'nextPage' => $page < 1000 && $lines->hasMorePages() ? $page + 1 : null,
        ]);
    }

    private function visibleOrders(User $actor, bool $submittedOnly = false): Builder
    {
        $portal = $this->access->portalOwner($actor);
        $this->requireAllowed($portal || $this->access->globalExecutive($actor));

        return TodayDashboard::ordersFor($actor)->whereHas('client', fn (Builder $client) => $client->where('active', true))
            ->when($portal || $submittedOnly, fn (Builder $orders) => $orders->where('status', '<>', MerchandiseRequest::STATUS_DRAFT));
    }

    public function receipts(Request $request): JsonResponse
    {
        return $this->receiptList($request, false);
    }

    public function receiptDetail(Request $request, string $receiptId): JsonResponse
    {
        $actor = $request->user();
        $this->requireAllowed($this->access->canReadReceiptDetail($actor));
        $receipt = $this->receiptScope($actor)->findOrFail(substr($receiptId, strlen('entrada-')));
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $page = (int) ($input['page'] ?? 1);
        $lines = $this->access->visibleReceiptLines($actor, $receipt)
            ->orderBy('id')->simplePaginate((int) ($input['limit'] ?? 25), page: $page);

        return response()->json([
            'receipt' => $this->receiptDetailSummary($receipt),
            'items' => $lines->getCollection()->map(static fn (GoodsReceiptLine $line): array => [
                'id' => (string) $line->id,
                'sku' => $line->item?->sku ?: $line->sku,
                'description' => $line->description ?: $line->item?->description,
                'lot' => $line->lot,
                'recordedUnits' => $line->quantity_units,
                'unitsPerPallet' => $line->units_per_pallet,
                'palletCount' => $line->pallet_count,
                'peakUnits' => $line->peakUnits(),
            ])->all(),
            'page' => $page,
            'nextPage' => $page < 1000 && $lines->hasMorePages() ? $page + 1 : null,
        ]);
    }

    public function incidents(Request $request): JsonResponse
    {
        return $this->receiptList($request, true);
    }

    public function incidentDetail(Request $request, string $incidentId): JsonResponse
    {
        $incident = $this->incidentScope($request->user())->findOrFail(substr($incidentId, strlen('entrada-')));
        $communication = ClientPortalActivity::incidents((int) $incident->client_id)
            ->whereKey($incident->id)->value('incident_notes');

        return response()->json($this->receiptDetailSummary($incident) + [
            'communication' => is_string($communication) && filled($communication) ? mb_substr($communication, 0, 2000) : null,
        ]);
    }

    private function receiptList(Request $request, bool $incidents): JsonResponse
    {
        $actor = $request->user();
        $scope = $incidents ? $this->incidentScope($actor) : $this->receiptScope($actor);
        $input = $this->filters($request, array_keys(ExecutiveReceipts::STATES));
        $paginator = $this->listing($scope, $input, ['receipt_number', 'external_document_number']);
        $items = $paginator->getCollection()->map($this->receiptSummary(...))->all();

        return response()->json($this->page($paginator, $items));
    }

    private function incidentScope(User $actor): Builder
    {
        return TodayDashboard::receiptIncidents($this->receiptScope($actor));
    }

    private function receiptScope(User $actor): Builder
    {
        $this->requireAllowed($this->access->canReadDocuments($actor));

        return $this->access->visibleReceipts($actor);
    }

    private function receiptSummary(GoodsReceipt $receipt): array
    {
        return $this->entry(
            'entrada-'.$receipt->id, $receipt->receipt_number, $receipt->status, $receipt->statusLabel(), $receipt->created_at,
        ) + ['hasIncident' => (bool) $receipt->has_incident];
    }

    private function receiptDetailSummary(GoodsReceipt $receipt): array
    {
        return $this->receiptSummary($receipt) + [
            'receivedOn' => $receipt->received_at?->toDateString(),
            'confirmedAt' => $this->whenUtc($receipt->confirmed_at),
        ];
    }

    public function shipments(Request $request): JsonResponse
    {
        $scope = $this->visibleShipments($request->user());
        $input = $this->filters($request, array_keys(GoodsDispatch::statusOptions()));
        $paginator = $this->listing($scope, $input, ['dispatch_number']);
        $items = $paginator->getCollection()->map($this->shipmentSummary(...))->all();

        return response()->json($this->page($paginator, $items));
    }

    public function shipmentDetail(Request $request, string $shipmentId): JsonResponse
    {
        $shipment = $this->visibleShipments($request->user())->findOrFail(substr($shipmentId, strlen('expedicion-')));
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $page = (int) ($input['page'] ?? 1);
        $lines = $shipment->lines()->with('allocations')
            ->where(fn (Builder $line) => $line->whereNull('item_id')->orWhereHas('item', fn (Builder $item) =>
                $item->where('client_id', $shipment->client_id)))
            ->orderBy('id')->simplePaginate((int) ($input['limit'] ?? 25), page: $page);

        return response()->json([
            'shipment' => $this->shipmentSummary($shipment),
            'items' => $lines->getCollection()->map(static fn (GoodsDispatchLine $line): array => [
                'id' => (string) $line->id,
                'sku' => $line->sku,
                'description' => $line->description,
                'lot' => $line->lot,
                'lineTypeLabel' => $line->lineTypeLabel(),
                'loadedUnits' => $line->hasActualLoadedQuantity() ? $line->loadedUnitsTotal() : null,
            ])->all(),
            'page' => $page,
            'nextPage' => $page < 1000 && $lines->hasMorePages() ? $page + 1 : null,
        ]);
    }

    private function visibleShipments(User $actor): Builder
    {
        $portal = $this->access->portalOwner($actor);
        $this->requireAllowed($portal || $this->access->globalExecutive($actor));

        return GoodsDispatch::query()->with('manifestShipment.manifest')
            ->whereHas('client', fn (Builder $client) => $client->where('active', true))
            ->where(fn (Builder $orders) => $orders->whereNull('merchandise_request_id')
                ->orWhereHas('merchandiseRequest', fn (Builder $order) => $order->whereColumn('client_id', 'goods_dispatches.client_id')))
            ->when($portal, fn (Builder $own) => $own->where('client_id', $actor->client_id)
                ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED]));
    }

    private function shipmentSummary(GoodsDispatch $dispatch): array
    {
        return $this->entry(
            'expedicion-'.$dispatch->id, $dispatch->dispatchNumber(), $dispatch->status, $dispatch->statusLabel(), $dispatch->created_at,
        ) + [
            'sentAt' => $this->whenUtc($dispatch->sent_at),
            'deliveredAt' => $this->whenUtc(MerchandiseRequestProgress::deliveredAt($dispatch)),
        ];
    }

    public function alerts(Request $request, InboundNoticeAlerts $alerts): JsonResponse
    {
        $actor = $request->user();
        $this->requireAllowed($this->access->hasOperationalScope($actor));

        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $paginator = $alerts->visible($actor)->with('notice')->whereNull('resolved_at')
            ->orderByDesc('opened_at')->orderByDesc('id')
            ->simplePaginate((int) ($input['limit'] ?? 25), page: (int) ($input['page'] ?? 1));
        $items = $paginator->getCollection()->map(fn (InboundNoticeAlert $alert): array => $this->entry(
            'alerta-'.$alert->id, $alert->notice->referenceCode(),
            $alert->priority, $alert->statusLabel(), $alert->opened_at,
        ) + ['pendingUnits' => $alert->pending_units])->all();

        return response()->json($this->page($paginator, $items));
    }

    public function executive(
        Request $request,
        ExecutiveOperations $operations,
        ExecutiveOrders $orders,
        ExecutiveReceipts $receipts,
        TaskAccess $tasks,
    ): JsonResponse {
        $actor = $request->user();
        $this->requireAllowed($this->access->canReadExecutive($actor));
        $input = $request->validate([
            'month' => ['sometimes', 'date_format:Y-m'],
            'clientId' => ['sometimes', 'integer', 'min:1'],
            'warehouseId' => ['sometimes', 'integer', 'min:1'],
        ]);
        $tz = ExecutiveScope::TIMEZONE;
        $from = isset($input['month']) ? CarbonImmutable::parse($input['month'].'-01', $tz) : CarbonImmutable::today($tz)->startOfMonth();
        [$client, $warehouse] = $this->stockScope($actor, $tasks, $input, false, $this->access->globalExecutive($actor));
        $scope = new ExecutiveScope(
            $client,
            $warehouse,
            $from,
            $from->addMonth(),
        );
        $result = $operations->report($scope);
        $receiptsReport = $receipts->summary($scope);
        $ordersReport = $orders->summary($scope);
        $totals = $result['totals'];

        return response()->json([
            'from' => $scope->from->toDateString(),
            'to' => $scope->until->subDay()->toDateString(),
            'receivedUnits' => $totals['received_units'],
            'shippedUnits' => $totals['shipped_units'],
            'receipts' => $totals['receipts'],
            'shipments' => $totals['dispatches'],
            'scope' => [
                'clientId' => $client === null ? null : (string) $client,
                'warehouseId' => $warehouse === null ? null : (string) $warehouse,
            ],
            'ordersTotal' => $ordersReport['total'],
            'receiptsTotal' => $receiptsReport['total'],
            'trend' => array_map(static fn (array $month): array => [
                'month' => $month['month'],
                'receivedUnits' => $month['received_units'],
                'shippedUnits' => $month['shipped_units'],
            ], $result['trend']),
            'occupancy' => [
                'locations' => $result['occupancy']['locations'],
                'units' => $result['occupancy']['units'],
            ],
            'limitations' => array_values(array_filter([
                'Ocupación: ubicaciones con existencias en la consulta. Sin porcentaje de capacidad.',
                $ordersReport['total'] === null ? 'Pedidos sin atribución suficiente para la nave seleccionada.' : null,
                $receiptsReport['total'] === null ? 'Recepciones sin atribución suficiente para la nave seleccionada.' : null,
            ])),
        ]);
    }

    private function filters(Request $request, array $states): array
    {
        return $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'query' => ['sometimes', 'required', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in($states)],
        ]);
    }

    private function listing(Builder $scope, array $input, array $columns): Paginator
    {
        if (isset($input['status'])) {
            $scope->where('status', $input['status']);
        }
        if (isset($input['query'])) {
            $needle = '%'.addcslashes($input['query'], '\\%_').'%';
            $scope->where(function (Builder $search) use ($columns, $needle): void {
                foreach ($columns as $column) {
                    $search->orWhereLike($column, $needle);
                }
            });
        }

        return $scope->orderByDesc('created_at')->orderByDesc('id')
            ->simplePaginate((int) ($input['limit'] ?? 25), page: (int) ($input['page'] ?? 1));
    }

    private function page(Paginator|LengthAwarePaginator $page, array $items): array
    {
        return [
            'items' => $items,
            'page' => $page->currentPage(),
            'nextPage' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ];
    }

    private function entry(string $id, string $reference, string $status, string $label, ?CarbonInterface $created): array
    {
        return [
            'id' => $id,
            'reference' => $reference,
            'status' => $status,
            'statusLabel' => $label,
            'createdAt' => $this->whenUtc($created),
        ];
    }

    private function whenUtc(?CarbonInterface $date): ?string
    {
        return $date?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    private function requireAllowed(bool $allowed): void
    {
        if (! $allowed) {
            throw new MobileProblem(403, 'forbidden');
        }
    }
}
