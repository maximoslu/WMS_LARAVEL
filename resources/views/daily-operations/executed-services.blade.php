@extends('layouts.dashboard')

@section('title', 'Servicios ejecutados | MAXIMO WMS')
@section('topbar_title', 'Servicios ejecutados')

@section('content')
    <x-breadcrumbs :items="[
        ['label' => 'Operaciones diarias', 'href' => route('daily-operations.index')],
        ['label' => 'Servicios ejecutados'],
    ]" />

    <div class="wms-list-page">
        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <h2 class="ops-page-title page-title-compact">Servicios ejecutados</h2>
                <p class="wms-list-subtitle">
                    @if ($client)
                        {{ $client->name }} · {{ $month }} · {{ number_format($records->total(), 0, ',', '.') }} registros de origen
                    @else
                        Consulta mensual de la actividad logística registrada.
                    @endif
                </p>
            </div>
            @if ($client)
                <div class="wms-list-actions">
                    <a class="button-secondary compact-button" href="{{ route('daily-operations.executed-services', ['client_id' => $client->id, 'month' => $month, 'format' => 'csv']) }}">Descargar CSV</a>
                </div>
            @endif
        </section>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <section class="surface-card compact-card wms-filter-panel">
            <form method="GET" action="{{ route('daily-operations.executed-services') }}" class="wms-filter-grid">
                <label class="auth-field">Cliente
                    <select class="auth-input" name="client_id" required>
                        <option value="">Selecciona un cliente</option>
                        @foreach ($clients as $option)
                            <option value="{{ $option->id }}" @selected($client?->id === $option->id)>{{ $option->name }}{{ $option->active ? '' : ' · inactivo' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="auth-field">Mes
                    <input class="auth-input" name="month" type="month" value="{{ $month }}" required>
                </label>
                <div class="wms-filter-actions">
                    <button class="button-primary compact-button" type="submit">Consultar</button>
                </div>
            </form>
        </section>

        @if ($client)
            <section class="surface-card compact-card wms-table-panel" aria-labelledby="executed-services-summary-title">
                <div class="wms-table-toolbar"><h3 id="executed-services-summary-title">Resumen por servicio y unidad</h3></div>
                <div class="wms-table-wrap ops-table-scroll" tabindex="0" aria-label="Resumen por servicio y unidad">
                    <table class="wms-data-table executed-services-summary">
                        <thead>
                            <tr>
                                <th scope="col">Servicio</th>
                                <th scope="col">Registros de origen</th>
                                <th scope="col">Cantidades medidas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($services as $source => $label)
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    <td>{{ isset($summary[$source]) ? number_format($summary[$source]['records'], 0, ',', '.') : '—' }}</td>
                                    <td>
                                        @if (isset($summary[$source]))
                                            <ul>
                                                @foreach ($summary[$source]['units'] as $unit => $quantity)
                                                    <li>{{ $units[$unit] }} · {{ number_format($quantity, 0, ',', '.') }}</li>
                                                @endforeach
                                            </ul>
                                        @else
                                            Sin datos en el período
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            @if ($records->isNotEmpty())
                <section class="surface-card compact-card wms-table-panel" aria-labelledby="executed-services-detail-title">
                    <div class="wms-table-toolbar"><h3 id="executed-services-detail-title">Detalle para conciliación</h3></div>
                    <div class="wms-table-wrap ops-table-scroll" tabindex="0" aria-label="Registros de origen">
                        <table class="wms-data-table executed-services-detail">
                            <thead>
                                <tr>
                                    <th scope="col">Fecha de origen</th>
                                    <th scope="col">Servicio</th>
                                    <th scope="col">Referencia de origen</th>
                                    <th scope="col">Cantidades medidas</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($records as $record)
                                    <tr>
                                        <td>{{ $record['date'] }}</td>
                                        <td>{{ $services[$record['kind']] }}</td>
                                        <td>
                                            {{ $record['reference'] }}
                                            <small class="block">{{ $record['source'] }}</small>
                                        </td>
                                        <td>
                                            <ul>
                                                @foreach ($record['measurements'] as $unit => $quantity)
                                                    <li>{{ $units[$unit] }} · {{ number_format($quantity, 0, ',', '.') }}</li>
                                                @endforeach
                                            </ul>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
                @if ($records->hasPages())
                    <div class="pagination-card surface-card compact-card">{{ $records->links() }}</div>
                @endif
            @endif
        @endif
    </div>
@endsection
