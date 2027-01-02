@extends('layouts.dashboard')

@section('title', 'Detalle de salida | MAXIMO WMS')
@section('topbar_title', 'Detalle de salida')

@if ($dispatch->merchandise_request_id !== null)
    @push('head')
        @vite('resources/css/order-presentation.css')
    @endpush
@endif

@php
    $submittedLines = collect(old('lines', []));
    $existingLineInputs = $submittedLines
        ->filter(fn ($payload) => filled($payload['line_id'] ?? null))
        ->mapWithKeys(fn ($payload) => [(string) $payload['line_id'] => $payload]);
    $extraLineInputs = $submittedLines->filter(fn ($payload) => blank($payload['line_id'] ?? null));
    $requestedLines = $dispatch->merchandiseRequest?->lines ?? $dispatch->lines->reject(fn ($line) => $line->is_extra_line);
    $requestedPallets = $dispatch->palletsCount();
    $requestedPeaks = $dispatch->peaksCount();
    $loadedPallets = $dispatch->loadedPalletsCount();
    $loadedPeaks = $dispatch->loadedPeaksCount();
    $requestedUnits = $dispatch->requestedUnitsCount();
    $loadedUnits = $dispatch->loadedUnitsCount();
    $lineCount = $dispatch->lines->count();
    $unitDispatchGroups = $dispatch->lines->filter(fn ($line) => $line->lineType() === \App\Support\WmsLineType::UNIT && $line->box_package === null)
        ->groupBy(fn ($line) => $line->item_id.':'.(int) $line->is_extra_line);
    $onlyUnits = $unitDispatchGroups->sum->count() === $lineCount;
    $sourceLabel = $dispatch->type === \App\Models\GoodsDispatch::TYPE_REQUEST ? 'Salida desde pedido' : 'Salida manual';
    $canCorrectSentDispatch = auth()->user()?->isSuperAdmin() && $dispatch->status === \App\Models\GoodsDispatch::STATUS_SENT && $dispatch->deca_document_id === null;
    $deliveryNoteLabel = in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_SENT, \App\Models\GoodsDispatch::STATUS_COMPLETED], true)
        ? 'Albaran disponible'
        : 'Albaran pendiente';
@endphp

