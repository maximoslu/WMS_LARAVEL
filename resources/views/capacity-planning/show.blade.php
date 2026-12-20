@extends('layouts.dashboard')

@section('title', $scenario->name.' | MAXIMO WMS')
@section('topbar_title', 'Planificación de capacidad')

@push('head')
    @vite('resources/js/capacity-planning/index.js')
@endpush

@section('content')
    @php
        $input = $scenario->assumptions;
        $unitLabel = $input['mode'] === 'units' ? 'unidades' : 'palés completos';
        $reasons = [
            'blocked' => 'Bloqueo, cuarentena o inactiva',
            'dedicated' => 'Nave de otro cliente',
            'scope' => 'Sin habilitación acreditada',
            'layout' => 'Fuera de la distribución elegida',
            'unknown' => 'Acreditación o medida pendiente',
            'type' => 'Tipo de hueco incompatible',
            'family' => 'Familia no admitida',
            'dimensions' => 'Dimensiones, altura u orientación incompatibles',
            'unidentified' => 'Ocupación física sin matrículas conciliadas',
            'segregation' => 'Mercancía existente requiere segregación',
            'full' => 'Capacidad agotada',
            'conditional' => 'Habilitación futura supuesta',
            'eligible' => 'Dentro de límites acreditados',
        ];
    @endphp
    <div class="cp" data-capacity-results>
        <x-breadcrumbs :items="[['label' => 'Stock', 'href' => route('stock.index')], ['label' => 'Planificar capacidad', 'href' => route('capacity-planning.index')], ['label' => $scenario->name]]" />
        <header class="cp-heading cp-split">
            <div>
                <h1>{{ $scenario->name }}</h1>
                <p>{{ $input['client_name'] ?? 'Cliente nuevo' }} · {{ number_format($input['initial'], 0, ',', '.') }} {{ $unitLabel }} de partida · {{ $input['days'] }} jornadas · {{ $input['lots'] }} lotes simultáneos</p>
            </div>
            <a class="cp-primary" href="{{ route('capacity-planning.index') }}">Nuevo escenario</a>
        </header>
        @foreach (['sample', 'source'] as $field)
            @error($field)
                <p class="cp-panel cp-risk" role="alert">{{ $message }}</p>
            @enderror
        @endforeach

        <section class="cp-panel">
            <div class="cp-split">
                <h2>Comparar encaje por nave</h2>
                @if ($history->isNotEmpty())
                    <form action="{{ route('capacity-planning.show', $scenario) }}" method="GET" class="cp-inline">
                        <label>Comparar con <select name="compare">
                            <option value="">Solo este escenario</option>
                            @foreach ($history as $past)
                                <option value="{{ $past->id }}" @selected($compare?->id === $past->id)>{{ $past->name }} · #{{ $past->id }}</option>
                            @endforeach
                        </select></label>
                        <button type="submit">Comparar</button>
                    </form>
                @endif
            </div>
            <div class="cp-table-wrap">
                <table class="cp-table">
                    <thead><tr><th>Escenario y nave</th><th>Plazas disponibles</th><th>Plazas iniciales</th><th>Pico requerido</th><th>Huella acumulada</th><th>Sin encaje en pico</th><th>Primera saturación</th></tr></thead>
                    <tbody>
                        @foreach (array_filter([$scenario, $compare]) as $record)
                            @foreach ($record->projection as $site)
                                <tr>
                                    <th>{{ $site['name'] }}<small>{{ $record->name }} · {{ ($site['plan']['scenario'] ?? '') ?: 'Vigente' }}</small></th>
                                    <td>{{ $site['available'] }} @if ($site['conditional_available'] ?? 0)<small>{{ $site['conditional_available'] }} condicionadas</small>@endif</td>
                                    <td>{{ $site['initial_places'] }}</td><td>{{ $site['peak_places'] }}</td>
                                    <td>{{ number_format($site['peak_footprint_m2'], 2, ',', '.') }} m²</td>
                                    <td @class(['cp-risk' => $site['peak_unplaced'] > 0])>{{ $site['peak_unplaced'] }}</td>
                                    <td>{{ $site['first_saturation'] ?? 'Fuera del horizonte' }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p>La huella suma la base de las cargas del pico. La superficie de planta depende de niveles, pasillos y distribución.</p>
        </section>

        <section class="cp-panel cp-visual">
            <div class="cp-split">
                <h2>Distribución prevista en el pico</h2>
                <div class="cp-inline">
                    <label>Nave <select id="cp-site">@foreach ($scenario->projection as $index => $site)<option value="{{ $index }}">{{ $site['name'] }}</option>@endforeach</select></label>
                    <button id="cp-2d" aria-pressed="true" type="button">Plano 2D</button>
                    <button id="cp-3d" aria-pressed="false" type="button">Vista 3D</button>
                    <label>Nivel <select id="cp-level" aria-label="Nivel del plano"><option value="">Todos</option></select></label>
                </div>
            </div>
            <div class="cp-map">
                <div class="cp-stage">
                    <canvas id="cp-canvas" tabindex="0" aria-label="Distribución prevista. Las flechas desplazan el plano. El selector permite consultar cada hueco."></canvas>
                    <div class="cp-controls">
                        <button id="cp-rotate" type="button" aria-label="Girar la vista" hidden>↻</button>
                        <button id="cp-zoom-in" type="button" aria-label="Acercar">+</button>
                        <button id="cp-zoom-out" type="button" aria-label="Alejar">−</button>
                        <button id="cp-fit" type="button" aria-label="Ajustar plano">⌗</button>
                    </div>
                </div>
                <aside class="cp-map-detail">
                    <label>Ubicación <select id="cp-location"><option value="">Selecciona un hueco</option></select></label>
                    <div id="cp-slot" aria-live="polite">Selecciona un hueco para ver su capacidad y restricciones.</div>
                    <button id="cp-measure" type="button">Estimar distancia en planta</button>
                    <p id="cp-distance" aria-live="polite"></p>
                </aside>
            </div>
            <div class="cp-legend"><span>● Escenario asignado</span><span>● Capacidad residual</span><span>● Hueco excluido</span><span>● Dato pendiente</span></div>
            <p id="cp-source"></p>
        </section>

        @foreach ($scenario->projection as $index => $site)
            <div class="cp-paired" data-site-detail="{{ $index }}" @if ($index > 0) hidden @endif>
                <section class="cp-panel">
                    <h2>Capacidad por zona</h2>
                    <p>Ocupación registrada al {{ \Illuminate\Support\Carbon::parse($site['as_of'])->format('d/m/Y H:i') }}. Aforo acreditado en {{ $site['coverage']['locations_with_accredited_places'] }} de {{ $site['coverage']['locations'] }} huecos.</p>
                    <div class="cp-table-wrap">
                        <table class="cp-table">
                            <thead><tr><th>Zona</th><th>Ocupadas identificadas</th><th>Huecos sin ocupación conocida</th><th>Plazas disponibles</th><th>Asignadas en pico</th></tr></thead>
                            <tbody>
                                @foreach ($site['zones'] as $zone)
                                    <tr><th>{{ $zone['zone'] }}</th><td>{{ $zone['known_occupied'] }}</td><td>{{ $zone['unknown_occupation'] }}</td><td>{{ $zone['available'] }}</td><td>{{ $zone['projected'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <ul class="cp-reasons">
                        @foreach (collect($site['locations'])->countBy('reason') as $reason => $count)
                            <li>{{ $reasons[$reason] ?? $reason }} · <strong>{{ $count }}</strong></li>
                        @endforeach
                    </ul>
                </section>
                <section class="cp-panel">
                    <h2>Jornadas, colas y corte</h2>
                    <p>{{ isset($site['route']['metres'], $site['route']['reference']) ? 'Recorrido declarado: '.$site['route']['metres'].' m · '.$site['route']['reference'] : 'Carga de trabajo mínima, calculada sin tiempo de recorrido.' }} Las parejas operario/equipo atienden primero entradas y luego salidas.</p>
                    <div class="cp-table-wrap">
                        <table class="cp-table">
                            <thead><tr><th>Jornada</th><th>Pico → cierre</th><th>Sin plaza</th><th>Demanda sin saldo</th><th>Fuera de corte</th><th>Cola al cierre E/S</th><th>Parejas mín.</th></tr></thead>
                            <tbody>
                                @foreach ($site['days'] as $day)
                                    <tr><th>{{ $day['date'] }}</th><td>{{ $day['peak_places'] }} → {{ $day['closing_places'] }}
                                        @if ($day['zones'])
                                            <details><summary>Asignación por zona</summary>
                                                @foreach ($day['zones'] as $name => $count)<div>{{ $name }} · {{ $count }}</div>@endforeach
                                            </details>
                                        @endif
                                    </td><td @class(['cp-risk' => $day['unplaced'] > 0])>{{ $day['unplaced'] }}</td><td>{{ $day['out_of_stock'] }}</td><td>{{ $day['work']['late_at_cut'] }}</td><td>{{ implode(' / ', $day['work']['carry']) }}</td><td>{{ $day['work']['minimum_pairs_before_cut'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
                <section class="cp-panel">
                    <h2>Contraste con jornadas observadas</h2>
                    @if ($site['history']['state'] === 'prospect')
                        <p>Sin histórico propio de un cliente nuevo. La proyección usa los flujos declarados.</p>
                    @else
                        <p>{{ $site['history']['days'] }} jornadas con entradas y salidas trazadas en la ventana de treinta días, calendario de Madrid.</p>
                        @if ($site['history']['shipments_with_cutoff'] ?? 0)
                            <p>{{ $site['history']['shipments_after_cutoff'] }} de {{ $site['history']['shipments_with_cutoff'] }} expediciones observadas salieron después del corte en esta nave.</p>
                        @endif
                        @if ($site['history']['state'] === 'observed')
                            <p>Error absoluto medio en {{ $unitLabel }} por jornada. Entradas {{ $site['history']['mae_receipts'] }} · Salidas {{ $site['history']['mae_shipments'] }}.</p>
                        @else
                            <p>Muestra insuficiente para estimar error. Se requieren {{ $site['history']['minimum_days'] }} jornadas comparables.</p>
                        @endif
                        @if ($site['history']['median_elapsed_minutes'] !== null)
                            <p>Mediana observada {{ $site['history']['median_elapsed_minutes'] }} min transcurridos entre inicio y cierre, incluidas pausas.</p>
                        @endif
                    @endif
                    <details>
                        <summary>Contrastar cierres y cortes con CSV</summary>
                        <p>Registra las plazas ocupadas al cierre y las plazas de carga pendientes al corte con el mismo alcance de la simulación. Usa una referencia de evidencia por jornada.</p>
                        <p><a href="{{ route('capacity-planning.calibration.template', [$scenario, $site['warehouse_id']]) }}">Descargar plantilla de esta nave</a></p>
                        <form method="post" enctype="multipart/form-data" action="{{ route('capacity-planning.calibration.compare', [$scenario, $site['warehouse_id']]) }}" class="cp-form">
                            @csrf
                            <label>Origen declarado
                                <select name="source">
                                    <option value="synthetic">Ensayo sintético</option>
                                    <option value="observed">Jornadas observadas</option>
                                </select>
                            </label>
                            <label>Muestra CSV <input type="file" name="sample" accept=".csv,text/csv" required></label>
                            <button type="submit">Calcular error</button>
                        </form>
                    </details>
                </section>
            </div>
        @endforeach

        <details class="cp-panel">
            <summary>Supuestos guardados</summary>
            <dl class="cp-facts">
                <div><dt>Modo de mercancía</dt><dd>{{ $unitLabel }} · {{ ['scenario' => 'supuesto', 'wms_item' => 'artículo WMS', 'wms_client' => 'cliente WMS'][$input['profile_source']] }}</dd></div>
                <div><dt>Equivalencia</dt><dd>{{ $input['units_per_pallet'] }} uds. por palé o recipiente · {{ $input['equivalence_source'] === 'wms_item' ? 'artículo WMS' : 'supuesto' }}</dd></div>
                <div><dt>Medidas del palé o recipiente</dt><dd>{{ $input['length_mm'] }} × {{ $input['width_mm'] }} × {{ $input['height_mm'] }} mm · supuesto</dd></div>
                @if (isset($input['logistics_profile']))
                    <div><dt>Perfil logístico vigente al simular</dt><dd>Contrato v{{ $input['logistics_profile']['schema_version'] }} · revisión {{ substr($input['logistics_profile']['version'], 0, 10) }}</dd></div>
                    @if (count($input['logistics_profile']['article_measurements']))
                        <div><dt>Artículo de catálogo</dt><dd>{{ collect($input['logistics_profile']['article_measurements'])->map(fn ($value, $key) => (['length_mm' => 'largo', 'width_mm' => 'ancho', 'height_mm' => 'alto', 'gross_weight_kg' => 'peso bruto'][$key]).' '.$value.(str_ends_with($key, '_mm') ? ' mm' : ' kg'))->join(' · ') }}</dd></div>
                    @endif
                @endif
                <div><dt>Flujos por jornada</dt><dd>{{ $input['receipts'] }} entradas, {{ $input['shipments'] }} salidas · supuesto</dd></div>
                <div><dt>Personal y equipos</dt><dd>{{ $input['workers'] }} operarios, {{ $input['equipment'] }} equipos, {{ $input['shift_minutes'] }} min por turno · supuesto</dd></div>
            </dl>
        </details>
        <script type="application/json" id="cp-sites">@json($scenario->projection)</script>
        <script type="application/json" id="cp-reasons">@json($reasons)</script>
    </div>
@endsection
