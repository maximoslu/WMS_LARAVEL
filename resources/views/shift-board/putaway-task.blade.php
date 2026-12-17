@extends('layouts.dashboard')

@section('title', 'Tarea de ubicación')
@section('content')
    @php
        $taskStates = ['pending' => 'Pendiente', 'in_progress' => 'En curso', 'paused' => 'Pausada', 'incident' => 'Incidencia', 'closed' => 'Cerrada'];
        $outcomes = ['origin' => 'Mercancía confirmada en origen', 'destination' => 'Mercancía confirmada en destino', 'unknown' => 'Resultado físico desconocido', 'not_started' => 'Sin instrucción emitida'];
    @endphp
    <section class="page-card">
        <p><a href="{{ route('shift-board.index') }}">Volver al panel de turno</a> ·
            <a href="{{ route('putaway-admin.pilot', [$task->client_id, $task->warehouse_id]) }}">Cierre del piloto</a></p>
        <h1>Tarea de ubicación #{{ $task->id }}</h1>
        <p>Estado · {{ $taskStates[$task->status] }}</p>
        @if (session('putaway_status'))
            <p role="status">{{ session('putaway_status') }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        @if ($instruction)
            <dl>
                <dt>Origen</dt><dd>{{ $instruction['origin'] }}</dd>
                <dt>Destino reservado</dt><dd>{{ $instruction['destination'] }}</dd>
            </dl>
            @if ($canReconcile)
                <h2>Conciliar la instrucción</h2>
                <form method="POST" action="{{ route('putaway-admin.update', $task->id) }}" class="item-form">
                    @csrf
                    <input type="hidden" name="version" value="{{ $task->version }}">
                    <input type="hidden" name="operation_key" value="{{ Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="destination_id" value="{{ $instruction['destination_id'] }}">
                    <label class="auth-label">Resultado físico
                        <select name="outcome" class="auth-input" required>
                            <option value="">Selecciona el resultado</option>
                            <option value="origin" @selected(old('outcome') === 'origin')>Confirmada en origen</option>
                            <option value="destination" @selected(old('outcome') === 'destination')>Confirmada en destino</option>
                            <option value="unknown" @selected(old('outcome') === 'unknown')>Todavía desconocido, mantener la plaza</option>
                        </select>
                    </label>
                    <p>Para confirmar en origen o destino, coteja físicamente las tres lecturas.</p>
                    <label class="auth-label">Matrícula <input class="auth-input" name="unit" value="{{ old('unit') }}"></label>
                    <label class="auth-label">Código de ubicación <input class="auth-input" name="location" value="{{ old('location') }}"></label>
                    <label class="auth-label">Series, una por línea <textarea class="auth-input" name="serials">{{ old('serials') }}</textarea></label>
                    <label class="auth-label">Motivo y evidencia del cotejo <textarea class="auth-input" required maxlength="1000" name="reason">{{ old('reason') }}</textarea></label>
                    <button class="button-primary" type="submit">Registrar conciliación</button>
                </form>
            @else
                <p>La plaza sigue reservada. La conciliación se abre al vencer la sesión del operario.</p>
            @endif
        @endif
        @if ($canClose)
            <h2>Cerrar tarea</h2>
            <form method="POST" action="{{ route('putaway-admin.update', $task->id) }}" class="item-form">
                @csrf
                <input type="hidden" name="version" value="{{ $task->version }}">
                <input type="hidden" name="operation_key" value="{{ Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="outcome" value="close">
                <label class="auth-label">Motivo del cierre <textarea class="auth-input" required maxlength="1000" name="reason"></textarea></label>
                <button class="button-primary" type="submit">Cerrar tarea</button>
            </form>
        @endif
        <h2>Historial de la tarea</h2>
        <ul>
            @forelse ($history as $event)
                <li>
                    {{ $event->created_at?->setTimezone('Europe/Madrid')->format('d/m/Y H:i:s') }} · {{ $event->actor?->name ?? 'Usuario sin ficha' }} ·
                    {{ $outcomes[$event->result['reconciliation']['outcome'] ?? $event->result['closure'] ?? ''] ?? ([
                        'create' => 'Creación', 'acquire' => 'Toma', 'start' => 'Inicio', 'pause' => 'Pausa',
                        'resume' => 'Reanudación', 'incident' => 'Incidencia', 'resolve' => 'Incidencia resuelta',
                        'start_step' => 'Instrucción emitida', 'confirm_step' => 'Traslado confirmado', 'close' => 'Cierre',
                        'reconcile_step' => 'Conciliación', 'redirect_putaway' => 'Desvío', 'release' => 'Asignación liberada',
                        'assign' => 'Asignación', 'reassign' => 'Reasignación',
                    ][$event->action] ?? $event->action) }}
                    @if ($event->reason) · {{ $event->reason }} @endif
                    @if ($event->result['evidence']['id'] ?? null) · Comprobante #{{ $event->result['evidence']['id'] }} @endif
                </li>
            @empty
                <li>Sin eventos registrados.</li>
            @endforelse
        </ul>
        {{ $history->links() }}
    </section>
@endsection
