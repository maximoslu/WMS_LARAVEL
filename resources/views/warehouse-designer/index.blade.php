@extends('layouts.dashboard')

@section('title', 'Diseñador de nave | MAXIMO WMS')
@section('topbar_title', 'Diseñador de nave')

@if ($warehouse)
    @push('head')
        @vite('resources/js/warehouse-designer/index.js')
    @endpush
@endif

@section('content')
    <x-breadcrumbs :items="[
        ['label' => 'Naves', 'href' => route('warehouses.index'), 'icon' => 'locations'],
        ['label' => 'Diseñador de nave', 'href' => $warehouse ? route('warehouse-designer.index') : null],
        ...($warehouse ? [['label' => $warehouse->name]] : []),
    ]" />

    @if (! $warehouse)
        <section class="surface-card ops-page-header">
            <h1 class="ops-page-title">Diseñador de nave</h1>
            <p>Selecciona una nave autorizada para dibujar su planta o recuperar un borrador.</p>
            @forelse ($warehouses as $entry)
                <p><a class="button-secondary" href="{{ route('warehouse-designer.show', $entry->id) }}">{{ $entry->name }} · {{ $entry->code }}</a></p>
            @empty
                <p>No tienes naves habilitadas para diseñar.</p>
            @endforelse
            <a class="button-secondary" href="{{ route('warehouses.create') }}">Crear nave</a>
        </section>
    @else
        <div class="wd" data-designer
             data-code="{{ $warehouse->code }}"
             data-state="{{ route('warehouse-designer.state', $warehouse->id) }}"
             data-save="{{ route('warehouse-designer.save', $warehouse->id) }}"
             data-preview="{{ route('warehouse-designer.preview', $warehouse->id) }}"
             data-publish="{{ route('warehouse-designer.publish', $warehouse->id) }}"
             data-retire-preview="{{ route('warehouse-designer.retire-preview', $warehouse->id) }}"
             data-retire="{{ route('warehouse-designer.retire', $warehouse->id) }}"
             data-prefix-preview="{{ route('warehouse-designer.prefix-preview', $warehouse->id) }}"
             data-prefix-apply="{{ route('warehouse-designer.prefix-apply', $warehouse->id) }}"
             data-upload="{{ route('warehouse-designer.upload', $warehouse->id) }}"
             data-assets="{{ route('warehouse-designer.asset', [$warehouse->id, '__ASSET__']) }}"
             data-map="{{ route('warehouse-visual.map', $warehouse->id) }}"
             data-detail="{{ route('warehouse-visual.detail', [$warehouse->id, 0]) }}"
             data-label="{{ route('warehouse-designer.label', [$warehouse->id, 0]) }}"
             data-csrf="{{ csrf_token() }}">
            <header class="wd-heading">
                <div>
                    <p class="wd-eyebrow">{{ $warehouse->code }} <span id="wd-badge">Borrador</span></p>
                    <h1>{{ $warehouse->name }}</h1>
                    <p id="wd-size">Configura las dimensiones de la planta.</p>
                </div>
                <div class="wd-heading-actions">
                    <a href="{{ route('warehouses.edit', $warehouse->id) }}" class="wd-button">Ficha de nave</a>
                    <button id="wd-save" type="button" class="wd-button">Guardar borrador para reinicio</button>
                    <button id="wd-review" type="button" class="wd-primary">Revisar y aplicar</button>
                    @if (\App\Services\WarehouseVisual\WarehouseLocationReset::allows(auth()->user()))
                        <button id="wd-reset" type="button" class="wd-button wd-remove"
                                data-preview="{{ route('warehouse-designer.reset-preview', $warehouse->id) }}"
                                data-execute="{{ route('warehouse-designer.reset', $warehouse->id) }}">Reiniciar ubicaciones</button>
                    @endif
                </div>
            </header>

            @if (\App\Services\WarehouseVisual\WarehouseLocationReset::allows(auth()->user()))
                <dialog id="wd-reset-dialog" class="wd-dialog" aria-labelledby="wd-reset-title">
                    <form id="wd-reset-form">
                        <h2 id="wd-reset-title">Reiniciar ubicaciones · {{ $warehouse->name }}</h2>
                        <p>Las partidas trasladadas quedarán en SIN UBICAR de esta nave. Su historial seguirá disponible.</p>
                        <label for="wd-reset-mode">Después de retirar las ubicaciones actuales</label>
                        <select id="wd-reset-mode" name="mode">
                            <option value="plan">Crearlas desde el último borrador guardado</option>
                            <option value="later">Crearlas posteriormente</option>
                        </select>
                        <button type="button" id="wd-reset-preview" class="wd-button">Previsualizar reinicio</button>
                        <section id="wd-reset-result" aria-live="polite"></section>
                        <fieldset id="wd-reset-confirm" hidden disabled>
                            <legend>Confirmación del reinicio</legend>
                            <p>La previsualización indica qué catálogo generará el borrador. Al confirmar se guardará un respaldo cifrado de esta nave.</p>
                            <label>Escribe el código de la nave, <strong>{{ $warehouse->code }}</strong>
                                <input name="confirmation" type="text" required autocomplete="off">
                            </label>
                            <label><input name="exclusive_window" type="checkbox" required>
                                He detenido las operaciones, importaciones e integraciones de esta nave.
                            </label>
                            <label id="wd-reset-stock-consent" hidden>
                                <input name="confirm_stock" type="checkbox" disabled>
                                {{ \App\Services\Locations\LocationRetirement::CONFIRMATION }}
                            </label>
                        </fieldset>
                        <p id="wd-reset-error" role="alert"></p>
                        <footer class="wd-dialog-actions">
                            <button type="button" class="wd-button" id="wd-reset-cancel">Cerrar</button>
                            <button type="submit" class="wd-button wd-remove" id="wd-reset-apply" hidden disabled>Confirmar reinicio</button>
                        </footer>
                    </form>
                </dialog>
            @endif

            <div class="wd-status" id="wd-status" role="status" aria-live="polite">Cargando plano…</div>
            <section id="wd-link-issues" class="wd-issues" aria-label="Vínculos por resolver" hidden></section>

            <section class="wd-layout" aria-label="Espacio de diseño">
                <aside class="wd-panel wd-library">
                    <h2>Biblioteca</h2>
                    <div class="wd-palette">
                        @foreach ($types as $key => $type)
                            <button type="button" draggable="true" data-object="{{ $key }}" class="wd-object">
                                <span style="--symbol-color:var(--wd-{{ $key }})" aria-hidden="true"></span>{{ $type }}
                            </button>
                        @endforeach
                    </div>
                    <button type="button" id="wd-bulk-aisles" class="wd-button wd-wide">Generar calles</button>
                    <button type="button" id="wd-bulk-racks" class="wd-button wd-wide">Alinear grupo de racks</button>
                    <button type="button" id="wd-bulk-link" class="wd-button wd-wide">Vincular varias ubicaciones</button>
                    <button type="button" id="wd-equivalences" class="wd-button wd-wide">Reorganizar códigos</button>
                    <div class="wd-model-heading"><h3>Modelos de rack</h3><button type="button" id="wd-new-model" class="wd-button">Nuevo</button></div>
                    <div id="wd-models"></div>
                    <div class="wd-history">
                        <label for="wd-history">Historial de borradores</label>
                        <select id="wd-history"><option value="">Último borrador</option></select>
                        <button type="button" id="wd-recover" class="wd-button wd-wide" hidden>Recuperar como borrador</button>
                    </div>
                </aside>

                <div class="wd-work">
                    <div class="wd-toolbar" aria-label="Herramientas del plano">
                        <div class="wd-segment">
                            <button type="button" id="wd-2d" aria-pressed="true">Planta 2D</button>
                            <button type="button" id="wd-3d" aria-pressed="false">Vista 3D</button>
                        </div>
                        <div class="wd-tools">
                            <button type="button" id="wd-undo" title="Deshacer (Ctrl+Z)">Deshacer</button>
                            <button type="button" id="wd-redo" title="Rehacer (Ctrl+Y)">Rehacer</button>
                            <button type="button" id="wd-remove" class="wd-remove" title="Eliminar del plano (Supr)" disabled>Eliminar del plano</button>
                            <button type="button" id="wd-pan" aria-pressed="false">Desplazar</button>
                            <button type="button" id="wd-turn-plan" aria-label="Girar la planta en pantalla">Girar vista</button>
                            <button type="button" id="wd-fit">Ajustar</button>
                            <button type="button" id="wd-pallet-layer" aria-pressed="false">Ocupación en palés</button>
                            <button type="button" id="wd-minus" aria-label="Alejar">−</button>
                            <button type="button" id="wd-plus" aria-label="Acercar">+</button>
                        </div>
                        <div id="wd-camera" class="wd-tools" hidden>
                            <button type="button" id="wd-left" aria-label="Girar cámara a la izquierda">↶</button>
                            <button type="button" id="wd-right" aria-label="Girar cámara a la derecha">↷</button>
                            <button type="button" id="wd-top">Cenital</button>
                            <button type="button" id="wd-iso">Isométrica</button>
                            <label>Nivel <select id="wd-filter-level"><option value="">Todos</option></select></label>
                        </div>
                    </div>
                    <div class="wd-stage" id="wd-stage">
                        <div id="wd-background" class="wd-background" aria-hidden="true"></div>
                        <canvas id="wd-plan" tabindex="0" aria-label="Plano editable de la nave"></canvas>
                        <canvas id="wd-scene" tabindex="0" aria-label="Vista tridimensional de la nave" hidden></canvas>
                        <span class="wd-corner" id="wd-coordinates">Metros · 0,25 m por ajuste</span>
                    </div>
                    <div class="wd-legend" id="wd-stock-legend" aria-label="Leyenda de ocupación">
                        <span><i data-state="free"></i>Libre</span><span><i data-state="occupied"></i>Ocupada</span><span><i data-state="reserved"></i>Reservada</span>
                        <span><i data-state="blocked"></i>Bloqueada</span><span><i data-state="quarantine"></i>Cuarentena</span><span><i data-state="unknown"></i>Inactiva o sin configurar</span>
                    </div>
                    <div class="wd-legend" id="wd-pallet-legend" hidden>
                        <strong>Ocupación de calles de suelo</strong>
                        <span><i data-pallet-state="pending"></i>Vacía o pendiente</span><span><i data-pallet-state="available"></i>Disponible</span>
                        <span><i data-pallet-state="high"></i>Ocupación elevada</span><span><i data-pallet-state="near"></i>Próxima al límite</span>
                        <span><i data-pallet-state="full"></i>Completa o sobreocupada</span>
                    </div>
                    <form id="wd-stock-filters" class="wd-filters">
                        <label>Cliente <select id="wd-client"><option value="">Todos autorizados</option></select></label>
                        <label>Artículo <input id="wd-sku" maxlength="100" placeholder="Referencia"></label>
                        <label>Calle <input id="wd-filter-aisle" maxlength="30"></label>
                        <label>Estado <select id="wd-filter-state"><option value="">Todos</option><option value="free">Libre</option><option value="occupied">Ocupada</option><option value="reserved">Reservada</option><option value="blocked">Bloqueada</option><option value="quarantine">Cuarentena</option><option value="unknown">Inactiva o sin configurar</option></select></label>
                        <button class="wd-button" type="submit">Consultar stock</button>
                    </form>
                </div>

                <aside class="wd-panel wd-inspector">
                    <div class="wd-segment">
                        <button type="button" id="wd-edit-selection" aria-pressed="false">Selección</button>
                        <button type="button" id="wd-edit-room" aria-pressed="true">Nave</button>
                    </div>
                    <form id="wd-room" class="wd-properties">
                        <h2>Propiedades de la nave</h2>
                        <div class="wd-fields">
                            <label>Anchura (m)<input name="width" inputmode="decimal" required></label>
                            <label>Longitud (m)<input name="depth" inputmode="decimal" required></label>
                            <label>Altura útil (m)<input name="height" inputmode="decimal" required></label>
                            <label>Orientación<select name="orientation"><option>N</option><option>E</option><option>S</option><option>O</option></select></label>
                        </div>
                        <label>Acceso principal<input name="access" maxlength="80" placeholder="Indica el acceso"></label>
                        <fieldset class="wd-property-block">
                            <legend>Nomenclatura</legend>
                            <label>Prefijo de ubicaciones
                                <input name="prefix" id="wd-prefix" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="wd-prefix-help wd-prefix-examples">
                            </label>
                            <small id="wd-prefix-help">Identificador utilizado para generar los códigos de las ubicaciones de esta nave. Admite de 1 a 12 letras (A–Z) o números. Se eliminan los espacios en los extremos y se guarda en mayúsculas.</small>
                            <label>Formato<select name="pattern"><option value="MAXIMO">MAXIMO</option></select></label>
                            <small id="wd-prefix-examples" aria-live="polite"></small>
                            <button type="button" class="wd-button" id="wd-review-prefix" disabled>Revisar cambio de prefijo</button>
                        </fieldset>
                        <button type="submit" class="wd-button wd-wide">Aplicar propiedades al borrador</button>
                    </form>
                    <form id="wd-element" class="wd-properties" hidden>
                        <h2>Elemento seleccionado</h2>
                        <fieldset class="wd-property-block">
                            <legend>Identificación</legend>
                            <label>Nombre<input name="label" maxlength="55" required></label>
                            <label>Código operativo<input name="code" maxlength="48" pattern="[A-Za-z0-9\-]+" aria-describedby="wd-element-code" placeholder="Código del plano"></label>
                            <small id="wd-element-code" hidden></small>
                            <button type="button" id="wd-apply-compact-code" class="wd-button" hidden>Usar código sugerido</button>
                            <label id="wd-element-type" hidden>Tipo de elemento<select name="type">
                                <option value="aisle">Calle histórica</option><option value="floor-aisle">Calle de almacenamiento en suelo</option>
                                <option value="rack-aisle">Calle de estanterías</option><option value="traffic">Pasillo de circulación</option>
                            </select></label>
                            <p id="wd-element-type-caption" class="wd-property-caption"></p>
                        </fieldset>
                        <fieldset class="wd-property-block">
                            <legend>Posición y dimensiones</legend>
                            <div class="wd-fields wd-coordinate-fields">
                                <label>X (m)<input name="x" inputmode="decimal" required></label>
                                <label>Y (m)<input name="y" inputmode="decimal" required></label>
                                <label>Anchura (m)<input name="width" inputmode="decimal" required></label>
                                <label>Longitud (m)<input name="depth" inputmode="decimal" required></label>
                                <label><span id="wd-element-height-label">Altura (m)</span><input name="height" inputmode="decimal" required></label>
                                <label>Elevación (m)<input name="z" inputmode="decimal" required></label>
                            </div>
                            <small id="wd-element-height-help" hidden>Usa 0 si la altura útil está pendiente de medir.</small>
                            <div class="wd-fields">
                                <label>Calle<input name="aisle" maxlength="30"></label>
                                <label>Lateral<select name="side"><option value="I">Izquierdo</option><option value="D">Derecho</option><option value="C">Centro</option></select></label>
                            </div>
                            <label>Recorrido<select name="direction"><option value="both">Ambos sentidos</option><option value="forward">Ascendente</option><option value="backward">Descendente</option></select></label>
                            <p class="wd-property-caption" id="wd-element-area"></p>
                        </fieldset>
                        <fieldset class="wd-property-block" id="wd-element-capacity" hidden>
                            <legend>Capacidad operativa</legend>
                            <label>Capacidad máxima en palés
                                <input name="pallet_capacity" type="number" min="1" max="10000000" step="1" disabled aria-describedby="wd-pallet-capacity-help">
                            </label>
                            <small id="wd-pallet-capacity-help">Deja el campo en blanco si la capacidad está pendiente de determinar.</small>
                            <dl class="wd-capacity-facts" aria-live="polite">
                                <div><dt>Ocupación física</dt><dd id="wd-capacity-occupied"></dd></div>
                                <div><dt>Plazas comprometidas</dt><dd id="wd-capacity-committed"></dd></div>
                                <div><dt>Capacidad disponible</dt><dd id="wd-capacity-available"></dd></div>
                            </dl>
                            <p class="wd-property-caption" id="wd-capacity-state"></p>
                        </fieldset>
                    </form>
                    <div id="wd-elements-actions" class="wd-property-actions" hidden>
                        <h3>Acciones geométricas</h3>
                        <div class="wd-actions wd-action-grid">
                            <button type="submit" form="wd-element" id="wd-apply-element" class="wd-button wd-action-apply">Aplicar medidas</button>
                            <button type="button" id="wd-rotate">Girar 90°</button><button type="button" id="wd-duplicate">Duplicar</button>
                            <button type="button" data-align="x">Alinear X</button><button type="button" data-align="y">Alinear Y</button>
                            <button type="button" data-space="x">Separar en X</button><button type="button" data-space="y">Separar en Y</button>
                        </div>
                    </div>
                    <div id="wd-front" hidden>
                        <h3>Frontal del rack</h3>
                        <div id="wd-front-grid" class="wd-front-grid"></div>
                        <button type="button" id="wd-restore-slots" class="wd-button wd-wide" hidden>Volver a generar huecos retirados</button>
                    </div>
                    <div id="wd-slot" hidden>
                        <h3>Ubicación</h3><div id="wd-slot-caption"></div>
                        <button type="button" id="wd-edit-catalog" class="wd-button wd-wide">Editar nombre o código</button>
                        <label>Vincular código existente<input id="wd-link-code" list="wd-location-codes" maxlength="100" autocomplete="off"></label>
                        <datalist id="wd-location-codes"></datalist>
                        <div class="wd-actions"><button type="button" id="wd-link">Vincular</button><button type="button" id="wd-unlink">Quitar vínculo</button></div>
                        <a id="wd-print" class="wd-button wd-wide" target="_blank" rel="noopener" hidden>Imprimir etiqueta</a>
                        <div id="wd-stock-detail"></div>
                    </div>
                    <details class="wd-background-panel">
                        <summary>Plano de fondo</summary>
                        <label>Imagen o PDF<input type="file" id="wd-file" accept="image/png,image/jpeg,image/webp,application/pdf"></label>
                        <form id="wd-background-form" hidden>
                            <div class="wd-fields">
                                <label>X (m)<input name="x" inputmode="decimal" required></label>
                                <label>Y (m)<input name="y" inputmode="decimal" required></label>
                                <label>Anchura (m)<input name="width" inputmode="decimal" required></label>
                                <label>Longitud (m)<input name="depth" inputmode="decimal" required></label>
                            </div>
                            <label>Opacidad <input type="range" name="opacity" min="0" max="100"></label>
                            <label class="wd-check"><input type="checkbox" name="visible"> Mostrar fondo</label>
                            <label class="wd-check"><input type="checkbox" name="locked"> Bloquear posición y escala</label>
                            <button type="submit" class="wd-button wd-wide">Aplicar fondo</button>
                            <button type="button" id="wd-calibrate" class="wd-button wd-wide">Calibrar entre dos puntos</button>
                        </form>
                    </details>
                </aside>
            </section>

            <dialog id="wd-dialog" class="wd-dialog" aria-labelledby="wd-dialog-title">
                <form id="wd-dialog-form">
                    <header><h2 id="wd-dialog-title"></h2><button type="button" id="wd-dialog-close" class="wd-button">Cerrar</button></header>
                    <div id="wd-dialog-body"></div>
                    <button type="submit" id="wd-dialog-submit" class="wd-primary">Aplicar</button>
                </form>
            </dialog>
        </div>
    @endif
@endsection
