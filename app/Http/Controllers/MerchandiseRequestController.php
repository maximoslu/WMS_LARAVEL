<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RecordClientExperienceOperation;
use App\Http\Requests\AddMerchandiseRequestLineRequest;
use App\Http\Requests\StoreMerchandiseRequestRequest;
use App\Http\Requests\UpdateMerchandiseRequestLinesRequest;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\ClientExperience\ExperienceStatistics;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\MerchandiseRequests\MerchandiseRequestCreationService;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use App\Services\MerchandiseRequests\MerchandiseRequestNotificationService;
use App\Services\MerchandiseRequests\MerchandiseRequestScheduleService;
use App\Services\MerchandiseRequests\OrderStockSelection;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\StockAvailability;
use App\Support\MerchandiseRequestCsv;
use App\Support\MerchandiseRequestDetail;
use App\Support\MerchandiseRequestProgress;
use App\Support\OperationalTable;
use App\Support\OrderPeakBreakdown;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockVariantCatalog;
use App\Support\TodayDashboard;
use App\Support\WmsNavigation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MerchandiseRequestController extends Controller
{
    public function index(Request $request, MerchandiseRequestProgress $progress): View|StreamedResponse
    {
        $user = $request->user();
        $isClient = $user->hasRole(Role::CLIENTE);
        abort_if($isClient && $user->client_id === null, 403);

        $search = trim((string) $request->string('search'));
        $clientId = $request->integer('client_id');
        $prepared = $request->boolean('prepared');
        $shipmentDate = $request->validate(['shipped_on' => 'nullable|date_format:Y-m-d'])['shipped_on'] ?? null;

        $lotSearch = $search !== '' && LotNormalizer::isNoLotAlias($search) ? LotNormalizer::NO_LOT : $search;

        $scope = TodayDashboard::ordersFor($user)
            ->when($prepared, TodayDashboard::prepared(...))
            ->when($shipmentDate !== null, fn (Builder $query) => TodayDashboard::shippedOn($query, $shipmentDate))
            ->when(! $isClient && $clientId > 0, fn (Builder $query) => $query->where('client_id', $clientId))
            ->when($search !== '', function (Builder $query) use ($isClient, $search, $lotSearch): void {
                $query->where(function (Builder $query) use ($isClient, $search, $lotSearch): void {
                    $normalizedCode = preg_replace('/\D+/', '', $search);

                    if (Schema::hasColumn('merchandise_requests', 'request_code')) {
                        $query->where('request_code', 'like', '%'.$search.'%');
                    } elseif ($normalizedCode !== '') {
                        $query->whereKey((int) $normalizedCode);
                    }

                    if ($isClient) {
                        $query->orWhere('delivery_reference', 'like', '%'.$search.'%');
                    }

                    $query->orWhereHas('lines', function (Builder $query) use ($search, $lotSearch): void {
                        $query
                            ->where('lot', 'like', '%'.$lotSearch.'%')
                            ->orWhereHas('item', function (Builder $query) use ($search): void {
                                $query
                                    ->where('sku', 'like', '%'.$search.'%')
                                    ->orWhere('description', 'like', '%'.$search.'%');
                            });
                    });
                });
            })
            ->when(
                Schema::hasColumn('merchandise_requests', 'submitted_at'),
                fn (Builder $query) => $query->latest('submitted_at'),
                fn (Builder $query) => $query->latest('requested_date')
            )
            ->latest();

        $list = new OperationalTable($scope, $request, MerchandiseRequest::statusOptions(), [
            'date-desc' => ['Fecha reciente', 'created_at', 'desc'],
            'date-asc' => ['Fecha antigua', 'created_at', 'asc'],
            'status' => ['Estado', 'status', 'asc'],
        ]);
        if ($request->query('export') === 'csv') {
            if ($isClient) {
                return OperationalTable::streamCsv('pedidos-filtrados.csv', [
                    'Pedido', 'Fecha', 'Estado', 'Referencia de entrega',
                    'Solicitadas (uds.)', 'Objetivo (uds.)', 'Reservadas (uds.)', 'Preparadas (uds.)',
                    'Expedidas (uds.)', 'Pendientes (uds.)', 'Sin servir al cierre (uds.)',
                    'Viajes expedidos', 'Viajes entregados',
                ], $this->clientProgressRows($list, $progress), fn (array $row): array => $row);
            }

            $scope->with('client');

            return $list->csv('pedidos-filtrados.csv', MerchandiseRequestCsv::OFFICE_HEADERS, MerchandiseRequestCsv::officeRow(...));
        }

        $filters = [
            'status' => $list->status,
            'search' => $search,
            'client_id' => ! $isClient && $clientId > 0 ? $clientId : null,
            'prepared' => $prepared ? 1 : null,
            'shipped_on' => $shipmentDate,
        ];

        $orders = $list->query()->with(['client', 'requestedBy', 'lines.item', 'dispatch', 'openDispatch'])
            ->paginate(12)->appends([...$filters, 'sort' => $list->sort]);

        $clients = $isClient ? collect() : Client::query()->where('active', true)->orderBy('name')->get();

        return view('merchandise-requests.index', [
            'requests' => $orders,
            'progressByOrder' => $progress->forOrders($orders->getCollection()),
            'operationalTable' => $list,
            'operationalCounts' => $list->counts(),
            'clients' => $clients,
            'canSelectOrders' => MerchandiseRequestCsv::maySelect($user, $clientId) && $clients->contains('id', $clientId),
            'filters' => $filters,
            'isClient' => $isClient,
            'canEditDrafts' => $this->canManageDrafts($user),
            'canCreate' => ($user->hasRole(Role::CLIENTE) && $user->client_id !== null) || $user->canAccessRole(Role::ALMACEN),
            'navigationSections' => WmsNavigation::sectionsForUser($user),
        ]);
    }

    private function clientProgressRows(OperationalTable $list, MerchandiseRequestProgress $progress): iterable
    {
        foreach ($list->query()->lazy(100)->chunk(100) as $orders) {
            $summaries = $progress->forOrders($orders);
            foreach ($orders as $order) {
                $summary = $summaries[$order->id];
                $draft = $order->isDraft();

                yield [
                    $order->referenceCode(), $order->submittedAt()?->format('Y-m-d H:i'), $order->statusLabel(),
                    $order->delivery_reference, $summary['requested_units'],
                    $draft ? null : $summary['target_units'],
                    $draft ? null : $summary['reserved_units'],
                    $draft ? null : $summary['prepared_units'],
                    $draft ? null : $summary['served_units'],
                    $draft ? null : $summary['pending_units'],
                    $draft ? null : $summary['unserved_units'],
                    $draft ? null : $summary['sent_shipments'],
                    $draft ? null : $summary['delivered_shipments'],
                ];
            }
        }
    }

    public function create(
        Request $request,
        OrderStockSelection $selection,
        MerchandiseRequestScheduleService $scheduleService,
    ): View {
        $user = $request->user();
        $isClient = $user->hasRole(Role::CLIENTE);

        abort_unless(
            $isClient ? $user->client_id !== null : $user->canAccessRole(Role::ALMACEN),
            403
        );

        $canChooseClient = ! $isClient;
        $selectedClientId = $isClient
            ? (int) $user->client_id
            : $request->integer('client_id');
        $selectedClient = $selectedClientId > 0
            ? Client::query()->where('active', true)->find($selectedClientId)
            : null;

        if ($selectedClientId > 0 && ! $selectedClient instanceof Client) {
            abort(404);
        }

        $recipient = $user->active && $isClient && $request->filled('recipient')
            ? $selectedClient->deliveryRecipients()->findOrFail($request->integer('recipient'))
            : null;

        $pendingRequests = MerchandiseRequest::query()
            ->with(['lines', 'dispatch', 'openDispatch'])
            ->when($selectedClient instanceof Client, fn (Builder $query) => $query->where('client_id', $selectedClient->id))
            ->when(! ($selectedClient instanceof Client), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->whereIn('status', [
                MerchandiseRequest::STATUS_DRAFT,
                MerchandiseRequest::STATUS_PENDING,
                MerchandiseRequest::STATUS_PREPARING,
                MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
            ])
            ->latest('id')
            ->get();

        return view('merchandise-requests.create', [
            'hasActiveItems' => Item::query()
                ->when($selectedClient instanceof Client, fn (Builder $query) => $query->where('client_id', $selectedClient->id))
                ->when(! ($selectedClient instanceof Client), fn (Builder $query) => $query->whereRaw('1 = 0'))
                ->where('active', true)
                ->exists(),
            'selectedItems' => $selectedClient instanceof Client
                ? $selection->hydrate(old('lines', old('quantities', [])), $selectedClient, $isClient)
                : [],
            'client' => $selectedClient,
            'clients' => $canChooseClient ? Client::query()->where('active', true)->orderBy('name')->get() : collect(),
            'canChooseClient' => $canChooseClient,
            'selectedClientId' => $selectedClient?->id,
            'allowRequiredUnits' => (bool) ($selectedClient?->allow_order_line_required_units ?? false),
            'searchEndpoint' => route('merchandise-requests.items.search'),
            'contractualWindowWarning' => $scheduleService->preSubmissionWarning(),
            'pendingRequests' => $pendingRequests,
            'draft' => null,
            'recipientAddress' => $recipient?->deliveryAddress(),
            'formAction' => route('merchandise-requests.store'),
            'formMethod' => 'POST',
            'pageTitle' => 'NUEVO PEDIDO',
            'canEditDrafts' => $this->canManageDrafts($user),
            'navigationSections' => WmsNavigation::sectionsForUser($user),
        ]);
    }

    public function searchItems(Request $request, StockVariantCatalog $variantCatalog, OrderStockSelection $selection): JsonResponse
    {
        $user = $request->user();
        $isClient = $user->hasRole(Role::CLIENTE);

        abort_unless(
            $isClient ? $user->client_id !== null : $user->canAccessRole(Role::ALMACEN),
            403
        );

        $clientId = $isClient
            ? (int) $user->client_id
            : $request->integer('client_id');

        $client = Client::query()->where('active', true)->find($clientId);
        if ($client === null) {
            return response()->json([
                'data' => [],
            ]);
        }

        if ($request->filled('item_id')) {
            return response()->json(['data' => $selection->detail($clientId, $request->integer('item_id'), $isClient)]);
        }

        $search = trim((string) ($request->string('search')->value() ?: $request->string('q')->value()));

        if (mb_strlen($search) < 2) {
            return response()->json([
                'data' => [],
            ]);
        }

        $rows = $request->boolean('catalog') || ($isClient && ! $client->show_storage_occupancy_to_client)
            ? $selection->search($clientId, $search)
            : array_map(fn (array $row) => $selection->visibleVariant($row, $client, $isClient),
                $variantCatalog->search($search, $clientId, 15, true, true, forOrder: true, includeBoxes: true));

        return response()->json(['data' => $rows], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function previewPeaks(StoreMerchandiseRequestRequest $request): JsonResponse
    {
        $client = Client::query()->where('active', true)->findOrFail($request->effectiveClientId());

        $lines = $request->validatedLines();

        return response()->json([
            'data' => OrderPeakBreakdown::forSelection(
                $lines, ! $request->user()->hasRole(Role::CLIENTE) || $client->show_storage_occupancy_to_client,
            ),
            'peak_confirmation' => OrderPeakBreakdown::selectionSignature($lines),
        ]);
    }

    public function previewAddedPeaks(AddMerchandiseRequestLineRequest $request, MerchandiseRequest $merchandiseRequest): JsonResponse
    {
        abort_unless($this->canAcceptInternalLines($merchandiseRequest), 409);

        $lines = $request->validatedLines();

        return response()->json([
            'data' => OrderPeakBreakdown::forSelection($lines, true),
            'peak_confirmation' => OrderPeakBreakdown::selectionSignature($lines),
        ]);
    }

    public function store(
        StoreMerchandiseRequestRequest $request,
        MerchandiseRequestScheduleService $scheduleService,
        MerchandiseRequestNotificationService $notificationService,
        MerchandiseRequestCreationService $creation,
    ): RedirectResponse {
        $isDraft = $request->isDraftSubmission();
        $merchandiseRequest = $creation->create(
            $request->effectiveClientId(),
            $request->user(),
            [
                'service_level' => $request->input('service_level'),
                'camion_propio' => $request->boolean('camion_propio'),
                'delivery_address_override' => $request->boolean('delivery_address_override'),
                'delivery_address_text' => $request->input('delivery_address_text'),
                'notes' => $request->input('notes'),
            ],
            $request->validatedLines(),
            $isDraft,
        );

        if (! $isDraft) {
            $notificationService->notifySubmitted($merchandiseRequest);
            request()->attributes->set(RecordClientExperienceOperation::RESULT, ExperienceStatistics::ORDER_SUBMITTED);
        }

        $response = redirect()
            ->route('merchandise-requests.show', $merchandiseRequest)
            ->with('status', $isDraft ? 'Borrador guardado correctamente.' : 'Solicitud registrada y notificada correctamente.');

        $outsideWindowWarning = $isDraft ? null : $scheduleService->postSubmissionWarning($merchandiseRequest->submittedAt());

        if ($outsideWindowWarning !== null) {
            $response
                ->with('warning', $outsideWindowWarning)
                ->with('scheduleWarning', true);
        }

        return $response;
    }

    public function editDraft(
        Request $request,
        MerchandiseRequest $merchandiseRequest,
        OrderStockSelection $selection,
        MerchandiseRequestScheduleService $scheduleService,
    ): View {
        $this->authorizeDraftAccess($request, $merchandiseRequest);

        $merchandiseRequest->load(['client', 'lines.item', 'lines.stockPallet']);
        $client = $merchandiseRequest->client;

        return view('merchandise-requests.create', [
            'hasActiveItems' => Item::query()
                ->where('client_id', $merchandiseRequest->client_id)
                ->where('active', true)
                ->exists(),
            'selectedItems' => $selection->hydrate(
                old('lines', $this->linePayloadForBuilder($merchandiseRequest)), $client, $request->user()->hasRole(Role::CLIENTE),
            ),
            'client' => $client,
            'clients' => Client::query()->where('active', true)->orderBy('name')->get(),
            'canChooseClient' => false,
            'selectedClientId' => $merchandiseRequest->client_id,
            'allowRequiredUnits' => (bool) ($client?->allow_order_line_required_units ?? false),
            'searchEndpoint' => route('merchandise-requests.items.search'),
            'contractualWindowWarning' => $scheduleService->preSubmissionWarning(),
            'pendingRequests' => collect(),
            'draft' => $merchandiseRequest,
            'formAction' => route('merchandise-requests.draft.update', $merchandiseRequest),
            'formMethod' => 'PATCH',
            'pageTitle' => 'EDITAR BORRADOR',
            'canEditDrafts' => $this->canManageDrafts($request->user()),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function updateDraft(
        StoreMerchandiseRequestRequest $request,
        MerchandiseRequest $merchandiseRequest,
        MerchandiseRequestScheduleService $scheduleService,
        MerchandiseRequestNotificationService $notificationService,
        AuditLogService $audit,
    ): RedirectResponse {
        $this->authorizeDraftAccess($request, $merchandiseRequest);

        $requestedLines = $request->validatedLines();
        $isDraft = $request->isDraftSubmission();
        $submittedNow = false;

        $updatedRequest = DB::transaction(function () use ($request, $merchandiseRequest, $requestedLines, $audit, $isDraft, &$submittedNow): MerchandiseRequest {
            $lockedRequest = MerchandiseRequest::query()
                ->whereKey($merchandiseRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedRequest->isDraft()) {
                return $lockedRequest;
            }

            $lockedRequest->update([
                'status' => $isDraft ? MerchandiseRequest::STATUS_DRAFT : MerchandiseRequest::STATUS_PENDING,
                'service_level' => $request->input('service_level'),
                'requested_date' => $isDraft ? $lockedRequest->requested_date : now()->toDateString(),
                'camion_propio' => $request->boolean('camion_propio'),
                'delivery_address_override' => $request->boolean('delivery_address_override'),
                'delivery_address_text' => $request->input('delivery_address_text'),
                'notes' => $request->input('notes'),
            ]);
            $submittedNow = ! $isDraft;
            $lockedRequest->lines()->delete();

            foreach ($requestedLines as $line) {
                $lockedRequest->lines()->create([
                    'item_id' => $line['item_id'],
                    'stock_pallet_id' => $line['stock_pallet_id'],
                    'line_type' => $line['line_type'],
                    'box_package' => $line['box_package'] ?? null,
                    'stock_peak_index' => $line['stock_peak_index'],
                    'peak_origin' => $line['peak_origin'] ?? null,
                    'lot' => $line['lot'],
                    'destination_location' => $line['destination_location'],
                    'units_per_pallet' => $line['units_per_pallet'],
                    'units_per_peak' => $line['units_per_peak'],
                    'requested_pallets' => $line['requested_pallets'],
                    'requested_peaks' => $line['requested_peaks'],
                    'requested_units' => $line['requested_units'],
                    'required_units' => $line['required_units'],
                    'fill_truck' => $line['fill_truck'],
                ]);
            }

            $audit->record(
                event: $isDraft ? 'merchandise_request_draft_saved' : 'merchandise_request_draft_submitted',
                module: 'merchandise_requests',
                description: $isDraft ? 'Borrador de pedido actualizado.' : 'Borrador de pedido enviado como pedido definitivo.',
                auditable: $lockedRequest,
                user: $request->user(),
                clientId: $lockedRequest->client_id,
                newValues: [
                    'status' => $lockedRequest->status,
                    'service_level' => $lockedRequest->service_level?->value,
                    'service_level_label' => $lockedRequest->serviceLevelLabel(),
                    'line_count' => count($requestedLines),
                    'requested_pallets' => collect($requestedLines)->sum('requested_pallets'),
                    'requested_peaks' => collect($requestedLines)->sum('requested_peaks'),
                    'requested_units' => collect($requestedLines)->sum('requested_units'),
                    'has_notes' => filled($lockedRequest->notes),
                ],
            );

            return $lockedRequest;
        });

        if ($submittedNow) {
            $notificationService->notifySubmitted($updatedRequest);
            request()->attributes->set(RecordClientExperienceOperation::RESULT, ExperienceStatistics::ORDER_SUBMITTED);
        }

        $response = redirect()
            ->route('merchandise-requests.show', $updatedRequest)
            ->with('status', $isDraft ? 'Borrador guardado correctamente.' : 'Pedido enviado correctamente.');

        $outsideWindowWarning = $isDraft ? null : $scheduleService->postSubmissionWarning($updatedRequest->submittedAt());

        if ($outsideWindowWarning !== null) {
            $response
                ->with('warning', $outsideWindowWarning)
                ->with('scheduleWarning', true);
        }

        return $response;
    }

    public function show(
        Request $request,
        MerchandiseRequest $merchandiseRequest,
        MerchandiseRequestCancellationService $cancellationService,
        MerchandiseRequestDetail $detail,
    ): View {
        $user = $request->user();

        if ($user->hasRole(Role::CLIENTE)) {
            abort_unless($user->client_id !== null && (int) $user->client_id === (int) $merchandiseRequest->client_id, 403);
        } else {
            abort_unless($user->canAccessRole(Role::ALMACEN), 403);
        }

        $merchandiseRequest->load([
            'client',
            'requestedBy',
            'lines.item',
            'lines.stockPallet.location.warehouse',
            'dispatch' => fn ($query) => $query->where('goods_dispatches.client_id', $merchandiseRequest->client_id),
            'dispatch.lines.item',
            'dispatch.lines.stockPallet.location.warehouse',
            'dispatch.lines.allocations.stockPallet.location.warehouse',
            'dispatch.lines.sourceRequestLine',
            'openDispatch' => fn ($query) => $query->where('goods_dispatches.client_id', $merchandiseRequest->client_id),
            'openDispatch.lines.item',
            'openDispatch.lines.stockPallet.location.warehouse',
            'openDispatch.lines.allocations.stockPallet.location.warehouse',
            'openDispatch.lines.sourceRequestLine',
        ]);
        $canAddInternalLine = ! $user->hasRole(Role::CLIENTE)
            && $user->canAccessRole(Role::ALMACEN)
            && $this->canAcceptInternalLines($merchandiseRequest);
        $canEditDraft = $this->canAccessDraft($user, $merchandiseRequest);
        $internal = $user->canAccessRole(Role::ALMACEN);
        $canReserve = $internal && $merchandiseRequest->client->stock_reservations_enabled_at !== null
            && in_array($merchandiseRequest->status, [
                MerchandiseRequest::STATUS_PENDING, MerchandiseRequest::STATUS_PREPARING, MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
            ], true);
        $reservations = StockReservation::query()->where('client_id', $merchandiseRequest->client_id)
            ->where('merchandise_request_id', $merchandiseRequest->id)
            ->when($internal, fn (Builder $query) => $query->with(['batch.location.warehouse', 'events' => fn ($events) => $events->latest('id')]))
            ->when(! $internal, fn (Builder $query) => $query->active())
            ->orderBy('id')->get()->groupBy('merchandise_request_line_id');
        $batches = $canReserve
            ? StockPallet::query()->where('client_id', $merchandiseRequest->client_id)
                ->whereIn('item_id', $merchandiseRequest->lines->pluck('item_id'))
                ->withPhysicalStock()->with(['item', 'location.warehouse', 'logisticUnits' => fn ($query) => $query->inStock()])
                ->orderBy('lot')->orderBy('id')->get()
            : collect();

        return view('merchandise-requests.show', [
            'merchandiseRequest' => $merchandiseRequest,
            'isClient' => $user->hasRole(Role::CLIENTE),
            'detail' => $detail->build($merchandiseRequest, $user),
            'canCancel' => $user->hasRole(Role::CLIENTE) && $cancellationService->canCancel($merchandiseRequest),
            'canAddInternalLine' => $canAddInternalLine,
            'canReserve' => $canReserve,
            'reservations' => $reservations,
            'reservationBatches' => $batches->groupBy('item_id'),
            'batchAvailability' => app(StockAvailability::class)->forBatches($batches),
            'canEditDraft' => $canEditDraft,
            'selectedItems' => $canAddInternalLine
                ? app(OrderStockSelection::class)->hydrate(old('lines', []), $merchandiseRequest->client, false)
                : [],
            'searchEndpoint' => route('merchandise-requests.items.search'),
            'navigationSections' => WmsNavigation::sectionsForUser($user),
        ]);
    }

    public function cancel(
        Request $request,
        MerchandiseRequest $merchandiseRequest,
        MerchandiseRequestCancellationService $cancellationService,
    ): RedirectResponse {
        $user = $request->user();

        abort_unless(
            $user->hasRole(Role::CLIENTE) && (int) $user->client_id === (int) $merchandiseRequest->client_id,
            403
        );

        try {
            $cancellationService->cancel($merchandiseRequest, $user);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('merchandise-requests.show', $merchandiseRequest)
                ->withErrors($exception->errors());
        }

        return redirect()
            ->route('merchandise-requests.show', $merchandiseRequest)
            ->with('status', 'Pedido cancelado correctamente.');
    }

    public function storeLine(
        AddMerchandiseRequestLineRequest $request,
        MerchandiseRequest $merchandiseRequest,
        AuditLogService $audit,
    ): RedirectResponse {
        if (! $this->canAcceptInternalLines($merchandiseRequest)) {
            return redirect()
                ->route('merchandise-requests.show', $merchandiseRequest)
                ->withErrors([
                    'lines' => 'No se pueden añadir líneas porque el pedido ya está enviado o cerrado.',
                ]);
        }

        DB::transaction(function () use ($request, $merchandiseRequest, $audit): void {
            $lockedRequest = MerchandiseRequest::query()
                ->whereKey($merchandiseRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            GuidedPicking::assertOrderEditable($lockedRequest->id);
            $lockedRequest->load(['openDispatch', 'lines']);

            if (! $this->canAcceptInternalLines($lockedRequest)) {
                throw ValidationException::withMessages([
                    'lines' => 'No se pueden añadir líneas porque el pedido ya está enviado o cerrado.',
                ]);
            }

            $resolved = $request->resolveForOrder($lockedRequest);
            if ($resolved['errors'] !== []) {
                throw ValidationException::withMessages($resolved['errors']);
            }
            if ($request->filled('peak_confirmation')
                && $request->input('peak_confirmation') !== OrderPeakBreakdown::selectionSignature($resolved['lines'])) {
                throw ValidationException::withMessages(['lines' => OrderPeakBreakdown::CHANGED]);
            }
            $requestedLines = collect($resolved['lines']);

            $createdLines = collect();

            foreach ($requestedLines as $line) {
                $createdLine = $lockedRequest->lines()->create([
                    'item_id' => $line['item_id'],
                    'stock_pallet_id' => $line['stock_pallet_id'],
                    'line_type' => $line['line_type'],
                    'box_package' => $line['box_package'] ?? null,
                    'stock_peak_index' => $line['stock_peak_index'],
                    'peak_origin' => $line['peak_origin'] ?? null,
                    'lot' => $line['lot'],
                    'destination_location' => $line['destination_location'],
                    'units_per_pallet' => $line['units_per_pallet'],
                    'units_per_peak' => $line['units_per_peak'],
                    'requested_pallets' => $line['requested_pallets'],
                    'requested_peaks' => $line['requested_peaks'],
                    'requested_units' => $line['requested_units'],
                    'required_units' => $line['required_units'],
                    'fill_truck' => $line['fill_truck'],
                ]);

                $createdLines->push($createdLine);
                $this->syncPendingDispatchLine($lockedRequest->openDispatch, $createdLine, $line);
            }

            $audit->record(
                event: 'merchandise_request_line_added',
                module: 'merchandise_requests',
                description: 'Linea anadida a pedido existente por usuario interno.',
                auditable: $lockedRequest,
                user: $request->user(),
                clientId: $lockedRequest->client_id,
                newValues: [
                    'line_count' => $createdLines->count(),
                    'requested_pallets' => $requestedLines->sum('requested_pallets'),
                    'requested_peaks' => $requestedLines->sum('requested_peaks'),
                    'requested_units' => $requestedLines->sum('requested_units'),
                    'dispatch_synced' => $lockedRequest->openDispatch instanceof GoodsDispatch
                        && in_array($lockedRequest->openDispatch->status, [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING], true),
                ],
            );
        });

        return redirect()
            ->route('merchandise-requests.show', $merchandiseRequest)
            ->with('status', 'Linea anadida al pedido. No se descuenta stock hasta la confirmacion de carga.');
    }

    public function updateLines(
        UpdateMerchandiseRequestLinesRequest $request,
        MerchandiseRequest $merchandiseRequest,
        AuditLogService $audit,
        MerchandiseRequestFulfillmentService $fulfillment,
    ): RedirectResponse {
        if (! $this->canAcceptInternalLines($merchandiseRequest)) {
            return redirect()
                ->route('merchandise-requests.show', $merchandiseRequest)
                ->withErrors(['lines' => 'Este pedido ya no se puede modificar en su estado actual.']);
        }

        $payload = $request->validated()['lines'];

        try {
            DB::transaction(function () use ($request, $merchandiseRequest, $payload, $audit, $fulfillment): void {
                $lockedRequest = MerchandiseRequest::query()
                    ->whereKey($merchandiseRequest->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                GuidedPicking::assertOrderEditable($lockedRequest->id);
                $lockedRequest->load(['lines', 'openDispatch.lines.allocations']);

                if (! $this->canAcceptInternalLines($lockedRequest)) {
                    throw ValidationException::withMessages([
                        'lines' => 'Este pedido ya no se puede modificar en su estado actual.',
                    ]);
                }

                $requestLines = $lockedRequest->lines->keyBy('id');
                $lockedRequest->load(['goodsDispatches' => fn ($query) => $query->where('client_id', $lockedRequest->client_id)]);
                $progress = $fulfillment->summary($lockedRequest);
                $lineProgress = $progress['lines']->keyBy(fn (array $row) => $row['request_line']->id);
                $hasShipments = $progress['served_units'] > 0;
                $dispatch = $lockedRequest->openDispatch;
                $dispatchLines = $dispatch?->lines->keyBy('source_request_line_id') ?? collect();
                $updates = [];

                foreach ($payload as $rowKey => $linePayload) {
                    $lineId = (int) $linePayload['line_id'];
                    $line = $requestLines->get($lineId);

                    if (! $line instanceof MerchandiseRequestLine) {
                        throw ValidationException::withMessages([
                            "lines.{$rowKey}.line_id" => 'La línea no pertenece a este pedido.',
                        ]);
                    }

                    if ($line->logistics_authorization !== null) {
                        throw ValidationException::withMessages([
                            "lines.{$rowKey}.quantity" => 'Esta línea conserva una autorización logística registrada.',
                        ]);
                    }

                    $dispatchLine = $dispatchLines->get($line->id);
                    $remove = (bool) ($linePayload['remove'] ?? false);
                    $quantity = (int) ($linePayload['quantity'] ?? 0);
                    if ($dispatchLine?->hasActualLoadedQuantity()
                        || ($dispatchLine?->confirmed_at !== null && $dispatchLine->loadedUnitsTotal() > 0)) {
                        throw ValidationException::withMessages([
                            "lines.{$rowKey}.quantity" => 'No se puede modificar una línea que ya tiene carga real registrada.',
                        ]);
                    }

                    if ($remove) {
                        if ($hasShipments) {
                            throw ValidationException::withMessages([
                                "lines.{$rowKey}.remove" => 'Conserva las líneas de un pedido que ya tiene expediciones. Ajusta la cantidad pendiente.',
                            ]);
                        }
                        $remainingLineCount = $lockedRequest->lines->count() - (int) ($updates['removed_count'] ?? 0);

                        if ($remainingLineCount <= 1) {
                            throw ValidationException::withMessages([
                                "lines.{$rowKey}.remove" => 'El pedido debe conservar al menos una línea.',
                            ]);
                        }

                        $this->assertReservationFits($line, 0);
                        $line->delete();
                        $dispatchLine?->delete();
                        $updates['removed_count'] = ($updates['removed_count'] ?? 0) + 1;

                        continue;
                    }

                    if ($quantity < 1) {
                        throw ValidationException::withMessages([
                            "lines.{$rowKey}.quantity" => 'Indica una cantidad válida o marca la línea para eliminarla.',
                        ]);
                    }

                    $unitsPerQuantity = $fulfillment::editableUnitSize($line);
                    $servedUnits = $lineProgress->get($lineId)['served_units'];
                    if ($hasShipments) {
                        if (! $lineProgress->get($lineId)['pending_quantity']) {
                            throw ValidationException::withMessages([
                                "lines.{$rowKey}.quantity" => 'La línea ya se sirvió o su saldo no se puede ajustar con esta presentación.',
                            ]);
                        }
                        if ($request->boolean('pending_only')) {
                            $quantity += intdiv($servedUnits, $unitsPerQuantity);
                        }
                    }
                    if ($line->isPeakLine() && $line->stock_peak_index !== null && $quantity > $line->requestedPeaksCount()) {
                        throw ValidationException::withMessages([
                            "lines.{$rowKey}.quantity" => 'Esta línea corresponde a un pico concreto. Añade otro pico como nueva línea.',
                        ]);
                    }
                    $requestedUnits = $quantity * $unitsPerQuantity;
                    if ($unitsPerQuantity <= 0 || $requestedUnits > 2147483647 || ($hasShipments && $requestedUnits <= $servedUnits)) {
                        throw ValidationException::withMessages([
                            "lines.{$rowKey}.quantity" => 'La cantidad debe conservar lo expedido y un saldo pendiente válido.',
                        ]);
                    }
                    $pendingUnits = $requestedUnits - $servedUnits;
                    $pendingQuantity = intdiv($pendingUnits, $unitsPerQuantity);

                    $this->assertReservationFits($line, $pendingUnits);
                    $line->update([
                        'requested_pallets' => $line->isPalletLine() ? $quantity : 0,
                        'requested_peaks' => $line->isPeakLine() ? $quantity : 0,
                        'requested_units' => $requestedUnits,
                    ]);

                    if ($dispatchLine instanceof GoodsDispatchLine) {
                        $dispatchLine->update([
                            'requested_pallets' => $line->isPalletLine() ? $pendingQuantity : 0,
                            'requested_peaks' => $line->isPeakLine() ? $pendingQuantity : 0,
                            'requested_units' => $pendingUnits,
                            'pallets' => $line->isPalletLine() ? $pendingQuantity : 0,
                        ]);
                    }

                    $updates['updated_count'] = ($updates['updated_count'] ?? 0) + 1;
                }

                $audit->record(
                    event: 'merchandise_request_lines_updated',
                    module: 'merchandise_requests',
                    description: 'Lineas de pedido modificadas por usuario interno.',
                    auditable: $lockedRequest,
                    user: $request->user(),
                    clientId: $lockedRequest->client_id,
                    newValues: [
                        'updated_count' => $updates['updated_count'] ?? 0,
                        'removed_count' => $updates['removed_count'] ?? 0,
                        'line_count' => $lockedRequest->lines()->count(),
                        'dispatch_synced' => $dispatch instanceof GoodsDispatch,
                    ],
                );
            });
        } catch (ValidationException $exception) {
            return redirect()
                ->route('merchandise-requests.show', $merchandiseRequest)
                ->withErrors($exception->errors())
                ->withInput();
        }

        return redirect()
            ->route('merchandise-requests.show', $merchandiseRequest)
            ->with('status', 'Cambios del pedido guardados correctamente. No se ha descontado stock.');
    }

    public function updateStatus(
        Request $request,
        MerchandiseRequest $merchandiseRequest,
        GoodsDispatchWorkflowService $workflowService,
        MerchandiseRequestNotificationService $notificationService,
        AuditLogService $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', Rule::in(MerchandiseRequest::statuses())],
        ]);

        if ($validated['status'] === MerchandiseRequest::STATUS_DRAFT || $merchandiseRequest->isDraft()) {
            return redirect()
                ->route('merchandise-requests.show', $merchandiseRequest)
                ->withErrors([
                    'status' => 'Los borradores solo pueden enviarse desde la edicion del borrador.',
                ]);
        }

        $previousStatus = $merchandiseRequest->status;

        if ($previousStatus === $validated['status']) {
            return back()->with('status', 'La solicitud ya estaba en ese estado.');
        }

        if ($merchandiseRequest->dispatch !== null) {
            $warning = $workflowService->changeStatus($merchandiseRequest->dispatch, $validated['status'], $request->user());

            $response = redirect()
                ->route('merchandise-requests.show', $merchandiseRequest)
                ->with('status', 'Estado de la solicitud actualizado correctamente.');

            if ($warning !== null) {
                $response->with('warning', $warning);
            }

            return $response;
        }

        $payload = [
            'status' => $validated['status'],
        ];

        if ($validated['status'] === MerchandiseRequest::STATUS_PREPARING) {
            $payload['prepared_by'] = $request->user()->id;
            $payload['prepared_at'] = $merchandiseRequest->prepared_at ?? now();
        }

        if ($validated['status'] === MerchandiseRequest::STATUS_CANCELLED) {
            $payload['cancelled_at'] = $merchandiseRequest->cancelled_at ?? now();
        }

        if (in_array($validated['status'], [MerchandiseRequest::STATUS_SENT, MerchandiseRequest::STATUS_COMPLETED], true)) {
            return redirect()
                ->route('merchandise-requests.show', $merchandiseRequest)
                ->withErrors([
                    'status' => 'Debes generar primero una salida y confirmar la carga real antes de marcar este pedido como enviado o completado.',
                ]);
        }

        DB::transaction(function () use ($merchandiseRequest, $payload, $previousStatus, $validated, $request, $audit): void {
            $merchandiseRequest = MerchandiseRequest::query()->lockForUpdate()->findOrFail($merchandiseRequest->id);
            GuidedPicking::assertOrderEditable($merchandiseRequest->id);
            $merchandiseRequest->update($payload);
            $audit->record(
                event: 'merchandise_request_status_changed',
                module: 'merchandise_requests',
                description: "Estado de pedido cambiado de {$previousStatus} a {$validated['status']}.",
                auditable: $merchandiseRequest,
                user: $request->user(),
                clientId: $merchandiseRequest->client_id,
                oldValues: ['status' => $previousStatus],
                newValues: ['status' => $validated['status']],
                severity: $validated['status'] === MerchandiseRequest::STATUS_CANCELLED ? 'warning' : 'info',
            );
        });

        $notificationService->notifyStatusChanged($merchandiseRequest, $previousStatus);

        return redirect()
            ->route('merchandise-requests.show', $merchandiseRequest)
            ->with('status', 'Estado de la solicitud actualizado correctamente.');
    }

    public function preparationPdf(
        Request $request,
        MerchandiseRequest $merchandiseRequest,
        AuditLogService $audit,
    ) {
        abort_unless($request->user()->canAccessRole(Role::ALMACEN), 403);
        abort_unless(! $merchandiseRequest->isDraft(), 404);

        $merchandiseRequest->load([
            'client',
            'requestedBy',
            'lines.item',
            'lines.stockPallet.location.warehouse',
            'dispatch.lines.stockPallet.location.warehouse',
            'dispatch.lines.allocations.stockPallet.location.warehouse',
            'dispatch.lines.sourceRequestLine',
        ]);
        $audit->record(
            event: 'merchandise_request_preparation_pdf_generated',
            module: 'merchandise_requests',
            description: 'Hoja de preparacion del pedido generada.',
            auditable: $merchandiseRequest,
            user: $request->user(),
            clientId: $merchandiseRequest->client_id,
        );

        return Pdf::loadView('merchandise-requests.preparation-pdf', [
            'merchandiseRequest' => $merchandiseRequest,
        ])->stream($merchandiseRequest->referenceCode().'-preparacion.pdf');
    }

    private function canAcceptInternalLines(MerchandiseRequest $merchandiseRequest): bool
    {
        return $merchandiseRequest->canAcceptInternalLines();
    }

    /**
     * @param  array{
     *     item_id:int,
     *     sku:string,
     *     description:string,
     *     stock_pallet_id:int|null,
     *     line_type:string,
     *     stock_peak_index:int|null,
     *     lot:string|null,
     *     destination_location:string|null,
     *     units_per_pallet:int,
     *     units_per_peak:int|null,
     *     requested_pallets:int,
     *     requested_peaks:int,
     *     requested_units:int
     * }  $resolvedLine
     */
    private function syncPendingDispatchLine(?GoodsDispatch $dispatch, MerchandiseRequestLine $requestLine, array $resolvedLine): void
    {
        if (! $dispatch instanceof GoodsDispatch) {
            return;
        }

        if (! in_array($dispatch->status, [GoodsDispatch::STATUS_DRAFT, GoodsDispatch::STATUS_PREPARING], true)) {
            return;
        }

        $dispatch->lines()->create([
            'item_id' => $resolvedLine['item_id'],
            'stock_pallet_id' => $resolvedLine['stock_pallet_id'],
            'line_type' => $resolvedLine['line_type'],
            'box_package' => $resolvedLine['box_package'] ?? null,
            'stock_peak_index' => $resolvedLine['stock_peak_index'],
            'sku' => $resolvedLine['sku'],
            'description' => $resolvedLine['description'],
            'lot' => $resolvedLine['lot'],
            'destination_location' => $resolvedLine['destination_location'],
            'units_per_pallet' => $resolvedLine['units_per_pallet'],
            'units_per_peak' => $resolvedLine['units_per_peak'],
            'pallets' => $requestLine->requestedPalletsCount(),
            'requested_units' => $resolvedLine['requested_units'],
            'requested_pallets' => $requestLine->requestedPalletsCount(),
            'requested_peaks' => $requestLine->requestedPeaksCount(),
            'source_request_line_id' => $requestLine->id,
            'fill_truck' => $requestLine->fill_truck,
            'notes' => $requestLine->notes,
        ]);
    }

    private function authorizeDraftAccess(Request $request, MerchandiseRequest $merchandiseRequest): void
    {
        abort_unless($merchandiseRequest->isDraft(), 404);
        abort_unless($this->canAccessDraft($request->user(), $merchandiseRequest), 403);
    }

    private function canAccessDraft(?User $user, MerchandiseRequest $merchandiseRequest): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return $merchandiseRequest->isDraft()
            && (($user->hasRole(Role::CLIENTE) && (int) $user->client_id === (int) $merchandiseRequest->client_id)
                || (! $user->hasRole(Role::CLIENTE) && $user->canAccessRole(Role::ALMACEN)));
    }

    private function canManageDrafts(?User $user): bool
    {
        return $user instanceof User
            && (($user->hasRole(Role::CLIENTE) && $user->client_id !== null)
                || (! $user->hasRole(Role::CLIENTE) && $user->canAccessRole(Role::ALMACEN)));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function linePayloadForBuilder(MerchandiseRequest $merchandiseRequest): array
    {
        return $merchandiseRequest->lines
            ->map(fn (MerchandiseRequestLine $line): array => [
                'item_id' => $line->item_id,
                'stock_pallet_id' => $line->stock_pallet_id,
                'line_type' => $line->box_package === null ? $line->lineType() : 'box',
                'box_name' => $line->box_package['name'] ?? null,
                'box_factor' => $line->box_package['units_per_box'] ?? null,
                'stock_peak_index' => $line->stock_peak_index,
                'lot' => $line->lot,
                'units_per_peak' => $line->units_per_peak,
                'quantity' => $line->requestedQuantity(),
                'destination_location' => $line->destination_location,
                'required_units' => $line->required_units,
                'fill_truck' => (bool) $line->fill_truck,
            ])
            ->values()
            ->all();
    }

    private function assertReservationFits(MerchandiseRequestLine $line, int $quantity): void
    {
        $reserved = (int) StockReservation::query()->active()->where('merchandise_request_line_id', $line->id)->sum('remaining_units');
        if ($reserved > $quantity) {
            throw ValidationException::withMessages([
                'lines' => 'Libera las unidades reservadas antes de reducir o eliminar esta línea.',
            ]);
        }
    }
}
