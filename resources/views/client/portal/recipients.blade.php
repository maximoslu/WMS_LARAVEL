@extends('layouts.dashboard')

@section('title', 'Destinatarios de entrega | MAXIMO WMS')
@section('topbar_title', 'Destinatarios de entrega')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('dashboard') }}">← Portal del cliente</a>
        <section class="portal-panel">
            <h1>Destinatarios de entrega</h1>
            <p>Guarda direcciones para reutilizarlas al crear pedidos.</p>
        </section>

        @if (session('status'))
            <p role="status" class="alert alert-success">{{ session('status') }}</p>
        @endif

        <div class="portal-grid">
            <form class="portal-panel portal-form" method="POST" action="{{ $recipient ? route('client-portal.recipients.update', $recipient) : route('client-portal.recipients.store') }}">
                @csrf
                @if ($recipient)
                    @method('PUT')
                @endif
                <header class="portal-panel-head">
                    <h2>{{ $recipient ? 'Editar destinatario' : 'Nuevo destinatario' }}</h2>
                </header>
                <label>
                    Nombre del destinatario
                    <input class="auth-input" name="name" value="{{ old('name', $recipient?->name) }}" maxlength="120" required>
                </label>
                @error('name') <p class="auth-error" role="alert">{{ $message }}</p> @enderror

                <label>
                    Dirección de entrega
                    <textarea class="auth-input" name="address" rows="4" maxlength="1800" required>{{ old('address', $recipient?->address) }}</textarea>
                </label>
                @error('address') <p class="auth-error" role="alert">{{ $message }}</p> @enderror

                <div class="portal-form-actions">
                    <button class="button-primary portal-button" type="submit">Guardar destinatario</button>
                    @if ($recipient)
                        <a class="portal-row-action" href="{{ route('client-portal.recipients.index') }}">Cancelar edición</a>
                    @endif
                </div>
            </form>

            @if ($recipients)
                <section class="portal-panel" aria-labelledby="portal-recipients-list">
                    <header class="portal-panel-head"><h2 id="portal-recipients-list">Agenda de entrega</h2></header>
                    <ul class="portal-list">
                        @forelse ($recipients as $entry)
                            <li>
                                <span class="portal-list-title">
                                    <strong>{{ $entry->name }}</strong>
                                    <small class="portal-address">{{ $entry->address }}</small>
                                </span>
                                <div class="portal-recipient-actions">
                                    <a class="portal-row-action" href="{{ route('merchandise-requests.create', ['recipient' => $entry->id]) }}">Crear pedido<span class="sr-only"> para {{ $entry->name }}</span></a>
                                    <a class="portal-row-action" href="{{ route('client-portal.recipients.edit', $entry) }}">Editar<span class="sr-only"> {{ $entry->name }}</span></a>
                                </div>
                            </li>
                        @empty
                            <li class="portal-empty">Todavía no hay destinatarios en la agenda.</li>
                        @endforelse
                    </ul>
                    {{ $recipients->links() }}
                </section>
            @else
                <section class="portal-panel">
                    <header class="portal-panel-head"><h2>Quitar de la agenda</h2></header>
                    <p>Los pedidos ya guardados conservan su dirección de entrega.</p>
                    <form method="POST" action="{{ route('client-portal.recipients.destroy', $recipient) }}">
                        @csrf
                        @method('DELETE')
                        <button class="portal-button" type="submit">Eliminar destinatario</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
@endsection
