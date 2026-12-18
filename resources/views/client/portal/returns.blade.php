@extends('layouts.dashboard')

@section('title', 'Devoluciones | MAXIMO WMS')
@section('topbar_title', 'Devoluciones')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('dashboard') }}">← Portal del cliente</a>
        <section class="portal-panel">
            <h1>Devoluciones</h1>
            <p>Consulta las devoluciones registradas para tu empresa y sus comunicaciones.</p>
            @if (auth()->user()->portal_permissions === null)
                <a class="portal-button" href="{{ route('client-portal.return-request.create') }}">Solicitar devolución</a>
            @endif
            @if (auth()->user()->portal_permissions === null)
                <a class="portal-button" href="{{ route('client-portal.communications') }}">Ver incidencias y comunicaciones</a>
            @endif
        </section>

        <section class="portal-panel" aria-labelledby="returns-title">
            <header class="portal-panel-head"><h2 id="returns-title">Devoluciones registradas</h2></header>
            <ul class="portal-list">
                @forelse ($returns as $entry)
                    <li>
                        <a class="portal-list-title" href="{{ route('client-portal.returns.show', $entry['public_id']) }}">
                            <strong>{{ $entry['reference'] }}</strong>
                            <small>{{ \Carbon\CarbonImmutable::parse($entry['created_at'])->timezone('Europe/Madrid')->format('d/m/Y') }} · {{ $entry['lines_count'] }} líneas</small>
                        </a>
                        <span class="portal-status">{{ $entry['state_label'] }}</span>
                    </li>
                @empty
                    <li class="portal-empty">Todavía no tienes devoluciones registradas.</li>
                @endforelse
            </ul>
            {{ $returns->links() }}
        </section>
    </div>
@endsection