@section('content')
    @include('dispatches.process-checklist')
    @php
        $breadcrumbs = [
            ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
            ['label' => 'Salidas', 'href' => \App\Support\OperationalTable::returnUrl(request(), 'dispatches.index')],
            ['label' => $dispatch->dispatchNumber()],
        ];
    @endphp

    <x-breadcrumbs :items="$breadcrumbs" />

    <div @class(['wms-detail-page wms-dispatch-detail', 'wms-order-spacing' => $dispatch->merchandise_request_id !== null])>
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if (session('warning'))
        <div class="alert alert-error">{{ session('warning') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    @if ($dispatch->hasPendingPlacementStock())
        <p class="dispatch-inline-help" role="status">{{ \App\Models\StockPallet::PENDING_PLACEMENT_NOTICE }}</p>
    @endif

    @if ($dispatch->merchandiseRequest?->completed_with_shortfall)
        <div class="dispatch-inline-help">
            <strong>Pedido cerrado con mercancía sin cargar.</strong>
            Motivo: {{ $dispatch->merchandiseRequest->remainder_close_reason }}
        </div>
    @endif

    <section class="surface-card compact-card wms-detail-header wms-dispatch-detail-header">
        <div class="wms-detail-header-main">
            <div class="order-header-main wms-dispatch-title-block">
                <span class="order-type-chip">{{ $sourceLabel }}</span>
                <h2 class="order-code">{{ $dispatch->dispatchNumber() }}</h2>
                <span class="wms-status-chip wms-status-chip--{{ $dispatch->status }} dispatch-status dispatch-status--{{ $dispatch->status }}">{{ $dispatch->statusLabel() }}</span>
            </div>

            <div class="wms-detail-context wms-dispatch-context">
                <span>Documento</span>
                <strong>{{ $deliveryNoteLabel }}</strong>
                <em>{{ $dispatch->delivery_note_sent_at ? $dispatch->delivery_note_sent_at->format('d/m/Y H:i') : 'PDF al enviar' }}</em>
            </div>
        </div>

        <dl class="order-meta wms-detail-meta wms-dispatch-meta">
            <div class="order-meta-item">
                <dt>Cliente</dt>
                <dd>{{ $dispatch->client?->name ?? 'Sin cliente' }}</dd>
            </div>
            <div class="order-meta-item">
                <dt>Pedido</dt>
                <dd>{{ $dispatch->merchandiseRequest?->referenceCode() ?? 'Sin pedido' }}</dd>
            </div>
            <div class="order-meta-item">
                <dt>Carga</dt>
                <dd>{{ $dispatch->shipmentLabel() }}</dd>
            </div>
            <div class="order-meta-item">
                <dt>Creada</dt>
                <dd>{{ $dispatch->created_at?->format('d/m/Y H:i') ?? '-' }}</dd>
            </div>
            <div class="order-meta-item">
                <dt>Lineas</dt>
                <dd>{{ number_format($lineCount, 0, ',', '.') }}</dd>
            </div>
            @unless ($onlyUnits)
                <div class="order-meta-item">
                    <dt>Pallets</dt>
                    <dd>{{ number_format($requestedPallets, 0, ',', '.') }} / {{ number_format($loadedPallets, 0, ',', '.') }}</dd>
                </div>
                <div class="order-meta-item">
                    <dt>Picos</dt>
                    <dd>{{ number_format($requestedPeaks, 0, ',', '.') }} / {{ number_format($loadedPeaks, 0, ',', '.') }}</dd>
                </div>
            @endunless
            <div class="order-meta-item">
                <dt>Unidades</dt>
                <dd>{{ number_format($requestedUnits, 0, ',', '.') }} / {{ number_format($loadedUnits, 0, ',', '.') }}</dd>
            </div>
        </dl>

        <div class="wms-detail-actions wms-dispatch-actions">
            <a href="{{ \App\Support\OperationalTable::returnUrl(request(), 'dispatches.index') }}" class="button-secondary compact-button btn-compact">Volver</a>
            @if ($dispatch->merchandiseRequest)
                <a href="{{ route('dispatches.requests.show', $dispatch->merchandiseRequest) }}" class="button-secondary compact-button btn-compact">{{ $dispatch->merchandiseRequest->status === \App\Models\MerchandiseRequest::STATUS_PARTIALLY_FULFILLED ? 'Preparar siguiente viaje' : 'Ver pedido origen' }}</a>
            @endif
            @if (in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_SENT, \App\Models\GoodsDispatch::STATUS_COMPLETED], true))
                <a href="{{ route('dispatches.delivery-note', $dispatch) }}" class="button-primary compact-button btn-compact wms-button-with-icon" target="_blank" rel="noopener noreferrer">
                    <span class="wms-button-icon" aria-hidden="true"><x-module-icon name="printer" /></span>
                    Imprimir albaran
                </a>
            @endif
            @if ($dispatch->status === \App\Models\GoodsDispatch::STATUS_SENT && $pendingRequestUnits > 0 && ! $dispatch->merchandiseRequest?->completed_with_shortfall)
                <a href="#cierre-pedido" class="button-primary compact-button btn-compact">Resolver resto del pedido</a>
            @elseif ($dispatch->status === \App\Models\GoodsDispatch::STATUS_SENT)
                <form method="POST" action="{{ route('dispatches.update-status', $dispatch) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ \App\Models\GoodsDispatch::STATUS_COMPLETED }}">
                    <button type="submit" class="button-primary compact-button btn-compact" onclick="return confirm('¿Marcar esta salida como completada?')">
                        Marcar como completado
                    </button>
                </form>
            @endif
        </div>
    </section>

    @if (in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_DRAFT, \App\Models\GoodsDispatch::STATUS_PREPARING], true))
        <section class="surface-card compact-card wms-flow-card" aria-label="Siguiente paso de la salida">
            <div class="wms-section-head">
                <div>
                    @if ($dispatch->hasConfirmedLoading())
                        <strong>Siguiente paso: transporte y expedición</strong>
                        <p>La carga física consta confirmada. Revisa el vehículo, la documentación y, si quedan unidades, el tratamiento del parcial antes de expedir.</p>
                    @else
                        <strong>Siguiente paso: verificar la carga física</strong>
                        <p>Recoge las referencias de las ubicaciones previstas y verifica cantidades y matrículas. Una asignación no confirma la carga.</p>
                    @endif
                </div>
                @if ($dispatch->hasConfirmedLoading())
                    <a class="button-primary" href="#cierre-pedido">Revisar y expedir</a>
                @elseif ($dispatch->status === \App\Models\GoodsDispatch::STATUS_PREPARING)
                    <a class="button-primary" href="#preparacion-carga">Ver líneas y carga</a>
                @endif
            </div>
        </section>
    @endif
    <section class="surface-card compact-card wms-dispatch-operational-strip" aria-label="Resumen operativo de salida">
        <div>
            <span>Carga</span>
            <strong>{{ $dispatch->hasConfirmedLoading() ? 'Confirmada' : 'Pendiente' }}</strong>
            <small>{{ $dispatch->hasLoadingDifferences() ? 'Con diferencias registradas' : 'Sin diferencias registradas' }}</small>
        </div>
        <div>
            <span>Stock</span>
            <strong>{{ $dispatch->hasStockApplied() ? 'Descontado' : 'Pendiente' }}</strong>
            <small>{{ $dispatch->stock_applied_at ? $dispatch->stock_applied_at->format('d/m/Y H:i') : 'Se descuenta al enviar' }}</small>
        </div>
        <div>
            <span>Transporte</span>
            <strong>{{ \App\Support\TransportMode::label($dispatch->transport_mode, (bool) $dispatch->camion_propio) }}</strong>
            @if ($dispatch->client->requiresVehicleType())<span>{{ \App\Support\VehicleType::label($dispatch->vehicle_type) }}</span>@endif
            <small>{{ $sourceLabel }}</small>
            <small>Equivalencia anterior: Camión propio MAXIMO / Camión externo</small>
        </div>
        <div>
            <span>Entrega</span>
            <strong>{{ $dispatch->hasDeliveryAddressOverride() ? 'Dirección alternativa' : 'Dirección habitual del cliente' }}</strong>
            <small>{{ $dispatch->effectiveDeliveryAddress() ?: 'Sin dirección registrada' }}</small>
        </div>
    </section>

    @if (filled($dispatch->notes))
        <section class="surface-card compact-card wms-flow-card merchandise-request-comments">
            <div class="wms-section-head">
                <div>
                    <strong>Comentarios del pedido</strong>
                    <p>{{ $dispatch->notes }}</p>
                </div>
            </div>
        </section>
    @endif

    <section class="wms-detail-grid">
        <article class="surface-card compact-card wms-flow-card">
            <div class="wms-section-head">
                <div>
                    <strong>Resumen de expedición</strong>
                    <p class="merchandise-request-summary-copy">Lo importante está visible arriba para preparar, revisar y enviar sin perderte en tablas crudas.</p>
                </div>
            </div>

            <div class="wms-summary-kpis">
                <div class="wms-kpi-tile">
                    <span>Pallets solicitados</span>
                    <strong>{{ number_format($requestedPallets, 0, ',', '.') }}</strong>
                </div>
                <div class="wms-kpi-tile">
                    <span>Picos solicitados</span>
                    <strong>{{ number_format($requestedPeaks, 0, ',', '.') }}</strong>
                </div>
                <div class="wms-kpi-tile">
                    <span>Pallets cargados</span>
                    <strong>{{ number_format($loadedPallets, 0, ',', '.') }}</strong>
                </div>
                <div class="wms-kpi-tile">
                    <span>Picos cargados</span>
                    <strong>{{ number_format($loadedPeaks, 0, ',', '.') }}</strong>
                </div>
                <div class="wms-kpi-tile">
                    <span>Carga confirmada</span>
                    <strong>{{ $dispatch->hasConfirmedLoading() ? optional($dispatch->latestLoadingConfirmationAt())->format('d/m/Y H:i') : 'Pendiente' }}</strong>
                </div>
                <div class="wms-kpi-tile">
                    <span>Dirección</span>
                    <strong>{{ $dispatch->client?->formattedDeliveryAddress() ?: 'Pendiente en ficha de cliente' }}</strong>
                </div>
            </div>
        </article>

        <article class="surface-card compact-card wms-flow-card">
            <div class="wms-section-head">
                <div>
                    <strong>Estado y documentos</strong>
                    <p class="merchandise-request-summary-copy">Acciones principales bien agrupadas para el cierre operativo.</p>
                </div>
            </div>

            <div class="wms-action-grid">
                @if ($dispatch->status === \App\Models\GoodsDispatch::STATUS_SENT && $pendingRequestUnits > 0 && ! $dispatch->merchandiseRequest?->completed_with_shortfall)
                    <div class="wms-action-card wms-dispatch-remainder" id="cierre-pedido">
                        <strong>Resolver resto del pedido</strong>
                        <p>Quedan {{ number_format($pendingRequestUnits, 0, ',', '.') }} unidades sin cargar. La salida y su albarán conservarán las cantidades realmente enviadas.</p>

                        <form method="POST" action="{{ route('dispatches.update-status', $dispatch) }}" class="wms-dispatch-remainder-form">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ \App\Models\GoodsDispatch::STATUS_COMPLETED }}">
                            <input type="hidden" name="completion_mode" value="leave_pending">
                            <button type="submit" class="button-secondary compact-button btn-compact">Completar esta salida y dejar el resto pendiente</button>
                        </form>

                        <form method="POST" action="{{ route('dispatches.update-status', $dispatch) }}" class="wms-dispatch-remainder-form">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ \App\Models\GoodsDispatch::STATUS_COMPLETED }}">
                            <input type="hidden" name="completion_mode" value="close_remainder">
                            <label class="auth-field">
                                <span>Motivo para cancelar el resto del pedido</span>
                                <textarea name="remainder_close_reason" class="auth-input" rows="2" maxlength="2000" required placeholder="Por ejemplo: referencia solicitada por error">{{ old('remainder_close_reason') }}</textarea>
                            </label>
                            <button type="submit" class="button-primary compact-button btn-compact" onclick="return confirm('Se completará la salida y se cancelará el resto del pedido con el motivo indicado. ¿Continuar?')">Completar y cancelar el resto</button>
                        </form>
                    </div>
                @else
                    <form method="POST" action="{{ route('dispatches.update-status', $dispatch) }}" class="wms-action-card" id="cierre-pedido" data-dispatch-status-form>
                        @csrf
                        @method('PATCH')
                        <strong>Cambiar estado</strong>
                        @if ($dispatch->merchandise_request_id !== null)
                            <p>Confirma la carga real antes de enviar o completar. El envío guarda los datos de transporte de la carga.</p>
                        @else
                            <p>Solo podrás enviar o completar cuando la carga real quede confirmada. Al enviar se guardarán también los datos de transporte que aparecen en «Carga real».</p>
                        @endif

                        <label class="auth-field">
                            <span>Nuevo estado</span>
                            <select name="status" @class(['auth-input', 'order-compact-control' => $dispatch->merchandise_request_id !== null])>
                                @foreach (\App\Models\GoodsDispatch::statusOptions() as $status => $label)
                                    @if (! ($dispatch->merchandise_request_id && $status === \App\Models\GoodsDispatch::STATUS_DRAFT))
                                        <option value="{{ $status }}" @selected($dispatch->status === $status)>{{ $label }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </label>

                        @if ($dispatch->merchandise_request_id !== null && $dispatch->hasConfirmedLoading()
                            && $pendingRequestUnits > 0 && $dispatch->lines->contains(fn ($line) => $line->box_package !== null))
                            <label class="auth-field">
                                <span>Resto del pedido</span>
                                <select name="completion_mode" class="auth-input">
                                    <option value="">Selecciona una opción</option>
                                    <option value="leave_pending" @selected(old('completion_mode') === 'leave_pending')>Dejar el resto pendiente para otro viaje</option>
                                    <option value="close_remainder" @selected(old('completion_mode') === 'close_remainder')>Cerrar el pedido y cancelar el resto</option>
                                </select>
                            </label>
                            <label class="auth-field">
                                <span>Motivo si cancelas el resto</span>
                                <textarea name="remainder_close_reason" class="auth-input" rows="2" maxlength="2000">{{ old('remainder_close_reason') }}</textarea>
                            </label>
                        @endif

                        <button type="submit" class="button-primary compact-button btn-compact">Guardar estado</button>
                    </form>
                @endif

                <div class="wms-action-card">
                    <strong>Accesos rápidos</strong>
                    @if ($dispatch->decaDocument)
                        <a href="{{ route('deca.download', $dispatch->decaDocument) }}" class="button-secondary compact-button" target="_blank" rel="noopener noreferrer">Descargar DECA</a>
                    @endif

                    @if ($dispatch->merchandise_request_id === null)
                        <p>Todo lo necesario para revisar el origen y emitir documentación.</p>
                    @endif

                    @if ($dispatch->merchandiseRequest)
                        <a href="{{ route('dispatches.requests.show', $dispatch->merchandiseRequest) }}" class="button-secondary compact-button btn-compact">{{ $dispatch->merchandiseRequest->status === \App\Models\MerchandiseRequest::STATUS_PARTIALLY_FULFILLED ? 'Preparar siguiente viaje' : 'Ver pedido origen' }}</a>
                    @endif

                    @if (in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_SENT, \App\Models\GoodsDispatch::STATUS_COMPLETED], true))
                        <a href="{{ route('dispatches.delivery-note', $dispatch) }}" class="button-primary compact-button btn-compact wms-button-with-icon" target="_blank" rel="noopener noreferrer">
                            <span class="wms-button-icon" aria-hidden="true"><x-module-icon name="printer" /></span>
                            Imprimir albarán
                        </a>
                    @endif

                    @if ($dispatch->hasStockApplied())
                        <span class="status-chip status-chip--success">
                            Stock descontado el {{ $dispatch->stock_applied_at->format('d/m/Y H:i') }}
                        </span>
                    @else
                        <div class="dispatch-inline-help dispatch-stock-warning">
                            Stock pendiente de descontar al enviar.
                        </div>
                    @endif
                </div>

                @if ($dispatch->deca_document_id === null)
                <form method="POST" action="{{ route('dispatches.own-truck.update', $dispatch) }}" class="wms-action-card">
                    @csrf
                    @method('PUT')
                    <strong class="wms-action-card-title"><x-module-icon name="truck" /> Transporte</strong>
                    <p>Indica la modalidad y el vehículo en la preparación de la carga.</p>

                    <strong class="wms-action-card-title">Dirección de entrega</strong>
                    @if ($dispatch->canEditDeliveryAddress())
                        <p>Si no se indica una dirección alternativa, se usará la dirección habitual del cliente.</p>
                        <input type="hidden" name="delivery_address_override" value="0">
                        <label><input type="checkbox" name="delivery_address_override" value="1" @checked((bool) old('delivery_address_override', $dispatch->delivery_address_override))> Usar dirección de entrega alternativa</label>
                        <label class="auth-field">
                            <span>Dirección de entrega alternativa</span>
                            <textarea name="delivery_address_text" maxlength="2000" rows="3" class="auth-input">{{ old('delivery_address_text', $dispatch->delivery_address_text) }}</textarea>
                        </label>
                    @else
                        <p>{{ $dispatch->effectiveDeliveryAddress() }}</p>
                        <p>La dirección queda en solo lectura porque la salida ya está enviada o cerrada.</p>
                    @endif

                    <button type="submit" class="button-secondary compact-button btn-compact">{{ $dispatch->canEditDeliveryAddress() ? 'Actualizar transporte y dirección' : 'Actualizar transporte' }}</button>
                </form>
                @else
                    <div class="wms-action-card">
                        <strong>Transporte documentado</strong>
                        @if ($dispatch->merchandise_request_id !== null)
                            @include('dispatches._order-deca-summary')
                        @else
                            <p>El transporte y la carga quedan fijados en el DECA emitido.</p>
                            <p>{{ $dispatch->decaDocument->snapshot['destination'] }}</p>
                        @endif
                    </div>
                @endif
            </div>
        </article>
    </section>

    @if ($dispatch->status === \App\Models\GoodsDispatch::STATUS_SENT && ! $canCorrectSentDispatch)
        <section class="surface-card compact-card wms-flow-card">
            <div class="dispatch-inline-help">
                Esta salida ya esta enviada. Solo el superadmin puede corregir las cantidades del albaran y recalcular el stock.
            </div>
        </section>
    @endif

    <section class="surface-card compact-card wms-flow-card">
        <div class="wms-section-head">
            <div>
                <strong>{{ $dispatch->merchandiseRequest ? 'Líneas solicitadas' : 'Líneas base de la salida' }}</strong>
                <p class="merchandise-request-summary-copy">
                    {{ $dispatch->merchandiseRequest ? 'Estas líneas vienen del pedido original del cliente.' : 'Estas líneas sirven como referencia base para la expedición manual.' }}
                </p>
            </div>
            <span class="ops-page-meta">{{ $requestedLines->count() }} líneas</span>
        </div>

        <div class="wms-line-card-list">
            @foreach ($requestedLines as $requestedLine)
                @php
                    $dispatchLine = $dispatch->lines->first(fn ($line) => (int) $line->source_request_line_id === (int) ($requestedLine->id ?? 0))
                        ?? $dispatch->lines->first(fn ($line) => ! $line->is_extra_line && (int) $line->item_id === (int) ($requestedLine->item_id ?? 0)
                            && (string) $line->line_type === (string) ($requestedLine->line_type ?? 'pallet')
                            && (int) ($line->stock_peak_index ?? 0) === (int) ($requestedLine->stock_peak_index ?? 0));
                @endphp
                <article class="wms-line-card">
                    <div class="wms-line-card-head">
                        <div>
                            <strong>{{ $requestedLine->item?->sku ?? $requestedLine->sku ?? 'Articulo eliminado' }}</strong>
                            <p>{{ $requestedLine->item?->description ?? $requestedLine->description ?? 'Sin descripción' }}</p>
                        </div>
                        <span class="wms-line-type-pill wms-line-type-pill--{{ method_exists($requestedLine, 'lineType') ? $requestedLine->lineType() : 'pallet' }}">
                            {{ method_exists($requestedLine, 'lineTypeLabel') ? $requestedLine->lineTypeLabel() : 'Pallet completo' }}
                        </span>
                    </div>

                    <div class="wms-line-card-meta">
                        <span>Solicitado {{ method_exists($requestedLine, 'requestedQuantityLabel') ? $requestedLine->requestedQuantityLabel() : number_format($requestedLine->requested_pallets ?? 0, 0, ',', '.').' pallets' }}</span>
                        @if ($requestedLine->fill_truck ?? false)
                            <span class="wms-line-type-pill wms-line-type-pill--peak">PARA RELLENAR CAMION</span>
                        @endif
                        <span>{{ method_exists($requestedLine, 'unitsLabel') ? $requestedLine->unitsLabel() : number_format($requestedLine->units_per_pallet ?? 0, 0, ',', '.').' uds/pallet' }}</span>
                        <span>{{ str_contains((string) $requestedLine->notes, 'LOTE NO DETALLADO') ? 'LOTE PENDIENTE DE IDENTIFICAR' : ($requestedLine->lot ? 'Lote '.$requestedLine->lot : 'NO LOTE') }}</span>
                        @if (filled($requestedLine->notes))
                            <span>{{ $requestedLine->notes }}</span>
                        @endif
                        @php
                            $originLabels = $dispatchLine?->usesRecordedPickingOrigin()
                                ? $dispatchLine->pickingLocationSummaries(fullLocation: true)->pluck('location')->unique()->implode(' · ')
                                : ($dispatch->hasStockApplied() ? null : $requestedLine->stockPallet?->fullLocationLabel());
                        @endphp
                        @if ($originLabels !== null && $originLabels !== '')
                            <span>{{ $originLabels }}</span>
                        @endif
                        @if ($dispatchLine)
                            <span>Cargado {{ $dispatchLine->loadedQuantityLabel() }}</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    @if (! in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_COMPLETED, \App\Models\GoodsDispatch::STATUS_SENT], true) || $canCorrectSentDispatch)
    <section class="surface-card compact-card wms-flow-card">
        <div class="wms-section-head">
            <div>
                <strong>Carga real</strong>
                <p class="merchandise-request-summary-copy">{{ $canCorrectSentDispatch ? 'Correccion de albaran: ajusta la cantidad real que salio. El pedido original no se modifica.' : 'Aquí puedes ajustar cantidades, eliminar líneas extra, añadir sustituciones y registrar la carga por unidades, palés o picos.' }}</p>
            </div>
            <span class="ops-status">{{ $dispatch->hasConfirmedLoading() ? 'Confirmada' : 'Pendiente' }}</span>
        </div>

        <div class="dispatch-inline-help">
            @if ($dispatch->lines->contains('line_type', \App\Support\WmsLineType::UNIT))
                Solicitado: {{ number_format($requestedUnits, 0, ',', '.') }} unidades.
                Cargado: {{ number_format($loadedUnits, 0, ',', '.') }} unidades.
            @else
                Solicitado: {{ number_format($requestedPallets, 0, ',', '.') }} pallets y {{ number_format($requestedPeaks, 0, ',', '.') }} picos.
                Cargado: {{ number_format($loadedPallets, 0, ',', '.') }} pallets y {{ number_format($loadedPeaks, 0, ',', '.') }} picos.
            @endif
            {{ $dispatch->hasLoadingDifferences() ? 'Hay diferencias entre lo pedido y la carga real.' : 'No hay diferencias registradas por ahora.' }}
        </div>

        <form method="POST" action="{{ route('dispatches.confirm-loading', $dispatch) }}" class="dispatch-loading-form" id="preparacion-carga" data-dispatch-loading-editor data-client-id="{{ $dispatch->client_id }}" data-search-endpoint="{{ $searchEndpoint }}">
            @include('dispatches.stock-rotation')
            @csrf
            @method('PATCH')
            @include('dispatches._vehicle-type')
            @include('dispatches._deca-transport')

            <div class="wms-loading-editor-list" data-dispatch-loading-rows>
                @foreach ($dispatch->lines as $line)
                    @php
                        $serialUnitLine = $line->lineType() === \App\Support\WmsLineType::UNIT
                            && (($line->item?->catalog['shelf_life']['serial'] ?? null) === 'required'
                                || ($unitStockOptionsByItem[$line->item_id] ?? collect())->contains('serial_tracked', true));
                    @endphp
                    @if ($line->lineType() === \App\Support\WmsLineType::UNIT && $line->box_package === null && ! $serialUnitLine && ! $canCorrectSentDispatch)
                        @php
                            $units = $unitDispatchGroups[$line->item_id.':'.(int) $line->is_extra_line];
                        @endphp
                        @continue($line->id !== $units->first()->id)
                        @php
                            $unitRequested = $units->sum->requestedUnitsTotal();
                            $unitLoaded = $units->sum->loadedUnitsTotal();
                        @endphp
                        @include('dispatches.partials.unit-loading', [
                            'unitDispatchLine' => $line,
                            'unitSku' => $line->sku,
                            'unitDescription' => $line->description,
                            'unitServed' => 0,
                            'unitPending' => max(0, $unitRequested - $unitLoaded),
                            'unitConfirmed' => $units->every(fn ($unitLine) => $unitLine->confirmed_at !== null),
                            'unitEditable' => true,
                        ])
                        @continue
                    @endif
                    @php
                        $input = $existingLineInputs->get((string) $line->id, []);
                        $removeRequested = filter_var($input['remove'] ?? false, FILTER_VALIDATE_BOOL);
                    @endphp
                    @continue($line->is_extra_line && $removeRequested)

                    <article class="wms-loading-row" data-dispatch-loading-row>
                        <input type="hidden" name="lines[line_{{ $line->id }}][line_id]" value="{{ $line->id }}">
                        <input type="hidden" name="lines[line_{{ $line->id }}][item_id]" value="{{ $line->item_id }}">
                        <input type="hidden" name="lines[line_{{ $line->id }}][line_type]" value="{{ $line->lineType() }}">
                        @if ($line->lineType() !== \App\Support\WmsLineType::UNIT)
                            <input type="hidden" name="lines[line_{{ $line->id }}][stock_pallet_id]" value="{{ $line->stock_pallet_id }}">
                        @endif
                        <input type="hidden" name="lines[line_{{ $line->id }}][stock_peak_index]" value="{{ $line->stock_peak_index }}">
                        <input type="hidden" name="lines[line_{{ $line->id }}][remove]" value="0" data-dispatch-remove-flag>

                        <div class="wms-loading-row-head">
                            <div>
                                <strong>{{ $line->sku }}</strong>
                                <p>{{ $line->description }}</p>
                            </div>
                            <div class="wms-line-card-badges">
                                <span class="ops-status">{{ $line->lineOriginLabel() }}</span>
                                <span class="wms-line-type-pill wms-line-type-pill--{{ $line->lineType() }}">{{ $line->lineTypeLabel() }}</span>
                                @if ($line->fill_truck)
                                    <span class="wms-line-type-pill wms-line-type-pill--peak">PARA RELLENAR CAMION</span>
                                @endif
                            </div>
                        </div>

                        <div class="wms-line-card-meta">
                            <span>Solicitado {{ $line->requestedQuantityLabel() }}</span>
                            @if ($line->fill_truck)
                                <span class="wms-line-type-pill wms-line-type-pill--peak">PARA RELLENAR CAMION</span>
                            @endif
                            @if ($line->requiredUnitsLabel())
                                <span>{{ $line->requiredUnitsLabel() }}</span>
                            @endif
                            <span>{{ $line->unitsLabel() }}</span>
                            <span>{{ str_contains((string) $line->notes, 'LOTE NO DETALLADO') ? 'LOTE PENDIENTE DE IDENTIFICAR' : ($line->lot ? 'Lote '.$line->lot : 'NO LOTE') }}</span>
                            @if (filled($line->notes))
                                <span>{{ $line->notes }}</span>
                            @endif
                        </div>

                        @include('dispatches.partials.picking-locations', ['line' => $line])
                        <x-logistic-codes :name="'lines[line_'.$line->id.'][logistic_unit_codes]'"
                            :codes="preg_split('/\s+/', trim((string) old('lines.line_'.$line->id.'.logistic_unit_codes', $line->allocations->flatMap(fn ($allocation) => $allocation->logistic_unit_codes ?? [])->implode(' '))), flags: PREG_SPLIT_NO_EMPTY)" />

                        <div class="wms-loading-row-fields">
                            @if ($line->lineType() === \App\Support\WmsLineType::UNIT)
                                <label class="auth-field">
                                    <span>Partida de recogida</span>
                                    <select name="lines[line_{{ $line->id }}][stock_pallet_id]" class="auth-input">
                                        <option value="">{{ $line->box_package === null && $dispatch->client->allowsUnitStockDeficit() ? 'Sin partida física · registrar déficit' : 'Selecciona lote y ubicación' }}</option>
                                        @foreach ($unitStockOptionsByItem[$line->item_id] ?? [] as $batch)
                                            @continue($batch->quantity_units <= 0 || ($line->lot && $line->lot !== \App\Support\Stock\LotNormalizer::NO_LOT && $line->lot !== $batch->lot))
                                            <option value="{{ $batch->id }}" @selected((int) ($input['stock_pallet_id'] ?? $line->stock_pallet_id) === $batch->id)>{{ $batch->lot }} · {{ $batch->fullLocationLabel() ?? 'Sin ubicación' }} · {{ number_format($batch->quantity_units, 0, ',', '.') }} uds</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            @if ($line->box_package !== null)
                                <label class="auth-field">
                                    <span>Cajas cargadas</span>
                                    <input type="number" min="0" step="1" class="auth-input"
                                        max="{{ intdiv($line->requestedUnitsTotal(), $line->box_package['units_per_box']) }}"
                                        name="lines[line_{{ $line->id }}][loaded_boxes]"
                                        value="{{ old('lines.line_'.$line->id.'.loaded_boxes', intdiv($line->loadedUnitsTotal(), $line->box_package['units_per_box'])) }}" required>
                                </label>
                            @else
                            <label class="auth-field">
                                <span>{{ match ($line->lineType()) {
                                    \App\Support\WmsLineType::UNIT => 'Unidades cargadas',
                                    \App\Support\WmsLineType::PEAK => 'Picos cargados',
                                    default => 'Pallets cargados',
                                } }}</span>
                                <input
                                    type="number"
                                    min="0"
                                    step="1"
                                    max="{{ $line->isPeakLine() ? 1 : '' }}"
                                    name="lines[line_{{ $line->id }}][loaded_quantity]"
                                    value="{{ old('lines.line_'.$line->id.'.loaded_quantity', $input['loaded_quantity'] ?? $line->loadedQuantity()) }}"
                                    class="auth-input merchandise-request-summary-input"
                                    required
                                >
                            </label>
                            @endif

                            @if ($line->stockPallet?->serial_tracked || $serialUnitLine)
                                <label class="auth-field">
                                    <span>Números de serie (uno por línea)</span>
                                    <textarea class="auth-input" rows="3" name="lines[line_{{ $line->id }}][serial_numbers]">{{ old('lines.line_'.$line->id.'.serial_numbers', $line->allocations->flatMap(fn ($allocation) => $allocation->serial_numbers ?? [])->implode("\n")) }}</textarea>
                                </label>
                            @endif

                            <label class="auth-field">
                                <span>Observaciones de carga</span>
                                <textarea
                                    name="lines[line_{{ $line->id }}][loading_notes]"
                                    class="auth-input"
                                    rows="2"
                                    placeholder="Opcional. Recomendado si la carga difiere."
                                >{{ old('lines.line_'.$line->id.'.loading_notes', $input['loading_notes'] ?? $line->loading_notes) }}</textarea>
                            </label>

                            <div class="wms-loading-row-action">
                                @if (! $line->hasActualLoadedQuantity() || $canCorrectSentDispatch)
                                    <button type="button" class="button-secondary compact-button btn-compact" data-dispatch-loading-remove>
                                        Eliminar línea de esta carga
                                    </button>
                                @else
                                    <p>Esta línea ya tiene carga real registrada y no se puede eliminar.</p>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach

                @foreach ($extraLineInputs as $rowKey => $payload)
                    <article class="wms-loading-row wms-loading-row--extra" data-dispatch-loading-row>
                        <input type="hidden" name="lines[{{ $rowKey }}][remove]" value="0" data-dispatch-remove-flag>
                        <input type="hidden" name="lines[{{ $rowKey }}][line_type]" value="{{ $payload['line_type'] ?? 'pallet' }}" data-dispatch-extra-line-type>
                        <input type="hidden" name="lines[{{ $rowKey }}][stock_pallet_id]" value="{{ $payload['stock_pallet_id'] ?? '' }}" data-dispatch-extra-stock-pallet-id>
                        <input type="hidden" name="lines[{{ $rowKey }}][stock_peak_index]" value="{{ $payload['stock_peak_index'] ?? '' }}" data-dispatch-extra-peak-index>

                        <div class="wms-loading-row-head">
                            <div>
                                <strong>Línea extra</strong>
                                <p>Añade sustituciones, mercancía adicional o un pico no previsto inicialmente.</p>
                            </div>
                            <div class="wms-line-card-badges">
                                <span class="ops-status">Extra</span>
                                <span class="wms-line-type-pill" data-dispatch-extra-type-label>{{ \App\Support\WmsLineType::label($payload['line_type'] ?? null) }}</span>
                            </div>
                        </div>

                        <div
                            class="ajax-autocomplete"
                            data-ajax-autocomplete
                            data-endpoint="{{ $searchEndpoint }}"
                            data-min-chars="2"
                            data-empty-message="Escribe al menos 2 caracteres para buscar referencias."
                            data-no-results-message="Sin resultados"
                            data-searching-message="Buscando..."
                            data-error-message="Error al buscar"
                            data-dispatch-extra-picker
                        >
                            <div class="ajax-autocomplete-control">
                                <input type="hidden" name="lines[{{ $rowKey }}][item_id]" value="{{ $payload['item_id'] ?? '' }}" data-dispatch-extra-item-id>
                                <input
                                    id="dispatch-extra-item-{{ $rowKey }}"
                                    type="text"
                                    name="lines[{{ $rowKey }}][item_search]"
                                    value="{{ $payload['item_search'] ?? '' }}"
                                    class="auth-input"
                                    autocomplete="off"
                                    placeholder="Buscar por SKU, descripción o lote"
                                    data-autocomplete-input
                                >
                                <button type="button" class="ajax-autocomplete-clear" data-autocomplete-clear {{ blank($payload['item_id'] ?? null) ? 'hidden' : '' }}>Limpiar</button>
                            </div>
                            <div class="ajax-autocomplete-panel" data-autocomplete-panel hidden>
                                <div class="ajax-autocomplete-status" data-autocomplete-status>Escribe al menos 2 caracteres...</div>
                                <div class="ajax-autocomplete-list" data-autocomplete-list role="listbox"></div>
                            </div>
                        </div>

                        <article class="wms-variant-preview" data-dispatch-extra-preview>
                            <strong>Selecciona una referencia</strong>
                            <p>Verás si estás añadiendo un pallet completo o un pico concreto.</p>
                        </article>

                        <div class="wms-loading-row-fields">
                            <label class="auth-field">
                                <span data-dispatch-extra-quantity-label>{{ ($payload['line_type'] ?? 'pallet') === 'peak' ? 'Picos cargados' : 'Pallets cargados' }}</span>
                                <input
                                    type="number"
                                    min="0"
                                    step="1"
                                    name="lines[{{ $rowKey }}][loaded_quantity]"
                                    value="{{ $payload['loaded_quantity'] ?? 0 }}"
                                    class="auth-input merchandise-request-summary-input"
                                    required
                                >
                            </label>

                            <label class="auth-field" data-dispatch-extra-serials @if (blank($payload['serial_numbers'] ?? null)) hidden @endif>
                                <span>Números de serie (uno por línea)</span>
                                <textarea class="auth-input" rows="3" name="lines[{{ $rowKey }}][serial_numbers]">{{ $payload['serial_numbers'] ?? '' }}</textarea>
                            </label>
                            <x-logistic-codes :name="'lines['.$rowKey.'][logistic_unit_codes]'"
                                :codes="preg_split('/\s+/', trim((string) ($payload['logistic_unit_codes'] ?? '')), flags: PREG_SPLIT_NO_EMPTY)" />

                            <label class="auth-field">
                                <span>Observaciones de carga</span>
                                <textarea
                                    name="lines[{{ $rowKey }}][loading_notes]"
                                    class="auth-input"
                                    rows="2"
                                    placeholder="Ejemplo: pico, sustitución o referencia adicional."
                                >{{ $payload['loading_notes'] ?? '' }}</textarea>
                            </label>

                            <div class="wms-loading-row-action">
                                <button type="button" class="button-secondary compact-button btn-compact" data-dispatch-loading-remove>
                                    Eliminar línea extra
                                </button>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="dispatch-loading-toolbar">
                <button type="button" class="button-secondary compact-button btn-compact" data-dispatch-loading-add>
                    Añadir referencia a la carga
                </button>
                <span class="users-table-email">Úsalo para sustituciones, picos añadidos o referencias extra realmente cargadas.</span>
            </div>

            <template data-dispatch-loading-row-template>
                <article class="wms-loading-row wms-loading-row--extra" data-dispatch-loading-row>
                    <input type="hidden" name="lines[__KEY__][remove]" value="0" data-dispatch-remove-flag>
                    <input type="hidden" name="lines[__KEY__][line_type]" value="pallet" data-dispatch-extra-line-type>
                    <input type="hidden" name="lines[__KEY__][stock_pallet_id]" value="" data-dispatch-extra-stock-pallet-id>
                    <input type="hidden" name="lines[__KEY__][stock_peak_index]" value="" data-dispatch-extra-peak-index>

                    <div class="wms-loading-row-head">
                        <div>
                            <strong>Línea extra</strong>
                            <p>Añade sustituciones, mercancía adicional o un pico no previsto inicialmente.</p>
                        </div>
                        <div class="wms-line-card-badges">
                            <span class="ops-status">Extra</span>
                            <span class="wms-line-type-pill" data-dispatch-extra-type-label>Pallet completo</span>
                        </div>
                    </div>

                    <div
                        class="ajax-autocomplete"
                        data-ajax-autocomplete
                        data-endpoint="{{ $searchEndpoint }}"
                        data-min-chars="2"
                        data-empty-message="Escribe al menos 2 caracteres para buscar referencias."
                        data-no-results-message="Sin resultados"
                        data-searching-message="Buscando..."
                        data-error-message="Error al buscar"
                        data-dispatch-extra-picker
                    >
                        <div class="ajax-autocomplete-control">
                            <input type="hidden" name="lines[__KEY__][item_id]" value="" data-dispatch-extra-item-id>
                            <input
                                id="dispatch-extra-item-__KEY__"
                                type="text"
                                name="lines[__KEY__][item_search]"
                                class="auth-input"
                                autocomplete="off"
                                placeholder="Buscar por SKU, descripción o lote"
                                data-autocomplete-input
                            >
                            <button type="button" class="ajax-autocomplete-clear" data-autocomplete-clear hidden>Limpiar</button>
                        </div>
                        <div class="ajax-autocomplete-panel" data-autocomplete-panel hidden>
                            <div class="ajax-autocomplete-status" data-autocomplete-status>Escribe al menos 2 caracteres...</div>
                            <div class="ajax-autocomplete-list" data-autocomplete-list role="listbox"></div>
                        </div>
                    </div>

                    <article class="wms-variant-preview" data-dispatch-extra-preview>
                        <strong>Selecciona una referencia</strong>
                        <p>Verás si estás añadiendo un pallet completo o un pico concreto.</p>
                    </article>

                    <div class="wms-loading-row-fields">
                        <label class="auth-field">
                            <span data-dispatch-extra-quantity-label>Pallets cargados</span>
                            <input
                                type="number"
                                min="0"
                                step="1"
                                name="lines[__KEY__][loaded_quantity]"
                                value="0"
                                class="auth-input merchandise-request-summary-input"
                                required
                            >
                        </label>

                        <label class="auth-field" data-dispatch-extra-serials hidden>
                            <span>Números de serie (uno por línea)</span>
                            <textarea class="auth-input" rows="3" name="lines[__KEY__][serial_numbers]" disabled></textarea>
                        </label>
                        <x-logistic-codes name="lines[__KEY__][logistic_unit_codes]" />

                        <label class="auth-field">
                            <span>Observaciones de carga</span>
                            <textarea
                                name="lines[__KEY__][loading_notes]"
                                class="auth-input"
                                rows="2"
                                placeholder="Ejemplo: pico, sustitución o referencia adicional."
                            ></textarea>
                        </label>

                        <div class="wms-loading-row-action">
                            <button type="button" class="button-secondary compact-button btn-compact" data-dispatch-loading-remove>
                                Eliminar línea extra
                            </button>
                        </div>
                    </div>
                </article>
            </template>

            <div class="item-filter-actions action-buttons page-actions-compact">
                <button type="submit" class="button-primary compact-button btn-compact">Confirmar carga real</button>
            </div>
    </form>
    </section>
    @endif

    <section class="surface-card compact-card wms-flow-card">
        <div class="wms-section-head">
            <div>
                <strong>Carga real registrada</strong>
                <p class="merchandise-request-summary-copy">Vista limpia de lo que realmente salió, incluyendo extras y observaciones.</p>
            </div>
            <span class="ops-page-meta">{{ $dispatch->lines->count() }} líneas</span>
        </div>

        <div class="wms-line-card-list">
            @foreach ($dispatch->lines as $line)
                <article class="wms-line-card">
                    <div class="wms-line-card-head">
                        <div>
                            <strong>{{ $line->sku }}</strong>
                            <p>{{ $line->description }}</p>
                        </div>
                        <div class="wms-line-card-badges">
                            <span class="ops-status">{{ $line->lineOriginLabel() }}</span>
                            <span class="wms-line-type-pill wms-line-type-pill--{{ $line->lineType() }}">{{ $line->lineTypeLabel() }}</span>
                            @if ($line->fill_truck)
                                <span class="wms-line-type-pill wms-line-type-pill--peak">PARA RELLENAR CAMION</span>
                            @endif
                        </div>
                    </div>

                    <div class="wms-line-card-meta">
                        <span>Solicitado {{ $line->requestedQuantityLabel() }}</span>
                        @if ($line->fill_truck)
                            <span class="wms-line-type-pill wms-line-type-pill--peak">PARA RELLENAR CAMION</span>
                        @endif
                        @if ($line->requiredUnitsLabel())
                            <span>{{ $line->requiredUnitsLabel() }}</span>
                            <span>{{ $line->requiredUnitsCoverageLabel() }}</span>
                        @endif
                        <span>Cargado {{ $line->loadedQuantityLabel() }}</span>
                        <span>{{ $line->unitsLabel() }}</span>
                        @if (! $line->automatic_unit_allocation)
                            <span>{{ $line->lot ? 'Lote '.$line->lot : 'NO LOTE' }}</span>
                        @endif
                        <span>{{ $line->loading_notes ?: 'Sin observaciones' }}</span>
                    </div>

                    @include('dispatches.partials.picking-locations', ['line' => $line])
                </article>
            @endforeach
        </div>
    </section>
    </div>
@endsection
