import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { setImmediate } from 'node:timers/promises';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { WarehouseScene } from '../../../resources/js/warehouse-visual/scene.js';

test('la calle y la zona de suelo dibujan su altura y mantienen el nombre publicado', () => {
    const polygons = [];
    const labels = [];
    const scene = Object.assign(Object.create(WarehouseScene.prototype), {
        mode: '3d', scale: 0.1, angle: Math.PI / 5, context: {}, picks: [], structure: true,
        paint: () => ({ color: '#50cdb9', label: 'N23C1', dim: false }),
        polygon: (points) => { polygons.push(points); },
        label: (name, point) => { labels.push([name, point[2]]); },
    });
    const street = { type: 'slot', element: 'floor-aisle', location_id: 1, label: 'N23C1',
        display_name: 'Suelo norte', width: 1000, depth: 2000, height: 2300, x: 0, y: 0, z: 0 };
    const floor = { ...street, element: 'floor', label: 'N23U1', display_name: 'Zona espera', height: 0 };
    scene.drawSlot(street);
    assert.ok(polygons.some((points) => points.some((point) => point[2] === 2300)
        && points.some((point) => point[2] === 0)));
    polygons.length = 0;
    scene.drawSlot(floor);
    assert.equal(polygons.length, 1);
    assert.ok(polygons[0].every((point) => point[2] === 0));
    scene.drawStructureLabels({ features: [street, floor] });
    assert.deepEqual(labels, [['N23C1 · Suelo norte', 2650], ['N23U1 · Zona espera', 350]]);
});

const moduleSource = await readFile(new URL('../../../resources/js/warehouse-visual/index.js', import.meta.url), 'utf8');
// Exercise the real entry point without loading CSS or drawing a canvas in Node.
const clientCode = moduleSource.replace(/^import [^\n]+\n/gm, '');

class Element extends EventTarget {
    value = '';
    textContent = '';
    children = [];
    selectedIndex = 0;
    style = { setProperty() {} };
    dataset = {};

    replaceChildren(...children) { this.children = children; }
    append(...children) { this.children.push(...children); }
    scrollIntoView() {}
    setAttribute() {}
    focus() { this.focused = true; }
    reset() {}
    querySelector() { return this.button ??= new Element(); }

    get childElementCount() { return this.children.length; }
}

const formFields = (names) => Object.fromEntries(names.split(' ').map((name) => [name, new Element()]));
const response = (data, ok = true) => ({ ok, json: async () => data });
const slot = (id, x) => ({ type: 'slot', location_id: id, x, y: 0, z: 0, width: 1000, depth: 1000, height: 1500 });

function map(id, name, features) {
    return {
        warehouse: {id, name, code: 'NAVE-' + id},
        geometry: { width: 10000, depth: 8000, height: 3000, source: name, features },
        clients: [], scenarios: [], versions: [1], version: 1, scenario: '', can_configure: true,
        locations: features.map(({location_id}) => ({id: location_id, code: 'FIC-' + location_id})),
        occupancy: Object.fromEntries(features.map(({location_id}) => [location_id, {state: 'free', matches: true}])),
    };
}

