<?php

namespace App\Http\Controllers;

use App\Enums\MerchandiseManagementMode;
use App\Http\Requests\ApplyGoodsReceiptAiProposalRequest;
use App\Http\Requests\AttachGoodsReceiptDocumentRequest;
use App\Http\Requests\QuickCreateGoodsReceiptItemRequest;
use App\Http\Requests\QuickCreateGoodsReceiptSupplierRequest;
use App\Http\Requests\StoreGoodsReceiptRequest;
use App\Http\Requests\UpdateGoodsReceiptRequest;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Item;
use App\Models\Location;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\GoodsReceipts\GoodsReceiptAiExtractionService;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\GoodsReceiptDeletionService;
use App\Services\GoodsReceipts\GoodsReceiptDocumentNotificationService;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use App\Services\GoodsReceipts\GoodsReceiptItemResolver;
use App\Services\GoodsReceipts\GoodsReceiptStockApplicationService;
use App\Services\GoodsReceipts\GoodsReceiptSupplierResolver;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use App\Services\Locations\LocationIntegrityService;
use App\Services\Returns\ReturnAccess;
use App\Services\Stock\StockSerials;
use App\Support\OperationalTable;
use App\Support\Stock\ShelfLife;
use App\Support\TodayDashboard;
use App\Support\TransportMode;
use App\Support\VehicleType;
use App\Support\WmsNavigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GoodsReceiptController extends Controller
{
    public function __construct(
        private readonly GoodsReceiptConfirmationService $confirmationService,
        private readonly GoodsReceiptDeletionService $deletionService,
        private readonly GoodsReceiptItemResolver $itemResolver,
        private readonly GoodsReceiptSupplierResolver $supplierResolver,
        private readonly GoodsReceiptAiExtractionService $aiExtractionService,
        private readonly GoodsReceiptDocumentStorage $documentStorage,
        private readonly GoodsReceiptStockApplicationService $stockApplicationService,
        private readonly GoodsReceiptDocumentNotificationService $documentNotificationService,
        private readonly LocationIntegrityService $locationIntegrityService,
        private readonly AuditLogService $audit,
        private readonly InboundNotices $inboundNotices,
    ) {}

    public function index(Request $request): View|StreamedResponse
    {
        $clientFilter = $request->integer('client_id');
        $supplierFilter = $request->integer('supplier_id');
        $search = trim((string) $request->string('search'));
        $dateFrom = trim((string) $request->string('date_from'));
        $dateTo = trim((string) $request->string('date_to'));
        $incidents = $request->boolean('incidents');

        $scope = $this->inboundNotices->visibleReceipts($request->user())
            ->with(['client', 'supplier', 'creator'])
            ->withCount(['lines', 'stockPallets'])
            ->when($incidents, TodayDashboard::receiptIncidents(...))
            ->when($clientFilter > 0, fn ($query) => $query->where('client_id', $clientFilter))
            ->when($supplierFilter > 0, fn ($query) => $query->where('supplier_id', $supplierFilter))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('receipt_number', 'like', '%'.$search.'%')
                        ->orWhere('external_document_number', 'like', '%'.$search.'%')
                        ->orWhereHas('supplier', fn ($query) => $query->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when($dateFrom !== '', fn ($query) => $query->whereDate('received_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($query) => $query->whereDate('received_at', '<=', $dateTo))
            ->latest('id');
        $list = new OperationalTable($scope, $request, [
            GoodsReceipt::STATUS_DRAFT => 'Borrador',
            GoodsReceipt::STATUS_PENDING_REVIEW => 'Pendiente de revisión',
            GoodsReceipt::STATUS_CONFIRMED => 'Confirmada',
            GoodsReceipt::STATUS_CANCELLED => 'Cancelada',
        ], [
            'date-desc' => ['Recepción reciente', 'received_at', 'desc'],
            'date-asc' => ['Recepción antigua', 'received_at', 'asc'],
            'reference' => ['Referencia', 'receipt_number', 'asc'],
        ]);
        if ($request->query('export') === 'csv') {
            return $list->csv('entradas-filtradas.csv', ['Entrada', 'Albarán', 'Cliente', 'Proveedor', 'Fecha', 'Estado'],
                fn (GoodsReceipt $row): array => [$row->receipt_number, $row->external_document_number, $row->client?->name, $row->supplier?->name, $row->received_at?->format('Y-m-d'), $row->statusLabel()]);
        }

        return view('goods-receipts.index', [
            'receipts' => $list->query()->paginate(25)->withQueryString(),
            'operationalTable' => $list,
            'operationalCounts' => $list->counts(),
            'clients' => Client::query()->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('active', true)->orderBy('name')->get(),
            'filters' => [
                'client_id' => $clientFilter > 0 ? $clientFilter : null,
                'supplier_id' => $supplierFilter > 0 ? $supplierFilter : null,
                'status' => $list->status,
                'search' => $search,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'incidents' => $incidents ? 1 : null,
            ],
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        return view('goods-receipts.create', $this->formData($request, new GoodsReceipt([
            'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => today(),
        ])));
    }

    public function quickCreateItem(QuickCreateGoodsReceiptItemRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $result = $this->itemResolver->createOrReuseForQuickAdd(
                (int) $validated['client_id'],
                (string) $validated['sku'],
                (string) $validated['description'],
                (int) $validated['units_per_pallet'],
            );
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first() ?? 'No se pudo crear el articulo.',
            ], 422);
        }

        $item = $result['item'];

        return response()->json([
            'created' => $result['created'],
            'message' => $result['created']
                ? 'Articulo creado y seleccionado para esta linea.'
                : 'Ya existia un articulo con este SKU para este cliente. Se ha seleccionado el existente.',
            'item' => [
                'id' => $item->id,
                'sku' => $item->sku,
                'description' => $item->description,
                'units_per_pallet' => $item->units_per_pallet,
                'shelf_life_policy' => (object) ($item->catalog['shelf_life'] ?? []),
                'default_location_id' => $item->default_location_id,
                'client_id' => $item->client_id,
                'status' => $item->status,
                'label' => $item->sku.' - '.$item->description,
            ],
        ], $result['created'] ? 201 : 200);
    }

    public function quickCreateSupplier(QuickCreateGoodsReceiptSupplierRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $result = $this->supplierResolver->createOrReuseForQuickAdd(
                (int) $validated['client_id'],
                (string) $validated['name'],
            );
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first() ?? 'No se pudo crear el proveedor.',
            ], 422);
        }

        $supplier = $result['supplier'];

        return response()->json([
            'created' => $result['created'],
            'message' => $result['created']
                ? 'Proveedor creado y seleccionado.'
                : 'Ya existia un proveedor con este nombre. Se ha seleccionado el existente.',
            'supplier' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'client_id' => $supplier->client_id,
                'label' => $supplier->name,
            ],
        ], $result['created'] ? 201 : 200);
    }

    public function store(StoreGoodsReceiptRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $expectsAiFlow = $request->expectsAiCreationFlow();
        $submissionToken = (string) $validated['submission_token'];
        $storedDocumentPath = null;

        try {
            $result = DB::transaction(function () use ($request, $validated, $submissionToken, &$storedDocumentPath): array {
                User::query()
                    ->whereKey($request->user()->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $existingReceipt = GoodsReceipt::query()
                    ->where('created_by', $request->user()->id)
                    ->where('submission_token', $submissionToken)
                    ->first();

                if ($existingReceipt instanceof GoodsReceipt) {
                    return [
                        'receipt' => $existingReceipt,
                        'created' => false,
                    ];
                }

                $documentPayload = $request->hasFile('document')
                    ? $this->documentStorage->store($request->file('document'))
                    : [];
                $storedDocumentPath = $documentPayload['document_path'] ?? null;

                $receipt = GoodsReceipt::query()->create([
                    'submission_token' => $submissionToken,
                    'client_id' => $validated['client_id'],
                    'supplier_id' => $validated['supplier_id'] ?? null,
                    'receipt_number' => $validated['receipt_number'] ?? null,
                    'external_document_number' => $validated['external_document_number'] ?? null,
                    'status' => GoodsReceipt::STATUS_DRAFT,
                    'notify_on_confirmation' => (bool) ($validated['notify_on_confirmation'] ?? true),
                    'received_at' => $validated['received_at'] ?? today()->toDateString(),
                    'notes' => $validated['notes'] ?? null,
                    'has_incident' => (bool) ($validated['has_incident'] ?? false),
                    'incident_notes' => $validated['incident_notes'] ?? null,
                    'camion_propio' => (bool) ($validated['camion_propio'] ?? false),
                    'vehicle_type' => Client::find($validated['client_id'])?->requiresVehicleType() ? ($validated['vehicle_type'] ?? null) : null,
                    'created_by' => $request->user()->id,
                    ...$documentPayload,
                ]);

                $clientNeedsVehicle = $receipt->client->requiresVehicleType();
                if (! $clientNeedsVehicle && ! isset($validated['transport_mode']) && ! $receipt->camion_propio) {
                    $validated['transport_mode'] = TransportMode::AGENCY;
                }
                $this->saveTransport($receipt, $validated);
                $this->syncLines($receipt, $validated['lines']);

                $this->audit->record(
                    event: 'goods_receipt_created',
                    module: 'goods_receipts',
                    description: 'Entrada creada en borrador.',
                    auditable: $receipt,
                    user: $request->user(),
                    clientId: $receipt->client_id,
                    newValues: $receipt->only(['client_id', 'supplier_id', 'receipt_number', 'received_at', 'status', 'has_incident', 'incident_notes']),
                );

                return [
                    'receipt' => $receipt,
                    'created' => true,
                ];
            });
        } catch (\Throwable $exception) {
            $this->documentStorage->delete($storedDocumentPath);

            $existingReceipt = GoodsReceipt::query()
                ->where('created_by', $request->user()->id)
                ->where('submission_token', $submissionToken)
                ->first();

            if ($existingReceipt instanceof GoodsReceipt) {
                return $this->submissionReplayResponse($existingReceipt);
            }

            throw $exception;
        }

        /** @var GoodsReceipt $receipt */
        $receipt = $result['receipt'];

        if (! $result['created']) {
            return $this->submissionReplayResponse($receipt);
        }

        if ($receipt->document_path !== null) {
            $this->documentNotificationService->notifyDocumentAvailable($receipt);
        }

        if ($expectsAiFlow) {
            if ($receipt->document_path === null) {
                return redirect()
                    ->route('goods-receipts.show', $receipt)
                    ->with('status', 'Entrada creada correctamente como borrador.')
                    ->withErrors([
                        'goods_receipt' => 'Adjunta un albaran para interpretar la entrada con IA.',
                    ]);
            }

            if (! config('services.openai.receipt_enabled', false)) {
                return redirect()
                    ->route('goods-receipts.show', $receipt)
                    ->with('status', 'Entrada creada. La IA esta desactivada ahora mismo; puedes completar la entrada manualmente.');
            }

            try {
                $this->performAiExtraction($receipt);
            } catch (\Throwable $exception) {
                return redirect()
                    ->route('goods-receipts.show', $receipt)
                    ->with('status', 'Entrada creada, pero no se pudo interpretar el documento con IA. Puedes rellenar las lineas manualmente o reintentar.')
                    ->withErrors([
                        'goods_receipt' => 'La interpretacion IA no pudo completarse. Revisa el error y vuelve a intentarlo.',
                    ]);
            }

            return redirect()
                ->route('goods-receipts.show', $receipt)
                ->with('status', 'Entrada creada e interpretada con IA. Revisa la propuesta antes de aplicarla.');
        }

        return redirect()
            ->route('goods-receipts.show', $receipt)
            ->with('status', 'Entrada creada correctamente como borrador.');
    }

    private function submissionReplayResponse(GoodsReceipt $receipt): RedirectResponse
    {
        return redirect()
            ->route('goods-receipts.show', $receipt)
            ->with('status', 'La entrada ya se habia creado. Se ha recuperado la existente sin duplicarla.');
    }

    public function show(Request $request, GoodsReceipt $goodsReceipt, ReceiptQuarantine $quarantine): View
    {
        $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
        $goodsReceipt->load([
            'client',
            'supplier',
            'creator',
            'confirmer',
            'lines.item',
            'lines.location',
            'stockPallets.item',
            'stockPallets.location',
            'inboundNotice',
            'returnLine.returnCase',
            'quarantineCases.recorder',
            'quarantineCases.releaser',
        ]);
        foreach ($goodsReceipt->quarantineCases as $case) {
            $quarantine->authorizeCase($request->user(), $goodsReceipt, $case);
        }
        if ($returnLine = $goodsReceipt->returnLine()->first()) {
            app(ReturnAccess::class)->authorize($request->user(), $goodsReceipt->client_id, $returnLine->returnCase->warehouse_id);
        }
        $cases = $goodsReceipt->quarantineCases->keyBy('goods_receipt_line_id');
        $recordable = $quarantine->isPending($goodsReceipt)
            ? $goodsReceipt->lines->reject(fn ($line) => $cases->has($line->id))
                ->filter(fn ($line) => $quarantine->canRecord($request->user(), $goodsReceipt, $line))
            : collect();

        $locations = $this->locationOptions((int) $goodsReceipt->client_id);
        $clients = Client::query()->where('active', true)->orderBy('name')->get();

        return view('goods-receipts.show', [
            'receipt' => $goodsReceipt,
            'quarantineCases' => $cases,
            'quarantineRecordableLines' => $recordable,
            'locations' => $locations,
            'locationClientOptions' => $this->locationIntegrityService->clientIdsForLocationOptions($locations, $clients),
            'suppliers' => Supplier::query()
                ->where('active', true)
                ->where(function ($query) use ($goodsReceipt): void {
                    $query
                        ->whereNull('client_id')
                        ->orWhere('client_id', $goodsReceipt->client_id);
                })
                ->orderBy('name')
                ->get(),
            'aiEnabled' => (bool) config('services.openai.receipt_enabled', false),
            'lineValues' => $this->lineValues($request, $goodsReceipt),
            'searchEndpoint' => route('ajax.items'),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function edit(Request $request, GoodsReceipt $goodsReceipt): View
    {
        $this->authorizeEdit($goodsReceipt, $request);

        $goodsReceipt->load('lines');

        return view('goods-receipts.edit', $this->formData($request, $goodsReceipt));
    }

    public function update(UpdateGoodsReceiptRequest $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        $this->authorizeEdit($goodsReceipt, $request);

        $validated = $request->validated();
        $excessReason = $request->validate(['excess_reason' => ['nullable', 'string', 'max:1000']])['excess_reason'] ?? null;
        $documentReplaced = $request->hasFile('document');
        $previousDocumentPath = $goodsReceipt->document_path;
        $documentPayload = $documentReplaced
            ? $this->documentStorage->store($request->file('document'), $goodsReceipt)
            : [];
        $wasConfirmed = $goodsReceipt->isConfirmed();
        $confirmAfterSave = ! $wasConfirmed && $request->boolean('confirm_after_save');
        $hadStockApplied = $goodsReceipt->hasStockApplied()
            || $goodsReceipt->stockPallets()->exists();

        try {
            DB::transaction(function () use ($request, $validated, $goodsReceipt, $documentPayload, $wasConfirmed, $confirmAfterSave, $hadStockApplied, $excessReason): void {
                $locked = GoodsReceipt::query()->lockForUpdate()->findOrFail($goodsReceipt->id);
                abort_if($locked->status !== $goodsReceipt->status || $locked->inbound_notice_id !== $goodsReceipt->inbound_notice_id, 409, 'La entrada ha cambiado. Vuelve a abrirla.');
                $goodsReceipt = $locked;
                $this->authorizeEdit($goodsReceipt, $request);
                $correlationId = $this->audit->correlationId();
                $oldValues = $goodsReceipt->only(['client_id', 'supplier_id', 'receipt_number', 'external_document_number', 'received_at', 'status', 'has_incident', 'incident_notes', 'camion_propio', 'vehicle_type']);
                $mustReapplyStock = $wasConfirmed && $hadStockApplied;
                $mustApplyConfirmedStock = $wasConfirmed && ! $hadStockApplied;

                if ($mustReapplyStock || $mustApplyConfirmedStock || $confirmAfterSave) {
                    // Preserve notice → location → stock ordering before replacing lines or reversing stock.
                    if ($goodsReceipt->inbound_notice_id !== null) {
                        $goodsReceipt->inboundNotice()->lockForUpdate()->firstOrFail();
                    }
                    $this->stockApplicationService->lockReceiptUpdateLocations(
                        $goodsReceipt,
                        collect($validated['lines'])->pluck('location_id')->filter()->all(),
                        $mustReapplyStock,
                    );
                }

                if ($mustReapplyStock) {
                    $this->stockApplicationService->revert($goodsReceipt, $request->user(), $correlationId);
                }

                $payload = [
                    'client_id' => $validated['client_id'],
                    'supplier_id' => $validated['supplier_id'] ?? null,
                    'receipt_number' => $validated['receipt_number'] ?? null,
                    'external_document_number' => $validated['external_document_number'] ?? null,
                    'received_at' => $validated['received_at'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'has_incident' => (bool) ($validated['has_incident'] ?? false),
                    'incident_notes' => $validated['incident_notes'] ?? null,
                    'camion_propio' => (bool) ($validated['camion_propio'] ?? false),
                    'vehicle_type' => Client::find($validated['client_id'])?->requiresVehicleType() ? ($validated['vehicle_type'] ?? ($request->has('vehicle_type') ? null : $goodsReceipt->vehicle_type)) : null,
                ];

                if ($documentPayload !== []) {
                    $payload = [...$payload, ...$documentPayload];
                }

                if ($wasConfirmed && ($goodsReceipt->vehicle_type !== null || $payload['vehicle_type'] !== null)) {
                    VehicleType::requireForClient(Client::find($validated['client_id']), $payload['vehicle_type']);
                }
                $goodsReceipt->update($payload);
                if (! $goodsReceipt->isConfirmed() && isset($validated['notify_on_confirmation'])) {
                    $goodsReceipt->update(['notify_on_confirmation' => (bool) $validated['notify_on_confirmation']]);
                }
                $this->saveTransport($goodsReceipt, $validated);
                $this->syncLines($goodsReceipt, $validated['lines']);
                $this->inboundNotices->validateLinkedReceipt($request->user(), $goodsReceipt);

                if ($mustReapplyStock || $mustApplyConfirmedStock) {
                    $this->stockApplicationService->apply(
                        $goodsReceipt->fresh(['lines.item', 'lines.location']),
                        $request->user(),
                        $correlationId,
                        newReceipt: false,
                        excessReason: $excessReason,
                    );

                    $goodsReceipt->forceFill([
                        'stock_applied_at' => $goodsReceipt->stock_applied_at ?? now(),
                        'stock_applied_by' => $goodsReceipt->stock_applied_by ?? $request->user()->id,
                    ])->save();
                }

                $this->audit->record(
                    event: 'goods_receipt_updated',
                    module: 'goods_receipts',
                    description: $mustReapplyStock
                        ? 'Entrada confirmada editada; stock revertido y reaplicado.'
                        : ($mustApplyConfirmedStock
                            ? 'Entrada confirmada editada; stock aplicado.'
                            : 'Entrada editada.'),
                    auditable: $goodsReceipt,
                    user: $request->user(),
                    clientId: $goodsReceipt->client_id,
                    oldValues: $oldValues,
                    newValues: $goodsReceipt->fresh()->only(array_keys($oldValues)),
                    correlationId: $correlationId,
                );

                if ($confirmAfterSave) {
                    $this->confirmationService->confirm($goodsReceipt->fresh(), $request->user(), $excessReason);
                }
            }, 3);
        } catch (ValidationException $exception) {
            $this->documentStorage->delete($documentPayload['document_path'] ?? null);

            return redirect()
                ->route('goods-receipts.show', $goodsReceipt)
                ->withErrors($exception->errors())
                ->withInput();
        } catch (\Throwable $exception) {
            $this->documentStorage->delete($documentPayload['document_path'] ?? null);

            throw $exception;
        }

        if ($documentReplaced) {
            $this->documentStorage->delete($previousDocumentPath);
        }

        if ($documentReplaced) {
            $this->documentNotificationService->notifyDocumentAvailable($goodsReceipt->fresh());
        }

        return redirect()
            ->route('goods-receipts.show', $goodsReceipt)
            ->with('status', $confirmAfterSave
                ? 'Entrada guardada, confirmada y stock actualizado correctamente.'
                : ($wasConfirmed
                ? ($hadStockApplied
                    ? 'Entrada confirmada actualizada. El stock se ha revertido y vuelto a aplicar con los datos nuevos.'
                    : 'Entrada confirmada actualizada. El stock se ha aplicado correctamente.')
                : 'Entrada actualizada correctamente.'));
    }

    private function authorizeEdit(GoodsReceipt $goodsReceipt, Request $request): void
    {
        abort_if($goodsReceipt->returnLine()->exists(), 409, 'Edita la devolución desde su expediente.');
        $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
        abort_if($goodsReceipt->status === GoodsReceipt::STATUS_CANCELLED, 403);
        abort_if($goodsReceipt->hasQuarantineHistory(lock: DB::transactionLevel() > 0), 409, 'El albarán tiene historial de cuarentena. Revisa sus líneas desde el detalle.');

        if ($goodsReceipt->isConfirmed()) {
            abort_unless($request->user()?->canAccessRole(Role::SUPERADMIN), 403);
        }
    }

    private function saveTransport(GoodsReceipt $receipt, array $validated): void
    {
        $mode = $validated['transport_mode'] ?? $receipt->transport_mode;
        if ($mode === null) {
            return;
        }
        $data = TransportMode::data($mode, $validated['transport'] ?? $receipt->transport_data ?? [], $receipt->vehicle_type, $receipt->isConfirmed() && TransportMode::requiresReceiptDetails($receipt, $mode));
        $receipt->update(['transport_mode' => $mode, 'transport_data' => $data, 'camion_propio' => TransportMode::own($mode)]);
    }

    public function confirm(GoodsReceipt $goodsReceipt, Request $request): RedirectResponse
    {
        $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
        $reason = $request->validate(['excess_reason' => ['nullable', 'string', 'max:1000']])['excess_reason'] ?? null;
        try {
            $this->confirmationService->confirm($goodsReceipt, $request->user(), $reason);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('goods-receipts.show', $goodsReceipt)
                ->withErrors($exception->errors());
        }

        return redirect()
            ->route('goods-receipts.show', $goodsReceipt)
            ->with('status', 'Entrada confirmada y stock actualizado correctamente.');
    }

    public function cancel(GoodsReceipt $goodsReceipt, Request $request, ReceiptQuarantine $quarantine): RedirectResponse
    {
        abort_if($goodsReceipt->returnLine()->exists(), 409, 'Cancela o resuelve la devolución desde su expediente.');

        return DB::transaction(function () use ($goodsReceipt, $request, $quarantine): RedirectResponse {
            $goodsReceipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($goodsReceipt->id);
            $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);

            if ($goodsReceipt->status === GoodsReceipt::STATUS_CONFIRMED) {
                return redirect()
                    ->route('goods-receipts.show', $goodsReceipt)
                    ->withErrors([
                        'goods_receipt' => 'La cancelacion de entradas confirmadas con reversa de stock queda pendiente de una fase posterior.',
                    ]);
            }

            if ($goodsReceipt->status !== GoodsReceipt::STATUS_CANCELLED) {
                $previousStatus = $goodsReceipt->status;
                $quarantine->cancelPending($request->user(), $goodsReceipt);
                $goodsReceipt->update([
                    'status' => GoodsReceipt::STATUS_CANCELLED,
                ]);

                $this->audit->record(
                    event: 'goods_receipt_cancelled',
                    module: 'goods_receipts',
                    description: 'Entrada cancelada antes de aplicar stock.',
                    auditable: $goodsReceipt,
                    user: $request->user(),
                    clientId: $goodsReceipt->client_id,
                    oldValues: ['status' => $previousStatus],
                    newValues: ['status' => GoodsReceipt::STATUS_CANCELLED],
                    severity: 'warning',
                );
            }

            return redirect()
                ->route('goods-receipts.show', $goodsReceipt)
                ->with('status', 'Entrada cancelada correctamente.');
        }, 3);
    }

    public function attachDocument(AttachGoodsReceiptDocumentRequest $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
        $previousDocumentPath = $goodsReceipt->document_path;
        $documentPayload = $this->documentStorage->store($request->file('document'), $goodsReceipt);

        try {
            DB::transaction(function () use ($goodsReceipt, $documentPayload, $request): void {
                $goodsReceipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($goodsReceipt->id);
                $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
                $goodsReceipt->update($documentPayload);

                $this->audit->record(
                    event: 'goods_receipt_document_attached',
                    module: 'goods_receipts',
                    description: 'Documento adjuntado a una entrada.',
                    auditable: $goodsReceipt,
                    user: $request->user(),
                    clientId: $goodsReceipt->client_id,
                    newValues: ['document_original_name' => $goodsReceipt->document_original_name],
                );
            });
        } catch (\Throwable $exception) {
            $this->documentStorage->delete($documentPayload['document_path'] ?? null);

            throw $exception;
        }

        $this->documentStorage->delete($previousDocumentPath);

        $this->documentNotificationService->notifyDocumentAvailable($goodsReceipt->fresh());

        return redirect()
            ->route('goods-receipts.show', $goodsReceipt)
            ->with('status', 'Documento adjuntado correctamente.');
    }

    public function destroy(GoodsReceipt $goodsReceipt, Request $request): RedirectResponse
    {
        abort_if($goodsReceipt->returnLine()->exists(), 409, 'El albarán pertenece a una devolución.');
        try {
            $this->deletionService->delete($goodsReceipt, $request->user());
        } catch (ValidationException $exception) {
            return redirect()
                ->route('goods-receipts.index')
                ->withErrors($exception->errors());
        }

        return redirect()
            ->route('goods-receipts.index')
            ->with('status', 'Entrada borrada correctamente.');
    }

    public function extractAi(GoodsReceipt $goodsReceipt, Request $request): RedirectResponse
    {
        $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
        if ($goodsReceipt->isConfirmed() || $goodsReceipt->status === GoodsReceipt::STATUS_CANCELLED) {
            return redirect()
                ->route('goods-receipts.show', $goodsReceipt)
                ->withErrors([
                    'goods_receipt' => 'Solo se puede interpretar con IA una entrada en borrador o pendiente de revision.',
                ]);
        }

        if ($goodsReceipt->document_path === null) {
            return redirect()
                ->route('goods-receipts.show', $goodsReceipt)
                ->withErrors([
                    'goods_receipt' => 'Adjunta un albaran o documento del proveedor para poder interpretarlo con IA.',
                ]);
        }

        try {
            $this->performAiExtraction($goodsReceipt);
        } catch (\Throwable $exception) {
            $this->audit->record(event: 'goods_receipt_ai_failed', module: 'goods_receipts', description: 'La interpretacion IA de la entrada ha fallado.', auditable: $goodsReceipt, user: $request->user(), clientId: $goodsReceipt->client_id, metadata: ['exception' => $exception::class], severity: 'warning');

            return redirect()
                ->route('goods-receipts.show', $goodsReceipt)
                ->withErrors([
                    'goods_receipt' => 'La interpretacion IA no pudo completarse. Revisa el error y vuelve a intentarlo.',
                ]);
        }

        $this->audit->record(event: 'goods_receipt_ai_extracted', module: 'goods_receipts', description: 'Documento de entrada interpretado mediante IA.', auditable: $goodsReceipt, user: $request->user(), clientId: $goodsReceipt->client_id);

        return redirect()
            ->route('goods-receipts.show', $goodsReceipt)
            ->with('status', 'Documento interpretado con IA. Revisa la propuesta antes de aplicarla.');
    }

    public function applyAi(ApplyGoodsReceiptAiProposalRequest $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
        if ($goodsReceipt->isConfirmed() || $goodsReceipt->status === GoodsReceipt::STATUS_CANCELLED) {
            return redirect()
                ->route('goods-receipts.show', $goodsReceipt)
                ->withErrors([
                    'goods_receipt' => 'No se puede aplicar una propuesta IA sobre una entrada confirmada o cancelada.',
                ]);
        }

        if (! is_array($goodsReceipt->ai_extracted_data) || $goodsReceipt->ai_extracted_data === []) {
            return redirect()
                ->route('goods-receipts.show', $goodsReceipt)
                ->withErrors([
                    'goods_receipt' => 'No hay una propuesta IA disponible para aplicar en esta entrada.',
                ]);
        }

        $validated = $request->validated();

        DB::transaction(function () use ($goodsReceipt, $validated, $request): void {
            $goodsReceipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($goodsReceipt->id);
            $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
            abort_if($goodsReceipt->isConfirmed() || $goodsReceipt->status === GoodsReceipt::STATUS_CANCELLED, 409);
            $this->syncLines($goodsReceipt, $validated['lines']);

            $currentAiData = is_array($goodsReceipt->ai_extracted_data) ? $goodsReceipt->ai_extracted_data : [];

            $goodsReceipt->update([
                'supplier_id' => $validated['supplier_id'] ?? null,
                'receipt_number' => $validated['receipt_number'] ?? null,
                'received_at' => $validated['received_at'] ?? null,
                'ai_status' => GoodsReceipt::AI_STATUS_REVIEWED,
                'ai_error' => null,
                'ai_extracted_data' => [
                    ...$currentAiData,
                    'reviewed_payload' => [
                        'supplier_id' => $validated['supplier_id'] ?? null,
                        'receipt_number' => $validated['receipt_number'] ?? null,
                        'received_at' => $validated['received_at'] ?? null,
                        'lines' => $validated['lines'],
                    ],
                    'applied_at' => now()->toIso8601String(),
                    'applied_by' => $request->user()->id,
                ],
            ]);

            $this->inboundNotices->validateLinkedReceipt($request->user(), $goodsReceipt);
            $this->audit->record(event: 'goods_receipt_ai_applied', module: 'goods_receipts', description: 'Propuesta IA revisada y aplicada a la entrada.', auditable: $goodsReceipt, user: $request->user(), clientId: $goodsReceipt->client_id, newValues: ['supplier_id' => $goodsReceipt->supplier_id, 'receipt_number' => $goodsReceipt->receipt_number, 'received_at' => $goodsReceipt->received_at, 'line_count' => count($validated['lines'])]);
        });

        return redirect()
            ->route('goods-receipts.show', $goodsReceipt)
            ->with('status', 'Propuesta IA aplicada correctamente a la entrada. Revisa y confirma cuando proceda.');
    }

    public function downloadDocument(GoodsReceipt $goodsReceipt, Request $request): StreamedResponse
    {
        $this->inboundNotices->authorizeReceipt($request->user(), $goodsReceipt);
        abort_if($goodsReceipt->document_path === null, 404);

        $disk = $this->documentStorage->resolveDisk($goodsReceipt->document_path);

        abort_if($disk === null, 404);

        $response = Storage::disk($disk)->download(
            $goodsReceipt->document_path,
            $goodsReceipt->document_original_name ?: basename($goodsReceipt->document_path)
        );
        $this->audit->record(event: 'goods_receipt_document_downloaded', module: 'goods_receipts', description: 'Documento de entrada descargado.', auditable: $goodsReceipt, user: $request->user(), clientId: $goodsReceipt->client_id);

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request, GoodsReceipt $receipt): array
    {
        $lineValues = $this->lineValues($request, $receipt);
        $clientId = $this->selectedClientId($request, $receipt);

        return [
            'receipt' => $receipt,
            'clients' => $clients = Client::query()->where('active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('active', true)->orderBy('name')->get(),
            'locations' => $locations = $this->locationOptions($this->selectedClientId($request, $receipt)),
            'locationClientOptions' => $this->locationIntegrityService->clientIdsForLocationOptions($locations, $clients),
            'lineValues' => $lineValues,
            'shelfLifePolicies' => Item::query()
                ->where('client_id', $clientId)
                ->whereKey(array_values(array_filter(array_column($lineValues, 'item_id'))))
                ->get(['id', 'catalog'])
                ->mapWithKeys(fn (Item $item) => [$item->id => $item->catalog['shelf_life'] ?? []]),
            'submissionToken' => $request->old('submission_token') ?: (string) Str::uuid(),
            'searchEndpoint' => route('ajax.items'),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ];
    }

    /** @return Collection<int, Location> */
    private function locationOptions(?int $clientId = null): Collection
    {
        return $clientId !== null && $clientId > 0
            ? $this->locationIntegrityService->compatibleLocationOptionsForClient($clientId)
            : $this->locationIntegrityService->activeCanonicalLocationOptions();
    }

    private function selectedClientId(Request $request, GoodsReceipt $receipt): ?int
    {
        $clientId = $request->old('client_id', $receipt->client_id);

        return is_numeric($clientId) && (int) $clientId > 0 ? (int) $clientId : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lineValues(Request $request, GoodsReceipt $receipt): array
    {
        $oldLines = $request->old('lines');

        if (is_array($oldLines) && $oldLines !== []) {
            return array_values($oldLines);
        }

        if ($receipt->exists) {
            $lines = $receipt->lines
                ->map(fn (GoodsReceiptLine $line): array => [
                    'item_id' => $line->item_id,
                    'item_search' => $line->item ? $line->item->sku.' - '.$line->item->description : null,
                    'sku' => $line->sku,
                    'description' => $line->description,
                    'lot' => $line->lot,
                    'serial_numbers' => implode("\n", $line->serial_numbers ?? []),
                    ...collect(ShelfLife::DATES)->flatMap(fn ($label, $key) => [
                        $key.'_date' => ($line->shelf_life[$key] ?? null) === ShelfLife::UNKNOWN ? null : ($line->shelf_life[$key] ?? null),
                        $key.'_unknown' => ($line->shelf_life[$key] ?? null) === ShelfLife::UNKNOWN,
                    ])->all(),
                    'quantity_units' => $line->quantity_units,
                    'units_per_pallet' => $line->units_per_pallet,
                    'pallet_count' => $line->pallet_count,
                    'physical_pallet_count' => $line->physical_pallet_count,
                    'pico_units' => $line->pico_units,
                    ...collect(range(1, GoodsReceiptLine::MAX_PEAK_COLUMNS))
                        ->mapWithKeys(fn (int $number): array => ['peak_'.$number => $line->{'peak_'.$number}])
                        ->all(),
                    'location_id' => $line->location_id,
                ])
                ->all();

            if ($lines !== []) {
                return $lines;
            }
        }

        return [[
            'item_id' => null,
            'item_search' => null,
            'sku' => null,
            'description' => null,
            'lot' => null,
            'quantity_units' => null,
            'units_per_pallet' => null,
            'pallet_count' => null,
            'pico_units' => null,
            'peak_1' => null,
            'peak_2' => null,
            'peak_3' => null,
            'peak_4' => null,
            'peak_5' => null,
            'peak_6' => null,
            'peak_7' => null,
            'peak_8' => null,
            'peak_9' => null,
            'peak_10' => null,
            'location_id' => null,
        ]];
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function syncLines(GoodsReceipt $receipt, array $lines): void
    {
        abort_if($receipt->hasQuarantineHistory(lock: true), 409, 'El albarán tiene historial de cuarentena.');
        $receipt->lines()->delete();

        foreach ($lines as $line) {
            $item = $this->itemResolver->resolveForPayload((int) $receipt->client_id, $line);
            $usesUnits = $item && $item->effectiveMerchandiseManagementMode() !== MerchandiseManagementMode::Pallets;

            $receipt->lines()->create([
                'item_id' => $item?->id ?? null,
                'sku' => $item?->sku ?? ($line['sku'] ?? null),
                'description' => $item?->description ?? ($line['description'] ?? null),
                'lot' => $line['lot'] ?? null,
                'shelf_life' => ShelfLife::fromInput($line),
                'serial_numbers' => StockSerials::parse($line['serial_numbers'] ?? null, 'goods_receipt') ?: null,
                'quantity_units' => $line['quantity_units'] ?? 0,
                'units_per_pallet' => $usesUnits ? ($line['units_per_pallet'] ?? null) : ($line['units_per_pallet'] ?? $item?->units_per_pallet),
                'pallet_count' => $line['pallet_count'] ?? 0,
                'physical_pallet_count' => $line['physical_pallet_count'] ?? null,
                'pico_units' => $line['pico_units'] ?? null,
                ...collect(range(1, GoodsReceiptLine::MAX_PEAK_COLUMNS))
                    ->mapWithKeys(fn (int $number): array => ['peak_'.$number => $line['peak_'.$number] ?? null])
                    ->all(),
                'location_id' => $line['location_id'] ?? null,
            ]);
        }
    }

    private function performAiExtraction(GoodsReceipt $goodsReceipt): void
    {
        $goodsReceipt->update([
            'ai_status' => GoodsReceipt::AI_STATUS_PROCESSING,
            'ai_error' => null,
        ]);

        try {
            $result = $this->aiExtractionService->extractFromDocument($goodsReceipt);

            $goodsReceipt->update([
                'ai_status' => GoodsReceipt::AI_STATUS_COMPLETED,
                'ai_extracted_data' => $result->toArray(),
                'ai_error' => null,
                'document_processed_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            $goodsReceipt->update([
                'ai_status' => GoodsReceipt::AI_STATUS_FAILED,
                'ai_error' => Str::limit(trim($exception->getMessage()) ?: 'No se pudo interpretar el documento.', 500),
            ]);

            throw $exception;
        }
    }
}
