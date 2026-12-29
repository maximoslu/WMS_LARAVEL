@php
    use App\Services\ClientExperience\ExperienceStatistics;
    $orders = $statistics['counters']->get(ExperienceStatistics::ORDER_SUBMITTED);
    $formTiming = $statistics['counters']->get(ExperienceStatistics::ORDER_FORM_DURATION);
    $survey = $statistics['counters']->get(ExperienceStatistics::SATISFACTION);
    $metrics = [
        'Titulares que accedieron' => $statistics['adoption']->accounts,
        'Empresas con acceso registrado' => $statistics['adoption']->companies,
        'Módulos aprobados por titulares' => $statistics['training'],
        'Pedidos enviados por titulares' => $orders->samples ?? 0,
        'Envíos de pedido con errores de validación' => $statistics['counters']->get(ExperienceStatistics::ORDER_VALIDATION)->samples ?? 0,
        'Importaciones XLSX confirmadas' => $statistics['counters']->get(ExperienceStatistics::IMPORT_CONFIRMED)->samples ?? 0,
        'Consultas abiertas por titulares' => $statistics['questions'],
        'Consultas en los 30 días anteriores' => $statistics['previous_questions'],
    ];
    $visitLabels = ['dashboard' => 'Inicio', 'client-portal' => 'Servicios del portal', 'stock' => 'Existencias', 'pedidos' => 'Pedidos', 'albaranes-cliente' => 'Albaranes'];
@endphp

<section class="portal-panel" aria-labelledby="experience-statistics-title">
    <header class="portal-panel-head">
        <div><h2 id="experience-statistics-title">Uso y autonomía del portal</h2>
        <p class="experience-muted">{{ $statistics['start']->format('d/m/Y') }} a {{ $statistics['end']->format('d/m/Y') }} · Datos agregados</p></div>
    </header>
    <dl class="experience-welcome-grid experience-statistics">
        @foreach ($metrics as $label => $count)
            <div class="experience-tile"><dt>{{ $label }}</dt><dd>{{ number_format($count, 0, ',', '.') }}</dd></div>
        @endforeach
        <div class="experience-tile">
            <dt>Tiempo medio del servidor al enviar un pedido</dt>
            <dd>{{ $orders?->samples ? number_format($orders->total / $orders->samples, 0, ',', '.').' ms' : 'Sin muestra' }}</dd>
        </div>
        <div class="experience-tile">
            <dt>Tiempo medio entre abrir y enviar el formulario</dt>
            <dd>{{ $formTiming?->samples ? gmdate('i:s', (int) round($formTiming->total / $formTiming->samples / 1000)) : 'Sin muestra' }}</dd>
            @if ($formTiming?->samples)<p class="experience-muted">Minutos y segundos · {{ $formTiming->samples }} formularios completados en hasta 30 minutos</p>@endif
        </div>
        <div class="experience-tile">
            <dt>Facilidad percibida</dt>
            <dd>{{ $survey?->samples ? number_format($survey->total / $survey->samples, 1, ',', '.').' / 5' : 'Sin respuestas' }}</dd>
            @if ($survey?->samples)<p class="experience-muted">{{ $survey->samples }} respuestas voluntarias</p>@endif
        </div>
    </dl>
    <h3>Visitas a las funciones</h3>
    <p class="experience-muted">{{ $statistics['activity_start']->format('d/m/Y') }} a {{ $statistics['activity_end']->format('d/m/Y T') }} · Registro de actividad</p>
    <ul class="portal-list">
        @foreach ($visitLabels as $key => $label)<li><span>{{ $label }}</span><strong>{{ number_format($statistics['visits']->get($key, 0), 0, ',', '.') }}</strong></li>@endforeach
    </ul>
    <p class="experience-muted">Pedidos, validaciones, importaciones y valoraciones se cuentan desde la activación de G2. Las consultas reflejan el canal del portal. El volumen de otros canales requiere su propia fuente.</p>
</section>
