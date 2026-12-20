@extends('layouts.dashboard')

@section('title', 'Incidencias y comunicaciones | MAXIMO WMS')
@section('topbar_title', 'Incidencias y comunicaciones')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('dashboard') }}">← Portal del cliente</a>
        <section class="portal-panel">
            <h1>Incidencias y comunicaciones</h1>
            <p>{{ $unread }} {{ $unread === 1 ? 'aviso sin leer' : 'avisos sin leer' }}</p>
            <div class="portal-form-actions">
                <a class="portal-button" href="{{ route('notifications.index') }}">Abrir notificaciones</a>
                <a class="portal-button" href="{{ route('client-portal.cases.index') }}">Atención y solicitudes</a>
            </div>
            @if(session('status')) <p role="status">{{ session('status') }}</p> @endif
            @include('client.portal.preference-form')
        </section>
        <section class="portal-panel" aria-labelledby="communications-list">
            <header class="portal-panel-head"><h2 id="communications-list">Comunicaciones recientes</h2></header>
            <ul class="portal-list">
                @forelse ($notices as $notice)
                    <li>
                        <span class="portal-list-title">
                            <strong>{{ $notice->data['title'] ?? 'Notificación' }}</strong>
                            <small>{{ $notice->created_at?->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</small>
                        </span>
                        <span class="portal-status">{{ $notice->read_at ? 'Leída' : 'Sin leer' }}</span>
                    </li>
                @empty
                    <li class="portal-empty">Todavía no tienes comunicaciones.</li>
                @endforelse
            </ul>
        </section>
        <section class="portal-panel" aria-labelledby="incidents-list">
            <header class="portal-panel-head">
                <h2 id="incidents-list">Incidencias comunicadas en entradas</h2>
                <a href="{{ route('client-goods-receipts.index') }}">Todos los albaranes →</a>
            </header>
            <ul class="portal-list">
                @forelse ($incidents as $incident)
                    <li>
                        <span class="portal-list-title">
                            <strong>{{ $incident->receipt_number ?: 'Entrada '.$incident->id }}</strong>
                            <small>{{ $incident->received_at?->format('d/m/Y') }}</small>
                            <small class="portal-incident-note">{{ $incident->incident_notes ?: 'Incidencia comunicada en el albarán.' }}</small>
                        </span>
                        <a class="portal-row-action" href="{{ route('client-goods-receipts.download', $incident) }}">Descargar albarán</a>
                    </li>
                @empty
                    <li class="portal-empty">No tienes incidencias comunicadas en entradas.</li>
                @endforelse
            </ul>
            {{ $incidents->links() }}
        </section>
    </div>
@endsection
