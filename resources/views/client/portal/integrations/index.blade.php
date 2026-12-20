@extends('layouts.dashboard')

@section('title', 'Tiendas e integraciones | MAXIMO WMS')
@section('topbar_title', 'Tiendas e integraciones')

@section('content')
    @php
        $statusLabels = ['revoked' => 'Revocada', 'expired' => 'Caducada', 'unavailable' => 'No disponible'];
    @endphp
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('dashboard') }}">← Inicio</a>
        <section class="portal-panel">
            <h1>Tiendas e integraciones</h1>
            <p>Consulta las conexiones de tu empresa y el estado de sincronización de sus pedidos.</p>
            <ul class="portal-list">
                @forelse ($connections as $entry)
                    <li>
                        <a class="portal-list-title" href="{{ route('client-portal.integrations.show', $entry['id']) }}">
                            <strong>{{ $entry['store_name'] ?: $entry['name'] }}</strong>
                            <small>{{ $entry['provider_name'] }} · {{ $entry['contract'] }}</small>
                        </a>
                        @isset($statusLabels[$entry['availability']])
                            <span class="portal-status">{{ $statusLabels[$entry['availability']] }}</span>
                        @endisset
                    </li>
                @empty
                    <li class="portal-empty">Tu empresa todavía no dispone de conexiones de laboratorio.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
