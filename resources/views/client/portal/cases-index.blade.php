@extends('layouts.dashboard')
@section('title', 'Atención al cliente | MAXIMO WMS')
@section('content')
<div class="client-portal">
    <a class="portal-row-action" href="{{ route('dashboard') }}">← Inicio</a>
    <section class="portal-panel">
        <h1>{{ $staff ? 'Atención al cliente · Administración' : 'Atención y solicitudes' }}</h1>
        <p>{{ $staff ? 'Consulta el historial, responde y asigna los casos.' : 'Solicita un servicio o registra una incidencia y consulta las respuestas de MAXIMO.' }}</p>
        @if ($returnCase)
            <a class="portal-row-action" href="{{ route('client-portal.returns.show', $returnCase['public_id']) }}">← Devolución {{ $returnCase['reference'] }}</a>
        @endif
    </section>
    @if (! $staff)
        <form class="portal-panel portal-form" method="POST" action="{{ route('client-portal.cases.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($returnCase)
                <input type="hidden" name="return_public_id" value="{{ $returnCase['public_id'] }}">
            @endif
            <header class="portal-panel-head"><h2>{{ $returnCase ? 'Nueva conversación sobre esta devolución' : 'Nuevo caso' }}</h2></header>
            <label>Tipo
                <select class="auth-input" name="category" required>
                    @foreach (\App\Models\PortalCase::CATEGORIES as $value => $label)
                        <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Asunto <input class="auth-input" name="subject" maxlength="160" value="{{ old('subject') }}" required></label>
            @include('client.portal.case-fields')
            <button type="submit" class="button-primary portal-button">Abrir caso</button>
        </form>
    @endif
    <section class="portal-panel">
        <header class="portal-panel-head"><h2>Historial de casos</h2></header>
        <ul class="portal-list">
            @forelse ($cases as $entry)
                <li>
                    <a class="portal-list-title" href="{{ route($staff ? 'portal-admin.cases.show' : 'client-portal.cases.show', $entry->public_id) }}">
                        <strong>{{ $entry->subject }}</strong>
                        <small>{{ \App\Models\PortalCase::CATEGORIES[$entry->category] }} · {{ $entry->updated_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}@if($staff) · {{ $entry->client->name }}@endif</small>
                    </a>
                    <span class="portal-status">{{ \App\Models\PortalCase::STATES[$entry->status] }}</span>
                </li>
            @empty
                <li class="portal-empty">Todavía no hay casos registrados.</li>
            @endforelse
        </ul>
        {{ $cases->links() }}
    </section>
</div>
@endsection
