import '../../css/warehouse-visual.css';
import { WarehouseScene, stateColors } from './scene';

const root = document.querySelector('[data-warehouse-visual]');
const labels = {
    free: 'Libres', occupied: 'Ocupadas', reserved: 'Reservadas', blocked: 'Bloqueadas',
    quarantine: 'Cuarentena', unknown: 'Sin visibilidad total',
};
const clientColors = ['#7abdf4', '#d2a4f5', '#efad7a', '#8bd5a7', '#f4a8ba', '#e4d880'];
const abcColors = { A: '#ed9886', B: '#f0d275', C: '#83d7ca' };
const heatColors = ['#52647a', '#e4bd76', '#f08c57', '#ee6370'];
const occupationColors = ['#71d1b2', '#8dbbf7', '#edcc76', '#ee7686'];
const capacityStates = {
    available: { icon: '✓', label: 'Disponible', color: '#78d1a2' },
    attention: { icon: '!', label: 'Atención', color: '#f0d275' },
    high: { icon: '↑', label: 'Ocupación elevada', color: '#f29d65' },
    full: { icon: '■', label: 'Saturada', color: '#ee7686' },
    blocked: { icon: '⊘', label: 'Bloqueada o en cuarentena', color: '#ec7281' },
    pending: { icon: '?', label: 'Datos pendientes', color: '#a3aeba' },
};
const capacityUnits = {
    product_units: 'Unidades de producto', logistic_units: 'Plazas logísticas',
    weight_g: 'Peso (g)', volume_cm3: 'Volumen (cm³)',
};
const movementLabels = {
    receipt: 'Entrada', dispatch: 'Expedición', transfer: 'Traslado', reversal: 'Reversión',
    manual_adjustment: 'Ajuste', correction: 'Corrección', block: 'Bloqueo', unblock: 'Desbloqueo',
    import: 'Importación', import_retirement: 'Retirada de importación', opening_balance: 'Apertura',
    location_consolidation: 'Consolidación de ubicación', warehouse_consolidation: 'Consolidación de nave', cancel: 'Cancelación',
};
const integer = new Intl.NumberFormat('es-ES');
const meters = new Intl.NumberFormat('es-ES', { maximumFractionDigits: 2 });
const madridTime = new Intl.DateTimeFormat('es-ES', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Europe/Madrid' });
const node = (tag, content, className) => {
    const element = document.createElement(tag);
    if (content !== undefined && content !== null) element.textContent = content;
    if (className) element.className = className;
    return element;
};
const options = (select, values, placeholder, current = '') => {
    select.replaceChildren(new Option(placeholder, ''), ...values.map(([value, name]) => new Option(name, value)));
    select.value = String(current);
    if (select.selectedIndex < 0) select.selectedIndex = 0;
};
const currentPlan = ({ scenario, version, versions }) => !scenario && version === versions[0];
const planContext = (map) => {
    const label = map.scenario ? 'Escenario «' + map.scenario + '»'
        : currentPlan(map) ? 'Plano vigente' : 'Plano histórico';
    return label + ' · versión ' + map.version;
};

if (root) initialise();

function initialise() {
    const byId = (id) => document.getElementById('wv-' + id);
    const warehouse = byId('warehouse');
    const filters = byId('filters');
    const matchResults = byId('matches');
    const matchLocation = byId('match-location');
    const locateMatch = byId('locate-match');
    const matchNote = byId('match-note');
    const version = byId('version');
    const scenario = byId('scenario');
    const level = byId('level');
    const dimensionsForm = byId('dimensions');
    const importForm = byId('import-form');
    const featureForm = byId('feature');
    const saveForm = byId('save-form');
    const playbackForm = byId('activity-form');
    const range = byId('time');
    const scene = new WarehouseScene(byId('canvas'), onPick);
    const capacityPanel = byId('capacity');
    const capacityScope = byId('capacity-scope');
    const capacityGroup = byId('capacity-group');
    const capacityOption = byId('capacity-layer');
    const capacityRefresh = byId('capacity-refresh');
    const state = {
        map: null, draft: null, activity: null, selection: null, filter: false, geometryPending: false, imported: false,
        placing: false, distance: null, capacity: null, requests: { map: 0, detail: 0, activity: 0, compare: 0, capacity: 0 },
    };
    const mode = byId('layer');
    let timer = null;

    async function request(path, { query = {}, body } = {}) {
        const url = new URL(root.dataset.url + path, window.location.href);
        for (const [key, value] of Object.entries(query)) if (value !== '' && value !== null) url.searchParams.set(key, value);
        const response = await fetch(url, {
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.token, 'Content-Type': 'application/json' },
            method: body ? 'POST' : 'GET', body: body ? JSON.stringify(body) : undefined,
        });
        if (!response.ok) {
            const error = await response.json().catch(() => null);
            throw new Error(Object.values(error?.errors ?? {}).flat()[0] ?? error?.message ?? 'No se pudo completar la consulta.');
        }
        return response.json();
    }

    function status(message, error = false, target = 'status') {
        byId(target).textContent = message;
        byId(target).dataset.error = String(error);
    }

    function selectOptions() {
        const geometry = state.draft;
        const current = level.value;
        const heights = [...new Set((geometry?.features ?? []).filter(({ type }) => type === 'slot').map(({ z }) => z))].sort((a, b) => a - b);
        options(level, heights.map((z) => [z, meters.format(z / 1000) + ' m']), 'Todos', current);
        if (scene.mode === '2d' && !level.value && heights.length > 1) level.value = String(heights[0]);
    }

    async function loadMap({ resetView = false } = {}) {
        if (!warehouse.value) {
            status('No tienes ninguna nave habilitada.');
            return;
        }
        const id = ++state.requests.map;
        const filterValues = Object.fromEntries(new FormData(filters));
        matchResults.hidden = true;
        locateMatch.disabled = true;
        status('Cargando plano y existencias…');
        try {
            const data = await request('/' + warehouse.value, { query: { ...filterValues, scenario: scenario.value, version: version.value } });
            if (id !== state.requests.map) return;
            if (state.geometryPending || data.version !== state.map?.version || data.scenario !== state.map?.scenario) {
                clearMeasurement();
            }
            state.map = data;
            state.draft = structuredClone(data.geometry);
            state.geometryPending = false;
            state.imported = false;
            saveForm.elements.new_scenario.required = false;
            importForm.reset();
            state.filter = Object.values(filterValues).some((value) => value.trim());
            state.locations = new Map(data.locations.map((location) => [location.id, location]));
            options(byId('client'), data.clients.map(({ id, name }) => [id, name]), 'Todos', filterValues.client);
            options(scenario, data.scenarios.map((value) => [value, value]), 'Plano vigente', data.scenario);
            options(version, data.versions.map((value) => [value, 'Versión ' + value]), 'Última', version.value);
            capacityPanel.hidden = !data.can_view_capacity;
            capacityOption.hidden = capacityOption.disabled = capacityPanel.hidden || data.scenario !== '' || (data.version > 0 && !currentPlan(data));
            if (capacityOption.disabled && mode.value === 'capacity') mode.value = 'state';
            renderLocationOptions();
            byId('editor').hidden = !data.can_configure || data.designer_managed
                || (data.versions.length > 0 && data.version !== data.versions[0]);
            const designer = byId('designer-link');
            if (designer) {
                designer.hidden = !data.can_configure || !data.designer_managed;
                if (!designer.hidden && designer.dataset.target) {
                    designer.href = designer.dataset.target.replace(/\/0$/, '/' + data.warehouse.id);
                }
            }
            selectOptions();
            renderEditor();
            renderMetrics();
            renderStage();
            if (resetView) scene.fit();
            const placed = new Set((data.geometry?.features ?? []).filter(({ type }) => type === 'slot').map(({ location_id }) => location_id));
            const unplaced = data.locations.filter(({ id }) => !placed.has(id)).length;
            const source = data.geometry?.source;
            const note = currentPlan(data) ? source : 'existencias actuales de la nave';
            byId('site-note').textContent = data.geometry
                ? planContext(data) + (note ? ' · ' + note : '')
                : (byId('editor').hidden
                    ? 'Esta nave aún no tiene plano. Puedes consultar sus ubicaciones en la ficha. Solicita a Administración que registre las medidas.'
                    : 'Esta nave aún no tiene plano. Abre Versiones y configuración para registrar las medidas o importar un plano JSON.');
            const setup = byId('setup-link');
            if (setup) setup.hidden = Boolean(data.geometry) || byId('editor').hidden;
            const matched = renderMatches(data, placed);
            status((state.filter ? matched + (matched === 1 ? ' ubicación coincidente. ' : ' ubicaciones coincidentes. ') : '') +
                (unplaced ? unplaced + ' ubicaciones sin coordenadas. Se pueden consultar en la ficha.' : ''));
            if (state.selection) selectLocation(state.selection);
            if (!capacityPanel.hidden && !state.capacity && (capacityPanel.open || mode.value === 'capacity')) loadCapacity();
        } catch (error) {
            if (id === state.requests.map) status(error.message, true);
        }
    }

    byId('setup-link')?.addEventListener('click', () => { byId('layout').open = true; });

    function summary(map) {
        const entries = Object.values(map.occupancy);
        const counts = Object.fromEntries(Object.keys(labels).map((key) => [key, entries.filter(({ state }) => state === key).length]));
        return { entries, counts };
    }

    function renderMetrics() {
        const { entries, counts } = summary(state.map);
        const metrics = [['Ubicaciones', entries.length], ...Object.entries(labels)
            .filter(([id]) => id !== 'unknown' || counts[id] > 0).map(([id, name]) => [name, counts[id]])];
        byId('metrics').replaceChildren(...metrics.map(([label, count]) => {
            const card = node('div', null, 'wv-metric');
            card.append(node('span', label), node('strong', integer.format(count)));
            return card;
        }));
    }

    function colorFor(feature) {
        const info = state.map?.occupancy[feature.location_id];
        const label = state.locations?.get(feature.location_id)?.code ?? feature.label;
        if (!info) return { color: stateColors.unknown, label };
        let color = stateColors[info.state];
        if (mode.value === 'capacity' && !state.geometryPending) {
            const reading = state.capacity?.locations[feature.location_id];
            const indicator = capacityStates[reading?.status] ?? capacityStates.pending;
            return { color: indicator.color, label: indicator.icon + ' ' + label, dim: false };
        } else if (mode.value === 'client') {
            const [client] = info.clients;
            color = info.clients.length > 1 ? '#d9e3ec' : client ? clientColors[client % clientColors.length] : stateColors.unknown;
        } else if (mode.value === 'occupation') {
            const value = info.occupation;
            color = value === null ? stateColors.unknown : occupationColors[value > 100 ? 3 : value >= 85 ? 2 : value > 0 ? 1 : 0];
        } else if (mode.value === 'abc') {
            color = info.abc.length > 1 ? '#d9e3ec' : abcColors[info.abc[0]] ?? stateColors.unknown;
        } else if (mode.value === 'heat') {
            const value = state.activity?.heat[feature.location_id] ?? 0;
            color = heatColors[value === 0 ? 0 : value / state.activity.maximum > 0.66 ? 3 : value / state.activity.maximum > 0.33 ? 2 : 1];
        }
        return { color, label, dim: state.filter && !info.matches };
    }

    function renderStage() {
        byId('workspace').hidden = !state.map;
        scene.geometry = state.draft;
        scene.selected = state.selection;
        scene.structure = byId('structure').checked;
        scene.slotVisible = (feature) => level.value === '' || feature.z === Number(level.value);
        scene.paint = colorFor;
        scene.draw();
        const geometry = state.draft;
        const format = (mm) => meters.format(Number(mm) / 1000);
        const context = state.map?.version > 0 ? planContext(state.map) + ' · ' : '';
        byId('stage-label').textContent = geometry
            ? context + format(geometry.width) + ' × ' + format(geometry.depth) + ' m · altura ' + format(geometry.height) + ' m' +
                (mode.value === 'heat' && state.activity ? ' · ' + state.activity.from + ' — ' + state.activity.until : '') +
                (state.geometryPending ? ' · borrador' : '')
            : '';
        const entries = legendEntries();
        byId('legend').replaceChildren(...entries.map(([text, color]) => {
            const item = node('span', null, 'wv-key');
            const square = node('i');
            square.style.backgroundColor = color;
            item.append(square, node('span', text));
            return item;
        }));
    }

    function legendEntries() {
        if (mode.value === 'capacity' && !state.geometryPending) return Object.values(capacityStates)
            .map(({ icon, label, color }) => [icon + ' ' + label, color]);
        if (mode.value === 'client') return [
            ...(state.map?.clients ?? []).filter(({ id }) =>
                Object.values(state.map.occupancy).some(({ clients }) => clients.includes(id)))
                .map(({ id, name }) => [name, clientColors[id % clientColors.length]]),
            ['Varios clientes', '#d9e3ec'], ['Sin cliente visible', stateColors.unknown],
        ];
        if (mode.value === 'occupation') return [
            ['0 %', occupationColors[0]], ['1–84 %', occupationColors[1]], ['85–100 %', occupationColors[2]],
            ['Más del 100 %', occupationColors[3]], ['Sin aforo en unidades acreditado', stateColors.unknown],
        ];
        if (mode.value === 'abc') return [
            ...Object.entries(abcColors), ['ABC mixto', '#d9e3ec'], ['Sin ABC registrado', stateColors.unknown],
        ];
        if (mode.value === 'heat') {
            const metric = state.activity?.metric === 'units' ? 'Delta absoluto de unidades' : 'Movimientos por ubicación';
            return [['0', heatColors[0]], ['Bajo', heatColors[1]], ['Medio', heatColors[2]], ['Alto', heatColors[3]], [metric, 'transparent']];
        }
        return Object.entries(labels).map(([id, label]) => [label, stateColors[id]]);
    }

    async function selectLocation(id, page = 1) {
        state.selection = id;
        byId('location').value = String(id ?? '');
        const box = byId('detail');
        const requestId = ++state.requests.detail;
        renderCapacityLocation();
        renderStage();
        if (!id) {
            box.replaceChildren(node('p', 'Selecciona un hueco del plano para consultar su mercancía.'));
            return;
        }
        box.replaceChildren(node('p', 'Cargando la ficha…'));
        try {
            const detail = await request('/' + warehouse.value + '/ubicaciones/' + id, { query: { page } });
            if (requestId === state.requests.detail) renderDetail(box, detail);
        } catch (error) {
            if (requestId === state.requests.detail) box.replaceChildren(node('p', error.message));
        }
    }

    function renderMatches(data, placed) {
        const matches = state.filter
            ? data.locations.filter(({ id }) => data.occupancy[id]?.matches)
            : [];
        const values = matches.map(({ id, code, name }) => [
            id, [code, name && name !== code ? name : '', placed.has(id) ? '' : 'Sin coordenadas en este plano'].filter(Boolean).join(' · '),
        ]);
        const selected = values.length === 1 ? values[0][0] : '';
        options(matchLocation, values, 'Selecciona un resultado', selected);
        updateMatchSelection();
        matchResults.hidden = !values.length;
        return matches.length;
    }

    function matchSlot(id) {
        return state.draft?.features.find(({ type, location_id }) => type === 'slot' && location_id === id);
    }

    function updateMatchSelection() {
        const id = Number(matchLocation.value);
        locateMatch.disabled = !id;
        matchNote.hidden = !id || Boolean(matchSlot(id));
    }

    function focusMatch() {
        const id = Number(matchLocation.value);
        if (matchResults.hidden || !state.map?.occupancy[id]?.matches || state.map.warehouse.id !== Number(warehouse.value)) return;

        const feature = matchSlot(id);
        if (feature) level.value = String(feature.z);
        selectLocation(id);
        const destination = byId(feature ? 'canvas' : 'detail');
        if (feature) scene.centerOn(feature);
        destination.scrollIntoView({ block: 'nearest' });
        destination.focus({ preventScroll: true });
    }

    function renderLocationOptions() {
        const values = (state.map?.locations ?? []).map(({ id, code, name }) => {
            const reading = mode.value === 'capacity' && state.capacity?.locations[id];
            return [id, [code, name, reading && reading.label].filter(Boolean).join(' · ')];
        });
        options(byId('location'), values, 'Selecciona un hueco', state.selection ?? '');
    }

    async function loadCapacity() {
        if (!state.map?.can_view_capacity || capacityRefresh.disabled) return;
        const requestId = ++state.requests.capacity;
        capacityRefresh.disabled = true;
        status('Consultando capacidad acreditada…', false, 'capacity-status');
        try {
            const snapshot = await request('/' + state.map.warehouse.id + '/capacidad');
            if (requestId !== state.requests.capacity) return;
            state.capacity = snapshot;
            status('Lectura del ' + madridTime.format(new Date(snapshot.as_of)) + ' · hora de Madrid', false, 'capacity-status');
        } catch (error) {
            if (requestId !== state.requests.capacity) return;
            state.capacity = null;
            status(error.message, true, 'capacity-status');
        }
        capacityRefresh.disabled = false;
        renderCapacityGroups();
        renderCapacityLocation();
        if (mode.value === 'capacity') {
            renderLocationOptions();
            renderStage();
        }
    }

    function renderCapacityGroups(reset = false) {
        const scope = capacityScope.value || 'warehouse';
        const groups = scope === 'warehouse' ? [] : (state.capacity?.[scope] ?? []);
        byId('capacity-group-label').hidden = !groups.length;
        options(capacityGroup, groups.map((group, index) => [index, group.label]), 'Selecciona un ámbito', reset ? '0' : capacityGroup.value || '0');
        renderCapacitySummary();
    }

    function renderCapacitySummary() {
        const snapshot = state.capacity;
        const scope = capacityScope.value || 'warehouse';
        const groups = scope === 'warehouse' ? [] : (snapshot?.[scope] ?? []);
        const group = scope === 'warehouse' ? snapshot?.warehouse
            : capacityGroup.value === '' ? null : groups[Number(capacityGroup.value)];
        const summary = byId('capacity-summary');
        summary.replaceChildren();
        if (group) {
            const count = integer.format(group.locations_count) + (group.locations_count === 1 ? ' ubicación' : ' ubicaciones');
            summary.append(node('h2', group.label + ' · ' + count), metricGrid(group.metrics));
        } else if (snapshot && !groups.length) {
            summary.append(node('p', 'No hay ubicaciones registradas para este ámbito.'));
        }
    }

    function renderCapacityLocation() {
        const box = byId('capacity-location');
        const entry = state.capacity?.locations[state.selection];
        box.hidden = !entry;
        box.replaceChildren();
        if (!entry) return;

        const indicator = capacityStates[entry.status] ?? capacityStates.pending;
        const title = node('span', indicator.icon + ' ' + (entry.label || indicator.label), 'wv-capacity-badge');
        title.style.setProperty('--wv-capacity-tone', indicator.color);
        const headline = node('strong', entry.code + ' · Capacidad');
        box.append(headline, title);
        if (entry.percent !== null) box.append(node('p', integer.format(entry.percent) + ' % del límite más ocupado'));
        if (entry.reason) box.append(node('p', entry.reason));
        if (entry.revision != null) {
            box.append(node('p', 'Ficha acreditada · revisión ' + entry.revision));
        }
        box.append(metricGrid(entry.metrics, indicator.color));
    }

    function metricGrid(metrics, color = null) {
        const grid = node('div', null, 'wv-capacity-grid');
        for (const [unit, metric] of Object.entries(metrics)) {
            const card = node('div', null, 'wv-capacity-metric');
            const heading = capacityUnits[unit];
            card.append(node('strong', heading));
            if (metric.applicable === false || metric.applicable_count === 0) {
                card.append(node('p', 'No aplica'));
            } else {
                const format = (value) => value == null ? 'Pendiente' : integer.format(value);
                const amounts = node('dl');
                for (const [label, value] of [['Total', metric.total], ['Ocupada', metric.occupied], ['Disponible', metric.available]]) {
                    amounts.append(node('dt', label), node('dd', format(value)));
                }
                card.append(amounts);
                if (metric.total > 0 && metric.occupied != null) {
                    const percent = Math.floor(metric.occupied / metric.total * 100);
                    const bar = node('meter', null, 'wv-capacity-bar');
                    bar.min = 0;
                    bar.max = 100;
                    bar.value = Math.min(100, percent);
                    const tone = percent >= 100 ? 'full' : percent >= 90 ? 'high' : percent >= 75 ? 'attention' : 'available';
                    bar.style.setProperty('--wv-capacity-tone', color ?? capacityStates[tone].color);
                    bar.setAttribute('aria-label', heading + ', ocupación');
                    bar.setAttribute('aria-valuetext', integer.format(percent) + ' %');
                    card.append(bar, node('span', integer.format(percent) + ' % ocupado'));
                }
                if (metric.complete_count !== undefined) {
                    const partial = metric.complete_count < metric.applicable_count;
                    card.append(node('p', (partial ? 'Subtotal medido · ' : '') + integer.format(metric.complete_count) + ' de '
                        + integer.format(metric.applicable_count) + ' ubicaciones aplicables · '
                        + integer.format(metric.configured_count) + ' con límite acreditado.'));
                } else if (metric.source || metric.date) {
                    card.append(node('p', [metric.source, metric.date].filter(Boolean).join(' · ')));
                }
            }
            grid.append(card);
        }
        if (!grid.childElementCount) grid.append(node('p', 'Pendiente de configurar.'));
        return grid;
    }

    function renderDetail(box, { location, batches, stock_url: stockUrl, page, more, occupancy: info }) {
        const feature = state.draft?.features.find(({ location_id }) => location_id === location.id);
        const title = node('div', null, 'wv-detail-title');
        title.append(node('strong', location.code), node('span', labels[info.state], 'wv-badge'));
        const fields = [location.name, location.zone, location.aisle && 'Calle ' + location.aisle,
            location.rack && 'Est. ' + location.rack, location.level && 'Nivel ' + location.level].filter(Boolean);
        const readings = node('div', null, 'wv-reading');
        readings.append(node('span', integer.format(info.units) + ' uds. registradas'), node('span', integer.format(info.reserved) + ' uds. reservadas'));
        if (info.occupation !== null) readings.append(node('span', info.occupation + ' % del aforo acreditado'));
        const geometry = feature ? 'Cota ' + meters.format(feature.z / 1000) + ' m · altura del hueco ' + meters.format(feature.height / 1000) + ' m'
            : 'Ubicación sin coordenadas';
        const accreditation = info.use ? { available: 'disponible', quarantine: 'cuarentena', blocked: 'bloqueado' }[info.use] : 'sin acreditar';
        box.replaceChildren(title, node('p', fields.join(' · ')), node('p', geometry), readings, node('p', 'Uso operativo: ' + accreditation));
        if (info.dimensions) {
            const { length_mm, width_mm, height_mm } = info.dimensions;
            box.append(node('p', 'Dimensiones acreditadas: ' + [length_mm, width_mm, height_mm].map((size) => meters.format(size / 1000)).join(' × ') + ' m'));
        }
        if (stockUrl) {
            const link = node('a', 'Abrir esta ubicación en Stock ↗', 'wv-stock-link');
            link.href = stockUrl;
            box.append(link);
        }
        if (!batches.length) box.append(node('p', 'Sin partidas físicas visibles.'));
        for (const batch of batches) {
            const row = node('div', null, 'wv-batch');
            row.append(node('strong', batch.sku + ' · ' + batch.units + ' uds.'), node('span', batch.description));
            row.append(node('span', [batch.client, batch.lot && 'Lote ' + batch.lot, batch.abc && 'ABC ' + batch.abc].filter(Boolean).join(' · ')));
            if (batch.labels.length) row.append(node('span', batch.labels.join(', ')));
            if (batch.state !== 'occupied') row.append(node('span', labels[batch.state]));
            if (batch.reserved) row.append(node('span', batch.reserved + ' uds. reservadas'));
            box.append(row);
        }
        const pages = node('div', null, 'wv-reading');
        for (const [visible, label, next] of [[page > 1, 'Anterior', page - 1], [more, 'Siguiente', page + 1]]) {
            if (!visible) continue;
            const button = node('button', label);
            button.type = 'button';
            button.addEventListener('click', () => selectLocation(location.id, next));
            pages.append(button);
        }
        if (pages.childElementCount) box.append(pages);
    }

    function onPick(feature, point) {
        if (state.placing && point) {
            const [x, y] = point;
            if (x < 0 || y < 0 || x >= state.draft.width || y >= state.draft.depth) return;
            featureForm.elements.x.value = Math.round(x / 50) * 50;
            featureForm.elements.y.value = Math.round(y / 50) * 50;
            state.placing = false;
            status('Origen marcado. Aplica el elemento para previsualizarlo.', false, 'editor-status');
            byId('layout').scrollIntoView({ block: 'nearest' });
            return;
        }
        if (!feature) return;
        selectLocation(feature.location_id);
        if (state.distance) {
            state.distance.push(feature);
            if (state.distance.length === 2) {
                const [a, b] = state.distance;
                const across = Math.abs(a.x + a.width / 2 - b.x - b.width / 2) + Math.abs(a.y + a.depth / 2 - b.y - b.depth / 2);
                byId('distance').textContent = meters.format(across / 1000) + ' m en planta entre centros (distancia ortogonal, sin ruta validada).';
                state.distance = null;
            } else {
                byId('distance').textContent = 'Selecciona el segundo hueco.';
            }
        }
        if (byId('layout').open && !byId('editor').hidden) {
            featureForm.elements.feature.value = String(state.draft.features.indexOf(feature));
            editFeature();
        }
    }

    function renderEditor() {
        const geometry = state.draft;
        for (const key of ['width', 'depth', 'height', 'source']) dimensionsForm.elements[key].value = geometry?.[key] ?? '';
        options(featureForm.elements.location_id, (state.map?.locations ?? []).map(({ id, code }) => [id, code]), 'Sin asociación');
        options(featureForm.elements.feature, (geometry?.features ?? []).map((entry, index) => [
            index, (entry.location_id ? state.locations.get(entry.location_id)?.code : entry.label) || 'Elemento ' + (index + 1),
        ]), 'Nuevo elemento', featureForm.elements.feature.value);
        editFeature();
    }

    function editFeature() {
        const fields = featureForm.elements;
        const entry = fields.feature.value === '' ? null : state.draft?.features[Number(fields.feature.value)];
        for (const key of ['type', 'label', 'location_id', 'x', 'y', 'z', 'width', 'depth', 'height']) {
            fields[key].value = entry?.[key] ?? ({ type: 'zone', z: 0, height: 0 }[key] ?? '');
        }
    }

    function setMode(value) {
        byId('2d').setAttribute('aria-pressed', String(value === '2d'));
        byId('3d').setAttribute('aria-pressed', String(value === '3d'));
        byId('turn-left').hidden = value === '2d';
        byId('turn-right').hidden = value === '2d';
        if (value === '3d') level.value = '';
        scene.orient(value);
        selectOptions();
        renderStage();
    }

    function resetActivity() {
        clearInterval(timer);
        timer = null;
        state.activity = null;
        scene.replay = null;
        byId('play').textContent = 'Reproducir';
        byId('playback').hidden = true;
        byId('event').textContent = '';
        byId('tasks').replaceChildren();
        ++state.requests.activity;
    }

    function clearMeasurement() {
        state.distance = null;
        byId('distance').textContent = '';
    }

    function loadSelectedPlan() {
        state.map = null;
        state.capacity = null;
        ++state.requests.capacity;
        capacityRefresh.disabled = false;
        capacityPanel.hidden = true;
        capacityOption.hidden = capacityOption.disabled = true;
        status('', false, 'capacity-status');
        renderCapacityGroups(true);
        state.draft = null;
        state.locations = new Map();
        state.filter = false;
        state.geometryPending = false;
        state.imported = false;
        saveForm.elements.new_scenario.required = false;
        importForm.reset();
        state.placing = false;
        clearMeasurement();
        ++state.requests.compare;
        resetActivity();
        options(byId('location'), [], 'Selecciona un hueco');
        byId('site-note').textContent = '';
        byId('metrics').replaceChildren();
        byId('comparison').textContent = '';
        byId('editor').hidden = true;
        const setup = byId('setup-link');
        if (setup) setup.hidden = true;
        status('', false, 'editor-status');
        featureForm.elements.feature.value = '';
        selectOptions();
        selectLocation(null);

        loadMap({ resetView: true }).then(() => {
            compareWarehouses();
            if (mode.value === 'heat') loadActivity();
        });
    }

    async function loadActivity() {
        if (!state.map) return;
        const id = ++state.requests.activity;
        try {
            const data = await request('/' + warehouse.value + '/actividad', {
                query: { ...Object.fromEntries(new FormData(playbackForm)), abc: filters.elements.abc.value },
            });
            if (id !== state.requests.activity) return;
            state.activity = { ...data, maximum: Math.max(1, ...Object.values(data.heat)) };
            playbackForm.elements.from.value = data.from;
            playbackForm.elements.until.value = data.until;
            range.max = String(Math.max(0, data.events.length - 1));
            range.value = '0';
            byId('playback').hidden = !data.events.length;
            byId('event').textContent = (data.events.length ? integer.format(data.events.length) + ' movimientos en la reproducción. ' : 'Sin movimientos registrados. ') +
                (data.replay_limited ? 'Se muestran los 300 más recientes. ' : '') +
                (data.heat_limited ? 'El mapa térmico usa los 5.000 más recientes. ' : '') + 'Período en ' + data.timezone + '.';
            scene.replay = null;
            renderTasks(data.tasks);
            renderStage();
        } catch (error) {
            if (id === state.requests.activity) byId('event').textContent = error.message;
        }
    }

    function renderTasks(tasks) {
        const stack = byId('tasks');
        stack.replaceChildren();
        if (!tasks.length) return;
        const list = node('ul', null, 'wv-task-list');
        for (const task of tasks) {
            const code = state.locations.get(task.location)?.code ?? 'sin ubicación de destino en esta nave';
            list.append(node('li', 'Tarea ' + task.task + ' · ' + code + ' · ' + new Date(task.at).toLocaleString('es-ES')));
        }
        stack.append(node('h2', 'Última ubicación confirmada por tarea en el período'), list);
    }

    function tick(index) {
        const event = state.activity?.events[index];
        if (!event) return;
        range.value = String(index);
        scene.replay = event;
        const location = (id) => state.locations.get(id)?.code;
        const path = [location(event.from), location(event.to)].filter(Boolean).join(' → ') || location(event.location);
        byId('event').textContent = [new Date(event.at).toLocaleString('es-ES'), movementLabels[event.type] ?? event.type,
            event.sku, path, 'Δ ' + event.units + ' uds.'].filter(Boolean).join(' · ');
        renderStage();
    }

    function stopPlayback() {
        clearInterval(timer);
        timer = null;
        byId('play').textContent = 'Reproducir';
    }

    async function compareWarehouses() {
        const id = ++state.requests.compare;
        const other = byId('compare').value;
        const output = byId('comparison');
        output.textContent = '';
        if (!other || !state.map) return;
        try {
            const map = await request('/' + other);
            if (id !== state.requests.compare) return;
            output.textContent = [state.map, map].map((site) => {
                const { entries, counts } = summary(site);
                return site.warehouse.name + ' · ' + entries.length + ' ubicaciones · ' + counts.occupied +
                    ' ocupadas · ' + counts.reserved + ' reservadas · ' + counts.quarantine + ' en cuarentena';
            }).join(' | ');
        } catch (error) {
            if (id === state.requests.compare) output.textContent = error.message;
        }
    }

    function discardNeeded() {
        return state.geometryPending && !window.confirm('Hay cambios de geometría sin guardar. ¿Descartar el borrador?');
    }

    byId('export-plan').addEventListener('click', () => {
        if (!state.map) return;
        const draft = state.draft ?? { width: null, depth: null, height: null, source: '', features: [] };
        const plan = {
            warehouse_code: state.map.warehouse.code, unit: 'mm',
            geometry: { width: draft.width, depth: draft.depth, height: draft.height, source: draft.source,
                features: draft.features.map(({ location_id, type, label, x, y, z, width, depth, height }) => ({
                    type, label, x, y, z, width, depth, height, location_code: state.locations.get(location_id)?.code ?? null,
            })) },
        };
        const url = URL.createObjectURL(new Blob([JSON.stringify(plan, null, 2) + '\n'], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'plano-' + state.map.warehouse.code.replace(/[^\w-]/g, '_') + '.json';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 0);
    });

    importForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const file = importForm.elements.plan.files[0];
        if (!file || !state.map) return;
        if (file.size > 2 * 1024 * 1024) {
            status('Selecciona un JSON de hasta 2 MiB.', true, 'editor-status');
            return;
        }
        const view = state.requests.map;
        const button = importForm.querySelector('button[type=submit]');
        button.disabled = true;
        try {
            const text = await file.text();
            if (view !== state.requests.map) return;
            let body;
            try {
                body = JSON.parse(text);
            } catch {
                throw new Error('El fichero no contiene un plano JSON válido.');
            }
            if (!body || typeof body !== 'object' || Array.isArray(body)) {
                throw new Error('Usa el formato de la plantilla del plano.');
            }
            const result = await request('/' + warehouse.value + '/planos/validar', { body });
            if (view !== state.requests.map || discardNeeded()) return;
            clearMeasurement();
            state.draft = result.geometry;
            state.geometryPending = true;
            state.imported = true;
            saveForm.elements.new_scenario.required = true;
            featureForm.elements.feature.value = '';
            selectOptions();
            renderEditor();
            renderStage();
            scene.fit();
            status('Plano validado. Indica un nombre nuevo si quieres guardar el escenario.', false, 'editor-status');
            saveForm.elements.new_scenario.focus();
        } catch (error) {
            if (view === state.requests.map) status(error.message, true, 'editor-status');
        } finally {
            button.disabled = false;
        }
    });

    dimensionsForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const data = Object.fromEntries(new FormData(dimensionsForm));
        clearMeasurement();
        state.draft = { width: Number(data.width), depth: Number(data.depth), height: Number(data.height),
            source: data.source, features: state.draft?.features ?? [] };
        state.geometryPending = true;
        scene.fit();
        renderStage();
        status('Medidas aplicadas al borrador.', false, 'editor-status');
    });

    featureForm.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!state.draft) {
            status('Aplica primero las medidas de la nave.', true, 'editor-status');
            return;
        }
        const { feature, type, label, location_id: locationId, ...sizes } = Object.fromEntries(new FormData(featureForm));
        const entry = { type, label, location_id: locationId ? Number(locationId) : null };
        for (const [key, value] of Object.entries(sizes)) entry[key] = Number(value);
        const index = feature === '' ? state.draft.features.length : Number(feature);
        clearMeasurement();
        state.draft.features[index] = entry;
        state.geometryPending = true;
        renderEditor();
        featureForm.elements.feature.value = String(index);
        editFeature();
        selectOptions();
        renderStage();
        status('Elemento aplicado al borrador.', false, 'editor-status');
    });

    featureForm.elements.feature.addEventListener('change', editFeature);
    byId('place').addEventListener('click', () => {
        if (!state.draft) return;
        setMode('2d');
        state.placing = true;
        byId('canvas').scrollIntoView({ block: 'nearest' });
        status('Marca el origen del elemento en el plano 2D.');
    });
    byId('remove').addEventListener('click', () => {
        const value = featureForm.elements.feature.value;
        if (value === '' || !state.draft) return;
        clearMeasurement();
        state.draft.features.splice(Number(value), 1);
        state.geometryPending = true;
        featureForm.elements.feature.value = '';
        renderEditor();
        selectOptions();
        renderStage();
    });
    saveForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!state.draft) return;
        const newScenario = saveForm.elements.new_scenario.value.trim();
        if (state.imported && !newScenario) {
            status('Indica un nombre nuevo para guardar el plano importado como escenario.', true, 'editor-status');
            return;
        }
        const view = state.requests.map;
        const body = { geometry: state.draft, scenario: newScenario || state.map.scenario, version: newScenario ? 0 : state.map.version };
        const button = saveForm.querySelector('button[type=submit]');
        button.disabled = true;
        try {
            const result = await request('/' + warehouse.value + '/planos', { body });
            if (view !== state.requests.map) return;
            state.geometryPending = false;
            if (newScenario) scenario.add(new Option(newScenario, newScenario));
            scenario.value = result.scenario;
            version.value = '';
            saveForm.reset();
            await loadMap({ resetView: true });
            status('Versión ' + result.version + ' guardada.', false, 'editor-status');
        } catch (error) {
            if (view === state.requests.map) status(error.message, true, 'editor-status');
        } finally {
            button.disabled = false;
        }
    });
    byId('discard').addEventListener('click', () => loadMap());
    byId('measure').addEventListener('click', () => {
        if (!state.draft) return;
        state.distance = [];
        byId('distance').textContent = 'Selecciona dos huecos en el plano.';
        byId('canvas').scrollIntoView({ block: 'nearest' });
    });

    warehouse.addEventListener('change', () => {
        if (discardNeeded()) { warehouse.value = String(state.map.warehouse.id); return; }
        for (const input of filters.elements) {
            if (input.name) input.value = '';
        }
        options(byId('client'), [], 'Todos');
        options(scenario, [], 'Plano vigente');
        options(version, [], 'Última');
        loadSelectedPlan();
    });
    scenario.addEventListener('change', () => {
        if (discardNeeded()) { scenario.value = state.map.scenario; return; }
        version.value = '';
        loadSelectedPlan();
    });
    version.addEventListener('change', () => {
        if (discardNeeded()) { version.value = String(state.map.version); return; }
        loadSelectedPlan();
    });
    filters.addEventListener('submit', (event) => {
        event.preventDefault();
        if (discardNeeded()) return;
        loadMap();
        if (mode.value === 'heat' || state.activity) loadActivity();
    });
    filters.addEventListener('reset', (event) => {
        if (discardNeeded()) { event.preventDefault(); return; }
        setTimeout(() => {
            loadMap();
            if (mode.value === 'heat' || state.activity) loadActivity();
        }, 0);
    });
    matchLocation.addEventListener('change', updateMatchSelection);
    locateMatch.addEventListener('click', focusMatch);
    byId('compare').addEventListener('change', compareWarehouses);
    byId('location').addEventListener('change', (event) => {
        const id = Number(event.target.value) || null;
        const feature = state.draft?.features.find(({ location_id }) => location_id === id);
        if (feature && level.value !== '') level.value = String(feature.z);
        selectLocation(id);
    });
    byId('2d').addEventListener('click', () => setMode('2d'));
    byId('3d').addEventListener('click', () => setMode('3d'));
    byId('turn-left').addEventListener('click', () => scene.rotate(-1));
    byId('turn-right').addEventListener('click', () => scene.rotate(1));
    byId('zoom-in').addEventListener('click', () => scene.zoom(1.25));
    byId('zoom-out').addEventListener('click', () => scene.zoom(0.8));
    byId('fit').addEventListener('click', () => scene.fit());
    byId('structure').addEventListener('change', renderStage);
    level.addEventListener('change', renderStage);
    mode.addEventListener('change', () => {
        if (mode.value === 'heat') loadActivity();
        if (mode.value === 'capacity' && !state.capacity) loadCapacity();
        renderLocationOptions();
        renderStage();
    });
    capacityPanel.addEventListener('toggle', () => {
        if (capacityPanel.open && !state.capacity) loadCapacity();
    });
    capacityScope.addEventListener('change', () => renderCapacityGroups(true));
    capacityGroup.addEventListener('change', renderCapacitySummary);
    capacityRefresh.addEventListener('click', loadCapacity);

    playbackForm.addEventListener('submit', (event) => {
        event.preventDefault();
        stopPlayback();
        mode.value = 'heat';
        loadActivity();
    });
    range.addEventListener('input', () => { stopPlayback(); tick(Number(range.value)); });
    byId('prev').addEventListener('click', () => { stopPlayback(); tick(Math.max(0, Number(range.value) - 1)); });
    byId('next').addEventListener('click', () => { stopPlayback(); tick(Math.min(Number(range.max), Number(range.value) + 1)); });
    byId('clear-play').addEventListener('click', () => { stopPlayback(); scene.replay = null; renderStage(); });
    byId('play').addEventListener('click', () => {
        if (timer) { stopPlayback(); return; }
        let index = scene.replay && Number(range.value) < Number(range.max) ? Number(range.value) + 1 : 0;
        tick(index);
        byId('play').textContent = 'Pausar';
        timer = setInterval(() => {
            if (++index > Number(range.max)) stopPlayback();
            else tick(index);
        }, 900);
    });

    loadMap({ resetView: true });
}
