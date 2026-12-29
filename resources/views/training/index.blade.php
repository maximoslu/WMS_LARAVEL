@extends('training.layout')

@section('academy-content')
    @php($done = collect(array_keys($lessons))->filter(fn ($key) => ($progress[$key] ?? null)?->completed_at !== null)->count())
    <header class="academy-header">
        <div>
            <p class="academy-kicker">Aprendizaje con datos ficticios</p>
            <h1>Formación operativa</h1>
            <p>Practica el flujo de tu puesto y consulta las comprobaciones registradas en tu actividad.</p>
        </div>
        @if ($supervisor)
            <div class="academy-actions">
                <a class="academy-button academy-button--quiet" href="{{ route('training.setup', $workspace ? ['workspace' => $workspace->id] : []) }}">Asistente</a>
                @if ($workspace)
                    <a class="academy-button academy-button--quiet" href="{{ route('training.supervise', $workspace) }}">Supervisión</a>
                @endif
            </div>
        @endif
    </header>

    @if ($workspaces->isEmpty())
        <section class="academy-panel">
            <h2>Sin espacio asignado</h2>
            <p>Administración habilita el espacio de práctica para tu cliente y nave.</p>
        </section>
    @else
        <section class="academy-panel academy-overview">
            <form method="get" action="{{ route('training.index') }}">
                <label for="workstation">Espacio de práctica</label>
                <div class="academy-actions">
                    <select id="workstation" name="workspace">
                        @foreach ($workspaces as $candidate)
                            <option value="{{ $candidate->id }}" @selected($workspace->id === $candidate->id)>{{ $candidate->lab_name }} · {{ $candidate->client->name }}</option>
                        @endforeach
                    </select>
                    <button class="academy-button" type="submit">Ver itinerario</button>
                </div>
            </form>
            <div>
                <strong>{{ $done }} de {{ count($lessons) }} prácticas completadas</strong>
                @if (count($lessons))
                    <progress value="{{ $done }}" max="{{ count($lessons) }}" aria-label="Prácticas completadas"></progress>
                @endif
            </div>
        </section>

        <section class="academy-section">
            <h2>Itinerario de práctica</h2>
            <div class="academy-grid">
                @forelse ($lessons as $key => $lesson)
                    <article class="academy-card">
                        @if (isset($lesson['checks']))
                            <span class="academy-tag">Práctica guiada</span>
                        @else
                            <span class="academy-tag">{{ $lesson['mode'] === 'pallets' ? 'Palés completos' : ($lesson['mode'] === 'units' ? 'Por unidades' : 'Flujo general') }}</span>
                        @endif
                        <h3>{{ $lesson['title'] }}</h3>
                        <p>{{ $lesson['steps'][0] }}</p>
                        <a class="academy-card-link" href="{{ route('training.lesson', [$workspace, $key]) }}">
                            @if (($progress[$key] ?? null)?->completed_at)
                                Repasar práctica <span class="academy-tag academy-tag--done">Completada</span>
                            @else
                                Abrir práctica <span aria-hidden="true">→</span>
                            @endif
                        </a>
                    </article>
                @empty
                    <p class="academy-panel">El espacio existe. Administración puede habilitar sus actividades de práctica.</p>
                @endforelse
            </div>
        </section>

        @if ($metrics)
            <section class="academy-panel">
                <h2>Mi actividad verificada</h2>
                @include('training.metrics', ['team' => false])
            </section>
            @include('training.incidents', ['supervision' => false])
        @endif
    @endif

    <section class="academy-panel">
        <h2>Guías por función</h2>
        @foreach ($guides as $role => $steps)
            <details>
                <summary>{{ ['oficina' => 'Oficina', 'almacen' => 'Almacén', 'cliente' => 'Cliente', 'conductor' => 'Conductor'][$role] }}</summary>
                <ol>
                    @foreach ($steps as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
            </details>
        @endforeach
    </section>
@endsection
