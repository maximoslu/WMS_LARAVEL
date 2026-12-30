@extends('layouts.dashboard')

@section('title', 'Gestión de pedido | MAXIMO WMS')
@section('topbar_title', 'Gestión de pedido')

@push('head')
    @vite('resources/css/order-presentation.css')
@endpush

@section('content')
    @php
        $breadcrumbs = [
            ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
            ['label' => 'Salidas', 'href' => route('dispatches.index')],
            ['label' => 'Pedidos pendientes', 'href' => route('dispatches.requests.index')],
            ['label' => $merchandiseRequest->referenceCode()],
        ];
        $dispatch = $activeDispatch;
        $fulfillmentSummary = $fulfillmentSummary ?? ['target_units' => 0, 'served_units' => 0, 'current_units' => 0, 'pending_units_after_current' => 0, 'lines' => collect()];
        $fulfillmentLines = collect($fulfillmentSummary['lines'] ?? [])->keyBy(fn ($line) => (int) $line['request_line']->id);
        $unitRequestGroups = $merchandiseRequest->lines
            ->filter(fn ($line) => $line->lineType() === \App\Support\WmsLineType::UNIT && $line->box_package === null)->groupBy('item_id');
        $unitDispatchGroups = $dispatch?->lines
            ->filter(fn ($line) => $line->lineType() === \App\Support\WmsLineType::UNIT && $line->box_package === null && ! $line->is_extra_line)->groupBy('item_id') ?? collect();
        $visibleLineCount = $merchandiseRequest->lines->count() - $unitRequestGroups->sum->count() + $unitRequestGroups->count();
        $onlyUnits = $unitRequestGroups->sum->count() === $merchandiseRequest->lines->count();
        $requestedPallets = $merchandiseRequest->requestedPalletsCount();
        $requestedPeaks = $merchandiseRequest->requestedPeaksCount();
        $canGenerateDispatch = $merchandiseRequest->openDispatch === null && $merchandiseRequest->remainder_closed_at === null && ($fulfillmentSummary['has_pending_after_current'] ?? true) && in_array($merchandiseRequest->status, [
            \App\Models\MerchandiseRequest::STATUS_PENDING,
            \App\Models\MerchandiseRequest::STATUS_PREPARING,
            \App\Models\MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ], true);
        $isNextTrip = $canGenerateDispatch && $dispatch !== null;
        $hasAuthorizedPallets = $merchandiseRequest->lines->whereNotNull('logistics_authorization')->isNotEmpty();
        $hasBoxLoading = $dispatch?->lines->contains(fn ($line) => $line->box_package !== null) ?? false;
        $editableDispatch = $dispatch !== null && in_array($dispatch->status, [
            \App\Models\GoodsDispatch::STATUS_DRAFT,
            \App\Models\GoodsDispatch::STATUS_PREPARING,
        ], true);
        $canEditLoading = ! $hasAuthorizedPallets && ! $hasBoxLoading && $editableDispatch;
        $statusSteps = [
            \App\Models\MerchandiseRequest::STATUS_PENDING => 'Registrado',
            \App\Models\MerchandiseRequest::STATUS_PREPARING => 'Preparación',
            \App\Models\MerchandiseRequest::STATUS_PARTIALLY_FULFILLED => 'Parcial',
            \App\Models\MerchandiseRequest::STATUS_SENT => 'Enviado',
            \App\Models\MerchandiseRequest::STATUS_COMPLETED => 'Completado',
        ];
        $statusOrder = array_keys($statusSteps);
        $currentStatusIndex = array_search($merchandiseRequest->status, $statusOrder, true);
        $stockOptionsByItem = $stockOptionsByItem ?? [];
        $servedUnitsTotal = (int) ($fulfillmentSummary['served_units'] ?? 0);
        $pendingUnitsAfterCurrent = (int) ($fulfillmentSummary['pending_units_after_current'] ?? 0);
        $dispatchNumber = $dispatch?->dispatchNumber() ?? 'Sin salida';
        $loadingStateLabel = $dispatch
            ? ($dispatch->hasConfirmedLoading() ? 'Carga confirmada' : 'Carga pendiente')
            : 'Sin salida generada';
        $criticalActionLabel = $canGenerateDispatch
            ? ($isNextTrip ? 'Preparar siguiente viaje' : 'Empezar carga')
            : ($canEditLoading ? 'Guardar o confirmar carga' : $loadingStateLabel);
    @endphp

    <x-breadcrumbs :items="$breadcrumbs" />

    <div class="wms-detail-page wms-load-page wms-order-spacing">
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if (session('warning'))
        <div class="alert alert-error">{{ session('warning') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    @if ($merchandiseRequest->completed_with_shortfall)
        <div class="dispatch-inline-help">
            <strong>Pedido cerrado con mercancía sin cargar.</strong>
            Motivo: {{ $merchandiseRequest->remainder_close_reason }}
        </div>
    @endif

    @if($hasAuthorizedPallets)
        <section class="surface-card compact-card">
            <h2>Cantidades autorizadas</h2>
            @if($dispatch && $dispatch->status === \App\Models\GoodsDispatch::STATUS_PREPARING)
                <a class="button-primary compact-button btn-compact" href="{{ route('dispatches.show', $dispatch) }}">Abrir carga por partida y matrícula</a>
            @endif
            <ul>
                @foreach($merchandiseRequest->lines->whereNotNull('logistics_authorization') as $line)
                    @php
                        $authorization = $line->logistics_authorization;
                    @endphp
                    <li>{{ $line->item?->sku ?? $line->sku }} · {{ number_format($authorization['requested_units'], 0, ',', '.') }} solicitadas
                        · {{ number_format($authorization['authorized_units'], 0, ',', '.') }} autorizadas
                        <br>{{ $authorization['reason'] }}</li>
                @endforeach
            </ul>
        </section>
    @endif
    <section class="surface-card compact-card warehouse-request-toolbar wms-detail-header wms-load-header wms-load-header--order">
        <div class="warehouse-request-identity">
            <small>Pedido {{ $merchandiseRequest->referenceCode() }}</small>
            <strong>{{ $merchandiseRequest->client?->name ?? 'Sin cliente' }}</strong>
            <span class="wms-load-dispatch-code">Salida {{ $dispatchNumber }}</span>
            <span class="wms-load-state-text">{{ $loadingStateLabel }}</span>
        </div>

        <dl class="warehouse-request-facts wms-detail-meta wms-load-meta">
            <div>
                <dt>Estado</dt>
                <dd>
                    <span class="status-badge merchandise-request-status merchandise-request-status--{{ $merchandiseRequest->status }}">
                        {{ $merchandiseRequest->statusLabel() }}
                    </span>
                </dd>
            </div>
            <div>
                <dt>Fecha</dt>
                <dd>{{ $merchandiseRequest->submittedAt()?->format('d/m/Y H:i') }}</dd>
            </div>
            <div>
                <dt>Servicio</dt>
                <dd>{{ $merchandiseRequest->serviceLevelLabel() }}</dd>
            </div>
            @unless ($onlyUnits)
                <div>
                    <dt>Pallets</dt>
                    <dd>{{ number_format($requestedPallets, 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt>Picos</dt>
                    <dd>{{ number_format($requestedPeaks, 0, ',', '.') }}</dd>
                </div>
            @endunless
            <div>
                <dt>Líneas</dt>
                <dd>{{ number_format($visibleLineCount, 0, ',', '.') }}</dd>
            </div>
        </dl>

        <div class="warehouse-request-actions wms-detail-actions wms-load-actions">
            @if ($canAddInternalLine ?? false)
                <a href="{{ route('merchandise-requests.show', $merchandiseRequest) }}#anadir-linea-pedido" class="button-secondary compact-button btn-compact">Añadir línea</a>
            @endif

            @if ($canAddInternalLine ?? false)
                <a href="{{ route('merchandise-requests.show', $merchandiseRequest) }}#editar-lineas-pedido" class="button-secondary compact-button btn-compact">{{ $isNextTrip || $servedUnitsTotal > 0 ? 'Modificar cantidades pendientes' : 'Modificar pedido' }}</a>
            @endif

            @if ($canCancelRequest ?? false)
                <form method="POST" action="{{ route('dispatches.requests.cancel', $merchandiseRequest) }}" onsubmit="return confirm('¿Seguro que quieres eliminar este pedido? Esta acción no debe usarse si ya se ha preparado o cargado mercancía.');">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="button-secondary compact-button btn-compact">Eliminar</button>
                </form>
            @endif

            @if ($canGenerateDispatch)
                <form method="POST" action="{{ route('dispatches.requests.generate', $merchandiseRequest) }}">
                    @csrf
                    <input type="hidden" name="return_to_request" value="1">
                @if ($canEditLoading)
                    @include('dispatches.stock-rotation')
                @endif
                    <button type="submit" class="button-primary compact-button btn-compact">{{ $criticalActionLabel }}</button>
                </form>
            @endif
            @if ($hasBoxLoading && $editableDispatch)
                <a href="{{ route('dispatches.show', $dispatch) }}" class="button-primary compact-button btn-compact">Preparar carga por cajas</a>
            @endif

            @if ($dispatch?->status === \App\Models\GoodsDispatch::STATUS_SENT
                && ($pendingUnitsAfterCurrent === 0 || $merchandiseRequest->completed_with_shortfall))
                <form method="POST" action="{{ route('dispatches.update-status', $dispatch) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ \App\Models\GoodsDispatch::STATUS_COMPLETED }}">
                    <button type="submit" class="button-primary compact-button btn-compact" onclick="return confirm('¿Marcar este pedido como completado?')">
                        Marcar como completado
                    </button>
                </form>
            @endif

            @if ($dispatch && in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_SENT, \App\Models\GoodsDispatch::STATUS_COMPLETED], true))
                <a href="{{ route('dispatches.delivery-note', $dispatch) }}" class="button-primary compact-button btn-compact wms-button-with-icon" target="_blank" rel="noopener noreferrer">
                    <span class="wms-button-icon" aria-hidden="true"><x-module-icon name="printer" /></span>
                    Abrir albarán
                </a>
            @endif

            @if ($progress['sent_shipments'] > 0)
                <a href="{{ route('merchandise-requests.show', $merchandiseRequest) }}#order-shipments-title" class="button-secondary compact-button btn-compact">Historial de viajes</a>
            @endif

            <a href="{{ route('merchandise-requests.preparation-pdf', $merchandiseRequest) }}" class="button-secondary compact-button btn-compact wms-button-with-icon" target="_blank" rel="noopener noreferrer">
                <span class="wms-button-icon" aria-hidden="true"><x-module-icon name="printer" /></span>
                Imprimir preparación
            </a>
            <a href="{{ route('dispatches.requests.index') }}" class="button-secondary compact-button btn-compact">Volver</a>
        </div>
    </section>

    <section class="surface-card compact-card wms-load-summary wms-load-summary--order" aria-label="Resumen operativo de carga">
        <div>
            <span>Solicitadas</span>
            <strong>{{ number_format($progress['requested_units'], 0, ',', '.') }} uds</strong>
            @if ($progress['target_units'] !== $progress['requested_units'])
                <small>{{ number_format($progress['target_units'], 0, ',', '.') }} uds a servir</small>
            @endif
        </div>
        <div>
            <span>Preparación</span>
            <strong>{{ $progress['prepared_units'] === null ? 'Sin carga registrada' : number_format($progress['prepared_units'], 0, ',', '.').' uds preparadas' }}</strong>
            <small>{{ number_format($progress['reserved_units'], 0, ',', '.') }} uds reservadas</small>
        </div>
        <div>
            <span>Expedición y entrega</span>
            <strong>{{ number_format($progress['served_units'], 0, ',', '.') }} uds expedidas</strong>
            @if ($progress['sent_shipments'] > 0)
                <small>{{ $progress['delivered_shipments'] }} de {{ $progress['sent_shipments'] }} viajes con entrega acreditada</small>
            @endif
        </div>
        <div>
            <span>{{ $progress['unserved_units'] > 0 ? 'Sin servir al cierre' : 'Pendientes de expedir' }}</span>
            <strong>{{ number_format($progress['unserved_units'] ?: $progress['pending_units'], 0, ',', '.') }} uds</strong>
        </div>
    </section>

    @if (! $dispatch && $canGenerateDispatch)
        <section class="surface-card compact-card wms-flow-card">
            <form method="POST" action="{{ route('dispatches.requests.delivery-address.update', $merchandiseRequest) }}">
                @csrf
                @method('PUT')
                <div class="wms-section-head">
                    <div>
                        <strong>Dirección de entrega</strong>
                        <p>Si no se indica una dirección alternativa, se usará la dirección habitual del cliente.</p>
                    </div>
                </div>
                <input type="hidden" name="delivery_address_override" value="0">
                <label><input type="checkbox" name="delivery_address_override" value="1" @checked((bool) old('delivery_address_override', $merchandiseRequest->delivery_address_override))> Usar dirección de entrega alternativa</label>
                <label class="auth-field">
                    <span>Dirección de entrega alternativa</span>
                    <textarea name="delivery_address_text" maxlength="2000" rows="3" class="auth-input" placeholder="Nombre, dirección, código postal, población y observaciones">{{ old('delivery_address_text', $merchandiseRequest->delivery_address_text) }}</textarea>
                </label>
                <button type="submit" class="button-secondary compact-button btn-compact">Guardar dirección</button>
            </form>
        </section>
    @endif

    @if (filled($merchandiseRequest->notes))
        <section class="surface-card compact-card wms-flow-card merchandise-request-comments">
            <div class="wms-section-head">
                <div>
                    <strong>Comentarios del pedido</strong>
                    <p>{{ $merchandiseRequest->notes }}</p>
                </div>
            </div>
        </section>
    @endif

    <section class="surface-card compact-card warehouse-request-lines wms-load-lines" data-request-lines-section>
        <div class="warehouse-request-lines-head">
            <strong>LÍNEAS DEL PEDIDO Y CARGA REAL</strong>
            <span>{{ $visibleLineCount }} {{ $visibleLineCount === 1 ? 'línea' : 'líneas' }}</span>
        </div>

        @if ($dispatch)
            <form method="POST" action="{{ route('dispatches.confirm-loading', $dispatch) }}" class="warehouse-request-preparation-form" @if ($canEditLoading) data-warehouse-request-allocations @endif>
                @csrf
                @method('PATCH')
                <input type="hidden" name="return_to_request" value="1">
                @if ($canEditLoading)
                    @include('dispatches.stock-rotation')
                @endif
        @endif

        <div class="warehouse-request-line-list">
            @foreach ($merchandiseRequest->lines as $line)
                @if ($line->box_package !== null)
                    @php
                        $boxing = $fulfillmentLines->get($line->id);
                    @endphp
                    <article class="warehouse-prep-line wms-load-line">
                        <strong>{{ $line->item?->sku ?? 'Artículo eliminado' }} · Caja</strong>
                        <p>{{ $line->unitsLabel() }} · {{ $line->lot ?: 'NO LOTE' }}</p>
                        <p>{{ $line->requestedQuantityLabel() }} solicitadas · {{ number_format((int) ($boxing['served_units'] ?? 0), 0, ',', '.') }} uds expedidas</p>
                    </article>
                    @continue
                @endif
                @if ($line->lineType() === \App\Support\WmsLineType::UNIT)
                    @php
                        $unitLines = $unitRequestGroups[$line->item_id];
                    @endphp
                    @continue($unitLines->first()->id !== $line->id)
                    @php
                        $unitSummaries = $fulfillmentLines->only($unitLines->modelKeys());
                        $unitDispatchLines = $unitDispatchGroups->get($line->item_id, collect());
                        $unitRequested = (int) $unitSummaries->sum('target_units');
                        $unitServed = (int) $unitSummaries->sum('served_units');
                        $unitLoaded = $unitDispatchLines->sum->loadedUnitsTotal();
                        $unitProgress = collect($progress['lines'])->only($unitLines->modelKeys());
                    @endphp
                    @include('dispatches.partials.unit-loading', [
                        'unitDispatchLine' => $unitDispatchLines->first(),
                        'unitSku' => $line->item?->sku ?? 'Artículo eliminado',
                        'unitDescription' => $line->item?->description ?? 'Sin descripción',
                        'unitPending' => max(0, $unitRequested - $unitServed - $unitLoaded),
                        'unitConfirmed' => $unitDispatchLines->isNotEmpty() && $unitDispatchLines->every(fn ($unitLine) => $unitLine->confirmed_at !== null),
                        'unitEditable' => $canEditLoading,
                        'unitProgress' => $unitProgress,
                    ])
                    @continue
                @endif
                @php
                    $dispatchLine = $dispatch?->lines->first(
                        fn ($candidate) => (int) $candidate->source_request_line_id === (int) $line->id
                    ) ?? $dispatch?->lines->first(
                        fn ($candidate) => ! $candidate->is_extra_line && (int) $candidate->item_id === (int) $line->item_id
                            && (string) $candidate->line_type === (string) $line->line_type
                            && (int) ($candidate->stock_peak_index ?? 0) === (int) ($line->stock_peak_index ?? 0)
                    );
                    $lineKey = $dispatchLine ? 'line_'.$dispatchLine->id : null;
                    $lineFulfillment = $fulfillmentLines->get((int) $line->id);
                    $lineProgress = $progress['lines'][$line->id];
                    $requestedUnits = (int) ($lineFulfillment['target_units'] ?? ($dispatchLine?->requestedUnitsTotal() ?? $line->requestedUnitsTotal()));
                    $servedUnits = (int) ($lineFulfillment['served_units'] ?? 0);
                    $loadedUnits = $dispatchLine?->loadedUnitsTotal() ?? 0;
                    $requestedPallets = (int) ($lineFulfillment['target_pallets'] ?? $line->requestedPalletsCount());
                    $servedPallets = (int) ($lineFulfillment['served_pallets'] ?? 0);
                    $loadedPallets = $dispatchLine?->loadedPallets() ?? 0;
                    $totalLoadedPallets = $servedPallets + $loadedPallets;
                    $pendingPallets = (int) ($lineFulfillment['pending_pallets_after_current'] ?? max(0, $requestedPallets - $totalLoadedPallets));
                    $requestedPeaks = (int) ($lineFulfillment['target_peaks'] ?? $line->requestedPeaksCount());
                    $servedPeaks = (int) ($lineFulfillment['served_peaks'] ?? 0);
                    $loadedPeaks = (int) ($lineFulfillment['current_peaks'] ?? ($dispatchLine?->loadedPeaks() ?? 0));
                    $totalLoadedPeaks = $servedPeaks + $loadedPeaks;
                    $pendingPeaks = (int) ($lineFulfillment['pending_peaks_after_current'] ?? max(0, $requestedPeaks - $totalLoadedPeaks));
                    $authorization = $line->logistics_authorization;
                    $requiredUnits = $authorization['authorized_units'] ?? $line->requiredUnits();
                    $coverageTargetUnits = $requiredUnits ?? $requestedUnits;
                    $totalLoadedUnits = $servedUnits + $loadedUnits;
                    $pendingUnits = (int) ($lineFulfillment['pending_units_after_current'] ?? max(0, $coverageTargetUnits - $totalLoadedUnits));
                    $ranked = $rotationOptions[$dispatchLine?->id] ?? null;
                    $lineStockOptions = $ranked?->pluck('batch') ?? collect($stockOptionsByItem[$line->item_id] ?? []);
                    $lineAllocations = $dispatchLine?->allocations ?? collect();

                    if ($dispatchLine && $lineAllocations->isEmpty()) {
                        $fallbackStock = $dispatchLine->stockPallet ?? $line->stockPallet;
                        $lineAllocations = collect([(object) [
                            'stock_pallet_id' => $fallbackStock?->id,
                            'loaded_pallets' => $dispatchLine->loadedPallets(),
                            'loaded_partial_units' => $dispatchLine->loadedPartialUnits(),
                            'selected_peaks' => $dispatchLine->stock_peak_index ? [['index' => $dispatchLine->stock_peak_index, 'units' => $dispatchLine->units_per_peak]] : [],
                            'lot' => $fallbackStock?->lot,
                            'location_text' => $fallbackStock?->location_text,
                            'stockPallet' => $fallbackStock,
                        ]]);
                    }

                    if ($dispatchLine && $lineAllocations->isEmpty()) {
                        $firstStockOption = $lineStockOptions->first();
                        $lineAllocations = collect([(object) [
                            'stock_pallet_id' => $firstStockOption?->id,
                            'loaded_pallets' => 0,
                            'loaded_partial_units' => 0,
                            'selected_peaks' => [],
                            'lot' => null,
                            'location_text' => null,
                            'stockPallet' => $firstStockOption,
                        ]]);
                    }

                    $servedPickingLocationSummaries = collect($lineFulfillment['served_picking_locations'] ?? []);
                    $currentPickingLocationSummaries = $dispatchLine?->pickingLocationSummaries(fullLocation: true) ?? collect();
                    $pickingLocationSummaries = $servedPickingLocationSummaries->concat($currentPickingLocationSummaries)->values();
                    if ($pickingLocationSummaries->isEmpty() && $line->stockPallet !== null) {
                        $pickingLocationSummaries = collect([[
                            'location' => $line->stockPallet->fullLocationLabel() ?? 'Sin ubicación registrada',
                            'quantity' => null,
                        ]]);
                    }
                    $servedPickingLocationLabels = $servedPickingLocationSummaries
                        ->map(fn ($summary) => $summary['location']
                            .(filled($summary['lot'] ?? null) ? ' · Lote '.$summary['lot'] : '')
                            .($summary['quantity'] ? ' · '.$summary['quantity'] : ''))
                        ->values();

                    $stateClass = 'pending';
                    $stateLabel = 'Sin preparar';
                    $unitDifference = $totalLoadedUnits - $coverageTargetUnits;
                    $differenceLabel = $unitDifference > 0 ? 'Exceso operativo' : ($pendingUnits === 0 ? 'Cubierto' : 'Pendiente');
                    if ($pendingUnits === 0 && $totalLoadedUnits > $coverageTargetUnits) {
                        $stateClass = 'superior';
                        $stateLabel = $requiredUnits !== null ? 'Exceso operativo' : 'Carga superior a lo solicitado';
                    } elseif ($pendingUnits === 0 && $coverageTargetUnits > 0) {
                        $stateClass = 'ok';
                        $stateLabel = $requiredUnits !== null ? 'Cubierta' : 'Completo';
                    } elseif ($totalLoadedUnits > 0) {
                        $stateClass = 'partial';
                        $stateLabel = 'Parcial';
                    }
                @endphp

                <article class="warehouse-prep-line wms-load-line" data-prep-line data-line-type="{{ $dispatchLine?->lineType() ?? $line->lineType() }}" data-requested-units="{{ $requestedUnits }}" data-required-units="{{ $requiredUnits ?? '' }}" data-served-units="{{ $servedUnits }}" data-requested-pallets="{{ $requestedPallets }}" data-served-pallets="{{ $servedPallets }}" data-requested-peaks="{{ $requestedPeaks }}" data-served-peaks="{{ $servedPeaks }}" data-served-picking-locations='@js($servedPickingLocationLabels->all())'>
                    <header class="warehouse-prep-line-head">
                        <div>
                            <strong>{{ $line->item?->sku ?? 'Artículo eliminado' }}</strong>
                            <span class="wms-line-type-pill wms-line-type-pill--{{ $line->lineType() }}">{{ $line->lineTypeLabel() }}</span>
                            @if ($line->fill_truck)
                                <span class="wms-line-type-pill wms-line-type-pill--peak">PARA RELLENAR CAMION</span>
                            @endif
                            <p>{{ $line->item?->description ?? 'Sin descripción' }}</p>
                            @if ($line->destination_location)
                                <p>Ubicación destino: {{ $line->destination_location }}</p>
                            @endif
                        </div>
                        <span class="warehouse-load-state warehouse-load-state--{{ $stateClass }}" data-prep-state>{{ $stateLabel }}</span>
                    </header>

                    <div class="warehouse-prep-line-grid">
                        <aside class="warehouse-prep-summary wms-load-quantity">
                            <dl>
                                <div class="warehouse-prep-picking-summary">
                                    <dt>Ubicación de recogida</dt>
                                    <dd data-line-picking-locations>
                                        @forelse ($pickingLocationSummaries as $pickingSummary)
                                            <span>
                                                {{ $pickingSummary['location'] }}
                                                @if (filled($pickingSummary['lot'] ?? null))
                                                    · Lote {{ $pickingSummary['lot'] }}
                                                @endif
                                                {{ $pickingSummary['quantity'] ? ' · '.$pickingSummary['quantity'] : '' }}
                                            </span>
                                        @empty
                                            <span>Pendiente de asignar ubicación</span>
                                        @endforelse
                                    </dd>
                                </div>
                                <div class="wms-load-progress-item wms-load-progress-item--requested">
                                    <dt>Solicitado</dt>
                                    <dd>
                                        @if($authorization)
                                            <span>{{ number_format($authorization['requested_units'], 0, ',', '.') }} uds</span>
                                        @else
                                            <span data-requested-load-summary>{{ number_format($requestedPallets, 0, ',', '.') }} {{ $requestedPallets === 1 ? 'pallet' : 'pallets' }} · {{ number_format($requestedPeaks, 0, ',', '.') }} {{ $requestedPeaks === 1 ? 'pico' : 'picos' }}</span>
                                        @endif
                                    </dd>
                                </div>
                                <div class="wms-load-progress-item wms-load-progress-item--loaded">
                                    <dt>Ya cargado</dt>
                                    <dd>
                                        <span data-loaded-load-summary>{{ number_format($totalLoadedPallets, 0, ',', '.') }} {{ $totalLoadedPallets === 1 ? 'pallet' : 'pallets' }} · {{ number_format($totalLoadedPeaks, 0, ',', '.') }} {{ $totalLoadedPeaks === 1 ? 'pico' : 'picos' }}</span>
                                    </dd>
                                </div>
                                <div class="wms-load-progress-item wms-load-progress-item--pending">
                                    <dt>{{ $lineProgress['unserved_units'] > 0 ? 'Sin cargar al cierre' : 'Falta por cargar' }}</dt>
                                    <dd>
                                        <span data-pending-load-summary>{{ number_format($pendingPallets, 0, ',', '.') }} {{ $pendingPallets === 1 ? 'pallet' : 'pallets' }} · {{ number_format($pendingPeaks, 0, ',', '.') }} {{ $pendingPeaks === 1 ? 'pico' : 'picos' }}</span>
                                    </dd>
                                </div>
                                @if ($requiredUnits !== null)
                                    <div class="wms-load-units-detail">
                                        <dt>Necesidad a cubrir</dt>
                                        <dd>{{ number_format($requiredUnits, 0, ',', '.') }} uds</dd>
                                    </div>
                                @endif
                                <div class="wms-load-units-detail">
                                    <dt>Detalle en unidades</dt>
                                    <dd>{{ number_format($lineProgress['requested_units'], 0, ',', '.') }} solicitadas · {{ number_format($lineProgress['reserved_units'], 0, ',', '.') }} reservadas</dd>
                                    <dd>{{ $lineProgress['prepared_units'] === null ? 'Sin carga registrada' : number_format($lineProgress['prepared_units'], 0, ',', '.').' preparadas' }} · {{ number_format($lineProgress['served_units'], 0, ',', '.') }} expedidas</dd>
                                    <dd>{{ number_format($lineProgress['unserved_units'] ?: $lineProgress['pending_units'], 0, ',', '.') }} {{ $lineProgress['unserved_units'] > 0 ? 'sin servir al cierre' : 'pendientes de expedir' }}</dd>
                                </div>
                                <div class="wms-load-units-detail">
                                    <dt>Cobertura con esta carga</dt>
                                    <dd><span data-loaded-units>{{ number_format($totalLoadedUnits, 0, ',', '.') }}</span> cargadas · <span data-pending-units>{{ number_format($pendingUnits, 0, ',', '.') }}</span> por cargar</dd>
                                </div>
                                <div class="wms-load-excess" data-excess-summary @if ($unitDifference <= 0) hidden @endif>
                                    <dt data-difference-label>{{ $differenceLabel }}</dt>
                                    <dd><span data-difference-units>{{ number_format(abs($unitDifference), 0, ',', '.') }}</span> uds</dd>
                                </div>
                            </dl>
                        </aside>

                        <div class="warehouse-prep-assignments wms-load-picking" data-assignment-list>
                            @if ($dispatchLine)
                                <input type="hidden" name="lines[{{ $lineKey }}][line_id]" value="{{ $dispatchLine->id }}">
                                <input type="hidden" name="lines[{{ $lineKey }}][item_id]" value="{{ $dispatchLine->item_id }}">
                                <input type="hidden" name="lines[{{ $lineKey }}][line_type]" value="{{ $dispatchLine->lineType() }}">
                                <input type="hidden" name="lines[{{ $lineKey }}][loaded_quantity]" value="{{ $dispatchLine->loadedQuantity() }}">
                                <input type="hidden" name="lines[{{ $lineKey }}][loaded_pallets]" value="{{ $dispatchLine->loadedPallets() }}" data-line-loaded-pallets>
                                <input type="hidden" name="lines[{{ $lineKey }}][loaded_partial_units]" value="{{ $dispatchLine->loadedPartialUnits() }}" data-line-loaded-partial-units>
                                <input type="hidden" name="lines[{{ $lineKey }}][remove]" value="0">

                                @foreach ($lineAllocations as $allocationIndex => $allocation)
                                    @php
                                        $selectedStockPalletId = old('lines.'.$lineKey.'.allocations.'.$allocationIndex.'.stock_pallet_id', $allocation->stock_pallet_id);
                                        $selectedStockPallet = $lineStockOptions->firstWhere('id', (int) $selectedStockPalletId) ?? $allocation->stockPallet ?? null;
                                        $selectedPeakIndices = collect(old('lines.'.$lineKey.'.allocations.'.$allocationIndex.'.selected_peak_indices', collect($allocation->selected_peaks ?? [])->pluck('index')->all()))
                                            ->map(fn ($peakIndex) => (int) $peakIndex)
                                            ->all();
                                        $selectedPeakUnitsTotal = collect($allocation->selected_peaks ?? [])->sum(fn ($peak) => (int) ($peak['units'] ?? 0));
                                        $manualPartialUnits = max(0, (int) ($allocation->loaded_partial_units ?? 0) - $selectedPeakUnitsTotal);
                                        $allocationLocationText = trim((string) ($allocation->location_text ?? ''));
                                        $pickingLocationLabel = $selectedStockPallet?->fullLocationLabel()
                                            ?? ($allocationLocationText !== '' ? $allocationLocationText : null);
                                        $allocationUnitsPerPallet = max(0, (int) ($allocation->units_per_pallet ?? $selectedStockPallet?->units_per_pallet ?? 0));
                                        $allocationLoadedPallets = max(0, (int) old('lines.'.$lineKey.'.allocations.'.$allocationIndex.'.loaded_pallets', $allocation->loaded_pallets ?? 0));
                                        $allocationManualPartialUnits = max(0, (int) old('lines.'.$lineKey.'.allocations.'.$allocationIndex.'.loaded_partial_units', $manualPartialUnits));
                                        $allocationTotalUnits = ($allocationLoadedPallets * $allocationUnitsPerPallet) + $allocationManualPartialUnits + $selectedPeakUnitsTotal;
                                        $pickingQuantityParts = [];
                                        if ((int) ($allocation->loaded_pallets ?? 0) > 0) {
                                            $allocationPallets = (int) $allocation->loaded_pallets;
                                            $pickingQuantityParts[] = number_format($allocationPallets, 0, ',', '.').' '.($allocationPallets === 1 ? 'pallet' : 'pallets')
                                                .' × '.number_format($allocationUnitsPerPallet, 0, ',', '.').' uds = '
                                                .number_format($allocationPallets * $allocationUnitsPerPallet, 0, ',', '.').' uds';
                                        }
                                        if ((int) ($allocation->loaded_partial_units ?? 0) > 0) {
                                            $quantityLabel = $dispatchLine->lineType() === \App\Support\WmsLineType::UNIT ? '' : 'pico ';
                                            $pickingQuantityParts[] = $quantityLabel.number_format((int) $allocation->loaded_partial_units, 0, ',', '.').' uds';
                                        }
                                    @endphp

                                    <div class="warehouse-prep-assignment" data-assignment>
                                        <div class="warehouse-prep-assignment-head">
                                            <strong>Asignación {{ $allocationIndex + 1 }}</strong>
                                            <button type="button" class="button-secondary compact-button btn-compact" data-remove-assignment @disabled(! $canEditLoading)>Quitar</button>
                                        </div>

                                        <label>
                                            <span>Partida / lote / ubicación</span>
                                            <select name="lines[{{ $lineKey }}][allocations][{{ $allocationIndex }}][stock_pallet_id]" class="auth-input" data-stock-select @disabled(! $canEditLoading)>
                                                <option value="">{{ $dispatchLine->lineType() === \App\Support\WmsLineType::UNIT && $dispatch->client->allowsUnitStockDeficit() ? 'Sin partida física · registrar déficit' : 'Selecciona partida' }}</option>
                                                @foreach ($lineStockOptions as $stockOption)
                                                    @php
                                                        $stockPeaks = collect(range(1, \App\Models\StockPallet::MAX_PEAK_COLUMNS))
                                                            ->map(fn ($peakIndex) => (int) ($stockOption->{'peak_'.$peakIndex} ?? 0))
                                                            ->filter(fn ($peakUnits) => $peakUnits > 0)
                                                            ->values();
                                                    @endphp
                                                    <option value="{{ $stockOption->id }}" data-serial-tracked="{{ (int) $stockOption->serial_tracked }}" data-picking-location="{{ $stockOption->fullLocationLabel() ?? 'Sin ubicación registrada' }}" data-units-per-pallet="{{ max(0, (int) $stockOption->units_per_pallet) }}" @selected((int) $selectedStockPalletId === (int) $stockOption->id)>
                                                        Lote: {{ $stockOption->lot ?: 'NO LOTE' }} · Ubicación: {{ $stockOption->fullLocationLabel() ?? 'Sin ubicación registrada' }} · Uds/pallet reales: {{ number_format((int) $stockOption->units_per_pallet, 0, ',', '.') }} · Stock: {{ number_format((int) $stockOption->full_pallets, 0, ',', '.') }} pallets · Picos: {{ $stockPeaks->isNotEmpty() ? $stockPeaks->implode(', ') : '0' }} · {{ number_format((int) $stockOption->quantity_units, 0, ',', '.') }} uds
                                                        @foreach (\App\Support\Stock\ShelfLife::labels($stockOption->shelf_life) as $label => $date) · {{ $label }} {{ $date }} @endforeach
                                                    </option>
                                                @endforeach
                                            </select>
                                        </label>

                                        <label data-allocation-serials @if (! $selectedStockPallet?->serial_tracked && empty($allocation->serial_numbers)) hidden @endif>
                                            <span>Números de serie (uno por línea)</span>
                                            <textarea class="auth-input" rows="3" name="lines[{{ $lineKey }}][allocations][{{ $allocationIndex }}][serial_numbers]" @readonly(! $canEditLoading)>{{ old("lines.$lineKey.allocations.$allocationIndex.serial_numbers", implode("\n", $allocation->serial_numbers ?? [])) }}</textarea>
                                        </label>
                                        <x-logistic-codes :name="'lines['.$lineKey.'][allocations]['.$allocationIndex.'][logistic_unit_codes]'"
                                            :codes="preg_split('/\s+/', trim((string) old('lines.'.$lineKey.'.allocations.'.$allocationIndex.'.logistic_unit_codes', implode(' ', $allocation->logistic_unit_codes ?? []))), flags: PREG_SPLIT_NO_EMPTY)"
                                            :locked="! $canEditLoading" />

                                        <div class="warehouse-prep-picking-location" data-assignment-picking>
                                            <span>Recoger en</span>
                                            <strong data-picking-location-label>{{ $pickingLocationLabel ?? ($selectedStockPalletId ? 'Sin ubicación registrada' : 'Pendiente de asignar ubicación') }}</strong>
                                            <small data-picking-location-quantity>{{ $pickingQuantityParts !== [] ? implode(' + ', $pickingQuantityParts) : 'Cantidad pendiente' }}</small>
                                        </div>

                                        <div class="warehouse-prep-input-grid">
                                            <label>
                                                <span>Unidades finales</span>
                                                <input type="number" min="0" step="1" value="{{ $allocationTotalUnits }}" class="auth-input" data-loaded-final-units @disabled(! $canEditLoading)>
                                            </label>
                                            <label>
                                                <span>Palets</span>
                                                <input type="number" min="0" step="1" name="lines[{{ $lineKey }}][allocations][{{ $allocationIndex }}][loaded_pallets]" value="{{ $allocationLoadedPallets }}" class="auth-input" data-loaded-pallets @disabled(! $canEditLoading)>
                                            </label>
                                            <label>
                                                <span>{{ $dispatchLine->lineType() === \App\Support\WmsLineType::UNIT ? 'Unidades' : 'Pico uds manual' }}</span>
                                                <input type="number" min="0" step="1" name="lines[{{ $lineKey }}][allocations][{{ $allocationIndex }}][loaded_partial_units]" value="{{ $allocationManualPartialUnits }}" class="auth-input" data-loaded-partial-units @disabled(! $canEditLoading)>
                                            </label>
                                            <div class="warehouse-prep-assignment-total">
                                                <span>Total asignación</span>
                                                <strong><span data-assignment-total>0</span> uds</strong>
                                            </div>
                                        </div>

                                        <div class="warehouse-prep-peaks" data-peak-groups>
                                            @foreach ($lineStockOptions as $stockOption)
                                                <div data-peak-group data-stock-id="{{ $stockOption->id }}" @if ((int) $selectedStockPalletId !== (int) $stockOption->id) hidden @endif>
                                                    <span>Picos existentes</span>
                                                    <div class="warehouse-prep-peak-chip-list">
                                                        @foreach (range(1, \App\Models\StockPallet::MAX_PEAK_COLUMNS) as $peakIndex)
                                                            @php $peakUnits = (int) ($stockOption->{'peak_'.$peakIndex} ?? 0); @endphp
                                                            @if ($peakUnits > 0)
                                                                <label class="warehouse-prep-peak-chip">
                                                                    <input type="checkbox" name="lines[{{ $lineKey }}][allocations][{{ $allocationIndex }}][selected_peak_indices][]" value="{{ $peakIndex }}" data-peak-units="{{ $peakUnits }}" @checked(in_array($peakIndex, $selectedPeakIndices, true)) @disabled(! $canEditLoading)>
                                                                    <span>{{ number_format($peakUnits, 0, ',', '.') }} uds</span>
                                                                </label>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach

                                <template data-assignment-template>
                                    @php
                                        $templateIndex = '__INDEX__';
                                    @endphp
                                    <div class="warehouse-prep-assignment" data-assignment>
                                        <div class="warehouse-prep-assignment-head">
                                            <strong>Nueva asignación</strong>
                                            <button type="button" class="button-secondary compact-button btn-compact" data-remove-assignment>Quitar</button>
                                        </div>
                                        <label>
                                            <span>Partida / lote / ubicación</span>
                                            <select name="lines[{{ $lineKey }}][allocations][{{ $templateIndex }}][stock_pallet_id]" class="auth-input" data-stock-select>
                                                <option value="">{{ $dispatchLine->lineType() === \App\Support\WmsLineType::UNIT && $dispatch->client->allowsUnitStockDeficit() ? 'Sin partida física · registrar déficit' : 'Selecciona partida' }}</option>
                                                @foreach ($lineStockOptions as $stockOption)
                                                    @php
                                                        $stockPeaks = collect(range(1, \App\Models\StockPallet::MAX_PEAK_COLUMNS))
                                                            ->map(fn ($peakIndex) => (int) ($stockOption->{'peak_'.$peakIndex} ?? 0))
                                                            ->filter(fn ($peakUnits) => $peakUnits > 0)
                                                            ->values();
                                                    @endphp
                                                    <option value="{{ $stockOption->id }}" data-serial-tracked="{{ (int) $stockOption->serial_tracked }}" data-picking-location="{{ $stockOption->fullLocationLabel() ?? 'Sin ubicación registrada' }}" data-units-per-pallet="{{ max(0, (int) $stockOption->units_per_pallet) }}">
                                                        Lote: {{ $stockOption->lot ?: 'NO LOTE' }} · Ubicación: {{ $stockOption->fullLocationLabel() ?? 'Sin ubicación registrada' }} · Uds/pallet reales: {{ number_format((int) $stockOption->units_per_pallet, 0, ',', '.') }} · Stock: {{ number_format((int) $stockOption->full_pallets, 0, ',', '.') }} pallets · Picos: {{ $stockPeaks->isNotEmpty() ? $stockPeaks->implode(', ') : '0' }} · {{ number_format((int) $stockOption->quantity_units, 0, ',', '.') }} uds
                                                        @foreach (\App\Support\Stock\ShelfLife::labels($stockOption->shelf_life) as $label => $date) · {{ $label }} {{ $date }} @endforeach
                                                    </option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label data-allocation-serials hidden>
                                            <span>Números de serie (uno por línea)</span>
                                            <textarea class="auth-input" rows="3" name="lines[{{ $lineKey }}][allocations][{{ $templateIndex }}][serial_numbers]" disabled></textarea>
                                        </label>
                                        <x-logistic-codes :name="'lines['.$lineKey.'][allocations]['.$templateIndex.'][logistic_unit_codes]'" />
                                        <div class="warehouse-prep-picking-location" data-assignment-picking>
                                            <span>Recoger en</span>
                                            <strong data-picking-location-label>Pendiente de asignar ubicación</strong>
                                            <small data-picking-location-quantity>Cantidad pendiente</small>
                                        </div>
                                        <div class="warehouse-prep-input-grid">
                                            <label><span>Unidades finales</span><input type="number" min="0" step="1" value="0" class="auth-input" data-loaded-final-units></label>
                                            <label><span>Palets</span><input type="number" min="0" step="1" name="lines[{{ $lineKey }}][allocations][{{ $templateIndex }}][loaded_pallets]" value="0" class="auth-input" data-loaded-pallets></label>
                                            <label><span>{{ $dispatchLine->lineType() === \App\Support\WmsLineType::UNIT ? 'Unidades' : 'Pico uds manual' }}</span><input type="number" min="0" step="1" name="lines[{{ $lineKey }}][allocations][{{ $templateIndex }}][loaded_partial_units]" value="0" class="auth-input" data-loaded-partial-units></label>
                                            <div class="warehouse-prep-assignment-total"><span>Total asignación</span><strong><span data-assignment-total>0</span> uds</strong></div>
                                        </div>
                                        <div class="warehouse-prep-peaks" data-peak-groups>
                                            @foreach ($lineStockOptions as $stockOption)
                                                <div data-peak-group data-stock-id="{{ $stockOption->id }}" hidden>
                                                    <span>Picos existentes</span>
                                                    <div class="warehouse-prep-peak-chip-list">
                                                        @foreach (range(1, \App\Models\StockPallet::MAX_PEAK_COLUMNS) as $peakIndex)
                                                            @php $peakUnits = (int) ($stockOption->{'peak_'.$peakIndex} ?? 0); @endphp
                                                            @if ($peakUnits > 0)
                                                                <label class="warehouse-prep-peak-chip">
                                                                    <input type="checkbox" name="lines[{{ $lineKey }}][allocations][{{ $templateIndex }}][selected_peak_indices][]" value="{{ $peakIndex }}" data-peak-units="{{ $peakUnits }}">
                                                                    <span>{{ number_format($peakUnits, 0, ',', '.') }} uds</span>
                                                                </label>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </template>

                                <button type="button" class="button-secondary compact-button btn-compact warehouse-prep-add-assignment" data-add-assignment @disabled(! $canEditLoading)>+ Añadir otra partida</button>

                                <label class="warehouse-prep-notes">
                                    <span>Observación</span>
                                    <input type="text" maxlength="250" name="lines[{{ $lineKey }}][loading_notes]" value="{{ old('lines.'.$lineKey.'.loading_notes', $dispatchLine->loading_notes) }}" class="auth-input" placeholder="Opcional" @disabled(! $canEditLoading)>
                                </label>
                            @else
                                <div class="warehouse-request-inline-state">{{ $pendingUnits === 0 ? 'Línea completada en cargas anteriores.' : 'Genera la salida para registrar asignaciones de carga real.' }}</div>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        @if ($dispatch)
                @if ($canEditLoading)
                    @include('dispatches._vehicle-type')
                    @include('dispatches._deca-transport')
                    <div class="warehouse-request-save-row wms-load-confirmation">
                        <div class="warehouse-request-close-panel">
                            <div>
                                <strong>Cerrar pedido</strong>
                                <span>Carga: {{ $dispatch->hasConfirmedLoading() ? 'confirmada' : 'pendiente de confirmar' }}</span>
                            </div>
                        </div>

                        <div class="warehouse-request-save-actions">
                            <section class="warehouse-request-completion" data-completion-decision data-server-pending-units="{{ $pendingUnitsAfterCurrent }}">
                                <div>
                                    <strong>Cierre de esta carga</strong>
                                    <small data-completion-help>
                                        @if ($pendingUnitsAfterCurrent > 0)
                                            Quedará mercancía pendiente. Elige otro viaje o el cierre del pedido.
                                        @else
                                            Si cargas menos, elige qué hacer con el resto.
                                        @endif
                                    </small>
                                </div>
                                <label class="auth-field">
                                    <span>Resto del pedido</span>
                                    <select name="completion_mode" class="auth-input" data-completion-mode>
                                        <option value="">Selecciona una opción</option>
                                        <option value="leave_pending" @selected(old('completion_mode') === 'leave_pending')>Cerrar esta carga parcial y dejar el resto para otro viaje</option>
                                        <option value="close_remainder" @selected(old('completion_mode') === 'close_remainder')>Cerrar el pedido con lo cargado y cancelar el resto</option>
                                    </select>
                                </label>
                                <label class="auth-field" data-remainder-reason @if (old('completion_mode') !== 'close_remainder') hidden @endif>
                                    <span>Motivo para cancelar el resto</span>
                                    <textarea name="remainder_close_reason" class="auth-input" rows="2">{{ old('remainder_close_reason') }}</textarea>
                                </label>
                            </section>
                            <button type="submit" name="finalize_dispatch" value="0" class="button-secondary compact-button btn-compact">Guardar preparación</button>
                            <button
                                type="submit"
                                name="finalize_dispatch"
                                value="1"
                                class="button-primary compact-button btn-compact"
                                onclick="return confirm('Se guardará la carga, se marcará el pedido como enviado y se descontará el stock. ¿Continuar?')"
                            >
                                Confirmar envío
                            </button>
                        </div>
                    </div>
                @endif
            </form>
        @else
            <div class="warehouse-request-inline-state">Genera la salida para registrar la carga real.</div>
        @endif
    </section>

    <section class="surface-card compact-card warehouse-request-progress wms-load-progress" aria-label="Seguimiento del pedido">
        @foreach ($statusSteps as $status => $label)
            @php
                $stepIndex = array_search($status, $statusOrder, true);
                $isComplete = $currentStatusIndex !== false && $stepIndex <= $currentStatusIndex;
            @endphp
            <span @class(['is-complete' => $isComplete])>{{ $label }}</span>
        @endforeach
    </section>
    </div>
@endsection
