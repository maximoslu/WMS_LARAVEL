@php
    $stateLabels = ['pending' => 'Pendiente', 'assigned' => 'Asignada', 'active' => 'Activa', 'paused' => 'Pausada', 'blocked' => 'Bloqueada', 'closed' => 'Finalizada', 'cancelled' => 'Cancelada'];
    $kindLabels = [
        'preparacion' => 'Preparación',
        'recepcion' => 'Recepción',
        'ubicacion' => 'Ubicación',
        'reubicacion' => 'Reubicación',
        'reposicion' => 'Reposición',
        'expedicion' => 'Expedición',
    ];


    $filterFields = [
        'client_id' => ['Cliente', 'Todos los clientes'],
        'warehouse_id' => ['Nave', 'Todas las naves'],
        'assignee_id' => ['Responsable', 'Cualquier responsable'],
        'state' => ['Estado', 'Todos los estados'],
        'priority' => ['Prioridad', 'Todas las prioridades'],
        'assignment' => ['Asignación', 'Cualquier asignación'],
    ];

    $statusMessage = request()->hasSession() ? request()->session()->get('shift_board_status') : null;

    $generatedMadrid = $generatedAt->copy()->setTimezone('Europe/Madrid');
    $queue = $filters['queue'] ?? 'all';
    $boardContext = $filters + array_filter([
        'page' => $tasks->currentPage() > 1 ? $tasks->currentPage() : null,
        'workload_page' => $workload->currentPage() > 1 ? $workload->currentPage() : null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel de turno | MAXIMO WMS</title>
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
        a { color: inherit; }
        :focus-visible { outline: 3px solid #148597; outline-offset: 3px; }
        .shell { width: min(100% - 3.5rem, 1440px); margin-inline: auto; }
        .skip-link {
            position: absolute;
            z-index: 2;
            top: .5rem;
            left: .5rem;
            padding: .65rem 1rem;
            background: #fff;
            transform: translateY(-200%);
        }
        .skip-link:focus { transform: none; }
        .topbar { background: #fff; border-bottom: 1px solid var(--line); }
        .topbar .shell, .brand, .topnav { display: flex; align-items: center; }
        .topbar .shell { min-height: 4.25rem; justify-content: space-between; gap: .75rem 2rem; }
        .brand { gap: .9rem; }
        .brand img { display: block; width: 7.5rem; height: auto; }
        .brand span { border-left: 1px solid var(--line); padding-left: .9rem; font-size: .82rem; font-weight: 700; }
        .topnav { gap: 1.5rem; flex-wrap: wrap; }
        .topnav a {
            color: var(--muted);
            font-size: .88rem;
            font-weight: 650;
            text-decoration: none;
            text-underline-offset: .25em;
        }
        .topnav a:hover { color: var(--ink); text-decoration: underline; }

        main.shell { display: grid; gap: 1.15rem; padding-block: 1.45rem 2.5rem; }
        section[id] { scroll-margin-block-start: 1rem; }
        .hero {
            position: relative;
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 1.25rem;
            isolation: isolate;
            overflow: hidden;
            padding: 1.5rem 1.8rem 1.65rem;
            border: 1px solid #18495b;
            border-radius: 1rem;
            background: linear-gradient(110deg, #102d3c, #16495a 72%, #185363);
            color: #fff;
        }
        .hero::after {
            position: absolute;
            z-index: -1;
            inset: 0 0 0 58%;
            background: repeating-linear-gradient(130deg, transparent 0 1.5rem, #d5faff13 1.5rem 1.58rem);
            content: "";
        }
        .hero h1 {
            margin: 0 0 .4rem;
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 750;
            letter-spacing: -.045em;
            line-height: 1.05;
        }
        .hero p { margin: 0; color: #deedf2; font-size: .94rem; }
        .timestamp {
            display: grid;
            min-width: max-content;
            gap: .35rem;
            padding: .75rem .95rem;
            border: 1px solid #8cc4cd66;
            border-radius: .65rem;
            background: #102d3ccc;
        }
        .timestamp span { color: #cee3e9; font-size: .75rem; }
        .timestamp time { font-size: .93rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .demo {
            margin: 0;
            padding: .7rem .95rem;
            border: 1px solid #add9e0;
            border-radius: .55rem;
            background: #e7f6f8;
            color: #1d5260;
            font-size: .88rem;
        }

        .section-head { display: flex; align-items: baseline; justify-content: space-between; gap: .35rem 1rem; flex-wrap: wrap; }
        .queue-nav { display: flex; flex-wrap: wrap; gap: .5rem; padding: 0 0 .85rem; }
        .queue-nav a[aria-current="page"] { background: #16495a; border-color: #16495a; color: #fff; }
        h2 { margin: 0; letter-spacing: -.024em; font-size: 1.35rem; line-height: 1.2; }
        .section-head p, .note { margin: 0; color: var(--muted); font-size: .86rem; }
        .metrics {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: .7rem;
            margin: .7rem 0;
        }
        .metric {
            min-width: 0;
            display: grid;
            gap: .4rem;
            padding: .8rem 1rem .85rem;
            border: 1px solid var(--line);
            border-radius: .7rem;
            background: #fff;
        }
        .metric dt { display: flex; align-items: center; gap: .45rem; color: var(--muted); font-size: .8rem; font-weight: 650; }
        .metric dd { margin: 0; font-size: 1.8rem; line-height: 1.08; font-weight: 750; font-variant-numeric: tabular-nums; }
        .metric[data-state="blocked"] { border-color: #e3c3b9; }
        .metric[data-state="blocked"] dd { color: #8f392d; }
        .dot { width: .56rem; height: .56rem; border-radius: 50%; flex: none; background: #718692; }
        .metric[data-state="assigned"] .dot { background: #3a78a1; }
        .metric[data-state="active"] .dot { background: #087c86; }
        .metric[data-state="paused"] .dot { background: #a16d17; }
        .metric[data-state="blocked"] .dot { background: #af4a37; }
        .metric[data-state="closed"] .dot { background: #427957; }
        .assignment-summary {
            display: flex;
            align-items: center;
            gap: .4rem 1.15rem;
            flex-wrap: wrap;
            padding: .55rem .85rem;
            border: 1px solid var(--line);
            border-radius: .65rem;
            background: #e5eef2;
            font-size: .8rem;
        }
        .assignment-summary h3 { margin: 0; font-size: inherit; }
        .assignment-summary span { color: var(--muted); }
        .assignment-summary b { margin-right: .25rem; color: var(--ink); font-variant-numeric: tabular-nums; }

        .panel { min-width: 0; border: 1px solid var(--line); border-radius: .8rem; background: #fff; }
        .panel-head { padding: .92rem 1.05rem; }
        .filters { padding: .92rem 1.05rem 1rem; }
        .filter-form {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr)) auto;
            align-items: end;
            gap: .6rem;
            margin-top: .75rem;
        }
        .field { min-width: 0; display: grid; gap: .25rem; }
        .field label { font-size: .78rem; font-weight: 700; }
        .field select {
            width: 100%;
            min-width: 0;
            height: 2.35rem;
            padding-inline: .5rem;
            border: 1px solid #b7cbd4;
            border-radius: .44rem;
            background: #fff;
            color: var(--ink);
            font: inherit;
            font-size: .82rem;
        }
        .filter-actions { display: flex; gap: .35rem; flex-wrap: wrap; }
        .button {
            min-height: 2.35rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: .4rem .8rem;
            border: 1px solid #b7cbd4;
            border-radius: .44rem;
            background: #fff;
            color: var(--ink);
            font: inherit;
            font-size: .83rem;
            font-weight: 700;
            line-height: 1.15;
            text-decoration: none;
        }
        .button:hover { background: #eaf3f6; }
        button.button { border-color: #125161; background: #125161; color: #fff; cursor: pointer; }
        button.button:hover { background: #103c4a; }

        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; font-size: .83rem; }
        th, td { padding: .65rem .62rem; border-block-start: 1px solid #e1eaee; vertical-align: top; overflow-wrap: anywhere; }
        thead th { background: #edf4f6; color: #375660; font-size: .75rem; white-space: nowrap; }
        tr > :first-child { padding-left: 1.05rem; }
        tr > :last-child { padding-right: 1.05rem; }
        tbody tr:nth-child(even) { background: #f8fafb; }
        tbody tr:hover { background: #eef6f8; }
        tbody th { font-weight: 700; }
        .tasks-table { min-width: 58rem; }
        .workload-table { min-width: 38rem; }
        .subtext { display: block; margin-top: .16rem; color: var(--muted); font-size: .74rem; font-weight: 400; }
        .number { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .pill {
            display: inline-block;
            padding: .15rem .46rem;
            border-radius: .32rem;
            background: #e9eef0;
            color: #374e56;
            font-size: .75rem;
            font-weight: 650;
            white-space: nowrap;
        }
        .pill[data-kind="assigned"] { background: #e5effa; color: #2a547b; }
        .pill[data-kind="active"], .pill[data-kind="current"] { background: #dceff0; color: #125461; }
        .pill[data-kind="paused"], .pill[data-kind="high"] { background: #faedce; color: #694908; }
        .pill[data-kind="blocked"], .pill[data-kind="urgent"], .pill[data-kind="expired"] { background: #fbe8e2; color: #8a3125; }
        .pill[data-kind="closed"] { background: #e3f0e7; color: #335e43; }
        .incident { min-width: 6rem; max-width: 18rem; }
        .incident summary { width: fit-content; color: #8a3125; font-weight: 650; cursor: pointer; }
        .incident details p { margin: .45rem 0 0; overflow-wrap: anywhere; }
        .empty { margin: 0; padding: 1.25rem 1.05rem; border-top: 1px solid var(--line); color: var(--muted); }
        .page-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .65rem 1rem;
            flex-wrap: wrap;
            padding: .75rem 1.05rem;
            border-top: 1px solid var(--line);
        }
        .page-links { display: flex; gap: .4rem; }
        [aria-disabled="true"].button { background: #f1f5f6; color: #4a6370; border-color: #e0e8eb; }

        @media (max-width: 1120px) {
            .filter-form { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .filter-actions { grid-column: 1 / -1; }
        }
        @media (max-width: 740px) {
            .shell { width: min(100% - 1.5rem, 1440px); }
            .topbar .shell { flex-wrap: wrap; padding-block: .65rem; }
            .topnav { gap: .9rem; }
            .hero { align-items: start; flex-direction: column; padding: 1.15rem; }
            .metrics { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .metric { padding-inline: .65rem; }
            .filter-form { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 360px) {
            .metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
</head>
<body>
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    <header class="topbar">
        <div class="shell">
            <div class="brand">
                <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" alt="MAXIMO">
                @if ($demo)
                    <span>WMS</span>
                @else
                    <span><a href="{{ route('dashboard') }}">WMS</a></span>
                @endif
            </div>
            <nav class="topnav" aria-label="Secciones del tablero">
                <a href="#resumen">Resumen</a>
                <a href="#tareas">Tareas</a>
                <a href="#carga">Carga de trabajo</a>
            </nav>
        </div>
    </header>

    <main class="shell" id="contenido" tabindex="-1">
        <header class="hero">
            <div>
                <h1>Panel de turno</h1>
                <p><a href="{{ route('packing.index') }}">Abrir estación de packing</a></p>
                <p>Consulta de tareas, incidencias y carga de trabajo por responsable.</p>
            </div>
            <div class="timestamp">
                <span>Hora de consulta · Madrid</span>
                <time datetime="{{ $generatedMadrid->toIso8601String() }}">{{ $generatedMadrid->format('d/m/Y · H:i') }}</time>
            </div>
        </header>

        @if ($demo)
            <p class="demo"><strong>Modo demostración.</strong> El tablero muestra datos ficticios.</p>
        @endif

        @if ($statusMessage)
            <p class="demo" role="status">{{ $statusMessage }}</p>
        @endif
        @if (auth()->user()?->canAccessRole(\App\Models\Role::ADMINISTRACION))
            <p><a class="button" href="{{ route('warehouse-operators.index') }}">Gestionar operarios</a></p>
        @endif
        @if (! empty($activeOperators))
            <p class="note"><strong>Operarios activos habilitados</strong> · {{ implode(' · ', $activeOperators) }}</p>
        @endif

        <section id="resumen" aria-labelledby="resumen-titulo">
            <div class="section-head">
                <h2 id="resumen-titulo">Resumen de tareas</h2>
                <p>Totales de la selección filtrada en todas las páginas.</p>
            </div>
            <dl class="metrics">
                @foreach ($options['state'] as $state => $label)
                    <div class="metric" data-state="{{ $state }}">
                        <dt><span class="dot" aria-hidden="true"></span>{{ $label }}</dt>
                        <dd>{{ $counts[$state] }}</dd>
                    </div>
                @endforeach
            </dl>
            <div class="assignment-summary">
                <h3>Asignaciones</h3>
                <span><b>{{ $assignmentCounts['current'] }}</b> vigentes</span>
                <span><b>{{ $assignmentCounts['expired'] }}</b> vencidas</span>
                <span><b>{{ $assignmentCounts['none'] }}</b> sin toma</span>
            </div>
        </section>

        <section class="panel filters" aria-labelledby="filtros-titulo">
            <h2 id="filtros-titulo">Filtros</h2>
            <form class="filter-form" method="get" action="{{ url()->current() }}#tareas">
                @if ($queue !== 'all')
                    <input type="hidden" name="queue" value="{{ $queue }}">
                @endif
                @foreach ($filterFields as $field => [$label, $placeholder])
                    <div class="field">
                        <label for="filter-{{ $field }}">{{ $label }}</label>
                        <select id="filter-{{ $field }}" name="{{ $field }}">
                            <option value="">{{ $placeholder }}</option>
                            @foreach ($options[$field] as $value => $optionLabel)
                                <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="filter-actions">
                    <label>Jornada (Madrid) <input name="shift_date" type="date" value="{{ $filters['shift_date'] ?? '' }}"></label>
                    <button class="button" type="submit">Aplicar</button>
                    <a class="button" href="{{ url()->query(url()->current(), $queue === 'all' ? [] : ['queue' => $queue]) }}#tareas">Limpiar</a>
                </div>
            </form>
        </section>

        <section class="panel" id="tareas" aria-labelledby="tareas-titulo">
            <div class="panel-head section-head">
                <h2 id="tareas-titulo">{{ $queue === 'all' ? 'Tareas del turno' : ($queue === 'open' ? 'Tareas pendientes de cierre' : 'Excepciones del turno') }}</h2>
                <p>{{ $tasks->total() === 1 ? '1 tarea' : $tasks->total().' tareas' }}</p>
            </div>
            <nav class="queue-nav" aria-label="Bandeja de tareas">
                @foreach (\App\Services\ShiftBoard\ShiftBoard::QUEUES as $mode => $label)
                    @php($queueFilters = ['queue' => $mode] + \Illuminate\Support\Arr::except($filters, ['state', 'assignment']))
                    <a class="button" href="{{ url()->query(url()->current(), $queueFilters) }}#tareas" @if ($queue === $mode) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            @if ($queue === 'exceptions')
                <p class="note">Tareas bloqueadas o con una asignación vencida.</p>
            @endif

            @if ($tasks->isEmpty())
                <p class="empty">No hay tareas en esta página.</p>
            @else
                <div class="table-wrap" role="region" aria-labelledby="tareas-titulo" tabindex="0">
                    <table class="tasks-table">
                        <thead>
                            <tr>
                                <th scope="col">Tarea</th>
                                <th scope="col">Cliente / Nave</th>
                                <th scope="col">Responsable</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Prioridad</th>
                                <th scope="col">Asignación</th>
                                <th scope="col" class="number" title="Desde el inicio hasta el cierre o la hora de consulta">Desde inicio (min)</th>
                                <th scope="col">Incidencia</th>
                                <th scope="col">Gestión</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tasks as $task)
                                <tr>
                                    <th scope="row">#{{ $task['id'] }} <span class="subtext">{{ $kindLabels[$task['kind']] ?? \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::replace(['_', '-'], ' ', $task['kind'])) }} · Origen #{{ $task['source_id'] }}</span></th>
                                    <td>{{ $task['client'] }} <span class="subtext">{{ $task['warehouse'] }}</span></td>
                                    <td>{{ $task['assignee'] ?? 'Sin responsable' }}</td>
                                    <td><span class="pill" data-kind="{{ $task['state'] }}">{{ $stateLabels[$task['state']] }}</span>
                                        <span class="subtext">{{ $task['confirmed_steps'] }} de {{ $task['total_steps'] }} pasos</span>
                                        @if ($task['last_location_at'])
                                            <span class="subtext">Última lectura de ubicación {{ $task['last_location'] }} · {{ $task['last_location_at']->format('d/m H:i') }}</span>
                                        @endif
                                    </td>
                                    <td><span class="pill" data-kind="{{ $task['priority'] }}">{{ $options['priority'][$task['priority']] }}</span></td>
                                    <td>
                                        <span class="pill" data-kind="{{ $task['assignment'] }}">{{ $options['assignment'][$task['assignment']] }}</span>
                                        @if ($task['expires_at'] !== null)
                                            @php($expiryMadrid = $task['expires_at']->copy()->setTimezone('Europe/Madrid'))
                                            <time class="subtext" datetime="{{ $expiryMadrid->toIso8601String() }}">{{ $expiryMadrid->format('d/m/Y H:i') }}</time>
                                        @endif
                                    </td>
                                    <td class="number">{{ $task['elapsed_minutes'] ?? '—' }}</td>
                                    <td class="incident">
                                        @if ($task['incident'] !== null && $task['incident'] !== '')
                                            <details>
                                                <summary aria-label="Ver detalle de la incidencia de la tarea {{ $task['id'] }}">Ver detalle</summary>
                                                <p>{{ $task['incident'] }}</p>
                                            </details>
                                        @else
                                            <span aria-label="Sin incidencia">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('shift-board.assignment', ['task' => $task['id']] + ($boardContext === [] ? [] : ['board' => $boardContext])) }}"
                                            aria-label="{{ $task['can_assign'] ? 'Gestionar la asignación' : 'Consultar la asignación' }} de la tarea {{ $task['id'] }}">
                                            {{ $task['can_assign'] ? 'Gestionar' : 'Consultar' }}
                                        </a>
                                        @if (($putawayPilot ?? false) && $task['source_type'] === 'putaway')
                                            <a class="subtext" href="{{ route('putaway-admin.task', $task['id']) }}">Conciliación y cierre</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($tasks->hasPages() || $tasks->currentPage() > 1)
                <div class="page-footer">
                    <p class="note">Página {{ $tasks->currentPage() }} de {{ $tasks->lastPage() }}</p>
                    <nav class="page-links" aria-label="Paginación de tareas">
                        @if ($tasks->previousPageUrl())
                            <a class="button" href="{{ $tasks->previousPageUrl() }}#tareas" rel="prev">Anterior</a>
                        @else
                            <span class="button" aria-disabled="true">Anterior</span>
                        @endif
                        @if ($tasks->nextPageUrl())
                            <a class="button" href="{{ $tasks->nextPageUrl() }}#tareas" rel="next">Siguiente</a>
                        @else
                            <span class="button" aria-disabled="true">Siguiente</span>
                        @endif
                    </nav>
                </div>
            @endif
        </section>

        <section class="panel" id="carga" aria-labelledby="carga-titulo">
            <div class="panel-head section-head">
                <h2 id="carga-titulo">Carga de trabajo</h2>
                <p>Tareas abiertas de la selección filtrada por responsable.</p>
            </div>

            @if ($workload->isEmpty())
                <p class="empty">No hay carga de trabajo en esta página.</p>
            @else
                <div class="table-wrap" role="region" aria-labelledby="carga-titulo" tabindex="0">
                    <table class="workload-table">
                        <thead>
                            <tr>
                                <th scope="col">Responsable</th>
                                <th scope="col" class="number">Total abiertas</th>
                                <th scope="col" class="number">Activas</th>
                                <th scope="col" class="number">Bloqueadas</th>
                                <th scope="col" class="number">Asignaciones vigentes</th>
                                <th scope="col" class="number">Asignaciones vencidas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($workload as $person)
                                <tr>
                                    <th scope="row">{{ $person['name'] }} @unless ($person['operator_active'])<span class="subtext">Cuenta inactiva</span>@endunless</th>
                                    <td class="number">{{ $person['total'] }}</td>
                                    <td class="number">{{ $person['active'] }}</td>
                                    <td class="number">{{ $person['blocked'] }}</td>
                                    <td class="number">{{ $person['current'] }}</td>
                                    <td class="number">{{ $person['expired'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($workload->hasPages() || $workload->currentPage() > 1)
                <div class="page-footer">
                    <p class="note">Página {{ $workload->currentPage() }} de {{ $workload->lastPage() }}</p>
                    <nav class="page-links" aria-label="Paginación de carga de trabajo">
                        @if ($workload->previousPageUrl())
                            <a class="button" href="{{ $workload->previousPageUrl() }}#carga">Anterior</a>
                        @else
                            <span class="button" aria-disabled="true">Anterior</span>
                        @endif
                        @if ($workload->nextPageUrl())
                            <a class="button" href="{{ $workload->nextPageUrl() }}#carga">Siguiente</a>
                        @else
                            <span class="button" aria-disabled="true">Siguiente</span>
                        @endif
                    </nav>
                </div>
            @endif
        </section>
    </main>
</body>
</html>
