@extends('layouts.dashboard')

@section('title', 'Cierre del piloto de ubicación')
@section('content')
    <section class="page-card">
        <p><a href="{{ route('shift-board.index', ['client_id' => $clientId, 'warehouse_id' => $warehouse->id]) }}">Volver a las tareas del ámbito</a></p>
        <h1>Cierre del piloto de ubicación</h1>
        <p>{{ $warehouse->name }} · {{ $warehouse->client?->name }}</p>
        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        <dl>
            <dt>Tareas registradas</dt><dd>{{ $total }}</dd>
            <dt>Tareas abiertas</dt><dd>{{ $open }}</dd>
            <dt>Plazas reservadas</dt><dd>{{ $held }}</dd>
            <dt>Instrucciones sin resolver</dt><dd>{{ $unresolved }}</dd>
        </dl>
        @if ($closure)
            <p role="status">Piloto cerrado · {{ $closure->reason }}</p>
            <p><a href="{{ route('putaway-retirement.show', [$clientId, $warehouse->id]) }}">Tramitar la retirada técnica</a></p>
        @elseif ($total > 0 && $open === 0 && $held === 0 && $unresolved === 0)
            <form method="POST" action="{{ route('putaway-admin.close', [$clientId, $warehouse->id]) }}" class="item-form">
                @csrf
                <input type="hidden" name="operation_key" value="{{ Illuminate\Support\Str::uuid() }}">
                <label class="auth-label">Motivo del cierre <textarea class="auth-input" required maxlength="1000" name="reason"></textarea></label>
                <button class="button-primary" type="submit">Cerrar piloto</button>
            </form>
        @else
            <p>Para cerrar el piloto, termina las tareas y concilia todas las instrucciones físicas.</p>
        @endif
        <p>El cierre funcional conserva el historial y la protección física del perímetro.</p>
    </section>
@endsection
