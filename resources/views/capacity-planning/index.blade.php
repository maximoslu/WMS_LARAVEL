@extends('layouts.dashboard')

@section('title', 'Planificación logística | MAXIMO WMS')
@section('topbar_title', 'Planificación logística')

@push('head')
    @vite('resources/js/capacity-planning/index.js')
@endpush

@section('content')
    <div class="cp" data-capacity-form data-items-url="{{ route('capacity-planning.index') }}">
        <x-breadcrumbs :items="[['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'], ['label' => 'Gestión'], ['label' => 'Planificación logística']]" />
        <header class="cp-heading">
            <h1>Planificación logística</h1>
            <p>Estudia incorporaciones de clientes y referencias. Compara el encaje por nave, la saturación prevista y las necesidades de personal y equipos.</p>
            <p>La simulación consulta la ocupación, las capacidades y los perfiles registrados. Las cantidades, los turnos y los parámetros que introduzcas solo se guardan en el escenario.</p>
        </header>

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form action="{{ route('capacity-planning.store') }}" method="POST" class="cp-form">
            @csrf
            <section class="cp-panel">
                <h2>Perfil de mercancía</h2>
                <fieldset class="cp-field-group">
                    <legend>Escenario</legend>
                    <div class="cp-fields">
                        <label class="cp-wide">Nombre del escenario <input name="name" maxlength="100" required value="{{ old('name') }}" placeholder="Ej. Incorporación 200 palés"></label>
                    </div>
                </fieldset>
                <fieldset class="cp-field-group">
                    <legend>Cliente y artículo</legend>
                    <div class="cp-fields">
                        <label>Cliente WMS <select name="client_id" id="cp-client">
                            <option value="">Cliente nuevo · supuesto</option>
                            @foreach ($clients as $client)
                                <option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>{{ $client->name }}</option>
                            @endforeach
                        </select></label>
                        <label>Buscar SKU exacto <input id="cp-sku" type="search" maxlength="100" placeholder="En el cliente seleccionado"></label>
                        <label>Artículo WMS <select name="item_id" id="cp-item" data-selected="{{ old('item_id') }}"><option value="">Sin artículo</option></select></label>
                    </div>
                </fieldset>
                <fieldset class="cp-field-group">
                    <legend>Características logísticas</legend>
                    <div class="cp-fields">
                        <label>Modo del escenario <select name="mode">
                            <option value="pallets" @selected(old('mode') !== 'units')>Palés completos</option>
                            <option value="units" @selected(old('mode') === 'units')>Unidades</option>
                        </select></label>
                        <label>Unidades por palé o recipiente <input type="number" name="units_per_pallet" min="1" max="100000" required value="{{ old('units_per_pallet', 120) }}"></label>
                        <label>Lotes simultáneos <input type="number" name="lots" min="1" max="128" required value="{{ old('lots', 4) }}"></label>
                    </div>
                </fieldset>
                <fieldset class="cp-field-group">
                    <legend>Dimensiones y peso</legend>
                    <div class="cp-fields">
                        <label>Largo (mm) <input type="number" name="length_mm" min="1" max="30000" required value="{{ old('length_mm', 1200) }}"></label>
                        <label>Ancho (mm) <input type="number" name="width_mm" min="1" max="30000" required value="{{ old('width_mm', 800) }}"></label>
                        <label>Alto (mm) <input type="number" name="height_mm" min="1" max="30000" required value="{{ old('height_mm', 1450) }}"></label>
                        <label>Peso bruto (g) <input type="number" name="weight_g" min="1" max="100000000" value="{{ old('weight_g', 420000) }}"></label>
                    </div>
                </fieldset>
                <fieldset class="cp-field-group">
                    <legend>Restricciones de almacenamiento</legend>
                    <div class="cp-fields">
                        <label>Orientación <select name="orientation"><option value="upright">Vertical</option><option value="flat" @selected(old('orientation') === 'flat')>Horizontal</option></select></label>

                        <label>Tipo de hueco <input name="location_type" maxlength="40" required value="{{ old('location_type', 'rack') }}"></label>
                        <label>Familia logística <input name="family" maxlength="100" value="{{ old('family') }}" placeholder="Si aplica"></label>
                    </div>
                </fieldset>
                <div class="cp-checks">
                    <label><input type="checkbox" name="allow_future_scope" value="1" @checked(old('allow_future_scope'))> Suponer habilitación futura del cliente nuevo en naves compartidas</label>
                    <label><input type="checkbox" name="mix_lots" value="1" @checked(old('mix_lots'))> Permitir mezcla de lotes del mismo cliente en un hueco</label>
                </div>
                <p id="cp-profile-status" role="status">El perfil logístico del WMS aporta modo y equivalencia cuando existen. Las medidas del palé, lotes y mezcla son supuestos del escenario.</p>
            </section>

            <section class="cp-panel">
                <h2>Entradas, salidas y recursos</h2>
                <p>Usa la unidad del modo elegido. Se calcula el máximo diario antes de aplicar las salidas.</p>
                <fieldset class="cp-field-group">
                    <legend>Volumen de mercancía</legend>
                    <div class="cp-fields">
                        @foreach ([
                            ['initial', 'Carga inicial', 200, 0, 1000000],
                            ['receipts', 'Entradas por jornada', 20, 0, 1000000],
                            ['shipments', 'Salidas por jornada', 10, 0, 1000000],
                        ] as [$field, $label, $default, $minimum, $maximum])
                            <label>{{ $label }} <input type="number" name="{{ $field }}" min="{{ $minimum }}" max="{{ $maximum }}" required value="{{ old($field, $default) }}"></label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="cp-field-group">
                    <legend>Horizonte temporal</legend>
                    <div class="cp-fields">
                        <label>Jornadas proyectadas <input type="number" name="days" min="1" max="60" required value="{{ old('days', 10) }}"></label>
                        <label>Inicio <input name="starts_on" type="date" required value="{{ old('starts_on', now()->addDay()->toDateString()) }}"></label>
                    </div>
                </fieldset>
                <fieldset class="cp-field-group">
                    <legend>Personal y equipos</legend>
                    <div class="cp-fields">
                        @foreach ([
                            ['workers', 'Operarios por turno', 2, 1, 250],
                            ['equipment', 'Equipos disponibles', 1, 1, 250],
                            ['shift_minutes', 'Turno útil (min)', 420, 1, 1440],
                            ['cutoff_minutes', 'Corte desde el inicio (min)', 360, 1, 1440],
                        ] as [$field, $label, $default, $minimum, $maximum])
                            <label>{{ $label }} <input type="number" name="{{ $field }}" min="{{ $minimum }}" max="{{ $maximum }}" required value="{{ old($field, $default) }}"></label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="cp-field-group">
                    <legend>Tiempos de manipulación</legend>
                    <div class="cp-fields">
                        <label>Manipulación por entrada (min) <input type="number" step="0.1" name="unload_minutes" min="0.1" max="600" required value="{{ old('unload_minutes', 6) }}"></label>
                        <label>Manipulación por salida (min) <input type="number" step="0.1" name="pick_minutes" min="0.1" max="600" required value="{{ old('pick_minutes', 8) }}"></label>
                    </div>
                </fieldset>
                <fieldset class="cp-field-group">
                    <legend>Desplazamiento</legend>
                    <div class="cp-fields">
                        <label>Velocidad (m/min) <input type="number" step="0.1" name="speed_m_min" min="1" max="300" required value="{{ old('speed_m_min', 60) }}"></label>
                    </div>
                </fieldset>
                <p>Sin una medición de recorrido, los tiempos solo incluyen manipulación y son un mínimo estimado.</p>
            </section>

            <section class="cp-panel">
                <h2>Naves y distribución</h2>
                <div class="cp-fields">
                    <label>Zona requerida <input name="zone" maxlength="100" value="{{ old('zone') }}" placeholder="Cualquiera"></label>
                    <label>Zona excluida en la simulación <input name="excluded_zone" maxlength="100" value="{{ old('excluded_zone') }}" placeholder="Ninguna"></label>
                </div>
                <div class="cp-sites">
                    @forelse ($warehouses as $warehouse)
                        <div>
                            <label class="cp-inline">
                                <input name="warehouse_ids[]" value="{{ $warehouse->id }}" type="checkbox"
                                    @checked(in_array($warehouse->id, old('warehouse_ids', $warehouses->count() <= 2 ? $warehouses->modelKeys() : [])))>
                                {{ $warehouse->name }} <small>{{ $warehouse->code }}</small>
                            </label>
                            <label>Distribución de {{ $warehouse->name }}
                                <select name="layouts[{{ $warehouse->id }}]">
                                    <option value="">Plano vigente o ubicación sin coordenadas</option>
                                    @foreach ($plans->get($warehouse->id, collect())->where('scenario', '<>', '') as $plan)
                                        <option value="{{ $plan->id }}" @selected(old('layouts.'.$warehouse->id) == $plan->id)>{{ $plan->scenario }} · v{{ $plan->version }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <details>
                                <summary>Recorrido medido</summary>
                                <label>Ida y vuelta (m) <input type="number" step="0.1" name="routes[{{ $warehouse->id }}][metres]" min="0.1" max="100000" value="{{ old('routes.'.$warehouse->id.'.metres') }}"></label>
                                <label>Referencia del recorrido <input name="routes[{{ $warehouse->id }}][reference]" maxlength="160" value="{{ old('routes.'.$warehouse->id.'.reference') }}" placeholder="Plano validado o medición in situ"></label>
                            </details>
                        </div>
                    @empty
                        <p>No tienes naves habilitadas para leer la ocupación completa.</p>
                    @endforelse
                </div>
                <button class="cp-primary" type="submit" @disabled($warehouses->isEmpty())>Calcular y guardar escenario</button>
            </section>
        </form>

        @if ($scenarios->isNotEmpty())
            <section class="cp-panel">
                <h2>Escenarios guardados</h2>
                <ul class="cp-history">
                    @foreach ($scenarios as $scenario)
                        <li><a href="{{ route('capacity-planning.show', $scenario) }}">{{ $scenario->name }}</a> <span>{{ $scenario->created_at->format('d/m/Y H:i') }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
