@extends('training.layout')

@section('academy-content')
    <header class="academy-header">
        <div>
            <span class="academy-kicker">Práctica · {{ $workspace->lab_name }}</span>
            <h1>{{ $lesson['title'] }}</h1>
            @if (isset($lesson['checks']))
                <p>Simulación con datos ficticios. El ejercicio sólo registra tus respuestas.</p>
            @else
                <p>{{ $lesson['mode'] === 'pallets' ? 'Flujo de palés completos' : ($lesson['mode'] === 'units' ? 'Flujo por unidades' : 'Instrucciones generales') }}</p>
            @endif
        </div>
        <a class="academy-button academy-button--quiet" href="{{ route('training.index', ['workspace' => $workspace->id]) }}">Volver al itinerario</a>
    </header>

    @if (session('training_status') === 'retry' && $check)
        <p class="academy-feedback academy-feedback--warning" role="status">{{ $check['feedback'] }} Inténtalo de nuevo.</p>
    @elseif (session('training_status') === 'advance')
        <p class="academy-feedback" role="status">Respuesta correcta. Continúa con el siguiente paso.</p>
    @elseif (session('training_status') === 'restarted')
        <p class="academy-feedback" role="status">Práctica reiniciada.</p>
    @elseif (session('training_status') === 'unchanged')
        <p class="academy-feedback" role="status">Ya se registró un intento en esta práctica. Puedes continuar con el estado actual.</p>
    @endif

    <div class="academy-overview academy-overview--top">
        <section class="academy-panel">
            <h2>Cómo actuar</h2>
            @isset($lesson['objective'])
                <p>{{ $lesson['objective'] }}</p>
            @endisset
            <ol class="academy-steps">
                @foreach ($lesson['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        </section>
        @if (isset($lesson['scenario']))
            <aside class="academy-panel academy-scenario" aria-label="Datos ficticios">
                <h2>Datos ficticios</h2>
                <dl>
                    @foreach ($lesson['scenario'] as $label => $value)
                        <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                    @endforeach
                </dl>
            </aside>
        @elseif ($lesson['module'] !== 'cliente')
            <aside class="academy-panel academy-scenario" aria-label="Material de la práctica">
                <h2>Material de la práctica</h2>
                <dl>
                    <dt>Referencia</dt><dd>{{ $scenario['sku'] }}</dd>
                    <dt>Código de ensayo</dt><dd>{{ $scenario['code'] }}</dd>
                    <dt>Hueco ficticio</dt><dd>{{ $scenario['bin'] }}</dd>
                    <dt>Dispositivo</dt><dd>{{ $workspace->device_label }}</dd>
                </dl>
            </aside>
        @endif
    </div>

    <section class="academy-panel">
        <h2>Comprueba el procedimiento</h2>
        @if (isset($lesson['checks']) && $progress)
            <p>Respuestas comprobadas · {{ $progress->step + $progress->corrections }}. Correcciones de práctica · {{ $progress->corrections }}.</p>
        @endif
        @if ($progress?->completed_at)
            <p class="academy-feedback" role="status">Práctica completada. {{ $lesson['feedback'] }}</p>
            @unless (isset($lesson['checks']))
                <p>Correcciones de práctica · {{ $progress->corrections }}.</p>
            @endunless
        @else
            <form method="post" action="{{ route('training.respond', [$workspace, $lessonKey]) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $progress?->revision ?? 0 }}">
                @if (isset($lesson['checks']))
                    <p>Paso {{ ($progress?->step ?? 0) + 1 }} de {{ $checkCount }}</p>
                @endif
                <fieldset class="academy-question">
                    <legend>{{ $check['question'] }}</legend>
                    @foreach ($check['options'] as $option => $text)
                        <label class="academy-answer">
                            <input type="radio" name="answer" value="{{ $option }}" required>
                            <span>{{ $text }}</span>
                        </label>
                    @endforeach
                </fieldset>
                <button class="academy-button" type="submit">Comprobar respuesta</button>
            </form>
        @endif
        @if (isset($lesson['checks']) && ($progress?->step > 0 || $progress?->corrections > 0))
            <form method="post" action="{{ route('training.restart', [$workspace, $lessonKey]) }}" class="academy-actions">
                @csrf
                <input type="hidden" name="revision" value="{{ $progress->revision }}">
                <button class="academy-button academy-button--quiet" type="submit">Reiniciar mi práctica</button>
            </form>
        @endif
    </section>
@endsection
