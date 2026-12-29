@extends('layouts.dashboard')

@section('title', 'Mi experiencia | MAXIMO WMS')
@section('topbar_title', 'Mi experiencia')

@section('content')
    @php
        $preferences = $experience['preferences'] ?? [];
        $progress = $experience['progress'] ?? [];
        $latestAchievement = collect($progress['achievements'] ?? [])->where('earned', true)->sortByDesc('earned_at')->first();
    @endphp

    <div class="client-portal">
        <section class="portal-hero" aria-labelledby="experience-title">
            <div>
                <p class="portal-eyebrow">{{ auth()->user()->client->name }}</p>
                <h1 id="experience-title">MAXIMO Experience</h1>
                <p>Tu formación, tus reconocimientos y tus preferencias.</p>
            </div>
            <div class="portal-hero-actions">
                <a class="portal-button portal-button--light" href="{{ route('dashboard') }}">Volver al portal</a>
                @if (Route::has('client-portal.academy.index'))
                    <a class="portal-button portal-button--outline" href="{{ route('client-portal.academy.index') }}"><x-module-icon name="academy" /> Academy</a>
                @endif
            </div>
        </section>

        @if (session('status'))
            <p class="alert alert-success" role="status">{{ session('status') }}</p>
        @endif
        @if (session('warning'))
            <p class="alert alert-error" role="alert">{{ session('warning') }}</p>
        @endif

        <div class="portal-grid">
            <section class="portal-panel" aria-labelledby="experience-progress-title">
                <header class="portal-panel-head"><h2 id="experience-progress-title">Mi nivel</h2></header>
                @if ($progress['enabled'] ?? false)
                    @include('client.experience.level', ['progress' => $progress])
                @elseif ($progress !== [])
                    <p class="experience-muted">El reconocimiento está desactivado. Tu historial se conserva.</p>
                @else
                    <p class="experience-muted">El nivel no está disponible en este momento.</p>
                @endif
            </section>
            <section class="portal-panel" aria-labelledby="experience-preferences-title">
                <header class="portal-panel-head"><h2 id="experience-preferences-title">Preferencias</h2></header>
                @if ($preferences !== [])
                    <form class="portal-form" method="POST" action="{{ route('client-portal.experience.preferences') }}">
                        @csrf
                        @method('PUT')
                        @foreach (['gamification_enabled' => 'Participar en el programa de reconocimiento', 'show_progress' => 'Mostrar mi progreso en la portada', 'show_reflection' => 'Mostrar la reflexión del día', 'animations' => 'Permitir transiciones de reconocimiento'] as $setting => $label)
                            <input type="hidden" name="{{ $setting }}" value="0">
                            <label class="portal-choice">
                                <input name="{{ $setting }}" value="1" type="checkbox" @checked(old($setting, $preferences[$setting]))>
                                {{ $label }}
                            </label>
                            @error($setting)<span class="alert alert-error">{{ $message }}</span>@enderror
                        @endforeach
                        <div class="portal-form-actions"><button class="button-primary" type="submit">Guardar preferencias</button></div>
                    </form>
                @else
                    <p class="experience-muted">Las preferencias no están disponibles en este momento.</p>
                @endif
            </section>
        </div>

        @if (! empty($progress['achievements']))
            <section class="portal-panel" aria-labelledby="experience-achievements-title">
                <header class="portal-panel-head"><h2 id="experience-achievements-title">Mis logros</h2></header>
                <ul class="experience-achievements">
                    @foreach ($progress['achievements'] as $achievement)
                        <li @class(['experience-tile', 'experience-achievement--earned' => $achievement['earned']])
                            @if (($preferences['animations'] ?? false) && $achievement['earned_at'] && $achievement['key'] === ($latestAchievement['key'] ?? null))
                                data-experience-new-achievement="{{ $achievement['key'] }}" data-earned-at="{{ $achievement['earned_at'] }}"
                            @endif
                        >
                            <div class="experience-level-heading">
                                <span class="experience-medal" aria-hidden="true"><x-module-icon :name="\App\Support\ExperienceIcons::for($achievement['icon'])" /></span>
                                <div>
                                    <h3>{{ $achievement['label'] }}</h3>
                                    <span class="experience-achievement-status">
                                        {{ $achievement['earned'] ? 'Obtenido' : (($achievement['available'] ?? true) ? 'Disponible' : 'Aún no disponible') }}
                                    </span>
                                </div>
                            </div>
                            <p>{{ $achievement['description'] }}</p>
                            <p class="experience-muted">{{ $achievement['criterion'] }}</p>
                            @if ($achievement['earned_at'])
                                <time datetime="{{ $achievement['earned_at'] }}">{{ \Carbon\CarbonImmutable::parse($achievement['earned_at'])->setTimezone('Europe/Madrid')->format('d/m/Y') }}</time>
                            @endif
                            @if ($achievement['points'] > 0)
                                <p>{{ $achievement['points'] }} puntos asociados</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($progress !== [])
            <section class="portal-panel" aria-labelledby="experience-history-title">
                <header class="portal-panel-head"><h2 id="experience-history-title">Historial de reconocimientos</h2></header>
                <ul class="portal-list">
                    @forelse ($progress['history'] as $event)
                        <li>
                            <span class="portal-list-title">
                                <strong>{{ $event['label'] }}</strong>
                                @if ($event['earned_at'])
                                    <time datetime="{{ $event['earned_at'] }}">{{ \Carbon\CarbonImmutable::parse($event['earned_at'])->setTimezone('Europe/Madrid')->format('d/m/Y · H:i') }}</time>
                                @endif
                            </span>
                            <span class="experience-score">+{{ $event['points'] }} puntos</span>
                        </li>
                    @empty
                        <li class="portal-empty">Tu historial aparecerá cuando obtengas tu primer reconocimiento.</li>
                    @endforelse
                </ul>
                <p class="experience-muted">Los puntos reconocen el aprendizaje y las buenas prácticas. Carecen de valor monetario.</p>
            </section>
        @endif

        <section class="portal-panel" aria-labelledby="experience-survey-title">
            <header class="portal-panel-head"><h2 id="experience-survey-title">Valorar el portal</h2></header>
            <form class="portal-form" method="POST" action="{{ route('client-portal.experience.survey') }}">
                @csrf
                <div class="portal-form-actions">
                    <label for="experience-rating">¿Te ha resultado fácil hacer tus gestiones?</label>
                    <select id="experience-rating" name="rating" required>
                        <option value="">Elige una valoración</option>
                        <option value="5">5 · Muy fácil</option>
                        <option value="4">4 · Fácil</option>
                        <option value="3">3 · Aceptable</option>
                        <option value="2">2 · Difícil</option>
                        <option value="1">1 · Muy difícil</option>
                    </select>
                    <button class="button-secondary" type="submit">Enviar valoración</button>
                </div>
                @error('rating')<p class="alert alert-error">{{ $message }}</p>@enderror
            </form>
        </section>
    </div>
@endsection
