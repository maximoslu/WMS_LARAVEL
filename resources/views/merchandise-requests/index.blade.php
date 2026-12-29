@extends('layouts.dashboard')

@section('title', 'PEDIDOS | MAXIMO WMS')
@section('topbar_title', 'PEDIDOS')

@section('content')
    @php
        $breadcrumbs = [
            ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
            ['label' => 'Operaciones'],
            ['label' => 'PEDIDOS'],
        ];
        $visibleFilters = collect([
            ! $isClient && filled($filters['client_id']) ? 'Cliente seleccionado' : null,
            $filters['status'] !== 'all' ? 'Estado: '.(\App\Models\MerchandiseRequest::statusOptions()[$filters['status']] ?? $filters['status']) : null,
            filled($filters['search']) ? 'Busqueda: '.$filters['search'] : null,
            $filters['prepared'] ? 'Carga confirmada en salida abierta' : null,
            $filters['shipped_on'] ? 'Primera expedición: '.$filters['shipped_on'].' (Madrid)' : null,
        ])->filter();
        $totalPallets = $requests->getCollection()->sum(fn ($request) => $request->requestedPalletsCount());
        $totalPeaks = $requests->getCollection()->sum(fn ($request) => $request->requestedPeaksCount());
        $totalUnits = $progressByOrder->sum('requested_units');
    @endphp
    <x-breadcrumbs :items="$breadcrumbs" />

    <div class="wms-list-page merchandise-requests-list">
        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <span class="wms-list-kicker">Operaciones / Pedidos</span>
                <div class="wms-list-title-row">
                    <h2 class="ops-page-title page-title-compact">
                        {{ $isClient ? 'Pedidos' : 'Pedidos recibidos' }}
                    </h2>
                    <span class="wms-list-count">{{ number_format($requests->total(), 0, ',', '.') }} registros</span>
                </div>
                <p class="wms-list-subtitle">
                    {{ $isClient ? 'Seguimiento de solicitudes de mercancia y expediciones asociadas.' : 'Bandeja operativa de pedidos de cliente pendientes, en preparacion y expedidos.' }}
                </p>
            </div>

            <div class="wms-list-actions">
                <dl class="wms-list-metrics" aria-label="Resumen visible">
                    <div>
                        <dt>En pagina</dt>
                        <dd>{{ number_format($requests->count(), 0, ',', '.') }}</dd>
                    </div>
                    <div>
                        <dt>Pallets</dt>
                        <dd>{{ number_format($totalPallets, 0, ',', '.') }}</dd>
                    </div>
                    <div>
                        <dt>Picos</dt>
                        <dd>{{ number_format($totalPeaks, 0, ',', '.') }}</dd>
                    </div>
                </dl>

                @if (auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
                    <a href="{{ route('merchandise-requests.import.index') }}" class="button-secondary compact-button btn-compact">
                        Importar pedidos
                    </a>
                @endif
                @if ($canCreate)
                    <a href="{{ route('merchandise-requests.create') }}" class="button-primary compact-button btn-compact wms-list-primary-action">
                        Nuevo pedido
                    </a>
                @endif
            </div>
        </section>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        <section class="surface-card compact-card wms-filter-panel">
            <x-operational-table-controls table="operational-orders" :list="$operationalTable" :counts="$operationalCounts" :filters="$filters" />
            <form method="GET" action="{{ route('merchandise-requests.index') }}" class="wms-filter-grid">
                <input type="hidden" name="sort" value="{{ $operationalTable->sort }}">
                @if ($filters['prepared'])
                    <input type="hidden" name="prepared" value="1">
                @endif
                @if ($filters['shipped_on'])
                    <input type="hidden" name="shipped_on" value="{{ $filters['shipped_on'] }}">
                @endif
                @unless ($isClient)
                    <label class="auth-field">
                        <span>Cliente</span>
                        <select name="client_id" class="auth-input">
                            <option value="">Todos los clientes</option>
                            @foreach ($clients as $client)
                                <option value="{{ $client->id }}" @selected((string) $filters['client_id'] === (string) $client->id)>
                                    {{ $client->name }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                @endunless

                <label class="auth-field">
                    <span>Estado</span>
                    <select name="status" class="auth-input">
                        <option value="all" @selected($filters['status'] === 'all')>Todos</option>
                        @foreach ($operationalTable->statuses as $status => $label)
                            <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="auth-field wms-filter-search">
                    <span>{{ $isClient ? 'Pedido, referencia de entrega, SKU o descripción' : 'Pedido, SKU o descripción' }}</span>
                    <input
                        type="text"
                        name="search"
                        value="{{ $filters['search'] }}"
                        class="auth-input"
                        placeholder="Buscar pedido"
                    >
                </label>

                <div class="wms-filter-actions">
                    <button type="submit" class="button-primary compact-button btn-compact">Filtrar</button>
                    <a href="{{ route('merchandise-requests.index') }}" class="button-secondary compact-button btn-compact">Limpiar</a>
                </div>
            </form>

            <x-active-filters :filters="$visibleFilters" />
        </section>

        @if ($requests->isEmpty())
            <article class="surface-card compact-card wms-empty-state">
                <span class="wms-status-chip wms-status-chip--neutral">Sin pedidos</span>
                <div>
                    <h3>{{ $isClient ? 'Sin pedidos registrados.' : 'Sin pedidos con estos filtros.' }}</h3>
                    <p>{{ $isClient ? 'Cuando registres un pedido aparecera aqui con su estado operativo.' : 'Ajusta cliente, estado o busqueda para ampliar el resultado.' }}</p>
                </div>
                @if ($canCreate)
                    <a href="{{ route('merchandise-requests.create') }}" class="button-primary compact-button btn-compact">
                        Nuevo pedido
                    </a>
                @endif
            </article>
        @else
            <section class="surface-card compact-card wms-table-panel">
                <div class="wms-table-toolbar">
                    <div>
                        <strong>Listado operativo</strong>
                        <span>{{ number_format($requests->firstItem() ?? 0, 0, ',', '.') }}-{{ number_format($requests->lastItem() ?? 0, 0, ',', '.') }} de {{ number_format($requests->total(), 0, ',', '.') }}</span>
                    </div>
                    <div class="wms-table-totals" aria-label="Totales visibles">
                        <span>{{ number_format($totalUnits, 0, ',', '.') }} uds</span>
                    </div>
                </div>

                @if ($canSelectOrders)
                    <form id="order-csv-selection" class="order-selection-form" method="POST"
                          action="{{ route('merchandise-requests.selection.preview') }}"
                          data-order-selection="{{ auth()->id() }}:{{ $filters['client_id'] }}"
                          data-selection-limit="{{ \App\Support\MerchandiseRequestCsv::MAX_SELECTED }}">
                        @csrf
                        <input type="hidden" name="client_id" value="{{ $filters['client_id'] }}">
                        <span data-selection-count aria-live="polite" hidden></span>
                        <button class="button-secondary compact-button" type="submit">Revisar selección CSV</button>
                        <button class="button-secondary compact-button" type="button" data-selection-clear hidden>Limpiar selección</button>
                    </form>
                @endif

                <div class="wms-table-wrap ops-table-scroll" data-pin-first-column="true">
                    <table id="operational-orders" class="wms-data-table wms-request-table" aria-label="Listado de pedidos">
                        <thead>
                            <tr>
                                <th>Pedido</th>
                                @unless ($isClient)
                                    <th>Cliente</th>
                                    <th>Solicitante</th>
                                @endunless
                                <th>Fecha</th>
                                <th>Resumen</th>
                                <th class="wms-table-number">Pallets</th>
                                <th class="wms-table-number">Picos</th>
                                <th>Progreso</th>
                                <th>Salida</th>
                                <th @if ($operationalTable->sort === 'status') aria-sort="other" @endif>Estado</th>
                                <th class="wms-table-actions-cell">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $merchandiseRequest)
                                @php
                                    $progress = $progressByOrder[$merchandiseRequest->id];
                                    $latestDispatch = $merchandiseRequest->openDispatch ?? $merchandiseRequest->dispatch;
                                    $latestDispatch = $latestDispatch?->client_id === $merchandiseRequest->client_id ? $latestDispatch : null;
                                @endphp
                                <tr>
                                    <td>
                                        @if ($canSelectOrders)
                                            <input type="checkbox" class="order-selection-checkbox" name="order_ids[]"
                                                   form="order-csv-selection" value="{{ $merchandiseRequest->id }}"
                                                   aria-label="Seleccionar {{ $merchandiseRequest->referenceCode() }}">
                                        @endif
                                        <div class="wms-request-code">
                                            <strong>{{ $merchandiseRequest->referenceCode() }}</strong>
                                            @if ($isClient && filled($merchandiseRequest->delivery_reference))
                                                <span>{{ $merchandiseRequest->delivery_reference }}</span>
                                            @endif
                                            @if ($merchandiseRequest->service_level === \App\Enums\MerchandiseRequestServiceLevel::SAME_DAY)
                                                <span class="wms-order-urgent">Para hoy · Premium</span>
                                            @endif
                                            <span>{{ $merchandiseRequest->lines->count() }} líneas</span>
                                            @if ($merchandiseRequest->isDraft())
                                                <span class="wms-line-type-pill wms-line-type-pill--peak">Borrador</span>
                                            @endif
                                        </div>
                                    </td>
                                    @unless ($isClient)
                                        <td>{{ $merchandiseRequest->client?->name ?? 'Sin cliente' }}</td>
                                        <td>{{ $merchandiseRequest->requestedBy?->name ?? 'Sin usuario' }}</td>
                                    @endunless
                                    <td>{{ $merchandiseRequest->submittedAt()?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        <div class="wms-request-summary">
                                            <strong>{{ $merchandiseRequest->lines->take(2)->map(fn ($line) => $line->item?->sku ?? 'Articulo')->implode(', ') ?: 'Sin lineas' }}</strong>
                                            @if ($merchandiseRequest->lines->count() > 2)
                                                <span>+{{ $merchandiseRequest->lines->count() - 2 }} mas</span>
                                            @else
                                                <span>{{ $merchandiseRequest->lines->count() }} lineas</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="wms-table-number">{{ number_format($merchandiseRequest->requestedPalletsCount(), 0, ',', '.') }}</td>
                                    <td class="wms-table-number">{{ number_format($merchandiseRequest->requestedPeaksCount(), 0, ',', '.') }}</td>
                                    <td>
                                        <div class="wms-request-summary">
                                            <strong>{{ number_format($progress['requested_units'], 0, ',', '.') }} uds. solicitadas</strong>
                                            @unless ($merchandiseRequest->isDraft())
                                                <span>{{ number_format($progress['served_units'], 0, ',', '.') }} uds. expedidas · {{ number_format($progress['unserved_units'] ?: $progress['pending_units'], 0, ',', '.') }} {{ $progress['unserved_units'] > 0 ? 'sin servir' : 'pendientes' }}</span>
                                                @if ($progress['reserved_units'] > 0 || $progress['prepared_units'] !== null)
                                                    <span>{{ number_format($progress['reserved_units'], 0, ',', '.') }} reservadas · {{ $progress['prepared_units'] === null ? 'preparación sin registro' : number_format($progress['prepared_units'], 0, ',', '.').' preparadas' }}</span>
                                                @endif
                                            @endunless
                                        </div>
                                    </td>
                                    <td>
                                        @if ($latestDispatch)
                                            @unless ($isClient)
                                                <a href="{{ route('dispatches.show', $latestDispatch) }}" class="wms-line-type-pill wms-line-type-pill--pallet">
                                                    {{ $latestDispatch->dispatchNumber() }}
                                                </a>
                                            @else
                                                <span class="wms-line-type-pill wms-line-type-pill--pallet">{{ $latestDispatch->dispatchNumber() }}</span>
                                            @endunless
                                        @else
                                            <span class="wms-muted-value">Sin salida</span>
                                        @endif
                                        @if ($progress['sent_shipments'] > 0)
                                            <small>{{ $progress['delivered_shipments'] }} de {{ $progress['sent_shipments'] }} viajes entregados</small>
                                            @if ($isClient)
                                                <a class="portal-row-action" href="{{ route('merchandise-requests.show', $merchandiseRequest) }}#order-shipments-title" aria-label="Viajes y albaranes de {{ $merchandiseRequest->referenceCode() }}">Viajes y albaranes</a>
                                            @endif
                                        @endif
                                    </td>
                                    <td>
                                        <span class="wms-status-chip wms-status-chip--{{ $merchandiseRequest->status }} merchandise-request-status merchandise-request-status--{{ $merchandiseRequest->status }}">
                                            {{ $merchandiseRequest->statusLabel() }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="wms-row-actions">
                                            <a href="{{ route('merchandise-requests.show', $merchandiseRequest) }}" class="button-secondary compact-button btn-table">
                                                Ver
                                            </a>
                                            @if ($canEditDrafts && $merchandiseRequest->isDraft())
                                                <a href="{{ route('merchandise-requests.draft.edit', $merchandiseRequest) }}" class="button-secondary compact-button btn-table">
                                                    Editar borrador
                                                </a>
                                            @endif
                                            @unless ($isClient || $merchandiseRequest->isDraft())
                                                <a href="{{ route('dispatches.requests.show', $merchandiseRequest) }}" class="button-secondary compact-button btn-table">
                                                    {{ $progress['pending_units'] > 0 && $progress['sent_shipments'] > 0 ? 'Continuar pedido' : 'Gestionar' }}
                                                </a>
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($requests->hasPages())
            <div class="pagination-card surface-card compact-card">
                {{ $requests->links() }}
            </div>
        @endif
    </div>
@endsection
