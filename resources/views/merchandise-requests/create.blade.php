@extends('layouts.dashboard')

@php
    $pageTitle = $pageTitle ?? 'NUEVO PEDIDO';
@endphp
@section('title', $pageTitle.' | MAXIMO WMS')
@section('topbar_title', $pageTitle)

@push('head')
    @vite('resources/css/order-presentation.css')
@endpush

@section('content')
    @php
        $breadcrumbs = [
            ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
            ['label' => 'PEDIDOS', 'href' => route('merchandise-requests.index')],
            ['label' => $pageTitle],
        ];
    @endphp

    <x-breadcrumbs :items="$breadcrumbs" />

    <div class="wms-list-page wms-request-create">
    <section class="surface-card ops-page-header page-header-compact compact-card merchandise-request-page-head">
        <div class="ops-page-headline">
            <h2 class="ops-page-title page-title-compact">{{ $pageTitle }}</h2>
            <span class="ops-page-meta">{{ $client?->name ?? 'Cliente no asignado' }}</span>
        </div>
    </section>

    @if ($canChooseClient)
        <section class="surface-card compact-card wms-flow-card wms-request-form-panel">
            <form method="GET" action="{{ route('merchandise-requests.create') }}" class="item-filter-form order-client-form">
                <label class="auth-field">
                    <span>Cliente del pedido</span>
                    <select name="client_id" class="auth-input" onchange="this.form.submit()">
                        <option value="">Selecciona un cliente</option>
                        @foreach ($clients as $availableClient)
                            <option value="{{ $availableClient->id }}" @selected((int) $selectedClientId === (int) $availableClient->id)>
                                {{ $availableClient->name }}
                            </option>
                        @endforeach
                    </select>
                </label>
            </form>
        </section>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            {{ $errors->first('lines') ?: 'Revisa las líneas del pedido antes de enviarlo.' }}
        </div>
    @endif

    @if ($contractualWindowWarning)
        <div class="alert alert-warning">
            {{ $contractualWindowWarning }}
        </div>
    @endif

    @if ($client === null)
        <article class="surface-card compact-card wms-empty-state">
            <h3>Selecciona un cliente</h3>
            <p>El pedido se registrara a nombre del cliente elegido.</p>
        </article>
    @elseif (! $hasActiveItems)
        <article class="surface-card compact-card wms-empty-state">
            <h3>Sin referencias activas</h3>
            <p>No hay artículos disponibles para crear pedidos.</p>
        </article>
    @else
        <form
            method="POST"
            action="{{ $formAction ?? route('merchandise-requests.store') }}"
            data-merchandise-request-form
            data-peak-preview-endpoint="{{ route('merchandise-requests.peaks.preview') }}"
            data-search-endpoint="{{ $searchEndpoint }}"
            data-client-id="{{ $client?->id }}"
            data-allow-required-units="{{ $allowRequiredUnits ? '1' : '0' }}"
        >
            @csrf
            @php($experienceForm = rescue(fn () => app(\App\Services\ClientExperience\ExperienceOrderTiming::class)->start(request(), $draft ?? null), report: false))
            @if ($experienceForm)
                <input type="hidden" name="{{ \App\Services\ClientExperience\ExperienceOrderTiming::FIELD }}" value="{{ $experienceForm }}">
            @endif
            @if (($formMethod ?? 'POST') !== 'POST')
                @method($formMethod)
            @endif
            @if ($canChooseClient)
                <input type="hidden" name="client_id" value="{{ $client->id }}">
            @elseif (($draft ?? null) !== null)
                <input type="hidden" name="client_id" value="{{ $client->id }}">
            @endif

            <section class="surface-card compact-card wms-flow-card merchandise-request-new-shell wms-request-form-panel">
                <input type="hidden" name="camion_propio" value="0">

                <div class="merchandise-request-header-strip">
                    <div>
                        <span>Cliente</span>
                        <strong>{{ $client?->name ?? 'Cliente no asignado' }}</strong>
                    </div>
                    @if (isset($draft) && $draft->requested_delivery_date)
                        <div>
                            <span>Entrega solicitada</span>
                            <strong>{{ $draft->requested_delivery_date->format('d/m/Y') }}</strong>
                        </div>
                    @endif
                </div>

                <section class="merchandise-request-entry-row" aria-label="Nueva línea de pedido">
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
                                <div class="ajax-autocomplete-status" data-autocomplete-status hidden></div>
                                <div class="ajax-autocomplete-list" data-autocomplete-list role="listbox"></div>
                            </div>
                        </div>
                    </label>

                    @include('merchandise-requests._stock-selector')

                    <label class="auth-field merchandise-request-entry-quantity">
                        <span data-request-picker-label>Cantidad</span>
                        <input type="number" min="1" step="1" value="1" class="auth-input" data-request-picker-quantity>
                    </label>

                    <button type="button" class="button-primary compact-button btn-compact merchandise-request-entry-add" data-request-add-selected>
                        Añadir línea
                    </button>

                    <p class="helper-text" data-request-search-feedback aria-live="polite">Busca una referencia.</p>
                </section>

                <div class="merchandise-request-hidden-inputs" data-request-hidden-inputs></div>
                <script type="application/json" data-request-selected-items>@json($selectedItems)</script>

                <label class="auth-field merchandise-request-notes-field">
                    <span>Comentarios del pedido</span>
                    <textarea name="notes" maxlength="2000" rows="3" class="auth-input" placeholder="Opcional">{{ old('notes', $draft->notes ?? '') }}</textarea>
                </label>

                @php($selectedServiceLevel = old('service_level', $draft?->service_level?->value ?? \App\Enums\MerchandiseRequestServiceLevel::STANDARD_24H->value))
                <section @class(['wms-action-card', 'order-service-level-card', 'has-error' => $errors->has('service_level')]) aria-labelledby="service-level-title">
                    <div class="order-service-level-card-header">
                        <strong id="service-level-title">¿Cuándo necesitas este pedido? <span aria-hidden="true">*</span></strong>
                    </div>
                    <fieldset class="order-service-level-options" aria-describedby="service-level-help">
                        <legend class="sr-only">Plazo de servicio del pedido</legend>
                        <label class="order-service-level-option">
                            <input type="radio" name="service_level" value="standard_24h" @checked($selectedServiceLevel === \App\Enums\MerchandiseRequestServiceLevel::STANDARD_24H->value)>
                            <span class="order-service-level-option-copy">
                                <strong>Cauce normal</strong>
                                <small>Entrega dentro de las 24 horas siguientes, según las condiciones vigentes.</small>
                            </span>
                        </label>
                        <label class="order-service-level-option order-service-level-option--urgent">
                            <input type="radio" name="service_level" value="same_day" @checked($selectedServiceLevel === \App\Enums\MerchandiseRequestServiceLevel::SAME_DAY->value)>
                            <span class="order-service-level-option-copy">
                                <strong>Para hoy</strong>
                                <small>Servicio urgente.</small>
                            </span>
                        </label>
                    </fieldset>
                    <p id="service-level-help" class="helper-text">Los plazos dependen de la ventana del servicio.</p>
                    @error('service_level')
                        <p class="order-service-level-error" role="alert">{{ $message }}</p>
                    @enderror
                </section>

                <section class="wms-action-card delivery-address-card">
                    <div class="delivery-address-card-header">
                        <strong>Dirección de entrega</strong>
                        <p>Si no se indica una dirección alternativa, se usará la dirección habitual del cliente.</p>
                    </div>
                    <input type="hidden" name="delivery_address_override" value="0">
                    <label class="delivery-address-toggle">
                        <input class="delivery-address-toggle-input" type="checkbox" name="delivery_address_override" value="1" @checked((bool) old('delivery_address_override', $draft->delivery_address_override ?? isset($recipientAddress)))>
                        <span>Usar dirección de entrega alternativa</span>
                    </label>
                    <label class="auth-field delivery-address-text-field">
                        <span>Dirección de entrega alternativa</span>
                        <textarea name="delivery_address_text" maxlength="2000" rows="3" class="auth-input" placeholder="Nombre, dirección, código postal, población y observaciones">{{ old('delivery_address_text', $draft->delivery_address_text ?? ($recipientAddress ?? '')) }}</textarea>
                    </label>
                </section>

                <div class="merchandise-request-lines-head">
                    <strong>Líneas</strong>
                    <div class="merchandise-request-totals-inline" aria-label="Resumen del pedido">
                        <span><strong data-request-summary-lines>0</strong> líneas</span>
                        <span><strong data-request-summary-pallets>0</strong> pallets</span>
                        <span><strong data-request-summary-peaks>0</strong> picos</span>
                        <span hidden><strong data-request-summary-units>0</strong> unidades</span>
                    </div>
                </div>

                <div @class(['merchandise-request-line-table-head', 'merchandise-request-line-table-head--required' => $allowRequiredUnits]) aria-hidden="true" data-request-line-head>
                    <span>Línea</span>
                    <span>Referencia</span>
                    <span>Pallets</span>
                    <span>Picos</span>
                    @if ($allowRequiredUnits)
                        <span>Necesidad</span>
                    @endif
                    <span>Rellenar camión</span>
                    <span>Ubicación destino</span>
                    <span></span>
                </div>

                <div class="merchandise-request-summary-empty merchandise-request-summary-empty--compact" data-request-summary-empty>
                    Sin líneas.
                </div>

                <div class="order-peak-breakdown" data-request-peak-preview aria-live="polite" hidden></div>
                <div class="merchandise-request-summary-list merchandise-request-line-list" data-request-summary-rows></div>

                <div class="item-filter-actions action-buttons page-actions-compact merchandise-request-submit merchandise-request-submit--inline">
                    <button type="submit" name="submit_action" value="draft" class="button-secondary compact-button btn-compact">
                        GUARDAR BORRADOR
                    </button>
                    <button type="submit" name="submit_action" value="submit" class="button-primary compact-button btn-compact" data-request-submit disabled>
                        ENVIAR PEDIDO
                    </button>
                    <a href="{{ route('merchandise-requests.index') }}" class="button-secondary compact-button btn-compact">Cancelar</a>
                </div>
            </section>
        </form>
    @endif

    <section class="surface-card compact-card client-pending-orders wms-pending-orders-panel">
        <div class="client-pending-orders-head">
            <strong>PEDIDOS PENDIENTES</strong>
            <span>{{ $pendingRequests->count() }}</span>
        </div>

        @if ($pendingRequests->isEmpty())
            <div class="client-pending-orders-empty">Sin pedidos pendientes.</div>
        @else
            <div class="client-pending-orders-table-wrap">
                <table class="data-table table-compact client-pending-orders-table" aria-label="Pedidos pendientes">
                    <thead>
                        <tr>
                            <th>Nº pedido</th>
                            <th>Fecha</th>
                            <th>Estado</th>
                            <th>Líneas / pallets</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pendingRequests as $pendingRequest)
                            <tr>
                                <td><strong>{{ $pendingRequest->referenceCode() }}</strong></td>
                                <td>{{ $pendingRequest->submittedAt()?->format('d/m/Y') }}</td>
                                <td>
                                    <span class="status-badge merchandise-request-status merchandise-request-status--{{ $pendingRequest->status }}">
                                        {{ $pendingRequest->statusLabel() }}
                                    </span>
                                </td>
                                <td>
                                    {{ $pendingRequest->lines->count() }} {{ $pendingRequest->lines->count() === 1 ? 'línea' : 'líneas' }} /
                                    {{ number_format($pendingRequest->requestedPalletsCount(), 0, ',', '.') }} pallets
                                </td>
                                <td class="table-actions-cell">
                                    @if ($canEditDrafts && $pendingRequest->isDraft())
                                        <a href="{{ route('merchandise-requests.draft.edit', $pendingRequest) }}" class="button-secondary compact-button btn-table">Editar borrador</a>
                                    @else
                                        <a href="{{ route('merchandise-requests.show', $pendingRequest) }}" class="button-secondary compact-button btn-table">Ver</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    </div>
@endsection
