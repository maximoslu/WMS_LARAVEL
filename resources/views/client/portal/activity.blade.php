@extends('layouts.dashboard')

@section('title', 'Informes y servicio | MAXIMO WMS')
@section('topbar_title', 'Informes y servicio')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('dashboard') }}">← Portal del cliente</a>
        <section class="portal-panel">
            <h1>Informes y servicio</h1>
            <p>Actividad del {{ $from->format('d/m/Y') }} al {{ $lastDay->format('d/m/Y') }} · Hora de Madrid</p>
        </section>

        <section class="portal-metrics" aria-label="Actividad de los últimos treinta días">
            <a class="portal-metric" href="{{ route('merchandise-requests.index') }}"><span class="portal-metric-label">Pedidos expedidos</span><strong>{{ $shipments }}</strong><small>Por fecha de primera expedición</small></a>
            <a class="portal-metric" href="{{ route('client-portal.inbound.index') }}"><span class="portal-metric-label">Entradas confirmadas</span><strong>{{ $receipts }}</strong><small>Por fecha de confirmación</small></a>
            <a class="portal-metric" href="{{ route('client-portal.communications') }}"><span class="portal-metric-label">Incidencias en entradas</span><strong>{{ $incidents }}</strong><small>Por fecha de recepción y con albarán disponible</small></a>
        </section>

        <section class="portal-panel">
            <header class="portal-panel-head"><h2>Descargas</h2></header>
            <div class="portal-form-actions">
                <a class="portal-button" href="{{ route('stock.export', ['format' => 'xlsx']) }}">Stock actual · Excel</a>
                <a class="portal-button" href="{{ route('stock.export', ['format' => 'pdf']) }}">Stock actual · PDF</a>
                <a class="portal-button" href="{{ route('client-portal.activity.movements') }}">Entradas y salidas de 30 días · Excel</a>
            </div>
        </section>
    </div>
@endsection
