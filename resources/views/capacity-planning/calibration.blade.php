@extends('layouts.dashboard')

@section('title', 'Contraste de capacidad | MAXIMO WMS')
@section('topbar_title', 'Contraste de capacidad')

@push('head')
    @vite('resources/js/capacity-planning/index.js')
@endpush

@section('content')
    <div class="cp">
        <x-breadcrumbs :items="[['label' => 'Planificación logística', 'href' => route('capacity-planning.index')], ['label' => $scenario->name, 'href' => route('capacity-planning.show', $scenario)], ['label' => 'Contraste de capacidad']]" />
        <section class="cp-panel">
            <h1>{{ $site['name'] }} · Contraste de capacidad</h1>
            <p>{{ $report['source'] === 'synthetic' ? 'Muestra sintética' : 'Jornadas declaradas como observadas' }} · {{ $report['rows']->count() }} jornadas comparables.</p>
            @foreach (['prospective' => 'Escenario anterior a la jornada', 'retrospective' => 'Escenario de la misma fecha o posterior'] as $group => $label)
                @php($metrics = $report[$group])
                <h2>{{ $label }} · {{ $metrics['days'] }} jornadas</h2>
                @if ($metrics['mae_closing'] !== null)
                    <p>Error absoluto medio por jornada. Plazas ocupadas al cierre: <strong>{{ number_format($metrics['mae_closing'], 2, ',', '.') }}</strong>. Plazas de carga pendientes al corte: <strong>{{ number_format($metrics['mae_late'], 2, ',', '.') }}</strong>.</p>
                @else
                    <p>Se requieren {{ $report['minimum_days'] }} jornadas completas en este grupo para calcular el error.</p>
                @endif
            @endforeach
            <p>El contraste usa las plazas proyectadas del escenario y las referencias declaradas. La estimación de pedidos individuales y la acreditación de las mediciones requieren una validación aparte.</p>
            @if ($report['rows']->isNotEmpty())
                <div class="cp-table-wrap">
                    <table class="cp-table">
                        <thead><tr><th>Jornada</th><th>Grupo</th><th>Cierre previsto</th><th>Cierre aportado</th><th>Pendiente al corte previsto</th><th>Pendiente al corte aportado</th><th>Referencia</th></tr></thead>
                        <tbody>
                            @foreach ($report['rows'] as $row)
                                <tr><th scope="row">{{ $row['date'] }}</th><td>{{ $row['prospective'] ? 'Prospectivo' : 'Retrospectivo' }}</td><td>{{ $row['closing_expected'] }}</td><td>{{ $row['closing_observed'] }}</td><td>{{ $row['late_expected'] }}</td><td>{{ $row['late_observed'] }}</td><td>{{ $row['reference'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
