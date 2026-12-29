@php
    $experience = $experience ?? [];
    $progress = $experience['progress'] ?? [];
    $academy = $experience['academy'] ?? [];
    $reflection = ($experience['preferences']['show_reflection'] ?? false) ? ($experience['content']['reflection'] ?? null) : null;
    $recent = collect($progress['achievements'] ?? [])->where('earned', true)->sortByDesc('earned_at')->take(2);
@endphp

@if ($experience !== [])
    <section class="portal-panel experience-welcome" aria-labelledby="experience-welcome-title">
        <header class="portal-panel-head">
            <h2 id="experience-welcome-title">MAXIMO Experience</h2>
            <a href="{{ route('client-portal.experience.show') }}">Mi experiencia <span aria-hidden="true">→</span></a>
        </header>
        <div class="experience-welcome-grid">
            @if ($progress['enabled'] ?? false)
                <div class="experience-tile">
                    @include('client.experience.level', ['progress' => $progress])
                    @if ($recent->isNotEmpty())
                        <p class="experience-recent">Logros recientes</p>
                        <ul class="experience-recent-list">
                            @foreach ($recent as $achievement)
                                <li>{{ $achievement['label'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            @if (Route::has('client-portal.academy.index'))
                <div class="experience-tile">
                    <h3>MAXIMO Academy — Clientes</h3>
                    @if ($academy !== [])
                        <p>{{ $academy['completed'] }} de {{ $academy['total'] }} módulos completados</p>
                        <progress value="{{ $academy['completed'] }}" max="{{ max(1, $academy['total']) }}" aria-label="Módulos de Academy completados"></progress>
                    @endif
                    <a href="{{ route('client-portal.academy.index') }}">Continuar formación <span aria-hidden="true">→</span></a>
                </div>
            @endif
            @if (filled($reflection))
                <div class="experience-tile experience-reflection">
                    <div class="experience-reflection-head">
                        <h3>Reflexión del día</h3>
                        <form method="POST" action="{{ route('client-portal.experience.hide-reflection') }}">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="experience-text-button" aria-label="Ocultar la reflexión del día">Ocultar</button>
                        </form>
                    </div>
                    <figure>
                        <blockquote>{{ $reflection }}</blockquote>
                        <figcaption>
                            <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" alt="" width="106" loading="lazy">
                            <span>Máximo Servicios Logísticos</span>
                        </figcaption>
                    </figure>
                </div>
            @endif
        </div>
    </section>
@endif
