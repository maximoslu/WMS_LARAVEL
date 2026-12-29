@extends('layouts.dashboard')

@section('title', 'Almacén visual | MAXIMO WMS')
@section('topbar_title', 'Almacén visual')

@push('head')
    @vite('resources/js/warehouse-visual/index.js')
@endpush

@section('content')
    <div class="warehouse-visual" data-warehouse-visual data-url="{{ route('warehouse-visual.index') }}" data-token="{{ csrf_token() }}">
        <x-breadcrumbs :items="[['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'], ['label' => 'Stock', 'href' => route('stock.index')], ['label' => 'Almacén visual']]" />

        <header class="wv-heading">
            <div>
                <h1>Plano de almacén</h1>
                <p id="wv-site-note">Consulta ubicaciones, existencias y actividad registrada.</p>
                <a id="wv-setup-link" class="button-secondary" href="#wv-layout" hidden>Configurar el plano de esta nave</a>
                @can('manage-warehouse-structures')
                    <a id="wv-designer-link" class="button-secondary" href="{{ route('warehouse-designer.index') }}"
                       data-target="{{ route('warehouse-designer.show', 0) }}" hidden>Abrir Diseñador de nave</a>
                @endcan
            </div>
            <label>Nave
                <select id="wv-warehouse" @disabled($warehouses->isEmpty())>
                    @forelse ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }} · {{ $warehouse->code }}</option>
                    @empty
                        <option value="">Sin naves habilitadas</option>
                    @endforelse
                </select>
            </label>
        </header>

        <div id="wv-metrics" class="wv-metrics" aria-label="Ocupación de la nave"></div>

        <div class="wv-surface">
            <form class="wv-filters" id="wv-filters">
                <label>Cliente <select name="client" id="wv-client"><option value="">Todos</option></select></label>
                <label>Artículo <input name="sku" placeholder="SKU" maxlength="100"></label>
                <label>Lote <input name="lot" placeholder="Buscar lote" maxlength="100"></label>
                <label>Matrícula <input name="label" placeholder="Código de matrícula" maxlength="100"></label>
                <label>ABC <select name="abc"><option value="">Todas</option><option>A</option><option>B</option><option>C</option></select></label>
                <button type="submit" class="wv-primary">Filtrar</button>
                <button type="reset">Limpiar</button>
            </form>

            <p id="wv-status" class="wv-status" role="status"></p>
            <div class="wv-match-results" id="wv-matches" hidden>
                <label>Ubicaciones coincidentes
                    <select id="wv-match-location"></select>
                </label>
                <button type="button" class="wv-primary" id="wv-locate-match" disabled>Localizar ubicación</button>
                <p id="wv-match-note" class="wv-status" hidden>Sin coordenadas en este plano. Se abre la ficha de ubicación.</p>
            </div>

            <div class="wv-workspace" id="wv-workspace" hidden>
                <div class="wv-plan">
                    <div class="wv-toolbar">
                        <div class="wv-segment" aria-label="Vista">
                            <button type="button" id="wv-2d" aria-pressed="true">Plano 2D</button>
                            <button type="button" id="wv-3d" aria-pressed="false">Vista 3D</button>
                        </div>
                        <label>Nivel <select id="wv-level"><option value="">Todos</option></select></label>
                        <label>Capa <select id="wv-layer">
                            <option value="state">Estado</option><option value="client">Cliente</option><option value="occupation">Ocupación</option>
                            <option value="capacity" id="wv-capacity-layer" hidden disabled>Capacidad acreditada</option>
                            <option value="heat">Actividad</option><option value="abc">ABC</option>
                        </select></label>
                        <label class="wv-check"><input type="checkbox" id="wv-structure" checked> Estructura</label>
                    </div>
                    <div class="wv-stage">
                        <canvas id="wv-canvas" tabindex="0" aria-label="Plano interactivo. Usa las flechas para desplazar y las teclas más y menos para ampliar. El selector Ubicación permite acceder a cada ficha."></canvas>
                        <div class="wv-stage-buttons" aria-label="Controles del plano">
                            <button type="button" id="wv-turn-left" hidden title="Girar a la izquierda" aria-label="Girar a la izquierda">↶</button>
                            <button type="button" id="wv-turn-right" hidden title="Girar a la derecha" aria-label="Girar a la derecha">↷</button>
                            <button type="button" id="wv-zoom-in" title="Acercar" aria-label="Acercar">+</button>
                            <button type="button" id="wv-zoom-out" title="Alejar" aria-label="Alejar">−</button>
                            <button type="button" id="wv-fit" title="Ajustar plano" aria-label="Ajustar plano">⌗</button>
                        </div>
                        <div id="wv-stage-label" class="wv-stage-label"></div>
                    </div>
                    <div id="wv-legend" class="wv-legend" aria-label="Leyenda"></div>
                </div>

                <aside class="wv-detail" aria-label="Ficha de ubicación">
                    <div class="wv-detail-head">
                        <h2>Ubicación</h2>
                        <select id="wv-location" aria-label="Buscar ubicación por código"><option value="">Selecciona un hueco</option></select>
                    </div>
                    <div id="wv-capacity-location" class="wv-capacity-location" hidden></div>
                    <div id="wv-detail" class="wv-detail-body" aria-live="polite" tabindex="-1">
                        <p>Selecciona un hueco del plano para consultar su mercancía.</p>
                    </div>
                </aside>
            </div>

        </div>

        <div class="wv-bottom">
            <details class="wv-surface wv-section" id="wv-capacity" hidden>
                <summary>Capacidad operativa</summary>
                <p>Medidas acreditadas y ocupación física de la nave, con las reservas ya incluidas en el stock. Consulta independiente de los filtros del plano.</p>
                <div class="wv-form">
                    <label>Ámbito
                        <select id="wv-capacity-scope">
                            <option value="warehouse">Nave</option>
                            <option value="zones">Zona</option>
                            <option value="aisles">Calle</option>
                        </select>
                    </label>
                    <label id="wv-capacity-group-label" hidden>Seleccionar zona o calle
                        <select id="wv-capacity-group"></select>
                    </label>
                    <button type="button" id="wv-capacity-refresh">Actualizar capacidad</button>
                </div>
                <p id="wv-capacity-status" aria-live="polite"></p>
                <div id="wv-capacity-summary"></div>
            </details>

            <details class="wv-surface wv-section" id="wv-activity">
                <summary>Histórico y reproducción</summary>
                <form id="wv-activity-form" class="wv-form">
                    <label>Desde <input type="date" name="from"></label>
                    <label>Hasta <input type="date" name="until"></label>
                    <label>Métrica <select name="metric"><option value="events">Movimientos registrados</option><option value="units">Valor absoluto del delta de unidades</option></select></label>
                    <button class="wv-primary" type="submit">Consultar actividad</button>
                </form>
                <div id="wv-playback" class="wv-playback" hidden>
                    <button type="button" id="wv-prev" aria-label="Movimiento anterior">←</button>
                    <button type="button" id="wv-play">Reproducir</button>
                    <button type="button" id="wv-next" aria-label="Movimiento siguiente">→</button>
                    <input type="range" id="wv-time" min="0" max="0" value="0" aria-label="Movimiento del período">
                    <button type="button" id="wv-clear-play">Quitar del plano</button>
                </div>
                <p id="wv-event"></p>
                <div id="wv-tasks"></div>
            </details>

            <details class="wv-surface wv-section" id="wv-layout">
                <summary>Planos, versiones y naves</summary>
                <div class="wv-form">
                    <label>Distribución <select id="wv-scenario"><option value="">Plano vigente</option></select></label>
                    <label>Versión <select id="wv-version"><option value="">Última</option></select></label>
                    <label>Comparar con otra nave
                        <select id="wv-compare"><option value="">Elige una nave</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="button" id="wv-measure">Medir entre huecos</button>
                </div>
                <output id="wv-comparison"></output>
                <p id="wv-distance" aria-live="polite"></p>
                <section id="wv-editor" hidden>
                    <h2>Configurar geometría</h2>
                    <form id="wv-import-form" class="wv-form">
                        <label>Plano JSON en milímetros <input type="file" name="plan" accept=".json,application/json" required></label>
                        <button type="submit">Validar para un escenario</button>
                        <button type="button" id="wv-export-plan">Descargar plano o plantilla JSON</button>
                    </form>
                    <form id="wv-dimensions" class="wv-form">
                        <label>Ancho (mm) <input name="width" type="number" min="1" max="1000000" required></label>
                        <label>Fondo (mm) <input name="depth" type="number" min="1" max="1000000" required></label>
                        <label>Altura (mm) <input name="height" type="number" min="1" max="100000" required></label>
                        <label>Origen de las medidas <input name="source" placeholder="Plano o levantamiento medido" maxlength="160" required></label>
                        <button type="submit">Aplicar medidas</button>
                    </form>
                    <form id="wv-feature" class="wv-form">
                        <label>Elemento <select name="feature"><option value="">Nuevo elemento</option></select></label>
                        <label>Tipo <select name="type"><option value="zone">Zona</option><option value="aisle">Calle</option><option value="rack">Estantería</option><option value="dock">Muelle</option><option value="slot">Hueco</option></select></label>
                        <label>Nombre <input name="label" maxlength="64"></label>
                        <label>Ubicación WMS <select name="location_id"><option value="">Sin asociación</option></select></label>
                        <label>X (mm) <input name="x" type="number" min="0" required></label>
                        <label>Y (mm) <input name="y" type="number" min="0" required></label>
                        <label>Cota Z (mm) <input name="z" type="number" min="0" value="0" required></label>
                        <label>Ancho (mm) <input name="width" type="number" min="1" required></label>
                        <label>Fondo (mm) <input name="depth" type="number" min="1" required></label>
                        <label>Altura (mm) <input name="height" type="number" min="0" value="0" required></label>
                        <button type="button" id="wv-place">Marcar origen en 2D</button>
                        <button type="submit">Aplicar elemento</button>
                        <button type="button" id="wv-remove">Quitar elemento</button>
                    </form>
                    <form id="wv-save-form" class="wv-form">
                        <label>Nombre de nuevo escenario <input name="new_scenario" maxlength="64" placeholder="Opcional"></label>
                        <button type="submit" class="wv-primary">Guardar nueva versión</button>
                        <button type="button" id="wv-discard">Descartar borrador</button>
                    </form>
                    <p id="wv-editor-status" role="status"></p>
                </section>
            </details>
        </div>
    </div>
@endsection
