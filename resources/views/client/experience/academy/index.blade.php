@extends('layouts.dashboard')

@section('title', 'MAXIMO Academy — Clientes | MAXIMO WMS')
@section('topbar_title', 'MAXIMO Academy — Clientes')

@section('content')
    <div class="academy">
        <header class="academy-header surface-card">
            <x-module-icon name="academy" class="academy-header-icon" />
            <div>
                <h1>MAXIMO Academy — Clientes</h1>
                <p>Aprende a consultar existencias, preparar pedidos y seguir las operaciones de tu empresa.</p>
            </div>
        </header>

        <section class="academy-reference surface-card" aria-labelledby="client-academy-progress">
            <h2 id="client-academy-progress">Mi progreso</h2>
            <p>{{ $summary['completed'] }} de {{ $summary['total'] }} módulos completados · {{ $summary['challenges_completed'] }} de {{ $summary['challenges_total'] }} retos superados.</p>
            @if ($summary['total'] > 0)
                <progress class="w-full h-2 accent-teal-700" aria-label="Módulos completados" value="{{ $summary['completed'] }}" max="{{ $summary['total'] }}"></progress>
            @endif
        </section>

        <section aria-labelledby="client-academy-modules">
            <div class="academy-section-title"><h2 id="client-academy-modules">Módulos</h2></div>
            <div class="academy-grid">
                @forelse ($modules as $slug => $module)
                    @php($attempt = $attempts->get($slug))
                    <article class="academy-card surface-card">
                        <span class="academy-card-icon" aria-hidden="true"><x-module-icon :name="$module['icon']" /></span>
                        <div>
                            <h3><a href="{{ route('client-portal.academy.show', $slug) }}">{{ $module['title'] }}</a></h3>
                            <p>{{ $module['summary'] }}</p>
                            @if ($attempt?->assessment_passed_at)
                                <small>Evaluación superada</small>
                            @elseif ($attempt)
                                <small>En curso</small>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="academy-empty surface-card">Los módulos se mostrarán aquí cuando estén publicados.</p>
                @endforelse
            </div>
        </section>

        <section class="academy-reference surface-card" aria-labelledby="client-academy-challenges">
            <h2 id="client-academy-challenges">Retos formativos opcionales</h2>
            <ul class="list-disc ps-6">
                @forelse (array_filter($modules, fn ($module) => isset($module['challenge'])) as $slug => $module)
                    <li>
                        <a class="academy-link" href="{{ route('client-portal.academy.show', $slug) }}#reto-formativo">{{ $module['challenge']['title'] }}</a>
                        @if ($attempts->get($slug)?->challenge_completed_at) <small>Superado</small> @endif
                    </li>
                @empty
                    <li>Aún no hay retos publicados.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
