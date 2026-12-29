@extends('layouts.dashboard')

@section('title', 'Ubicaciones | MAXIMO WMS')
@section('topbar_title', 'Ubicaciones')

@section('content')
    @php
        $selectedWarehouse = $warehouses->firstWhere('id', $filters['warehouse_id']);
        $designer = $selectedWarehouse?->active
            ? route('warehouse-designer.show', $selectedWarehouse)
            : route('warehouse-designer.index');
    @endphp
    <x-breadcrumbs :items="[
        ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
        ['label' => 'Ubicaciones'],
    ]" />

    <div class="wms-list-page wms-stock-admin-page wms-stock-locations-page">
        <section class="surface-card compact-card ops-page-header page-header-compact">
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

        <section class="surface-card compact-card wms-filter-panel">
            <form method="GET" action="{{ route('locations.index') }}" class="stock-filters compact-filters filters-compact">
                <label class="auth-field">
                    <span>Nave</span>
                    <select name="warehouse_id" class="auth-input">
                        <option value="">Todas las naves</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected($filters['warehouse_id'] === $warehouse->id)>
                                {{ $warehouse->name }} ({{ $warehouse->code }})
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="auth-field">
                    <span>Código o nombre</span>
                    <input type="search" name="search" value="{{ $filters['search'] }}" class="auth-input" maxlength="100">
                </label>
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
                <div class="stock-filter-actions action-buttons page-actions-compact">
                    <button type="submit" class="button-primary compact-button btn-compact">Filtrar</button>
                    <a href="{{ route('locations.index') }}" class="button-secondary compact-button btn-compact">Limpiar</a>
                </div>
            </form>
        </section>

        <div data-location-selection data-filters="{{ json_encode($filters, JSON_THROW_ON_ERROR) }}"
            data-preview="{{ route('locations.selection.preview') }}" data-apply="{{ route('locations.selection.apply') }}"
            data-token="{{ csrf_token() }}" data-total="{{ $locations->total() }}">
            @if ($locations->isNotEmpty() || $virtualWarehouses->isNotEmpty())
                <section class="surface-card compact-card wms-table-panel">
                    @if ($locations->isNotEmpty())
                        <div class="wms-table-toolbar">
                            <div>
                                <strong data-selection-count aria-live="polite">0 seleccionadas</strong>
                                <span>{{ $locations->total() }} ubicaciones físicas en el filtro</span>
                            </div>
                            <div class="action-buttons">
                                <button type="button" class="button-secondary compact-button" data-select-filter>Seleccionar todo el filtro</button>
                                <button type="button" class="button-secondary compact-button" data-clear-selection hidden>Deseleccionar</button>
                                <button type="button" class="button-secondary compact-button" data-bulk-action="activate" disabled>Activar</button>
                                <button type="button" class="button-secondary compact-button" data-bulk-action="deactivate" disabled>Desactivar</button>
                                <button type="button" class="button-secondary compact-button" data-bulk-action="retire" disabled>Eliminar</button>
                            </div>
                        </div>
                    @endif
                    <div class="data-table-wrap wms-table-wrap ops-table-scroll">
                        <table class="data-table table-compact wms-stock-data-table" aria-label="Listado de ubicaciones">
                            <thead>
                                <tr>
                                    <th scope="col">
                                        @if ($locations->isNotEmpty())
                                            <input type="checkbox" data-select-page aria-label="Seleccionar todas las ubicaciones físicas de esta página">
                                        @endif
                                    </th>
                                    <th scope="col">Nave</th>
                                    <th scope="col">Código</th>
                                    <th scope="col">Nombre</th>
                                    <th scope="col">Zona</th>
                                    <th scope="col">Calle / Estantería / Nivel / Hueco</th>
                                    <th scope="col">Ocupación</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col">Vínculo al plano</th>
                                    <th scope="col">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($locations as $location)
                                    @php($mapped = isset($linked[$location->warehouse_id][$location->id]))
                                    <tr>
                                        <td><input type="checkbox" value="{{ $location->id }}" data-select-location aria-label="Seleccionar {{ $location->fullDisplayLabel() }}"></td>
                                        <td>{{ $location->warehouse->name }}</td>
                                        <td><strong>{{ $location->code }}</strong></td>
                                        <td>{{ $location->name ?: '—' }}</td>
                                        <td>{{ $location->zone ?: '—' }}</td>
                                        <td>{{ implode(' / ', array_map(fn ($value) => $value ?? '—', [$location->aisle, $location->rack, $location->level, $location->position])) }}</td>
                                        <td>{{ $location->occupied ? 'Ocupada' : 'Vacía' }}</td>
                                        <td>
                                            <span class="status-badge {{ $location->active ? 'status-badge--active' : 'status-badge--inactive' }}">
                                                {{ $location->active ? 'Activa' : 'Inactiva' }}
                                            </span>
                                        </td>
                                        <td>
                                            <a href="{{ route('warehouse-designer.show', $location->warehouse_id) }}">
                                                {{ $mapped ? 'Vinculada' : 'Pendiente de vincular' }}
                                            </a>
                                        </td>
                                        <td>
                                            <div class="inline-actions action-buttons wms-row-actions">
                                                <a href="{{ route('locations.capacity.edit', $location) }}" class="button-secondary compact-button btn-table">Capacidad</a>
                                                <button type="button" class="button-secondary compact-button btn-table"
                                                    data-row-id="{{ $location->id }}" data-row-action="{{ $location->active ? 'deactivate' : 'activate' }}">
                                                    {{ $location->active ? 'Desactivar' : 'Activar' }}
                                                </button>
                                                <button type="button" class="button-secondary compact-button btn-table" data-row-id="{{ $location->id }}" data-row-action="retire" aria-label="Eliminar {{ $location->fullDisplayLabel() }}">
                                                    Eliminar
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                @if ($locations->onFirstPage())
                                    @foreach ($virtualWarehouses as $warehouse)
                                        <tr>
                                            <td></td>
                                            <td>{{ $warehouse->name }}</td>
                                            <td><strong>SIN UBICAR</strong></td>
                                            <td>Mercancía pendiente de ubicar</td>
                                            <td>—</td>
                                            <td>—</td>
                                            <td>{{ $warehouse->unlocated_count }} partidas</td>
                                            <td>Virtual</td>
                                            <td>—</td>
                                            <td><a href="{{ route('stock.index', ['warehouse_id' => $warehouse->id, 'location_state' => 'unlocated']) }}" class="button-secondary compact-button btn-table">Ver stock</a></td>
                                        </tr>
                                    @endforeach
                                @endif
                            </tbody>
                        </table>
                    </div>
                </section>
                @if ($locations->hasPages())
                    <div class="pagination-card surface-card compact-card">{{ $locations->links() }}</div>
                @endif
            @else
                <p class="surface-card compact-card">No hay ubicaciones con estos filtros.</p>
            @endif
        </div>

        <dialog data-location-review class="location-review" aria-labelledby="location-review-title">
            <form method="dialog" class="surface-card compact-card">
                <h3 id="location-review-title" data-review-title></h3>
                <p data-review-summary></p>
                <ul data-review-warehouses></ul>
                <ul data-review-stock hidden></ul>
                <p data-review-question></p>
                <p data-review-conflicts role="alert" hidden></p>
                <div class="action-buttons">
                    <button class="button-secondary compact-button" value="cancel" autofocus>No, cancelar</button>
                    <button class="button-primary compact-button" type="button" data-confirm-selection>Sí, confirmar</button>
                </div>
            </form>
        </dialog>
    </div>
@endsection
