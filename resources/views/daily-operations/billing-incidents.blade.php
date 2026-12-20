@extends('layouts.dashboard')

@section('title', 'Incidencias de preliquidación | MAXIMO WMS')
@section('topbar_title', 'Actividad facturable')

@section('content')
@php
    use App\Services\DailyOperations\BillingAmounts;

    $scope = ['client_id' => $client?->id, 'month' => $month];
    $periodUrl = route('logistics-billing.index', $scope);
@endphp
@include('daily-operations.billing-style')
<div class="billing">
    <header class="billing-hero">
        <a href="{{ $periodUrl }}">← Preliquidación logística</a>
        <h1>Incidencias de preliquidación</h1>
        <p>Revisa tarifas, mediciones y servicios antes de consolidar el período.</p>
    </header>
    @if (session('status'))<div class="surface-card" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())
        <div class="surface-card bill-warning" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <section class="surface-card" aria-label="Filtros de incidencias">
        <form class="billing-filter" action="{{ route('logistics-billing.incidents') }}" method="get">
            <label>Cliente
                <select name="client_id" required>
                    @foreach($clients as $option)<option value="{{ $option->id }}" @selected($client?->id === $option->id)>{{ $option->name }}</option>@endforeach
                </select>
            </label>
            <label>Período <input type="month" name="month" value="{{ $month }}" required></label>
            <label>Tipo
                <select name="kind">
                    <option value="">Todos los tipos</option>
                    @foreach($kinds as $id => $label)<option value="{{ $id }}" @selected($kind === $id)>{{ $label }}</option>@endforeach
                </select>
            </label>
            <button @disabled($clients->isEmpty())>Consultar</button>
        </form>
    </section>

    @if ($client)
        <section class="surface-card" aria-label="Resumen del período">
            <dl class="bill-metrics">
                @foreach($kinds as $id => $label)
                    <div><dt><a href="{{ route('logistics-billing.incidents', $scope + ['kind' => $id]) }}" @if($kind === $id) aria-current="page" @endif>{{ $label }}</a></dt>
                        <dd>{{ $counts->get($id, 0) }}</dd></div>
                @endforeach
            </dl>
            @if ($closed)
                <p class="bill-note">El período está consolidado. Las tareas pendientes requieren revisión administrativa.</p>
            @elseif (!$captured)
                <p class="bill-note">Todavía no hay actividad capturada para este período. <a href="{{ $periodUrl }}">Abrir preliquidación</a> para actualizarla.</p>
            @endif
        </section>
        <section class="surface-card">
            <div class="billing-actions">
                <h2>Detalle de incidencias</h2>
                <a class="bill-button" href="{{ route('logistics-billing.incidents', $scope + ['kind' => $kind, 'format' => 'csv']) }}">Exportar incidencias CSV</a>
            </div>
            <div class="bill-scroller" tabindex="0" role="region" aria-label="Incidencias del cliente y período seleccionados">
                <table class="bill-table">
                    <thead><tr><th scope="col">Fecha y servicio</th><th scope="col">Origen</th><th scope="col">Incidencia y acción</th><th scope="col" class="money">Importe de borrador</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><strong>{{ $row['service'] }}</strong><small>{{ $row['date'] }}</small>
                                @isset($row['measured'])<small>{{ BillingAmounts::format($row['measured'], 3) }} · {{ $units[$row['unit']] }}</small>@endisset
                            </td>
                            <td>{{ $row['reference'] }}
                                @isset($row['warehouse'])<small>{{ $row['warehouse'] }}</small>@endisset
                                @if($row['origin_url'])<small><a href="{{ $row['origin_url'] }}">Ver origen</a></small>@endif
                            </td>
                            <td>
                                <strong>{{ $kinds[$row['kind']] }}</strong><small>{{ $row['detail'] }}</small>
                                @switch($row['kind'])
                                    @case('rate')
                                        <a href="{{ $periodUrl }}#catalogo-tarifas">Revisar tarifas vigentes</a>
                                        @break
                                    @case('period_review')
                                        <a href="{{ $periodUrl }}#revision-periodo">Revisar preliquidación</a>
                                        @break
                                    @case('work_review')
                                        @unless($closed)
                                            <details>
                                                <summary>Revisar ejecución</summary>
                                                @include('daily-operations.billing-work-review', ['workId' => $row['work_id'], 'workUnit' => $units[$row['unit']], 'returnToIncidents' => true])
                                            </details>
                                        @endunless
                                        @break
                                    @default
                                        @isset($row['id'])<a href="{{ $periodUrl }}#operacion-{{ $row['id'] }}">Ver medición del borrador</a>@endisset
                                @endswitch
                            </td>
                            <td class="money">{{ $row['cents'] === null ? '—' : BillingAmounts::format($row['cents'], 2).' €' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No hay incidencias para los filtros seleccionados.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        </section>
        <section class="surface-card">
            <h2>Simulación de tarifa</h2>
            <p>Consulta escenarios estimados aparte del borrador y de la exportación de incidencias.</p>
            <a href="{{ $periodUrl }}#simular-tarifa">Abrir simulador de U09</a>
        </section>
    @else
        <p class="surface-card">No hay clientes disponibles para consultar.</p>
    @endif
</div>
@endsection
