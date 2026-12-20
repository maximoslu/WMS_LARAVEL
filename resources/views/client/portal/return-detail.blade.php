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
            @if (auth()->user()->portal_permissions === null)
                <a class="portal-row-action" href="{{ route('client-portal.cases.index', ['return_public_id' => $case['public_id']]) }}">Conversación y adjuntos de esta devolución</a>
            @endif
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
        @if ($case['can_decide'] && auth()->user()->portal_permissions === null)
            <form class="portal-panel portal-form" method="POST" action="{{ route('client-portal.return-request.respond', $case['public_id']) }}">
                @csrf
                <input type="hidden" name="operation_key" value="{{ old('operation_key', $decisionKey) }}">
                <h2>Comunicar conformidad</h2>
                <label for="return-outcome">Decisión</label>
                <select id="return-outcome" name="outcome" required>
                    <option value="">Selecciona una decisión</option>
                    <option value="approved" @selected(old('outcome') === 'approved')>Conforme</option>
                    <option value="declined" @selected(old('outcome') === 'declined')>No conforme</option>
                </select>
                @error('outcome') <p role="alert">{{ $message }}</p> @enderror
                <label for="return-reason">Motivo</label>
                <textarea id="return-reason" name="reason" maxlength="1000" required>{{ old('reason') }}</textarea>
                @error('reason') <p role="alert">{{ $message }}</p> @enderror
                @error('operation_key') <p role="alert">{{ $message }}</p> @enderror
                <button class="portal-row-action" type="submit">Enviar decisión</button>
            </form>
        @endif
        <section class="portal-panel">
            <header class="portal-panel-head"><h2>Comunicaciones de la devolución</h2></header>
            <ul class="portal-list">
                @forelse ($case['communications'] as $communication)
                    <li class="portal-list-title">
                        @if ($communication['kind'] === 'client_decision' && in_array($communication['outcome'], ['approved', 'declined'], true))
                            <strong>{{ $communication['outcome'] === 'approved' ? 'Decisión del cliente: conforme' : 'Decisión del cliente: no conforme' }}</strong>
                        @endif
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
