@extends('layouts.dashboard')

@section('title', $lesson['title'].' | MAXIMO Academy — Clientes')
@section('topbar_title', 'MAXIMO Academy — Clientes')

@section('content')
    @php($feedback = session('academy_feedback', []))
    <div class="academy">
        <nav class="academy-breadcrumbs" aria-label="Ubicación en la Academia">
            <a class="academy-link" href="{{ route('client-portal.academy.index') }}">MAXIMO Academy — Clientes</a>
        </nav>

        <header class="academy-header surface-card">
            <div>
                <h1>{{ $lesson['title'] }}</h1>
                <p>{{ $lesson['summary'] }}</p>
            </div>
        </header>

        @if (($feedback['module'] ?? null) === $slug)
            @switch($feedback['result'])
                @case('retry')
                    <p class="alert alert-error" role="status">{{ ($feedback['challenge'] ?? false) ? ($lesson['challenge']['check']['feedback'] ?? '') : $lesson['assessment']['feedback'] }} Inténtalo de nuevo.</p>
                    @break
                @case('stale')
                    <p class="alert alert-error" role="status">El intento cambió. Continúa desde el ejercicio que se muestra ahora.</p>
                    @break
                @case('restarted')
                    <p class="alert alert-success" role="status">Ejercicio reiniciado. Se conservan las evaluaciones y retos ya superados.</p>
                    @break
            @endswitch
        @endif

        @include('client.experience.academy.content')

        <section class="academy-reference surface-card" aria-labelledby="academy-assessment">
            <h2 id="academy-assessment">Evaluación</h2>
            <h3>Ejemplo ficticio</h3>
            <p class="mb-3">{{ $lesson['example'] }}</p>
            @if ($attempt?->passed_in_attempt)
                <p class="alert alert-success" role="status">Evaluación superada. {{ $lesson['assessment']['feedback'] }}</p>
            @else
                @if ($attempt?->assessment_passed_at)<p>Este módulo ya figura como completado en tu progreso.</p>@endif
                @include('client.experience.academy.question', ['check' => $lesson['assessment'], 'answerRoute' => route('client-portal.academy.assessment', $slug)])
            @endif
        </section>

        @isset($lesson['challenge'])
            <section class="academy-reference surface-card" id="reto-formativo" aria-labelledby="academy-challenge">
                <h2 id="academy-challenge">{{ $lesson['challenge']['title'] }}</h2>
                @if (filled($lesson['challenge']['editorial_example'] ?? null))
                    <h3>Ejemplo complementario</h3>
                    <p>{{ $lesson['challenge']['editorial_example'] }}</p>
                @endif
                <h3>Caso ficticio del reto</h3>
                <p class="mb-3">{{ $lesson['challenge']['example'] }}</p>
                @if ($attempt?->challenge_in_attempt)
                    <p class="alert alert-success" role="status">Reto superado. {{ $lesson['challenge']['check']['feedback'] }}</p>
                @elseif ($attempt?->passed_in_attempt)
                    @include('client.experience.academy.question', ['check' => $lesson['challenge']['check'], 'answerRoute' => route('client-portal.academy.challenge', $slug)])
                @else
                    <p>Este reto es opcional. Supera antes la evaluación del módulo.</p>
                @endif
            </section>
        @endisset

        @if ($attempt)
            <form method="post" action="{{ route('client-portal.academy.restart', $slug) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $attempt->revision }}">
                <button class="button-secondary" type="submit">Repetir formación</button>
            </form>
        @endif

        @if ($link)
            <a class="academy-link" href="{{ $link['href'] }}">{{ $link['label'] }} <span aria-hidden="true">→</span></a>
        @endif
    </div>
@endsection
