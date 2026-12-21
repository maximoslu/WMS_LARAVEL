@php
    $demo = $demo ?? false;
    $taskStates = [
        'pending' => 'Pendiente',
        'in_progress' => 'Activa',
        'paused' => 'Pausada',
        'incident' => 'Bloqueada',
        'closed' => 'Finalizada',
        'cancelled' => 'Cancelada',
    ];
    $taskKinds = [
        'preparacion' => 'Preparación',
        'recepcion' => 'Recepción',
        'ubicacion' => 'Ubicación',
        'reubicacion' => 'Reubicación',
        'reposicion' => 'Reposición',
        'expedicion' => 'Expedición',
    ];
    $priorityLabels = [1 => 'Urgente', 2 => 'Alta', 3 => 'Normal', 4 => 'Baja'];
    $isReassignment = $action === 'reassign';
    $formEnabled = $action !== null && $blockedReason === null && count($operators) > 0;
    $selectedOperator = old('assignee_id');
    $previousReason = old('reason');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestionar asignación | MAXIMO WMS</title>
    <link rel="icon" href="{{ asset('brand/maximo-icon.png') }}" type="image/png">
    <style>
        :root {
            color-scheme: light;
            --ink: #143747;
            --muted: #4a6370;
            --line: #d7e3e8;
            --canvas: #eff4f6;
            font-family: "Segoe UI", system-ui, sans-serif;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: var(--canvas); color: var(--ink); }
        a { color: inherit; text-underline-offset: .2em; }
        :focus-visible { outline: 3px solid #148597; outline-offset: 3px; }
        .shell { width: min(100% - 2rem, 68rem); margin-inline: auto; }
        .topbar { background: white; border-bottom: 1px solid var(--line); }
        .topbar .shell, .brand { display: flex; align-items: center; }
        .topbar .shell { min-height: 4.25rem; justify-content: space-between; gap: .75rem; }
        .brand { gap: .85rem; }
        .brand img { display: block; width: 7.5rem; height: auto; }
        .brand span { border-left: 1px solid var(--line); padding-left: .85rem; font-size: .82rem; font-weight: 700; }
        main.shell { display: grid; gap: 1rem; padding-block: 1.45rem 2.5rem; }
        .hero {
            padding: 1.45rem 1.75rem;
            border-radius: 1rem;
            background: linear-gradient(110deg, #102d3c, #16495a 72%, #185363);
            color: white;
        }
        .hero p { margin: 0; color: #deedf2; font-size: .9rem; }
        h1 { margin: .2rem 0 0; font-size: clamp(1.7rem, 4vw, 2.65rem); letter-spacing: -.04em; }
        h2 { margin: 0; font-size: 1.25rem; letter-spacing: -.02em; }
        .panel { min-width: 0; padding: 1rem 1.15rem; border: 1px solid var(--line); border-radius: .8rem; background: white; }
        dl { display: flex; flex-wrap: wrap; gap: 1rem 2rem; margin: .8rem 0 .2rem; }
        dt { color: var(--muted); font-size: .83rem; }
        dd { margin: .17rem 0 0; font-weight: 700; overflow-wrap: anywhere; }
        .layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr); align-items: start; gap: 1rem; }
        .note { color: var(--muted); font-size: .88rem; }
        .warning, .errors { margin: .7rem 0; padding: .65rem .8rem; border-radius: .45rem; }
        .warning { background: #faedce; color: #694908; }
        .errors { background: #fbe8e2; color: #8a3125; }
        .errors ul { margin: .35rem 0 0; padding-left: 1.2rem; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; min-width: 18rem; border-collapse: collapse; text-align: left; font-size: .86rem; }
        th, td { padding: .55rem .4rem; border-bottom: 1px solid var(--line); vertical-align: top; }
        thead { background: #edf4f6; }
        .number { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .recommended { display: block; color: #125461; font-size: .76rem; font-weight: 600; }
        form { display: grid; gap: .8rem; margin-top: .85rem; }
        label { display: block; margin-bottom: .28rem; font-size: .88rem; font-weight: 700; }
        select, textarea {
            width: 100%;
            min-height: 2.5rem;
            padding: .5rem;
            border: 1px solid #b7cbd4;
            border-radius: .44rem;
            background: white;
            color: var(--ink);
            font: inherit;
        }
        textarea { resize: vertical; }
        .actions { display: flex; align-items: center; flex-wrap: wrap; gap: .6rem 1rem; }
        button {
            min-height: 2.5rem;
            padding: .4rem .8rem;
            border: 1px solid #125161;
            border-radius: .44rem;
            background: #125161;
            color: white;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }
        button:hover { background: #103c4a; }
        @media (max-width: 740px) { .layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="shell">
            <div class="brand">
                <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" alt="MAXIMO">
                <span>WMS</span>
            </div>
            <a href="{{ $returnUrl }}">Volver al panel de turno</a>
        </div>
    </header>

    <main class="shell">
        <header class="hero">
            <p>Tarea #{{ $task->id }} · {{ $taskKinds[$task->kind] ?? \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::replace(['_', '-'], ' ', $task->kind)) }}</p>
            <h1>Gestionar asignación</h1>
            @if ($demo)
                <p>Modo demostración · datos ficticios</p>
            @endif
        </header>

        <section class="panel" aria-labelledby="tarea-titulo">
            <h2 id="tarea-titulo">Datos de la tarea</h2>
            <dl>
                <div><dt>Cliente</dt><dd>{{ $clientName }}</dd></div>
                <div><dt>Nave</dt><dd>{{ $warehouseName }}</dd></div>
                <div><dt>Estado</dt><dd>{{ $taskStates[$task->status] ?? $task->status }}</dd></div>
                <div><dt>Prioridad</dt><dd>{{ $priorityLabels[$task->priority] ?? $task->priority }}</dd></div>
                <div><dt>Responsable actual</dt><dd>{{ $currentOwner ?? 'Sin responsable' }}</dd></div>
            </dl>
        </section>

        @if ($errors->any())
            <div class="errors" role="alert">
                <strong>Revisa la asignación</strong>
                <ul>
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="layout">
            <section class="panel" aria-labelledby="equipo-titulo">
                <h2 id="equipo-titulo">Personal elegible</h2>
                @if ($operators !== [] && ! $capacityComplete)
                    <p class="warning">La capacidad de parte del equipo está pendiente de acreditar.</p>
                @endif
                <p class="note">No hay distancias verificadas para calcular la proximidad.</p>

                @if (count($operators) > 0)
                    <div class="table-wrap" role="region" aria-labelledby="equipo-titulo" tabindex="0">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">Persona</th>
                                    <th scope="col" class="number">Tareas abiertas</th>
                                    <th scope="col" class="number">Cupo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($operators as $operator)
                                    <tr>
                                        <th scope="row">
                                            {{ $operator['name'] }}
                                            @if ($recommendedId !== null && (string) $recommendedId === (string) $operator['id'])
                                                <span class="recommended">Recomendación consultiva</span>
                                            @endif
                                        </th>
                                        <td class="number">{{ $operator['open'] }}</td>
                                        <td class="number">{{ $operator['limit'] ?? 'Sin acreditar' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @elseif ($blockedReason === null)
                    <p class="note">No hay personal elegible para esta tarea.</p>
                @endif
            </section>

            <section class="panel" aria-labelledby="asignacion-titulo">
                <h2 id="asignacion-titulo">{{ $isReassignment ? 'Reasignación manual' : 'Asignación manual' }}</h2>

                @if ($blockedReason !== null)
                    <p class="warning">{{ $blockedReason }}</p>
                @elseif ($formEnabled)
                    <form method="post" action="{{ route('shift-board.assign', ['task' => $task->id] + $assignmentContext) }}">
                        @csrf
                        <input type="hidden" name="operation_key" value="{{ $operationKey }}">
                        <input type="hidden" name="version" value="{{ $task->version }}">
                        <input type="hidden" name="action" value="{{ $action }}">
                        <div>
                            <label for="assignee_id">Selecciona a la persona responsable</label>
                            <select id="assignee_id" name="assignee_id" required @if ($errors->has('assignee_id')) aria-invalid="true" @endif>
                                <option value="">Selecciona una persona</option>
                                @foreach ($operators as $operator)
                                    <option value="{{ $operator['id'] }}" @selected(is_scalar($selectedOperator) && (string) $selectedOperator === (string) $operator['id'])>{{ $operator['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="reason">{{ $isReassignment ? 'Motivo de la reasignación (obligatorio)' : 'Motivo de la asignación (opcional)' }}</label>
                            <textarea id="reason" name="reason" rows="3" @required($isReassignment) @if ($errors->has('reason')) aria-invalid="true" @endif>{{ is_string($previousReason) ? $previousReason : '' }}</textarea>
                        </div>
                        <div class="actions">
                            <button type="submit">{{ $isReassignment ? 'Confirmar reasignación' : 'Confirmar asignación' }}</button>
                            <a href="{{ $returnUrl }}">Cancelar</a>
                        </div>
                    </form>
                @elseif (count($operators) === 0)
                    <p class="note">La asignación requiere una persona elegible.</p>
                @else
                    <p class="note">La asignación manual no está disponible para esta tarea.</p>
                @endif
            </section>
        </div>
        @if (! $demo && ! in_array($task->status, \App\Models\OperationalTask::TERMINAL_STATES, true))
            <section class="panel" aria-labelledby="gestion-titulo">
                <h2 id="gestion-titulo">Prioridad e incidencias</h2>
                <form method="post" action="{{ route('shift-board.assign', ['task' => $task->id] + $assignmentContext) }}">
                    @csrf
                    <input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="version" value="{{ $task->version }}">
                    <input type="hidden" name="action" value="prioritize">
                    <label>Prioridad
                        <select name="priority">
                            @foreach (\App\Services\ShiftBoard\ShiftBoard::PRIORITIES as $key => $label)
                                <option value="{{ $key }}" @selected(\App\Models\OperationalTask::PRIORITIES[$key] === $task->priority)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Motivo <textarea name="reason" required maxlength="1000"></textarea></label>
                    <div class="actions"><button type="submit">Guardar prioridad</button></div>
                </form>
                @if ($task->status === \App\Models\OperationalTask::INCIDENT)
                    <form method="post" action="{{ route('shift-board.assign', ['task' => $task->id] + $assignmentContext) }}">
                        @csrf
                        <input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <input type="hidden" name="version" value="{{ $task->version }}">
                        <input type="hidden" name="action" value="resolve">
                        <label>Resolución de la incidencia <textarea name="reason" required maxlength="1000"></textarea></label>
                        <div class="actions"><button type="submit">Registrar resolución</button></div>
                    </form>
                @endif
            </section>
        @endif
    </main>
</body>
</html>
