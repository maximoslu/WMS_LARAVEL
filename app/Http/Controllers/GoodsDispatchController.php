<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmGoodsDispatchLoadingRequest;
use App\Http\Requests\StoreGoodsDispatchRequest;
use App\Http\Requests\UpdateMerchandiseRequestDeliveryAddressRequest;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\Role;
use App\Models\StockPallet;
use App\Services\Audit\AuditLogService;
use App\Services\Deca\DispatchDecaService;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\MerchandiseRequests\MerchandiseRequestCancellationService;
use App\Services\MerchandiseRequests\MerchandiseRequestFulfillmentService;
use App\Services\MerchandiseRequests\MerchandiseRequestNotificationService;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\Stock\CommercialHandling;
use App\Services\Stock\GuidedPicking;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\StockRotation;
use App\Support\MerchandiseRequestProgress;
use App\Support\OperationalTable;
use App\Support\Stock\StockVariantCatalog;
use App\Support\TransportMode;
use App\Support\WmsLineType;
use App\Support\WmsNavigation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GoodsDispatchController extends Controller
{
    public function index(Request $request): View|StreamedResponse
    {
        $pendingRequests = MerchandiseRequest::query()
            ->with(['client', 'requestedBy', 'dispatch', 'openDispatch'])
            ->whereIn('status', [
                MerchandiseRequest::STATUS_PENDING,
                MerchandiseRequest::STATUS_PREPARING,
                MerchandiseRequest::STATUS_SENT,
                MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
            ])
            ->latest('id')
            ->limit(8)
            ->get();

        $clientId = $request->integer('client_id');
        $search = trim((string) $request->string('search'));
        $scope = GoodsDispatch::query()
            ->with(['client', 'creator', 'merchandiseRequest'])
            ->when($clientId > 0, fn ($query) => $query->where('client_id', $clientId))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('dispatch_number', 'like', '%'.$search.'%')
                ->orWhereHas('merchandiseRequest', fn ($orders) => $orders
                    ->whereColumn('merchandise_requests.client_id', 'goods_dispatches.client_id')
                    ->where('delivery_reference', 'like', '%'.$search.'%'))))
            ->latest('id');
        $list = new OperationalTable($scope, $request, GoodsDispatch::statusOptions(), [
            'date-desc' => ['Creación reciente', 'created_at', 'desc'],
            'date-asc' => ['Creación antigua', 'created_at', 'asc'],
            'reference' => ['Salida', 'dispatch_number', 'asc'],
        ]);
        if ($request->query('export') === 'csv') {
            return $list->csv('salidas-filtradas.csv', ['Salida', 'Cliente', 'Fecha', 'Estado'],
                fn (GoodsDispatch $row): array => [$row->dispatchNumber(), $row->client?->name, $row->created_at?->format('Y-m-d H:i'), $row->statusLabel()]);
        }

        return view('dispatches.index', [
            'pendingRequests' => $pendingRequests,
            'dispatches' => $list->query()->paginate(12)->withQueryString(),
            'operationalTable' => $list,
            'operationalCounts' => $list->counts(),
            'filterClients' => Client::query()->orderBy('name')->get(['id', 'name']),
            'filterClientId' => $clientId,
            'filterSearch' => $search,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function create(Request $request, StockVariantCatalog $variantCatalog): View
    {
        return view('dispatches.create', [
            'clients' => Client::query()->where('active', true)->orderBy('name')->get(),
            'selectedItems' => $variantCatalog->hydrateSelections(old('lines', old('quantities', []))),
            'searchEndpoint' => route('ajax.stock-variants'),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function store(StoreGoodsDispatchRequest $request): RedirectResponse
    {
        $validatedLines = $request->validatedLines();

        $dispatch = DB::transaction(function () use ($request, $validatedLines): GoodsDispatch {
            $dispatch = GoodsDispatch::query()->create([
                'client_id' => $request->integer('client_id'),
                'type' => GoodsDispatch::TYPE_MANUAL,
                'status' => GoodsDispatch::STATUS_DRAFT,
                'created_by' => $request->user()->id,
                'notes' => $request->input('notes'),
                'camion_propio' => $request->boolean('camion_propio'),
                'delivery_address_override' => $request->boolean('delivery_address_override'),
                'delivery_address_text' => $request->input('delivery_address_text'),
            ]);

            if ($request->filled('transport_mode')) {
                $mode = $request->input('transport_mode');
                $dispatch->update(['transport_mode' => $mode, 'camion_propio' => TransportMode::own($mode), 'transport_data' => TransportMode::data($mode, $request->input('transport', []), null)]);
            }

            foreach ($validatedLines as $line) {
                $dispatch->lines()->create([
                    'item_id' => $line['item_id'],
                    'stock_pallet_id' => $line['stock_pallet_id'],
                    'line_type' => $line['line_type'],
                    'stock_peak_index' => $line['stock_peak_index'],
                    'sku' => $line['sku'],
                    'description' => $line['description'],
                    'lot' => $line['lot'],
                    'units_per_pallet' => $line['units_per_pallet'],
                    'units_per_peak' => $line['units_per_peak'],
                    'pallets' => $line['requested_pallets'],
                    'requested_units' => $line['requested_units'],
                    'requested_pallets' => $line['requested_pallets'],
                    'requested_peaks' => $line['requested_peaks'],
                    'box_package' => $line['box_package'] ?? null,
                ]);
            }

            return $dispatch;
        });

        return redirect()
            ->route('dispatches.show', $dispatch)
            ->with('status', 'Salida manual creada correctamente.');
    }

    public function pendingRequests(Request $request, MerchandiseRequestProgress $progress): View
    {
        $partialOnly = $request->query('status') === MerchandiseRequest::STATUS_PARTIALLY_FULFILLED;
        $requests = MerchandiseRequest::query()
            ->with(['client', 'dispatch', 'openDispatch'])
            ->whereIn('status', [
                MerchandiseRequest::STATUS_PENDING,
                MerchandiseRequest::STATUS_PREPARING,
                MerchandiseRequest::STATUS_SENT,
                MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
            ])
            ->when($partialOnly, fn ($query) => $query->where('status', MerchandiseRequest::STATUS_PARTIALLY_FULFILLED))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('dispatches.pending-requests', [
            'requests' => $requests,
            'progressByOrder' => $progress->forOrders($requests->getCollection()),
            'partialOnly' => $partialOnly,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function showRequest(
        Request $request,
        MerchandiseRequest $merchandiseRequest,
        MerchandiseRequestFulfillmentService $fulfillmentService,
        MerchandiseRequestCancellationService $cancellationService,
        MerchandiseRequestProgress $progress,
    ): View {
        abort_unless(! $merchandiseRequest->isDraft(), 404);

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
            'goodsDispatches' => fn ($query) => $query->where('goods_dispatches.client_id', $merchandiseRequest->client_id),
            'goodsDispatches.lines.allocations',
            'goodsDispatches.lines.sourceRequestLine',
        ]);

        $activeDispatch = $merchandiseRequest->openDispatch
            ?? $merchandiseRequest->goodsDispatches->last(MerchandiseRequestProgress::isSent(...))
            ?? $merchandiseRequest->dispatch;
        $currentDispatch = $activeDispatch?->status === GoodsDispatch::STATUS_CANCELLED ? null : $activeDispatch;
        $canAddInternalLine = ! $request->user()->hasRole(Role::CLIENTE)
            && $request->user()->canAccessRole(Role::ALMACEN)
            && $merchandiseRequest->canAcceptInternalLines();

        return view('dispatches.request', [
            'merchandiseRequest' => $merchandiseRequest,
            'activeDispatch' => $activeDispatch,
            'rotationOptions' => $activeDispatch ? app(StockRotation::class)->options($activeDispatch) : [],
            'fulfillmentSummary' => $fulfillmentService->summary($merchandiseRequest, $currentDispatch),
            'progress' => $progress->forOrders(collect([$merchandiseRequest]))->get($merchandiseRequest->id),
            'stockOptionsByItem' => $this->stockOptionsByItem($merchandiseRequest->client_id, $merchandiseRequest->lines->pluck('item_id')),
            'canCancelRequest' => $request->user()->canAccessRole(Role::ALMACEN)
                && $cancellationService->canCancel($merchandiseRequest),
            'canAddInternalLine' => $canAddInternalLine,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function cancelRequest(
        Request $request,
        MerchandiseRequest $merchandiseRequest,
        MerchandiseRequestCancellationService $cancellationService,
    ): RedirectResponse {
        abort_unless($request->user()->canAccessRole(Role::ALMACEN), 403);

        try {
            $cancellationService->cancel($merchandiseRequest, $request->user());
        } catch (ValidationException $exception) {
            return redirect()
                ->route('dispatches.requests.show', $merchandiseRequest)
                ->withErrors($exception->errors());
        }

        return redirect()
            ->route('dispatches.requests.index')
            ->with('status', 'Pedido anulado correctamente.');
    }

    public function updateRequestDeliveryAddress(
        UpdateMerchandiseRequestDeliveryAddressRequest $request,
        MerchandiseRequest $merchandiseRequest,
        AuditLogService $audit,
    ): RedirectResponse {
        $merchandiseRequest->load('openDispatch');

        if ($merchandiseRequest->openDispatch !== null) {
            return redirect()
                ->route('dispatches.requests.show', $merchandiseRequest)
                ->withErrors(['delivery_address_text' => 'La dirección de entrega se gestiona desde la salida abierta.']);
        }

        if (! in_array($merchandiseRequest->status, [
            MerchandiseRequest::STATUS_PENDING,
            MerchandiseRequest::STATUS_PREPARING,
            MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ], true)) {
            return redirect()
                ->route('dispatches.requests.show', $merchandiseRequest)
                ->withErrors(['delivery_address_text' => 'No se puede modificar la dirección de entrega de un pedido enviado, completado o cancelado.']);
        }

        $oldAddress = $merchandiseRequest->only(['delivery_address_override', 'delivery_address_text']);
        $override = $request->boolean('delivery_address_override');
        $merchandiseRequest->update([
            'delivery_address_override' => $override,
            'delivery_address_text' => $override ? $request->input('delivery_address_text') : null,
        ]);

        if ($oldAddress !== $merchandiseRequest->fresh()->only(['delivery_address_override', 'delivery_address_text'])) {
            $audit->record(
                event: 'merchandise_request_delivery_address_updated',
                module: 'merchandise_requests',
                description: 'Dirección de entrega actualizada.',
                auditable: $merchandiseRequest,
                user: $request->user(),
                clientId: $merchandiseRequest->client_id,
                oldValues: $oldAddress,
                newValues: $merchandiseRequest->only(['delivery_address_override', 'delivery_address_text']),
            );
        }

        return redirect()
            ->route('dispatches.requests.show', $merchandiseRequest)
            ->with('status', 'Dirección de entrega actualizada correctamente.');
    }

    public function generateFromRequest(
        Request $request,
        MerchandiseRequest $merchandiseRequest,
        MerchandiseRequestFulfillmentService $fulfillmentService,
        MerchandiseRequestNotificationService $notificationService,
    ): RedirectResponse {
        $merchandiseRequest->load(['lines.item', 'lines.stockPallet', 'dispatch', 'openDispatch', 'goodsDispatches.lines.allocations']);

        if ($merchandiseRequest->openDispatch !== null) {
            if ($request->boolean('return_to_request')) {
                return redirect()
                    ->route('dispatches.requests.show', $merchandiseRequest)
                    ->with('status', 'El pedido ya tiene una carga abierta.');
            }

            return redirect()
                ->route('dispatches.show', $merchandiseRequest->openDispatch)
                ->with('status', 'La solicitud ya tiene una carga abierta.');
        }

        if (in_array($merchandiseRequest->status, [MerchandiseRequest::STATUS_DRAFT, MerchandiseRequest::STATUS_COMPLETED, MerchandiseRequest::STATUS_CANCELLED], true)) {
            return redirect()
                ->route('dispatches.requests.show', $merchandiseRequest)
                ->withErrors(['dispatch' => 'No se puede generar una carga para un pedido en borrador, completado o cancelado.']);
        }

        $dispatch = DB::transaction(function () use ($request, $merchandiseRequest, $fulfillmentService): GoodsDispatch {
            $lockedRequest = MerchandiseRequest::query()
                ->whereKey($merchandiseRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            GuidedPicking::assertOrderEditable($lockedRequest->id);
            if (app(OrderProcesses::class)->assignment($lockedRequest->id)?->template === 'crossdock') {
                throw ValidationException::withMessages(['dispatch' => 'Prepara esta salida mediante las recepciones vinculadas de cross-docking.']);
            }
            $lockedRequest->load(['lines.item', 'lines.stockPallet', 'openDispatch', 'goodsDispatches.lines.allocations']);

            if ($lockedRequest->openDispatch !== null) {
                return $lockedRequest->openDispatch;
            }

            if ($lockedRequest->remainder_closed_at !== null
                || in_array($lockedRequest->status, [MerchandiseRequest::STATUS_DRAFT, MerchandiseRequest::STATUS_COMPLETED, MerchandiseRequest::STATUS_CANCELLED], true)) {
                throw ValidationException::withMessages(['dispatch' => 'No se puede generar otra carga para un pedido cerrado.']);
            }

            app(CommercialHandling::class)->guardPreparation($lockedRequest);
            $pendingLines = $fulfillmentService->pendingLinesForNextDispatch($lockedRequest);

            if ($pendingLines->isEmpty()) {
                throw ValidationException::withMessages([
                    'dispatch' => 'El pedido no tiene cantidades pendientes para preparar otra carga.',
                ]);
            }

            $nextSequence = ((int) $lockedRequest->goodsDispatches()->max('shipment_sequence')) + 1;
            $dispatch = GoodsDispatch::query()->create([
                'client_id' => $lockedRequest->client_id,
                'merchandise_request_id' => $lockedRequest->id,
                'shipment_sequence' => $nextSequence,
                'type' => GoodsDispatch::TYPE_REQUEST,
                'status' => GoodsDispatch::STATUS_PREPARING,
                'created_by' => $request->user()->id,
                'notes' => $lockedRequest->notes,
                'camion_propio' => true,
                'delivery_address_override' => $lockedRequest->delivery_address_override,
                'delivery_address_text' => $lockedRequest->delivery_address_text,
            ]);

            foreach ($pendingLines as $pendingLine) {
                /** @var MerchandiseRequestLine $line */
                $line = $pendingLine['request_line'];
                $pendingUnits = (int) $pendingLine['pending_units'];
                $handling = $line->logistics_authorization;
                if (isset($handling['pallets'][0]['quantity_units'])) {
                    foreach (collect($handling['pallets'])->groupBy('stock_pallet_id') as $batchId => $allocations) {
                        $planned = $allocations->first();
                        $pallets = $allocations->count();
                        $dispatch->lines()->create([
                            'item_id' => $line->item_id, 'stock_pallet_id' => $batchId, 'line_type' => WmsLineType::PALLET,
                            'sku' => $line->item?->sku ?? $line->sku, 'description' => $line->item?->description ?? $line->description,
                            'lot' => StockPallet::query()->whereKey($batchId)->value('lot'), 'destination_location' => $line->destination_location,
                            'units_per_pallet' => $planned['quantity_units'], 'pallets' => $pallets, 'requested_pallets' => $pallets,
                            'requested_units' => $allocations->sum('quantity_units'), 'source_request_line_id' => $line->id, 'notes' => $line->notes,
                        ]);
                    }

                    continue;
                }
                $requestedPallets = 0;
                $requestedPeaks = 0;

                if ($line->requiredUnits() === null && $line->isPalletLine()) {
                    $unitsPerPallet = max(1, (int) $line->units_per_pallet);
                    $requestedPallets = min($line->requestedPalletsCount(), (int) ceil($pendingUnits / $unitsPerPallet));
                }

                if ($line->requiredUnits() === null && $line->isPeakLine()) {
                    $unitsPerPeak = max(1, (int) $line->units_per_peak);
                    $requestedPeaks = min($line->requestedPeaksCount(), (int) ceil($pendingUnits / $unitsPerPeak));
                }

                $dispatch->lines()->create([
                    'item_id' => $line->item_id,
                    'stock_pallet_id' => $line->stock_pallet_id,
                    'line_type' => $line->lineType(),
                    'box_package' => $line->box_package,
                    'stock_peak_index' => $line->stock_peak_index,
                    'sku' => $line->item?->sku ?? 'Articulo',
                    'description' => $line->item?->description ?? 'Sin descripcion',
                    'lot' => $line->lot,
                    'destination_location' => $line->destination_location,
                    'units_per_pallet' => $line->units_per_pallet,
                    'units_per_peak' => $line->units_per_peak,
                    'pallets' => $requestedPallets,
                    'requested_units' => $pendingUnits,
                    'requested_pallets' => $requestedPallets,
                    'requested_peaks' => $requestedPeaks,
                    'source_request_line_id' => $line->id,
                    'fill_truck' => $line->fill_truck,
                    'notes' => $line->notes,
                ]);
            }

            $lockedRequest->update([
                'status' => MerchandiseRequest::STATUS_PREPARING,
                'prepared_by' => $request->user()->id,
                'prepared_at' => $lockedRequest->prepared_at ?? now(),
            ]);

            return $dispatch;
        });

        $notificationService->notifyStatusChanged($merchandiseRequest, MerchandiseRequest::STATUS_PENDING);

        $hasAuthorizedPallets = $merchandiseRequest->lines()->whereNotNull('logistics_authorization')->exists();
        if ($request->boolean('return_to_request') && ! $hasAuthorizedPallets && ! $dispatch->lines()->whereNotNull('box_package')->exists()) {
            return redirect()
                ->route('dispatches.requests.show', $merchandiseRequest)
                ->with('status', 'Salida preparada. Confirma ahora la carga real.');
        }

        return redirect()
            ->route('dispatches.show', $dispatch)
            ->with('status', 'Salida generada desde la solicitud correctamente.');
    }

    public function show(
        Request $request,
        GoodsDispatch $goodsDispatch,
        MerchandiseRequestFulfillmentService $fulfillmentService,
    ): View {
        $goodsDispatch->load([
            'client',
            'creator',
            'merchandiseRequest.lines.item',
            'merchandiseRequest.lines.stockPallet.location.warehouse',
            'merchandiseRequest',
            'lines.item',
            'lines.stockPallet.location.warehouse',
            'lines.allocations.stockPallet.location.warehouse',
            'lines.sourceRequestLine',
        ]);
        if ($goodsDispatch->hasStockApplied()) {
            $goodsDispatch->load('lines.recordedDispatchMovements');
        }
        $goodsDispatch->lines->each(fn ($line) => $line->setRelation('dispatch', $goodsDispatch));

        $processes = app(OrderProcesses::class);
        $orderProcess = $goodsDispatch->merchandise_request_id && $processes::enabled()
            ? $processes->assignment($goodsDispatch->merchandise_request_id) : null;
        if ($orderProcess && ! app(TaskAccess::class)->allows(
            $request->user(), $orderProcess->client_id, $orderProcess->warehouse_id
        )) {
            $orderProcess = null;
        }

        return view('dispatches.show', [
            'dispatch' => $goodsDispatch,
            'orderProcess' => $orderProcess,
            'processChecklist' => $orderProcess ? $processes->checklist($goodsDispatch, $orderProcess) : null,
            'unitStockOptionsByItem' => $this->stockOptionsByItem(
                $goodsDispatch->client_id,
                $goodsDispatch->lines->where('line_type', WmsLineType::UNIT)->pluck('item_id'),
            ),
            'rotationOptions' => app(StockRotation::class)->options($goodsDispatch),
            'pendingRequestUnits' => $goodsDispatch->merchandiseRequest
                ? $fulfillmentService->summary($goodsDispatch->merchandiseRequest, $goodsDispatch)['pending_units_after_current']
                : 0,
            'searchEndpoint' => route('ajax.stock-variants'),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function confirmLoading(
        ConfirmGoodsDispatchLoadingRequest $request,
        GoodsDispatch $goodsDispatch,
        GoodsDispatchWorkflowService $workflowService,
    ): RedirectResponse {
        $issuedDocument = null;
        try {
            DB::transaction(function () use ($request, $goodsDispatch, $workflowService, &$issuedDocument): void {
                if ($goodsDispatch->merchandise_request_id !== null) {
                    MerchandiseRequest::query()->lockForUpdate()->findOrFail($goodsDispatch->merchandise_request_id);
                }
                app(StockRotation::class)->lockClient(
                    $goodsDispatch, in_array(true, array_column($request->validatedLines(), 'automatic_unit_allocation'), true),
                );
                $goodsDispatch = GoodsDispatch::whereKey($goodsDispatch->id)->lockForUpdate()->firstOrFail();
                app(StockRotation::class)->lockForConfirmation($goodsDispatch, $request->validatedLines());
                $previousDocumentId = $goodsDispatch->deca_document_id;
                if ($goodsDispatch->canEditDeliveryAddress() && $previousDocumentId === null) {
                    $vehicleUpdates = [];
                    if ($request->has('vehicle_type')) {
                        $vehicleUpdates['vehicle_type'] = $goodsDispatch->client->requiresVehicleType() ? $request->input('vehicle_type') : null;
                    }
                    if ($request->has('camion_propio')) {
                        $vehicleUpdates['camion_propio'] = $request->boolean('camion_propio');
                    }
                    if ($request->filled('transport_mode')) {
                        $mode = $request->input('transport_mode');
                        $vehicleUpdates['transport_mode'] = $mode;
                        $vehicleUpdates['camion_propio'] = TransportMode::own($mode);
                        $vehicleUpdates['transport_data'] = TransportMode::data($mode, $request->input('transport', $goodsDispatch->transport_data ?? []), $vehicleUpdates['vehicle_type'] ?? $goodsDispatch->vehicle_type);
                    } elseif ($goodsDispatch->transport_mode !== null) {
                        $vehicleUpdates['camion_propio'] = TransportMode::own($goodsDispatch->transport_mode);
                    }
                    $goodsDispatch->update($vehicleUpdates);
                }
                if ($request->has('transport') && config('deca.dispatch.enabled')) {
                    app(DispatchDecaService::class)->saveDraft($goodsDispatch, $request->input('transport', []));
                }
                if ($request->has('camion_propio') && ! config('deca.dispatch.enabled') && $goodsDispatch->transport_mode === null) {
                    $goodsDispatch->update(['camion_propio' => $request->boolean('camion_propio')]);
                }
                $workflowService->confirmLoading(
                    $goodsDispatch, $request->validatedLines(), $request->user(), $request->validated('stock_rotation_reason'),
                );
                if ($request->boolean('finalize_dispatch')) {
                    $workflowService->changeStatus(
                        $goodsDispatch->fresh(), GoodsDispatch::STATUS_SENT, $request->user(),
                        $request->input('completion_mode'), $request->input('remainder_close_reason'),
                    );
                    if ($previousDocumentId === null) {
                        $issuedDocument = $goodsDispatch->fresh()->decaDocument;
                    }
                }
            });
        } catch (\Throwable $exception) {
            app(DispatchDecaService::class)->discardRolledBackDocument($issuedDocument);
            throw $exception;
        }

        if ($request->boolean('finalize_dispatch')) {
            $redirectRoute = $goodsDispatch->merchandise_request_id !== null
                ? route('dispatches.requests.show', $goodsDispatch->merchandiseRequest)
                : route('dispatches.show', $goodsDispatch->fresh());

            return redirect($redirectRoute)
                ->with('status', 'Pedido enviado correctamente. El albarán está disponible para abrirlo en una pestaña nueva.');
        }

        if ($request->boolean('return_to_request') && $goodsDispatch->merchandise_request_id !== null) {
            return redirect()
                ->route('dispatches.requests.show', $goodsDispatch->merchandiseRequest)
                ->with('status', 'Preparación guardada correctamente.');
        }

        return redirect()
            ->route('dispatches.show', $goodsDispatch)
            ->with('status', 'Carga confirmada correctamente con las cantidades reales.');
    }

    public function updateStatus(
        Request $request,
        GoodsDispatch $goodsDispatch,
        GoodsDispatchWorkflowService $workflowService,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', Rule::in(GoodsDispatch::statuses())],
            'completion_mode' => ['nullable', Rule::in(['leave_pending', 'close_remainder'])],
            'remainder_close_reason' => ['nullable', 'string', 'max:2000'],
            'vehicle_type' => ['sometimes', 'nullable', Rule::in(['rigid', 'trailer'])],
            'transport_mode' => ['sometimes', 'required', Rule::in(array_keys(TransportMode::OPTIONS))],
            'transport' => ['sometimes', 'array'],
        ]);

        if ($goodsDispatch->status === $validated['status']) {
            return back()->with('status', 'La salida ya estaba en ese estado.');
        }

        $warning = DB::transaction(function () use ($request, $goodsDispatch, $validated, $workflowService): ?string {
            if ($goodsDispatch->merchandise_request_id !== null) {
                MerchandiseRequest::query()->lockForUpdate()->findOrFail($goodsDispatch->merchandise_request_id);
            }
            app(StockRotation::class)->lockClient($goodsDispatch);
            $goodsDispatch = GoodsDispatch::query()->whereKey($goodsDispatch->id)->lockForUpdate()->firstOrFail();
            app(StockRotation::class)->lockForConfirmation($goodsDispatch, []);
            if (in_array($validated['status'], [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true)
                && $request->has('transport')) {
                $mode = $validated['transport_mode'] ?? $goodsDispatch->transport_mode;
                $vehicleType = $validated['vehicle_type'] ?? $goodsDispatch->vehicle_type;
                if ($mode !== null) {
                    $goodsDispatch->update([
                        'vehicle_type' => $goodsDispatch->client->requiresVehicleType() ? $vehicleType : null,
                        'transport_mode' => $mode,
                        'camion_propio' => TransportMode::own($mode),
                        'transport_data' => TransportMode::data($mode, $request->input('transport', []), $vehicleType),
                    ]);
                }
                if (config('deca.dispatch.enabled')) {
                    app(DispatchDecaService::class)->saveDraft($goodsDispatch, $request->input('transport', []));
                }
            }

            return $workflowService->changeStatus(
                $goodsDispatch,
                $validated['status'],
                $request->user(),
                $validated['completion_mode'] ?? null,
                $validated['remainder_close_reason'] ?? null,
            );
        });

        $statusMessage = $validated['status'] === GoodsDispatch::STATUS_SENT
            ? 'Salida enviada y stock actualizado correctamente.'
            : 'Estado de salida actualizado correctamente.';

        $response = redirect()
            ->route('dispatches.show', $goodsDispatch->fresh())
            ->with('status', $statusMessage);

        if ($warning !== null) {
            $response->with('warning', $warning);
        }

        return $response;
    }

    public function updateOwnTruck(Request $request, GoodsDispatch $goodsDispatch, AuditLogService $audit): RedirectResponse
    {
        return DB::transaction(function () use ($request, $goodsDispatch, $audit): RedirectResponse {
            $goodsDispatch = GoodsDispatch::whereKey($goodsDispatch->id)->lockForUpdate()->firstOrFail();
            if ($goodsDispatch->deca_document_id !== null) {
                return back()->withErrors(['transport' => 'El transporte queda fijado en el DECA emitido y no se puede modificar.']);
            }
            $validated = $request->validate([
                'camion_propio' => ['boolean'],
                'delivery_address_override' => ['sometimes', 'boolean'],
                'delivery_address_text' => ['nullable', 'string', 'max:2000'],
            ]);

            $updates = [
                'camion_propio' => config('deca.dispatch.enabled') && ! $goodsDispatch->client->requiresVehicleType()
                    ? (($goodsDispatch->transport_data['carrier_key'] ?? ($goodsDispatch->camion_propio ? 'monge' : 'external')) === 'monge')
                    : (bool) ($validated['camion_propio'] ?? $goodsDispatch->camion_propio),
            ];

            if ($goodsDispatch->transport_mode !== null) {
                $updates['camion_propio'] = TransportMode::own($goodsDispatch->transport_mode);
            }

            if ($request->has('delivery_address_override')) {
                $override = $request->boolean('delivery_address_override');
                $address = trim((string) ($validated['delivery_address_text'] ?? '')) ?: null;

                if ($override && $address === null) {
                    return back()->withErrors(['delivery_address_text' => 'Indica una dirección de entrega alternativa o desmarca la opción.']);
                }

                if (($override !== (bool) $goodsDispatch->delivery_address_override || $address !== $goodsDispatch->delivery_address_text)
                    && ! $goodsDispatch->canEditDeliveryAddress()) {
                    return back()->withErrors(['delivery_address_text' => 'No se puede modificar la dirección de entrega porque la salida ya está enviada o cerrada.']);
                }

                $updates['delivery_address_override'] = $override;
                $updates['delivery_address_text'] = $override ? $address : null;
            }

            $oldAddress = $goodsDispatch->only(['delivery_address_override', 'delivery_address_text']);
            $goodsDispatch->update($updates);

            if ($request->has('delivery_address_override') && $oldAddress !== $goodsDispatch->fresh()->only(['delivery_address_override', 'delivery_address_text'])) {
                $audit->record(
                    event: 'dispatch_delivery_address_updated',
                    module: 'dispatches',
                    description: 'Dirección de entrega actualizada.',
                    auditable: $goodsDispatch,
                    user: $request->user(),
                    clientId: $goodsDispatch->client_id,
                    oldValues: $oldAddress,
                    newValues: $goodsDispatch->only(['delivery_address_override', 'delivery_address_text']),
                );
            }

            return redirect()
                ->route('dispatches.show', $goodsDispatch)
                ->with('status', $request->has('delivery_address_override') ? 'Dirección de entrega actualizada correctamente.' : 'Transporte actualizado correctamente.');
        });
    }

    public function deliveryNotePdf(
        Request $request,
        GoodsDispatch $goodsDispatch,
        GoodsDispatchWorkflowService $workflowService,
        AuditLogService $audit,
    ) {
        $goodsDispatch->load(['client', 'merchandiseRequest', 'lines.item', 'lines.stockPallet', 'lines.allocations', 'lines.sourceRequestLine']);

        abort_unless(
            in_array($goodsDispatch->status, [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED], true),
            403
        );

        $workflowService->ensureDeliveryNoteCanBeGenerated($goodsDispatch);
        $audit->record(event: 'dispatch_delivery_note_generated', module: 'dispatches', description: 'Albaran de salida generado.', auditable: $goodsDispatch, user: $request->user(), clientId: $goodsDispatch->client_id);

        return Pdf::loadView('dispatches.delivery-note-pdf', [
            'dispatch' => $goodsDispatch,
        ])->stream($goodsDispatch->dispatchNumber().'.pdf');
    }

    /**
     * @return array<int, Collection<int, StockPallet>>
     */
    private function stockOptionsByItem(int $clientId, Collection $itemIds): array
    {
        $itemIds = $itemIds
            ->filter()
            ->map(fn ($itemId) => (int) $itemId)
            ->unique()
            ->values()
            ->all();

        if ($itemIds === []) {
            return [];
        }

        return StockPallet::query()
            ->with('location.warehouse')
            ->where('client_id', $clientId)
            ->whereIn('item_id', $itemIds)
            ->where('active', true)
            ->where('status', StockPallet::STATUS_AVAILABLE)
            ->where(function ($query): void {
                $query
                    ->where('quantity_units', '>', 0)
                    ->orWhere('full_pallets', '>', 0)
                    ->orWhere('peaks_count', '>', 0)
                    ->orWhere('warehouse_pallets', '>', 0);
            })
            ->orderBy('received_at')
            ->orderBy('lot')
            ->orderBy('id')
            ->get()
            ->groupBy('item_id')
            ->all();
    }
}
