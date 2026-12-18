@extends('training.layout')

@section('academy-content')
    <header class="academy-header">
        <div>
            <p class="academy-kicker">Práctica · {{ $workspace->lab_name }}</p>
            <h1>{{ $lesson['title'] }}</h1>
            <p>{{ $lesson['mode'] === 'pallets' ? 'Flujo de palés completos' : ($lesson['mode'] === 'units' ? 'Flujo por unidades' : 'Instrucciones generales') }}</p>
        </div>
        <a class="academy-button academy-button--quiet" href="{{ route('training.index', ['workspace' => $workspace->id]) }}">Volver al itinerario</a>
    </header>

    @if (session('training_status') === 'retry')
        <p class="academy-feedback academy-feedback--warning" role="status">{{ $lesson['feedback'] }} Inténtalo de nuevo.</p>
    @elseif (session('training_status') === 'unchanged')
        <p class="academy-feedback" role="status">Ya se registró un intento en esta práctica. Puedes continuar con el estado actual.</p>
    @endif

    <div class="academy-overview academy-overview--top">
        <section class="academy-panel">
            <h2>Cómo actuar</h2>
            <ol>
                @foreach ($lesson['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        </section>
        @if ($lesson['module'] !== 'cliente')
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
        @if ($progress?->completed_at)
            <p class="academy-feedback" role="status">Práctica completada. {{ $lesson['feedback'] }}</p>
            <p>Correcciones de práctica · {{ $progress->corrections }}.</p>
        @else
            <form method="post" action="{{ route('training.respond', [$workspace, $lessonKey]) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $progress?->revision ?? 0 }}">
                <fieldset class="academy-question">
                    <legend>{{ $lesson['question'] }}</legend>
                    @foreach ($lesson['options'] as $option => $text)
                        <label class="academy-answer">
                            <input type="radio" name="answer" value="{{ $option }}" required>
                            <span>{{ $text }}</span>
                        </label>
                    @endforeach
                </fieldset>
                <button class="academy-button" type="submit">Comprobar respuesta</button>
            </form>
        @endif
    </section>
@endsection