async function setup({ search = false } = {}) {
    const elements = new Map();
    const element = (id) => {
        if (!elements.has(id)) elements.set(id, new Element());
        return elements.get(id);
    };
    element('warehouse').value = '1';
    element('layer').value = 'state';
    element('filters').elements = [];
    element('dimensions').elements = formFields('width depth height source');
    element('feature').elements = formFields('feature type label location_id x y z width depth height');
    element('save-form').elements = formFields('new_scenario');
    element('import-form').elements = formFields('plan');

    const north = {...map(1, 'Norte ficticia', [slot(11, 0)]), scenarios: ['Ensayo'], versions: [2, 1], version: 2, can_view_capacity: true};
    const scenario = {...map(1, 'Norte, variante ficticia', [slot(11, 3000), slot(12, 5000)]), scenario: 'Ensayo'};
    const south = map(2, 'Sur ficticia', [slot(21, 5000), slot(22, 7000)]);
    const filterValues = {};
    let finishSearch;
    const pendingSearch = new Promise((resolve) => { finishSearch = resolve; });
    if (search) {
        north.locations.push({id: 12, code: 'FIC-12', name: 'Sin vínculo'}, {id: 13, code: 'FIC-13'});
        north.occupancy[12] = {state: 'occupied', matches: true};
        north.occupancy[13] = {state: 'free', matches: false};
    }
    let finishSouth;
    const pendingSouth = new Promise((resolve) => { finishSouth = resolve; });
    let finishImport;
    const pendingImport = new Promise((resolve) => { finishImport = resolve; });
    let finishScenario;
    const pendingScenario = new Promise((resolve) => { finishScenario = resolve; });
    let finishHistorical;
    const pendingHistorical = new Promise((resolve) => { finishHistorical = resolve; });
    let finishCapacity;
    const pendingCapacity = new Promise((resolve) => { finishCapacity = resolve; });
    const requests = [];
    let scene;
    class Scene {
        mode = '2d';
        constructor(_canvas, pick) { this.pick = pick; scene = this; }
        draw() {}
        fit() {}
        centerOn(feature) { this.centered = feature.location_id; }
    }

    runInNewContext(clientCode, {
        document: {
            querySelector: () => ({dataset: { url: '/almacen-visual' }}),
            getElementById: (id) => element(id.slice(3)),
            createElement: () => new Element(),
        },
        window: { location: { href: 'http://wms.test/almacen-visual' } },
        WarehouseScene: Scene,
        stateColors: {},
        Option: class { constructor(text, value) { this.text = text; this.value = value; } },
        FormData: class { constructor(form) { return form === element('filters') ? Object.entries(filterValues) : []; } },
        structuredClone, URL, Intl, clearInterval,
        fetch: async (url) => {
            requests.push(url.pathname);
            if (url.pathname === '/almacen-visual/1' && url.searchParams.has('scenario')) return pendingScenario;
            if (url.pathname === '/almacen-visual/1' && url.searchParams.has('version')) return pendingHistorical;
            if (url.pathname === '/almacen-visual/1' && url.searchParams.get('label') === 'DEMORA') return pendingSearch;
            if (url.pathname === '/almacen-visual/1') return response(north);
            if (url.pathname === '/almacen-visual/2') return pendingSouth;
            if (url.pathname === '/almacen-visual/1/planos/validar') return pendingImport;
            if (url.pathname === '/almacen-visual/1/capacidad') return pendingCapacity;
            return response({ message: 'Ficha omitida en este ensayo.' }, false);
        },
    });
    await setImmediate();

    function changeToSouth() {
        element('warehouse').value = '2';
        element('warehouse').dispatchEvent(new Event('change'));
    }

    async function importNorth() {
        element('import-form').elements.plan.files = [{size: 3, text: async () => '{}'}];
        element('import-form').dispatchEvent(new Event('submit'));
        await setImmediate();
    }

    return {element, scene, north, south, scenario, finishSouth, changeToSouth, importNorth, finishImport, finishScenario, finishHistorical, requests, finishCapacity, filterValues, finishSearch};
}

test('la importación exige un escenario nuevo y se descarta al cambiar de nave', async () => {
    const current = await setup();
    await current.importNorth();
    current.finishImport(response({geometry: {...current.north.geometry, source: 'Levantamiento ficticio'}}));
    await setImmediate();
    assert.equal(current.scene.geometry.source, 'Levantamiento ficticio');
    assert.equal(current.element('save-form').elements.new_scenario.required, true);

    const moved = await setup();
    await moved.importNorth();
    moved.changeToSouth();
    moved.finishSouth(response(moved.south));
    moved.finishImport(response({geometry: {...moved.north.geometry, source: 'Resultado anterior'}}));
    await setImmediate();
    assert.equal(moved.scene.geometry.source, 'Sur ficticia');
    assert.equal(moved.element('save-form').elements.new_scenario.required, false);
});

