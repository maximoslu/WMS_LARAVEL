@extends('training.layout')

@section('academy-content')
    <header class="academy-header">
        <div>
            <p class="academy-kicker">Formación · {{ $workspace->lab_name }}</p>
            <h1>Supervisión de formación</h1>
            <p>{{ $workspace->client->name }} · {{ $workspace->warehouse->name }}</p>
        </div>
        <div class="academy-actions">
            <a class="academy-button academy-button--quiet" href="{{ route('training.index', ['workspace' => $workspace->id]) }}">Volver a formación</a>
            <a class="academy-button academy-button--quiet" href="{{ route('training.setup', ['workspace' => $workspace->id]) }}">Configurar espacio</a>
        </div>
    </header>
    <section class="academy-panel academy-overview">
        <div><h2>Seguimiento de competencias</h2><p>{{ $learners }} personas con práctica iniciada</p></div>
        <div><strong>{{ $completions }}</strong><p>Prácticas completadas</p></div>
    </section>

    <section class="academy-panel">
        <h2>Actividad del equipo</h2>
        @include('training.metrics', ['team' => true])

        @if ($workspace->recognitions_enabled && count($metrics['counts']))
            <form class="academy-goals" method="post" action="{{ route('training.goal', $workspace) }}">
                @csrf
                <label for="goal-activity">Actividad
                    <select id="goal-activity" name="activity" required>
                        @foreach ($metrics['counts'] as $module => $row)
                            <option value="{{ $module }}">{{ $moduleLabels[$module] }}{{ isset($goals[$module]) ? ' · objetivo '.$goals[$module] : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label for="goal-target">Cierres semanales con evidencia
                    <input id="goal-target" name="target" type="number" min="0" max="250" required aria-describedby="goal-help">
                </label>
                <button class="academy-button" type="submit">Guardar objetivo</button>
                <small id="goal-help">Escribe 0 para quitar el objetivo de la actividad seleccionada.</small>
            </form>
        @else
            <p>Los objetivos de equipo se habilitan desde el asistente.</p>
        @endif
    </section>

    @include('training.incidents', ['supervision' => true])
@endsection
