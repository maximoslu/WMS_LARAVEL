@extends('layouts.dashboard')

@section('title', 'Ubicaciones | MAXIMO WMS')
@section('topbar_title', 'Ubicaciones')

@section('content')
    @php
        $selectedWarehouse = $warehouses->firstWhere('id', $filters['warehouse_id']);
        $designer = $selectedWarehouse?->active
            ? route('warehouse-designer.show', $selectedWarehouse)
            : route('warehouse-designer.index');
        $secondaryActive = count(array_filter(
            [$filters['aisle'], $filters['rack'], $filters['zone'], $filters['occupancy'], $filters['status'] !== 'active' ? $filters['status'] : ''],
            fn ($value) => $value !== ''
        ));
        $number = static fn (int $value): string => number_format($value, 0, ',', '.');
        $warehouseIdentity = static fn ($warehouse): string => mb_strtoupper(trim($warehouse->name)) . '|'
            . \App\Support\Warehouses\WarehouseCode::normalize($warehouse->code);
        $repeatedLabels = $warehouses->countBy($warehouseIdentity);
        $catalogContext = array_filter($filters, fn ($value) => $value !== '' && $value !== 0);
        if ($locations->currentPage() > 1) {
            $catalogContext['page'] = $locations->currentPage();
        }
    @endphp
    <x-breadcrumbs :items="[
        ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
        ['label' => 'Ubicaciones'],
    ]" />

    <div class="wms-list-page wms-stock-admin-page wms-stock-locations-page location-catalog">
        <section class="surface-card compact-card ops-page-header page-header-compact location-page-header">
            <h2 class="ops-page-title page-title-compact">Ubicaciones</h2>
            <a href="{{ $designer }}" class="button-primary compact-button btn-compact">Abrir Diseñador de nave</a>
        </section>

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-error">{{ $errors->first() }}</div>
        @endif
        <p data-location-notice role="status" tabindex="-1" hidden></p>

        <section class="surface-card compact-card location-filter-card">
            <form method="GET" action="{{ route('locations.index') }}" class="location-filters">
                <div class="location-filter-main">
                    <label class="auth-field">
                        <span>Nave</span>
                        <select name="warehouse_id" class="auth-input">
                            <option value="">Todas las naves</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected($filters['warehouse_id'] === $warehouse->id)>
                                    {{ $warehouse->name }} ({{ $warehouse->code }}){{ $warehouse->client ? ' · ' . $warehouse->client->name : '' }}
                                    @unless ($warehouse->active) · Histórica @endunless
                                    @if ($repeatedLabels[$warehouseIdentity($warehouse)] > 1) · ID {{ $warehouse->id }} @endif
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label class="auth-field">
                        <span>Código o nombre</span>
                        <input type="search" name="search" value="{{ $filters['search'] }}" class="auth-input" maxlength="100">
                    </label>
                    <div class="location-filter-actions">
                        <button type="submit" class="button-primary compact-button btn-compact">Filtrar</button>
                        <a href="{{ route('locations.index') }}" class="button-secondary compact-button btn-compact">Limpiar</a>
                    </div>
                </div>
                <details class="location-more-filters" @if ($secondaryActive > 0) open @endif>
                    <summary>Más filtros @if ($secondaryActive > 0)<span>({{ $secondaryActive }})</span>@endif</summary>
                    <div class="location-filter-secondary">
                        @foreach (['aisle' => 'Calle', 'rack' => 'Estantería', 'zone' => 'Zona'] as $field => $label)
                            <label class="auth-field">
                                <span>{{ $label }}</span>
                                <input type="text" name="{{ $field }}" value="{{ $filters[$field] }}" list="location-{{ $field }}" class="auth-input" maxlength="100">
                                <datalist id="location-{{ $field }}">
                                    @foreach ($dimensions[$field] as $entry)
                                        <option value="{{ $entry }}"></option>
                                    @endforeach
                                </datalist>
                            </label>
                        @endforeach
                        <label class="auth-field">
                            <span>Ocupación</span>
                            <select name="occupancy" class="auth-input">
                                @foreach (['' => 'Cualquiera', 'occupied' => 'Ocupadas', 'empty' => 'Vacías'] as $key => $label)
                                    <option value="{{ $key }}" @selected($filters['occupancy'] === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="auth-field">
                            <span>Estado</span>
                            <select name="status" class="auth-input">
                                @foreach (['active' => 'Activas', 'inactive' => 'Inactivas', 'all' => 'Todas', 'virtual' => 'SIN UBICAR'] as $key => $label)
                                    <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </details>
            </form>
        </section>

        <div data-location-selection data-filters="{{ json_encode($filters, JSON_THROW_ON_ERROR) }}"
            data-preview="{{ route('locations.selection.preview') }}" data-apply="{{ route('locations.selection.apply') }}"
            data-token="{{ csrf_token() }}" data-total="{{ $locations->total() }}">
            <section class="surface-card compact-card location-overview" aria-label="Resumen {{ $selectedWarehouse ? 'de ' . $selectedWarehouse->name : 'de todas las naves' }}">
                <dl>
                    <div><dt>Ubicaciones físicas</dt><dd data-location-metric="physical">{{ $number($summary['physical']) }}</dd></div>
                    <div><dt>Ocupadas</dt><dd data-location-metric="occupied">{{ $number($summary['occupied']) }}</dd></div>
                    <div title="Ubicaciones activas con disponibilidad acreditada de palés"><dt>Disponibles</dt><dd data-location-metric="available">{{ $number($summary['available']) }}</dd><small>Con plazas acreditadas</small></div>
                    <div title="Ubicaciones que han alcanzado su límite físico acreditado"><dt>Completas</dt><dd data-location-metric="full">{{ $number($summary['full']) }}</dd></div>
                    <div class="location-pending-metric">
                        <dt>Partidas SIN UBICAR</dt>
                        <dd data-location-metric="unlocated">{{ $number($summary['unlocated']) }}</dd>
                        @if ($selectedWarehouse)
                            <small><a href="{{ route('stock.index', ['warehouse_id' => $selectedWarehouse->id, 'location_state' => 'unlocated']) }}">Ver mercancía</a></small>
                        @endif
                    </div>
                </dl>
                @if (! $selectedWarehouse && $virtualWarehouses->count() === 1)
                    @php
                        $pendingWarehouse = $virtualWarehouses->first();
                    @endphp
                    <div class="location-pending-stock">
                        <span><strong>SIN UBICAR</strong> · {{ $pendingWarehouse->name }}</span>
                        <a href="{{ route('stock.index', ['warehouse_id' => $pendingWarehouse->id, 'location_state' => 'unlocated']) }}">Ver mercancía de {{ $pendingWarehouse->name }}</a>
                    </div>
                @elseif (! $selectedWarehouse && $virtualWarehouses->isNotEmpty())
                    <details class="location-pending-stock" @if ($filters['status'] === 'virtual' || $locations->isEmpty()) open @endif>
                        <summary><strong>SIN UBICAR</strong> · Ver mercancía por nave</summary>
                        <ul>
                            @foreach ($virtualWarehouses as $warehouse)
                                <li><a href="{{ route('stock.index', ['warehouse_id' => $warehouse->id, 'location_state' => 'unlocated']) }}">{{ $warehouse->name }} ({{ $warehouse->code }})</a> · {{ $number($warehouse->unlocated_count) }} partidas</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>

            <section class="surface-card compact-card location-table-panel">
                <div class="location-toolbar">
                    <div class="location-selection-tools">
                        <input type="checkbox" data-select-page id="location-select-page"
                            aria-label="Seleccionar todas las ubicaciones físicas de esta página" @disabled($locations->isEmpty())>
                        <label for="location-select-page">Esta página</label>
                        <button type="button" class="button-secondary compact-button" data-select-filter @disabled(!$selectedWarehouse || $locations->isEmpty())>Seleccionar todo el filtro</button>
                        <button type="button" class="button-secondary compact-button" data-clear-selection hidden>Deseleccionar</button>
                        <span data-selection-count aria-live="polite">0 seleccionadas</span>
                        @unless ($selectedWarehouse)
                            <small>Selecciona una nave para actuar sobre todo el filtro.</small>
                        @endunless
                    </div>
                    <div class="location-mass-actions" aria-label="Acciones masivas">
                        <button type="button" class="button-secondary compact-button" data-bulk-action="activate" disabled>Activar</button>
                        <button type="button" class="button-secondary compact-button" data-bulk-action="deactivate" disabled>Desactivar</button>
                        <button type="button" class="button-secondary compact-button" data-bulk-action="retire" disabled>Eliminar</button>
                    </div>
                </div>

                @if ($locations->isNotEmpty())
                    <div class="location-table-layout">
                        <table class="data-table table-compact location-table" aria-label="Listado de ubicaciones físicas" role="table">
                            <colgroup>
                                <col class="location-col-select">
                                <col class="location-col-identity">
                                @unless ($selectedWarehouse)
                                    <col class="location-col-warehouse">
                                @endunless
                                <col class="location-col-structure">
                                <col class="location-col-capacity">
                                <col class="location-col-state">
                                <col class="location-col-action">
                            </colgroup>
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th scope="col" role="columnheader"><span class="sr-only">Selección</span></th>
                                    <th scope="col" role="columnheader">Ubicación</th>
                                    @unless ($selectedWarehouse)
                                        <th scope="col" role="columnheader">Nave</th>
                                    @endunless
                                    <th scope="col" role="columnheader">Estructura</th>
                                    <th scope="col" role="columnheader">Ocupación de palés</th>
                                    <th scope="col" role="columnheader">Estado</th>
                                    <th scope="col" role="columnheader"><span class="sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                @foreach ($locations as $location)
                                    @php
                                        $feature = $linked[$location->warehouse_id][$location->id] ?? null;
                                        $mapped = $feature !== null;
                                        $name = $location->name !== $location->code ? $location->name : null;
                                        $structure = match ($feature['element'] ?? null) {
                                            'floor-aisle' => 'Calle de suelo',
                                            'floor' => 'Zona de suelo',
                                            default => collect([
                                                'Calle' => $location->aisle,
                                                'Estantería' => $location->rack,
                                                'Nivel' => $location->level,
                                                'Hueco' => $location->position,
                                            ])->filter(fn ($value) => filled($value))
                                                ->map(fn ($value, $label) => $label . ' ' . $value)
                                                ->implode(' · '),
                                        };
                                    @endphp
                                    <tr role="row">
                                        <td role="cell" class="location-select-cell"><input type="checkbox" value="{{ $location->id }}" data-select-location aria-label="Seleccionar {{ $location->fullDisplayLabel() }}"></td>
                                        <td role="cell" class="location-identity-cell">
                                            <strong class="location-text location-code" title="{{ $location->code }}">{{ $location->code }}</strong>
                                            @if ($name)<small class="location-text" title="{{ $name }}">{{ $name }}</small>@endif
                                        </td>
                                        @unless ($selectedWarehouse)
                                            <td role="cell" class="location-warehouse-cell"><span class="location-text" title="{{ $location->warehouse->name }}">{{ $location->warehouse->name }}</span></td>
                                        @endunless
                                        <td role="cell" class="location-structure-cell @if (!$structure && !$location->zone) location-structure-empty @endif">
                                            @if ($structure)<span class="location-text" title="{{ $structure }}">{{ $structure }}</span>@endif
                                            @if ($location->zone)<small class="location-text" title="{{ $location->zone }}">Zona {{ $location->zone }}</small>@endif
                                        </td>
                                        <td role="cell" class="location-capacity-cell">
                                            @include('locations._capacity-reading', ['reading' => $capacity[$location->id], 'code' => $location->code])
                                        </td>
                                        <td role="cell" class="location-state-cell">
                                            <span class="status-badge {{ $location->active ? 'status-badge--active' : 'status-badge--inactive' }}">
                                                {{ $location->active ? 'Activa' : 'Inactiva' }}
                                            </span>
                                            <a class="location-text location-plan-link" href="{{ route('warehouse-designer.show', $location->warehouse_id) }}"
                                                aria-label="{{ $mapped ? 'Abrir ubicación vinculada al plano' : 'Vincular al plano' }} · {{ $location->code }}">
                                                {{ $mapped ? 'Vinculada' : 'Sin vínculo' }}
                                            </a>
                                        </td>
                                        <td role="cell" class="location-action-cell">
                                            <button type="button" class="button-secondary compact-button location-action-trigger" data-row-menu data-row-id="{{ $location->id }}"
                                                data-capacity-url="{{ route('locations.capacity.edit', [$location, 'catalog' => $catalogContext]) }}" data-state-action="{{ $location->active ? 'deactivate' : 'activate' }}"
                                                aria-haspopup="menu" aria-expanded="false" aria-controls="location-row-menu" aria-label="Acciones para {{ $location->fullDisplayLabel() }}">
                                                <span aria-hidden="true">⋯</span>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="location-empty">No hay ubicaciones físicas con estos filtros.</p>
                @endif

                <div class="location-pagination">
                    @if ($locations->isNotEmpty())
                        <small>{{ $number($locations->firstItem()) }}–{{ $number($locations->lastItem()) }} de {{ $number($locations->total()) }} ubicaciones físicas</small>
                    @endif
                    @if ($locations->hasPages())
                        {{ $locations->links() }}
                    @endif
                </div>
            </section>
        </div>

        <div id="location-row-menu" class="location-row-menu" data-location-row-menu popover="manual" role="menu" aria-label="Acciones de ubicación" hidden>
            <a href="#" data-location-capacity-link role="menuitem" tabindex="-1">Capacidad</a>
            <button type="button" data-row-action="deactivate" role="menuitem" tabindex="-1">Desactivar</button>
            <button type="button" data-row-action="retire" role="menuitem" tabindex="-1">Eliminar</button>
        </div>

        <dialog data-location-review class="location-review" aria-labelledby="location-review-title">
            <form method="dialog" class="surface-card compact-card">
                <h3 id="location-review-title" data-review-title></h3>
                <p data-review-summary></p>
                <ul data-review-warehouses></ul>
                <details>
                    <summary>Ubicaciones seleccionadas</summary>
                    <ul data-review-location-list></ul>
                </details>
                <ul data-review-stock hidden></ul>
                <p data-review-question></p>
                <p data-review-conflicts role="alert" hidden></p>
                <ul data-review-dispatches hidden></ul>
                <div class="action-buttons">
                    <button class="button-secondary compact-button" value="cancel" autofocus>No, cancelar</button>
                    <button class="button-primary compact-button" type="button" data-confirm-selection>Sí, confirmar</button>
                </div>
            </form>
        </dialog>
    </div>
@endsection
