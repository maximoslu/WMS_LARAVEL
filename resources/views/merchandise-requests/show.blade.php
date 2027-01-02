@extends('layouts.dashboard')

@section('title', 'Pedido '.$merchandiseRequest->referenceCode().' | MAXIMO WMS')
@section('topbar_title', 'PEDIDO')

@push('head')
    @vite('resources/css/order-presentation.css')
@endpush

@section('content')
    @php
        $breadcrumbs = [
            ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
            ['label' => 'PEDIDOS', 'href' => \App\Support\OperationalTable::returnUrl(request(), 'merchandise-requests.index')],
            ['label' => $merchandiseRequest->referenceCode()],
        ];
        $dispatch = $merchandiseRequest->openDispatch ?? $merchandiseRequest->dispatch;
        $canStartLoading = ! $isClient && $merchandiseRequest->openDispatch === null && in_array($merchandiseRequest->status, [
            \App\Models\MerchandiseRequest::STATUS_PENDING,
            \App\Models\MerchandiseRequest::STATUS_PREPARING,
            \App\Models\MerchandiseRequest::STATUS_PARTIALLY_FULFILLED,
        ], true);
        $canContinueLoading = ! $isClient && $dispatch !== null && in_array($dispatch->status, [
            \App\Models\GoodsDispatch::STATUS_DRAFT,
            \App\Models\GoodsDispatch::STATUS_PREPARING,
        ], true);
        $hasShipments = (int) $detail['sent']['units'] > 0;
        $canStartLoading = $canStartLoading && $detail['progress']['pending_units'] > 0;
        $canEditInternalLines = ! $isClient && $merchandiseRequest->canAcceptInternalLines()
            && (! $hasShipments || $detail['pending_units'] > 0);
        $editQuantities = $detail['lines']->keyBy(fn ($row) => $row['request_line']->id);
        $editLabel = $hasShipments ? 'Modificar cantidades pendientes' : 'Modificar pedido';
        $primaryLoadingLabel = $canStartLoading
            ? ($hasShipments ? 'Preparar siguiente viaje' : 'Empezar carga')
            : ($canContinueLoading ? 'Continuar carga' : 'Ver carga');
    @endphp

    <x-breadcrumbs :items="$breadcrumbs" />

    <div class="order-detail wms-detail-page wms-order-spacing order-detail-compact">
        @if (session('status'))
            <div class="order-alert order-alert--success" role="status">
                <span class="order-alert-icon" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg" width="18" height="18"><path d="M7.5 10.5l1.8 1.8 3.5-4.1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="10" r="7.2" stroke="currentColor" stroke-width="1.6"/></svg>
                </span>
                <div class="order-alert-copy"><p>{{ session('status') }}</p></div>
            </div>
        @endif

        @if (session('scheduleWarning'))
            <div class="order-alert order-alert--warning" role="alert">
                <span class="order-alert-icon" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg" width="18" height="18"><path d="M10 2.8l7.2 12.6H2.8L10 2.8z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M10 8.2v3.1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="10" cy="13.6" r="0.9" fill="currentColor"/></svg>
                </span>
                <div class="order-alert-copy">
                    <strong>Pedido fuera de horario operativo</strong>
                    <p>Lo tramitaremos con la mayor diligencia posible, pero no podemos garantizar su preparación o expedición para el siguiente día hábil.</p>
                </div>
            </div>
        @elseif (session('warning'))
            <div class="order-alert order-alert--warning" role="alert">
                <span class="order-alert-icon" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg" width="18" height="18"><path d="M10 2.8l7.2 12.6H2.8L10 2.8z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M10 8.2v3.1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="10" cy="13.6" r="0.9" fill="currentColor"/></svg>
                </span>
                <div class="order-alert-copy"><p>{{ session('warning') }}</p></div>
            </div>
        @endif

        @if ($errors->any())
            <div class="order-alert order-alert--error" role="alert">
                <div class="order-alert-copy"><p>{{ $errors->first() }}</p></div>
            </div>
        @endif

        @if (! $isClient && $detail['progress']['pending_units'] > 0 && (
            $dispatch?->hasPendingPlacementStock()
            || $merchandiseRequest->lines->contains(fn ($line) => (int) $line->stockPallet?->quantity_units > 0 && $line->stockPallet->isPendingPlacement())
            || $reservations->flatten(1)->contains(fn ($entry) => $entry->remaining_units > 0 && $entry->batch?->isPendingPlacement())
        ))
            <div class="order-alert" role="status">
                <div class="order-alert-copy"><p>{{ \App\Models\StockPallet::PENDING_PLACEMENT_NOTICE }}</p></div>
            </div>
        @endif

        <section class="surface-card compact-card order-header wms-detail-header">
            <div class="wms-detail-header-main">
                <div class="order-header-main">
                    <span class="order-type-chip">Pedido {{ $isClient ? 'cliente' : 'interno' }}</span>
                    <h2 class="order-code">{{ $merchandiseRequest->referenceCode() }}</h2>
                    <span class="status-badge merchandise-request-status merchandise-request-status--{{ $merchandiseRequest->status }}">
                        {{ $merchandiseRequest->statusLabel() }}
                    </span>
                </div>

                <div class="wms-detail-context">
                    @if ($dispatch)
                        <span>Salida asociada</span>
                        <strong>{{ $dispatch->dispatchNumber() }}</strong>
                        <em>{{ $dispatch->statusLabel() }}</em>
                    @else
                        <span>Salida asociada</span>
                        <strong>Sin salida</strong>
                        <em>{{ $isClient ? 'Pendiente de preparacion' : 'Pendiente de generar' }}</em>
                    @endif
                </div>
            </div>

            <dl class="order-meta wms-detail-meta">
                <div class="order-meta-item">
                    <dt>Cliente</dt>
                    <dd>{{ $merchandiseRequest->client?->name ?? 'Sin cliente' }}</dd>
                </div>
                <div class="order-meta-item">
                    <dt>Solicitante</dt>
                    <dd>{{ $merchandiseRequest->requestedBy?->name ?? 'Sin usuario' }}</dd>
                </div>
                <div class="order-meta-item">
                    <dt>Fecha</dt>
                    <dd>{{ $merchandiseRequest->submittedAt()?->format('d/m/Y H:i') ?? '—' }}</dd>
                </div>
                @if ($merchandiseRequest->requested_delivery_date)
                    <div class="order-meta-item">
                        <dt>Entrega solicitada</dt>
                        <dd>{{ $merchandiseRequest->requested_delivery_date->format('d/m/Y') }}</dd>
                    </div>
                @endif
                <div class="order-meta-item">
                    <dt>Servicio</dt>
                    <dd>{{ $merchandiseRequest->serviceLevelLabel() }}</dd>
                </div>
            </dl>

            <div class="wms-detail-actions order-header-actions">
                @unless ($isClient)
                    <div class="order-primary-action">
                        @if ($canStartLoading)
                            <form method="POST" action="{{ route('dispatches.requests.generate', $merchandiseRequest) }}">
                                @csrf
                                <input type="hidden" name="return_to_request" value="1">
                                <button type="submit" class="button-primary compact-button btn-compact">{{ $primaryLoadingLabel }}</button>
                            </form>
                        @elseif ($dispatch?->status === \App\Models\GoodsDispatch::STATUS_SENT
                            && ($detail['pending_units'] === 0 || $merchandiseRequest->completed_with_shortfall))
                            <form method="POST" action="{{ route('merchandise-requests.update-status', $merchandiseRequest) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ \App\Models\MerchandiseRequest::STATUS_COMPLETED }}">
                                <button type="submit" class="button-primary compact-button btn-compact" onclick="return confirm('¿Marcar este pedido como completado?')">
                                    Marcar como completado
                                </button>
                            </form>
                        @elseif ($dispatch)
                            <a href="{{ route('dispatches.requests.show', $merchandiseRequest) }}" class="button-primary compact-button btn-compact">{{ $primaryLoadingLabel }}</a>
                        @endif

                        @if ($dispatch && ($canStartLoading || $dispatch->status === \App\Models\GoodsDispatch::STATUS_SENT
                            && ($detail['pending_units'] === 0 || $merchandiseRequest->completed_with_shortfall)))
                            <a href="#order-shipments-title" class="button-secondary compact-button btn-compact">Ver expediciones</a>
                        @endif
                    </div>
                @endunless

                @if ($canCancel)
                    <div class="order-cancel-action">
                        <form method="POST" action="{{ route('merchandise-requests.cancel', $merchandiseRequest) }}" onsubmit="return confirm('¿Seguro que quieres cancelar este pedido? Esta acción no se puede deshacer.');">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="button-danger compact-button btn-compact">CANCELAR PEDIDO</button>
                        </form>
                    </div>
                @endif

                @if ($canEditDraft)
                    <div class="order-primary-action">
                        <a href="{{ route('merchandise-requests.draft.edit', $merchandiseRequest) }}" class="button-primary compact-button btn-compact">Modificar borrador</a>
                    </div>
                @endif

                @if ($canEditInternalLines)
                    <div class="order-primary-action">
                        <a href="#editar-lineas-pedido" class="button-secondary compact-button btn-compact">{{ $editLabel }}</a>
                    </div>
                @endif
                <a href="{{ \App\Support\OperationalTable::returnUrl(request(), 'merchandise-requests.index') }}" class="button-secondary compact-button btn-compact">Volver a pedidos</a>
            </div>
        </section>

        @include('merchandise-requests.operational-summary')
        @include('merchandise-requests.reservations')

        <section class="surface-card compact-card order-prep-card" data-order-preparation-section aria-labelledby="order-lines-title">
            <div class="order-prep-head">
                <h3 id="order-lines-title">Líneas del pedido</h3>
            </div>

            @include('merchandise-requests.peak-breakdown', [
                'peaks' => \App\Support\OrderPeakBreakdown::forOrder($merchandiseRequest, ! $isClient || $merchandiseRequest->client->show_storage_occupancy_to_client),
            ])
            @include('merchandise-requests.operational-lines')

            @if ($canAddInternalLine)
                <form
                    method="POST"
                    action="{{ route('merchandise-requests.lines.store', $merchandiseRequest) }}"
                    class="wms-add-order-line"
                    id="anadir-linea-pedido"
                    data-merchandise-request-form
                    data-peak-preview-endpoint="{{ route('merchandise-requests.lines.peaks.preview', $merchandiseRequest) }}"
                    data-search-endpoint="{{ $searchEndpoint }}"
                    data-client-id="{{ $merchandiseRequest->client_id }}"
                    data-allow-required-units="{{ $merchandiseRequest->client?->allow_order_line_required_units ? '1' : '0' }}"
                >
                    @csrf

                    <div class="wms-add-order-line-head">
                        <div>
                            <strong>Añadir línea al pedido</strong>
                            <p>No descuenta stock hasta la confirmación de carga.</p>
                        </div>
                        <div class="merchandise-request-totals-inline" aria-label="Resumen de nuevas líneas">
                            <span><strong data-request-summary-lines>0</strong> líneas</span>
                            <span><strong data-request-summary-pallets>0</strong> pallets</span>
                            <span><strong data-request-summary-peaks>0</strong> picos</span>
                            <span hidden><strong data-request-summary-units>0</strong> unidades</span>
                        </div>
                    </div>

                    <div class="order-peak-breakdown" data-request-peak-preview aria-live="polite" hidden></div>
                    <section class="merchandise-request-entry-row wms-add-order-line-entry" aria-label="Nueva línea de pedido">
                        <label class="auth-field merchandise-request-reference-field">
                            <span>Referencia / SKU</span>
                            <div
                                class="ajax-autocomplete"
                                data-ajax-autocomplete
                                data-endpoint="{{ $searchEndpoint }}"
                                data-min-chars="2"
                                data-empty-message="Escribe 2 caracteres."
                                data-no-results-message="Sin resultados"
                                data-searching-message="Buscando..."
                                data-error-message="Error al buscar"
                                data-request-item-picker
                            >
                                <div class="ajax-autocomplete-control">
                                    <input
                                        type="text"
                                        class="auth-input"
                                        placeholder="SKU, descripción o código de barras"
                                        autocomplete="off"
                                        data-autocomplete-input
                                    >
                                    <button type="button" class="ajax-autocomplete-clear" data-autocomplete-clear hidden>Limpiar</button>
                                </div>
                                <div class="ajax-autocomplete-panel" data-autocomplete-panel hidden>
                                    <div class="ajax-autocomplete-status" data-autocomplete-status>Escribe 2 caracteres.</div>
                                    <div class="ajax-autocomplete-list" data-autocomplete-list role="listbox"></div>
                                </div>
                            </div>
                        </label>

                        @include('merchandise-requests._stock-selector')

                        <label class="auth-field wms-quantity-field merchandise-request-entry-quantity">
                            <span data-request-picker-label>Cantidad</span>
                            <input type="number" min="1" step="1" value="1" class="auth-input" data-request-picker-quantity>
                        </label>

                        <button type="button" class="button-secondary compact-button btn-compact merchandise-request-entry-add" data-request-add-selected>
                            Añadir línea
                        </button>

                        <p class="helper-text" data-request-search-feedback aria-live="polite">Busca una referencia.</p>
                    </section>

                    <div class="merchandise-request-hidden-inputs" data-request-hidden-inputs></div>
                    <script type="application/json" data-request-selected-items>@json($selectedItems)</script>

                    <div @class(['merchandise-request-line-table-head', 'wms-add-order-line-table-head', 'merchandise-request-line-table-head--required' => $merchandiseRequest->client?->allow_order_line_required_units]) aria-hidden="true" data-request-line-head>
                        <span>Línea</span>
                        <span>Referencia</span>
                        <span>Pallets</span>
                        <span>Picos</span>
                        @if ($merchandiseRequest->client?->allow_order_line_required_units)
                            <span>Necesidad</span>
                        @endif
                        <span>Rellenar camión</span>
                        <span>Ubicación destino</span>
                        <span></span>
                    </div>

                    <div class="merchandise-request-summary-empty merchandise-request-summary-empty--compact" data-request-summary-empty>
                        Sin líneas nuevas.
                    </div>

                    <div class="merchandise-request-summary-list merchandise-request-line-list" data-request-summary-rows></div>

                    <div class="item-filter-actions action-buttons page-actions-compact wms-add-order-line-actions">
                        <button type="submit" class="button-primary compact-button btn-compact" data-request-submit disabled>
                            Añadir línea
                        </button>
                    </div>
                </form>
            @endif

            @if ($canEditInternalLines)
                <form method="POST" action="{{ route('merchandise-requests.lines.update', $merchandiseRequest) }}" class="surface-card compact-card wms-action-card" id="editar-lineas-pedido">
                    @csrf
                    @method('PATCH')
                    @if ($hasShipments)
                        <input type="hidden" name="pending_only" value="1">
                    @endif
                    <div class="wms-add-order-line-head">
                        <div>
                            <strong>{{ $editLabel }}</strong>
                            @if ($hasShipments)
                                <p>Ajusta la cantidad del próximo viaje. Los albaranes y las cantidades expedidas se conservan.</p>
                            @else
                                <p>Ajusta cantidades o elimina líneas no preparadas. No se descuenta stock.</p>
                            @endif
                        </div>
                    </div>

                    <div class="order-table-wrap">
                        <table class="order-table">
                            <thead>
                                <tr>
                                    <th>SKU</th>
                                    <th>Tipo</th>
                                    <th>{{ $hasShipments ? 'Cantidad pendiente' : 'Cantidad solicitada' }}</th>
                                    <th>Unidades</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($merchandiseRequest->lines as $line)
                                    @php
                                        $dispatchLineForEdit = $merchandiseRequest->openDispatch?->lines->firstWhere('source_request_line_id', $line->id);
                                        $lineHasActualLoad = $dispatchLineForEdit?->hasActualLoadedQuantity()
                                            || ($dispatchLineForEdit?->confirmed_at !== null && $dispatchLineForEdit->loadedUnitsTotal() > 0);
                                        $lineHasAuthorization = $line->logistics_authorization !== null;
                                        $lineProgress = $editQuantities->get($line->id);
                                        $editableQuantity = $hasShipments ? $lineProgress['pending_quantity'] : $line->requestedQuantity();
                                        $lineLocked = $lineHasActualLoad || $lineHasAuthorization || ($hasShipments && ! $editableQuantity);
                                    @endphp
                                    <tr>
                                        <td class="order-table-strong">{{ $line->item?->sku ?? 'Artículo eliminado' }}</td>
                                        <td>{{ $line->lineTypeLabel() }}{{ $line->isPeakLine() && $line->stock_peak_index ? ' '.$line->stock_peak_index : '' }}</td>
                                        <td>
                                            @if ($lineLocked)
                                                {{ $editableQuantity ?? number_format($lineProgress['pending_units'], 0, ',', '.').' uds' }}
                                            @else
                                                <input type="hidden" name="lines[{{ $line->id }}][line_id]" value="{{ $line->id }}">
                                                <input type="number" min="1" step="1" @if ($line->isPeakLine() && $line->stock_peak_index) max="{{ $editableQuantity }}" @endif name="lines[{{ $line->id }}][quantity]" value="{{ old("lines.{$line->id}.quantity", $editableQuantity) }}" class="auth-input">
                                            @endif
                                        </td>
                                        <td>{{ number_format($line->requestedUnitsTotal(), 0, ',', '.') }} uds</td>
                                        <td>
                                            @if ($lineHasActualLoad || $lineHasAuthorization)
                                                {{ $lineHasAuthorization ? 'Autorización logística registrada' : 'Carga real registrada' }}
                                            @elseif ($lineLocked)
                                                {{ $lineProgress['pending_units'] === 0 ? 'Línea expedida' : 'Revisar el saldo por unidades' }}
                                            @elseif (! $hasShipments)
                                                <label>
                                                    <input type="checkbox" name="lines[{{ $line->id }}][remove]" value="1">
                                                    Eliminar línea
                                                </label>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="item-filter-actions action-buttons page-actions-compact">
                        <button type="submit" class="button-primary compact-button btn-compact">Guardar cambios</button>
                    </div>
                </form>
            @endif

        </section>

        @include('merchandise-requests._logistics-preparation')
        <div class="order-detail-disclosures">
            @include('merchandise-requests.operational-history')

            @php($hasAlternativeAddress = $merchandiseRequest->delivery_address_override || $dispatch?->hasDeliveryAddressOverride())
            @if (filled($merchandiseRequest->notes) || $hasAlternativeAddress)
                <details class="surface-card compact-card order-detail-disclosure">
                    <summary>
                        <strong>Información complementaria</strong>
                        <small>{{ filled($merchandiseRequest->notes) ? 'Comentarios' : '' }}{{ filled($merchandiseRequest->notes) && $hasAlternativeAddress ? ' · ' : '' }}{{ $hasAlternativeAddress ? 'Dirección alternativa' : '' }}</small>
                    </summary>
                    <dl class="order-detail-disclosure-body order-detail-information">
                        @if (filled($merchandiseRequest->notes))
                            <dt>Comentarios del pedido</dt>
                            <dd>{{ $merchandiseRequest->notes }}</dd>
                        @endif
                        @if ($hasAlternativeAddress)
                            <dt>Dirección de entrega alternativa</dt>
                            <dd>{{ $dispatch?->effectiveDeliveryAddress() ?: $merchandiseRequest->delivery_address_text }}</dd>
                        @endif
                    </dl>
                </details>
            @endif
            @unless ($isClient || $merchandiseRequest->isDraft())
                <details class="surface-card compact-card order-detail-disclosure" @if ($errors->has('status')) open @endif>
                    <summary>
                        <strong>Más acciones</strong> <small>Cambiar estado del pedido</small>
                    </summary>

                    <div class="order-secondary-grid">
                        <form method="POST" action="{{ route('merchandise-requests.update-status', $merchandiseRequest) }}" class="wms-action-card">
                            @csrf
                            @method('PATCH')

                            <label class="auth-field">
                                <span>Nuevo estado</span>
                                <select name="status" class="auth-input">
                                    @foreach (\App\Models\MerchandiseRequest::statusOptions() as $status => $label)
                                        <option value="{{ $status }}" @selected($merchandiseRequest->status === $status)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <button type="submit" class="button-secondary compact-button btn-compact">Guardar estado</button>
                        </form>

                    </div>
                </details>
            @endunless
        </div>
    </div>
@endsection