test('al cambiar de nave, una consulta fallida no deja a la vista el plano ni los controles de la anterior', async () => {
    const {element, scene, finishSouth, changeToSouth} = await setup();
    assert.equal(scene.geometry.source, 'Norte ficticia');
    assert.equal(element('editor').hidden, false);
    changeToSouth();
    const loadingGeometry = scene.geometry;
    const loadingEditorHidden = element('editor').hidden;

    finishSouth(response({message: 'No se pudo cargar Sur.'}, false));
    await setImmediate();
    assert.equal(element('status').textContent, 'No se pudo cargar Sur.');
    assert.equal(element('status').dataset.error, 'true');
    assert.equal(scene.geometry, null);
    assert.equal(element('editor').hidden, true);
    assert.equal(element('metrics').children.length, 0);
    assert.equal(element('location').children.length, 1);
    assert.equal(loadingGeometry, null);
    assert.equal(loadingEditorHidden, true);
});

test('la medición se cancela al cambiar de nave y solo calcula entre huecos de la nave cargada', async () => {
    const {element, scene, north, south, finishSouth, changeToSouth} = await setup();
    element('measure').dispatchEvent(new Event('click'));
    scene.pick(north.geometry.features[0], null);
    assert.equal(element('distance').textContent, 'Selecciona el segundo hueco.');

    changeToSouth();
    finishSouth(response(south));
    await setImmediate();
    assert.equal(scene.geometry.source, 'Sur ficticia');
    scene.pick(south.geometry.features[0], null);
    assert.equal(element('distance').textContent, '');

    element('measure').dispatchEvent(new Event('click'));
    south.geometry.features.forEach((feature) => scene.pick(feature, null));
    assert.match(element('distance').textContent, /^2 m en planta/);
});

test('cambiar de escenario cancela la medición entre revisiones del mismo plano', async () => {
    const {element, scene, north, scenario, finishScenario} = await setup();
    element('measure').dispatchEvent(new Event('click'));
    scene.pick(north.geometry.features[0], null);
    assert.equal(element('distance').textContent, 'Selecciona el segundo hueco.');

    element('scenario').value = 'Ensayo';
    element('scenario').dispatchEvent(new Event('change'));
    assert.equal(scene.geometry, null);
    finishScenario(response(scenario));
    await setImmediate();
    assert.match(element('site-note').textContent, /Escenario «Ensayo» · versión 1 · existencias actuales/);
    scene.pick(scenario.geometry.features[0], null);
    assert.equal(element('distance').textContent, '');

    element('measure').dispatchEvent(new Event('click'));
    scenario.geometry.features.forEach((feature) => scene.pick(feature, null));
    assert.match(element('distance').textContent, /^2 m en planta/);
});

test('una revisión histórica fallida no permite ver o editar la revisión anterior', async () => {
    const {element, scene, finishHistorical} = await setup();
    assert.equal(element('editor').hidden, false);
    element('version').value = '1';
    element('version').dispatchEvent(new Event('change'));
    assert.equal(scene.geometry, null);
    assert.equal(element('editor').hidden, true);

    finishHistorical(response({message: 'La revisión solicitada no se pudo cargar.'}, false));
    await setImmediate();
    assert.equal(element('status').textContent, 'La revisión solicitada no se pudo cargar.');
    assert.equal(scene.geometry, null);
    assert.equal(element('editor').hidden, true);
    assert.equal(element('site-note').textContent, '');
    assert.equal(element('version').value, '1');
});

const capacity = {
    as_of: '2026-12-28T10:00:00+01:00',
    warehouse: {
        label: 'Norte ficticia', locations_count: 1, metrics: {
            product_units: {total: 50, occupied: 50, available: 0, configured_count: 1, complete_count: 1, applicable_count: 1},
        },
    },
    zones: [{label: 'Zona A', locations_count: 1, metrics: {}}],
    aisles: [{label: 'Zona A · Calle 1', locations_count: 1, metrics: {}}],
    locations: {11: {
        code: 'FIC-11', status: 'full', label: 'Saturada', percent: 100, source: 'Ensayo', revision: 3,
        metrics: {product_units: {total: 50, occupied: 50, available: 0}},
    }},
};

test('la capa de capacidad consulta bajo demanda y señala la saturación con texto y símbolo', async () => {
    const {element, scene, north, requests, finishCapacity} = await setup();
    assert.equal(element('capacity-layer').hidden, false);
    assert.equal(requests.includes('/almacen-visual/1/capacidad'), false);
    element('layer').value = 'capacity';
    element('layer').dispatchEvent(new Event('change'));
    finishCapacity(response(capacity));
    await setImmediate();
    assert.equal(scene.paint(north.geometry.features[0]).label, '■ FIC-11');
    assert.match(element('location').children[1].text, /Saturada/);
    assert.match(element('capacity-summary').children[0].textContent, /Norte ficticia/);
    scene.pick(north.geometry.features[0], null);
    assert.equal(element('capacity-location').hidden, false);
    assert.match(element('capacity-location').children[1].textContent, /■ Saturada/);
    assert.match(element('capacity-location').children[2].textContent, /100 %/);
});

