@php
    $level = $progress['level'];
    $next = $progress['next'];
    $points = $progress['points'];
    $levelSpan = $next ? max(1, $next['minimum'] - $level['minimum']) : 1;
@endphp
<div class="experience-level-heading">
    <span class="experience-medal experience-medal--{{ $level['key'] }}" aria-hidden="true"><x-module-icon :name="\App\Support\ExperienceIcons::for($level['icon'])" /></span>
    <div><h3>{{ $level['label'] }}</h3><p>{{ number_format($points, 0, ',', '.') }} puntos de experiencia</p></div>
</div>
@if ($next)
    <progress value="{{ max(0, $points - $level['minimum']) }}" max="{{ $levelSpan }}" aria-label="Progreso hacia {{ $next['label'] }}"></progress>
    <p class="experience-muted">Próximo nivel {{ $next['label'] }} · {{ number_format(max(0, $next['minimum'] - $points), 0, ',', '.') }} puntos pendientes</p>
@endif
