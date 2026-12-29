@extends('layouts.dashboard')

@section('title', 'Alertas de recepción | MAXIMO WMS')
@section('topbar_title', 'Alertas de recepción')

@section('content')
    <x-breadcrumbs :items="[
        ['label' => 'Avisos de entrada', 'href' => route('inbound-notices.index')],
        ['label' => 'Alertas de recepción'],
    ]" />

    <div class="wms-list-page">
        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <h2 class="ops-page-title page-title-compact">Alertas de recepción</h2>
                <p class="wms-list-subtitle">Avisos previstos para hoy o con fecha vencida que conservan unidades pendientes de llegada.</p>
            </div>
            <div class="wms-list-actions">
                <a class="button-secondary compact-button" href="{{ route('traceability.alerts.index') }}">Alertas de stock</a>
            </div>
        </section>

        <section class="surface-card compact-card wms-filter-panel">
            <form method="GET" action="{{ route('inbound-notices.alerts.index') }}" class="wms-filter-grid">
                <label class="auth-field">Cliente
                    <select class="auth-input" name="client_id">
                        <option value="">Todos los autorizados</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected($filters['client_id'] === $client->id)>{{ $client->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="auth-field">Nave
                    <select class="auth-input" name="warehouse_id">
                        <option value="">Todas las autorizadas</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected($filters['warehouse_id'] === $warehouse->id)>{{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="auth-field">Estado
                    <select class="auth-input" name="status">
                        @foreach (['active' => 'Activas', 'acknowledged' => 'Reconocidas', 'resolved' => 'Resueltas', 'all' => 'Todas'] as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="wms-filter-actions">
                    <button class="button-primary compact-button" type="submit">Filtrar</button>
                </div>
            </form>
        </section>

        <section class="surface-card compact-card wms-table-panel">
            <div class="wms-table-wrap ops-table-scroll" tabindex="0" aria-label="Alertas de recepción">
                <table class="wms-data-table">
                    <thead>
                        <tr>
                            <th scope="col">Aviso</th>
                            <th scope="col">Cliente y nave</th>
                            <th scope="col">Fecha prevista</th>
                            <th scope="col">Unidades en alerta</th>
                            <th scope="col">Prioridad</th>
                            <th scope="col">Estado</th>
                            <th scope="col">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($alerts as $alert)
                            <tr>
                                <th scope="row">
                                    <a class="table-link" href="{{ route('inbound-notices.show', $alert->notice) }}">{{ $alert->notice->referenceCode() }}</a>
                                </th>
                                <td>{{ $alert->notice->client->name }} · {{ $alert->notice->warehouse->code }}</td>
                                <td>{{ $alert->expected_on->format('d/m/Y') }}</td>
                                <td>{{ number_format($alert->pending_units, 0, ',', '.') }}</td>
                                <td>{{ $alert->priorityLabel() }}</td>
                                <td>
                                    {{ $alert->statusLabel() }}
                                    @if ($alert->resolved_at === null && $alert->acknowledgedBy)
                                        <small class="block">{{ $alert->acknowledgedBy->name }}</small>
                                    @endif
                                </td>
                                <td><a class="button-secondary compact-button" href="{{ route('inbound-notices.alerts.show', $alert) }}">Ver alerta</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7">No hay alertas de recepción para estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @if ($alerts->hasPages())
            <div class="pagination-card surface-card compact-card">{{ $alerts->links() }}</div>
        @endif
    </div>
@endsection