test('una capacidad de la nave anterior nunca se muestra tras cambiar de ámbito', async () => {
    const {element, south, finishSouth, changeToSouth, finishCapacity} = await setup();
    element('layer').value = 'capacity';
    element('layer').dispatchEvent(new Event('change'));
    changeToSouth();
    finishSouth(response(south));
    finishCapacity(response(capacity));
    await setImmediate();
    assert.equal(element('capacity').hidden, true);
    assert.equal(element('capacity-location').hidden, true);
    assert.deepEqual(element('capacity-summary').children, []);
    assert.equal(element('layer').value, 'state');
});


test('centrar un hueco desplaza la cámara sobre sus coordenadas conservando el zoom', () => {
    const scene = Object.assign(Object.create(WarehouseScene.prototype), {
        canvas: { clientWidth: 800, clientHeight: 500 }, mode: '3d', scale: 0.1,
        camera: { x: 30, y: 40, zoom: 2 },
        project: (point) => {
            assert.deepEqual(point, [1500, 1000, 1250]);
            return [480, 190];
        },
        draw() {},
    });
    scene.centerOn({ x: 1000, y: 0, z: 500, width: 1000, depth: 2000, height: 1500 });
    assert.deepEqual(scene.camera, { x: -50, y: 100, zoom: 2 });
});

test('los resultados localizan el hueco representado y abren solo la ficha de un hueco sin coordenadas', async () => {
    const {element, scene, filterValues, requests} = await setup({search: true});
    assert.equal(element('matches').hidden, true);

    filterValues.sku = 'FICTICIO';
    element('filters').dispatchEvent(new Event('submit'));
    await setImmediate();
    assert.equal(element('matches').hidden, false);
    assert.deepEqual(element('match-location').children.map(({text}) => text), [
        'Selecciona un resultado', 'FIC-11', 'FIC-12 · Sin vínculo · Sin coordenadas en este plano',
    ]);

    element('level').value = '';
    element('match-location').value = '11';
    element('match-location').dispatchEvent(new Event('change'));
    assert.equal(element('locate-match').disabled, false);
    assert.equal(element('match-note').hidden, true);
    element('locate-match').dispatchEvent(new Event('click'));
    await setImmediate();
    assert.equal(scene.selected, 11);
    assert.equal(scene.centered, 11);
    assert.equal(element('level').value, '0');
    assert.equal(element('canvas').focused, true);
    assert.equal(requests.at(-1), '/almacen-visual/1/ubicaciones/11');

    element('match-location').value = '12';
    element('match-location').dispatchEvent(new Event('change'));
    assert.equal(element('match-note').hidden, false);
    element('locate-match').dispatchEvent(new Event('click'));
    await setImmediate();
    assert.equal(scene.selected, 12);
    assert.equal(scene.centered, 11);
    assert.equal(element('detail').focused, true);
    assert.equal(requests.at(-1), '/almacen-visual/1/ubicaciones/12');

    delete filterValues.sku;
    element('filters').dispatchEvent(new Event('submit'));
    await setImmediate();
    assert.equal(element('matches').hidden, true);
    assert.equal(element('locate-match').disabled, true);
});

test('un resultado antiguo no vuelve al visor después de cambiar de nave', async () => {
    const {element, scene, north, south, filterValues, finishSearch, finishSouth, changeToSouth} = await setup({search: true});
    filterValues.label = 'DEMORA';
    element('filters').dispatchEvent(new Event('submit'));
    assert.equal(element('matches').hidden, true);
    delete filterValues.label;
    changeToSouth();
    finishSouth(response(south));
    await setImmediate();
    finishSearch(response(north));
    await setImmediate();
    assert.equal(element('matches').hidden, true);
    assert.equal(scene.geometry.source, south.geometry.source);
});