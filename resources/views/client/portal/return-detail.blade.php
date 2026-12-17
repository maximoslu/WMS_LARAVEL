@extends('layouts.dashboard')

@section('title', 'Detalle de devolución | MAXIMO WMS')
@section('topbar_title', 'Detalle de devolución')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('client-portal.returns.index') }}">← Devoluciones</a>
        <section class="portal-panel">
            <h1>{{ $case['reference'] }}</h1>
            @if(session('status')) <p role="status">{{ session('status') }}</p> @endif
            <p><span class="portal-status">{{ $case['state_label'] }}</span></p>
            @if ($case['order']) <p>Pedido {{ $case['order'] }}</p> @endif
            @if ($case['expedition']) <p>Expedición {{ $case['expedition'] }}</p> @endif
        </section>
        <section class="portal-panel">
            <header class="portal-panel-head"><h2>Artículos de la devolución</h2></header>
            <ul class="portal-list">
                @forelse ($case['lines'] as $line)
                    <li>
                        <span class="portal-list-title">
                            <strong>{{ $line['description'] }}</strong>
                            <small>{{ $line['expected_units'] }} ud. previstas · {{ $line['received_units'] === null ? 'Recepción sin registrar' : $line['received_units'].' ud. recibidas' }}</small>
                        </span>
                        <span class="portal-status">{{ $line['state_label'] }}</span>
                    </li>
                @empty
                    <li class="portal-empty">Todavía no hay artículos registrados.</li>
                @endforelse
            </ul>
        </section>
        <section class="portal-panel">
            <header class="portal-panel-head"><h2>Comunicaciones de la devolución</h2></header>
            <ul class="portal-list">
                @forelse ($case['communications'] as $communication)
                    <li class="portal-list-title">
                        <span>{{ $communication['message'] ?: 'Actualización de la devolución' }}</span>
                        <small>{{ \Carbon\CarbonImmutable::parse($communication['created_at'])->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</small>
                    </li>
                @empty
                    <li class="portal-empty">Todavía no hay comunicaciones.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
