import assert from 'node:assert/strict';
import test from 'node:test';
import { applyScale, arrange, generateAisles, makeObject, mm, normalizePrefix, numberElements, prefixExamples, previewGeometry, rect } from '../../../resources/js/warehouse-designer/layout.js';
import { matchLocationPairs, putOverride, removePlanObjects } from '../../../resources/js/warehouse-designer/catalog.js';
import { palletColor, palletFacts } from '../../../resources/js/warehouse-designer/capacity.js';

test('la retirada del plano afecta solo a la selección y al vínculo de la ubicación retirada', () => {
    const document = {
        prefix: 'PRU',
        objects: [{ id: 'calle-101', label: 'Calle 101' }, { id: 'calle-102', label: 'Calle 102' }, { id: 'borrador', label: 'Cambio pendiente' }],
        links: [{ key: 'calle-101', location_id: 519 }, { key: 'calle-102', location_id: 520 }, { key: 'borrador:1:1:1', location_id: 519 }],
        overrides: [{ key: 'calle-101', code: 'PRU-CALLE-101' }, { key: 'calle-102', code: 'PRU-CALLE-102' }],
        excluded_slots: ['calle-101:2:1:1', 'calle-102:2:1:1'],
    };
    removePlanObjects(document, ['calle-101'], [519]);
    assert.deepEqual(document, {
        prefix: 'PRU',
        objects: [{ id: 'calle-102', label: 'Calle 102' }, { id: 'borrador', label: 'Cambio pendiente' }],
        links: [{ key: 'calle-102', location_id: 520 }],
        overrides: [{ key: 'calle-102', code: 'PRU-CALLE-102' }],
        excluded_slots: ['calle-102:2:1:1'],
    });
});

const model = { id: 'm', width: 3000, depth: 1000, height: 4000, bays: 3, positions: 1, levels: [700, 700, 700, 700, 700] };

function legacyObject(...args) {
    const object = makeObject(...args);
    delete object.code_style;
    return object;
}

test('MAXIMO conserva las propuestas históricas y añade profundidad cuando procede', () => {
    const objects = [legacyObject('rack', 'Estantería', 0, 0, model, 'rack'),
        legacyObject('floor-aisle', 'Suelo', 0, 3000, null, 'suelo'),
        legacyObject('rack-aisle', 'Estantes', 0, 6000, null, 'estantes'),
        legacyObject('traffic', 'Pasillo', 0, 9000, null, 'circulacion'), legacyObject('wall', 'Pared', 0, 10000, null, 'pared')];
    numberElements(objects);
    const document = { pattern: 'MAXIMO', width: 15000, depth: 60000, height: 7000, models: [model], objects, links: [] };
    const plan = previewGeometry(document, 'N23-ENSAYO');
    assert.deepEqual(plan.features.filter((f) => !f.key).map((f) => f.element_code), ['N23E1', 'N23C2', 'N23C3', 'N23P1']);
    const floorAisle = plan.features.find((f) => f.key === 'suelo');
    assert.deepEqual([floorAisle.code, floorAisle.type, floorAisle.height], ['N23C1', 'slot', 0]);
    assert.equal(plan.features[1].code, 'N23E1R1H1');
    assert.equal(plan.features[15].code, 'N23E1R3H5');
    document.models = [{ ...model, positions: 2 }];
    document.prefix = 'N19';
    assert.equal(previewGeometry(document, 'X').features[2].code, 'N19E1R1H1D2');
    document.objects.push(legacyObject('floor', 'Palés en suelo', 3000, 13000, null, 'floor1'));
    numberElements(document.objects);
    putOverride(document, 'rack:1:1:2', { code: 'N19ALTERNATIVO', name: 'Hueco profundo' });
    const updated = previewGeometry(document, 'X');
    assert.equal(updated.features[2].code, 'N19ALTERNATIVO');
    assert.equal(updated.features[2].name, 'Hueco profundo');
    assert.equal(updated.features.at(-1).code, 'N19U1');
});

test('las nuevas calles, zonas y posiciones adoptan códigos cortos en planos históricos', () => {
    const rackModel = { ...model, bays: 4 };
    const objects = [
        { ...legacyObject('floor-aisle', 'Calle histórica', 0, 0, null, 'legacy'), aisle: '02' },
        { ...makeObject('floor-aisle', 'Calle 1', 2000, 0, null, 'c1'), aisle: '01' },
        { ...makeObject('floor-aisle', 'Calle 15', 4000, 0, null, 'c15'), aisle: '15' },
        { ...makeObject('floor', 'Zona 2', 0, 10000, null, 'z2'), number: 2 },
        { ...makeObject('rack', 'Estantería 3', 0, 13000, rackModel, 'e3'), number: 3 },
        makeObject('traffic', 'Circulación', 6000, 0, null, 'p1'),
    ];
    numberElements(objects, false);
    const document = { pattern: '{nave}-{calle}-{rack}-{nivel}-{posicion}', width: 10000, depth: 20000, height: 7000,
        models: [rackModel], objects, links: [{ key: 'c1', location_id: 17 }] };
    const get = (plan, key) => plan.features.find((f) => f.key === key);
    const plan = previewGeometry(document, '23');
    assert.equal(get(plan, 'legacy').code, '23-02-CALLE-HIST-RICA-01-01');
    assert.equal(get(plan, 'legacy').compactCode, 'N23-CALLE-2');
    assert.deepEqual(['c1', 'c15', 'z2', 'e3:4:2:1'].map((key) => get(plan, key).code),
        ['N23-CALLE-1', 'N23-CALLE-15', 'N23-ZONA-2', 'N23-E03-02-04']);
    assert.deepEqual(['c1', 'c15', 'z2'].map((key) => [get(plan, key).level, get(plan, key).position]),
        [[null, null], [null, null], [null, null]]);
    assert.equal(get(plan, 'p1'), undefined);
    assert.equal(plan.features.find((f) => f.object === 'p1').type, 'aisle');
    assert.equal(get(previewGeometry(document, 'Nave 38'), 'c1').code, 'N38-CALLE-1');
    putOverride(document, 'c1', { code: 'N23-CALLE-ALFA', name: 'Calle Alfa' });
    assert.equal(get(previewGeometry(document, '23'), 'c1').location_id, 17);
    assert.equal(get(previewGeometry(document, '23'), 'c1').code, 'N23-CALLE-ALFA');
    document.models[0] = { ...rackModel, positions: 2 };
    assert.equal(get(previewGeometry(document, '23'), 'e3:4:2:2').code, 'N23-E03-02-04-02');
});

test('la nomenclatura se previsualiza con el prefijo operativo normalizado de cada nave', () => {
    for (const prefix of ['PRU', 'N38', 'N23']) {
        assert.deepEqual(prefixExamples(' ' + prefix.toLowerCase() + ' '), [
            prefix + '-CALLE-1', prefix + '-CALLE-2', prefix + '-ZONA-1', prefix + '-E01-01-01',
        ]);
    }
    assert.equal(normalizePrefix(' abc123456789 '), 'ABC123456789');
    assert.equal(normalizePrefix(' 38 '), '38');
    assert.equal(prefixExamples('0')[0], '0-CALLE-1');
    for (const value of ['', 'AB C', 'PRU-1', 'AÑ', 'ß', 'ABC1234567890']) assert.deepEqual(prefixExamples(value), []);
});

test('una calle de suelo numerada toma su código del nombre y conserva el código manual', () => {
    const street = { ...makeObject('floor-aisle', 'Calle 101', 0, 0, null, 'c1'), number: 1, aisle: '01' };
    const second = makeObject('floor-aisle', ' calle 00102 ', 2000, 0, null, 'c2');
    const document = { prefix: 'PRU', pattern: 'MAXIMO', models: [], objects: [street, second],
        links: [{ key: 'c1', location_id: 17 }] };
    const codes = () => previewGeometry(document, '23').features.map(({ key, code, location_id }) => [key, code, location_id]);
    assert.deepEqual(codes(), [['c1', 'PRU-CALLE-101', 17], ['c2', 'PRU-CALLE-102', null]]);
    document.prefix = 'N38';
    putOverride(document, 'c2', { code: 'CALLE-PERSONALIZADA' });
    assert.deepEqual(codes(), [['c1', 'N38-CALLE-101', 17], ['c2', 'CALLE-PERSONALIZADA', null]]);
    assert.equal(previewGeometry({ ...document, prefix: null }, 'Ensayo').features[0].code, '');
});

test('las medidas admiten decimales en español con precisión de un milímetro', () => {
    assert.equal(mm('1,250'), 1250);
    assert.equal(mm('1.250'), 1250);
    assert.equal(mm(' 0,005 '), 5);
    assert.equal(mm('0'), 0);
    for (const value of ['', '1,2.50', '45,1234', '1e3', '1 234']) assert.throws(() => mm(value), /medidas/);
});

test('el panel separa palés acreditados, entradas comprometidas y disponibilidad', () => {
    const capacity = { max: 24, occupied: 18, identified: 18, committed: 2, available: 4, percent: 75 };
    assert.deepEqual(palletFacts(capacity, 24, true), {
        occupied: '18 palés · 75 %', committed: '2', available: '4 plazas', state: 'Capacidad vigente · 24 palés',
    });
    assert.match(palletFacts({ ...capacity, occupied: 25 }, 24, true).state, /Sobreocupada/);
    assert.match(palletFacts({ ...capacity, max: null, percent: null, available: null }, null, true).state, /Capacidad sin definir/);
    assert.match(palletFacts({ ...capacity, occupied: null, available: null }, 24, true).occupied, /18 identificados · total sin acreditar/);
    assert.notEqual(palletColor(capacity), palletColor({ ...capacity, occupied: null }));
    assert.match(palletFacts(null, 24, false).state, /24 palés al publicar/);
});

test('los vínculos por parejas son atómicos y los datos personalizados se conservan en borrador', () => {
    const locations = [{ id: 8, code: 'A1' }, { id: 9, code: 'B2' }];
    const slots = [{ key: 'r1:1:1:1', code: 'N23E1R1H1' }, { key: 'r1:2:1:1', code: 'N23E1R2H1' }];
    const links = matchLocationPairs('a1;N23E1R1H1', locations, slots, []);
    assert.deepEqual(links, [{ key: 'r1:1:1:1', location_id: 8 }]);
    assert.throws(() => matchLocationPairs('B2;N23E1R2H1\nA1;N23E1R2H1', locations, slots, links), /ya está vinculado/);
    assert.equal(links.length, 1);
    const draft = {};
    putOverride(draft, slots[0].key, { code: 'N23E1R1H1', name: 'Etiqueta revisada' });
    assert.equal(draft.overrides[0].name, 'Etiqueta revisada');
    putOverride(draft, slots[0].key, {});
    assert.deepEqual(draft.overrides, []);
});

test('15 calles en profundidad y tres racks generan 45 posiciones estables', () => {
    let count = 0;
    const aisles = generateAisles({ count: 15, width: 600, length: 33000, gap: 350, x: 500, y: 1200,
        first: 1, orientation: 'longitudinal', direction: 'forward', sides: 'none', racks: 1 }, null, () => 'c' + (++count));
    assert.equal(aisles.length, 15);
    assert.deepEqual([aisles[14].x, aisles[14].y, aisles[14].aisle], [13800, 1200, '15']);
    const racks = [1, 2, 3].map((n) => makeObject('rack', 'R' + n, n * 3500, 36000, model, 'r' + n));
    const document = { width: 15000, depth: 60000, height: 7000, models: [model], objects: [...aisles, ...racks],
        pattern: '{nave}-{calle}-{lado}-{rack}-{nivel}-{posicion}', links: [{ key: 'r1:1:1:1', location_id: 7 }] };
    const plan = previewGeometry(document, 'N23');
    const slots = plan.features.filter((f) => f.type === 'slot');
    assert.equal(slots.length, 45);
    assert.equal(new Set(slots.map((f) => f.code)).size, 45);
    assert.equal(slots[0].location_id, 7);
    assert.deepEqual(previewGeometry(JSON.parse(JSON.stringify(document)), 'N23'), plan);
    assert.equal(slots.at(-1).z, 2800);
});

test('generar calles conserva la altura medida y permite dejarla pendiente', () => {
    const input = { count: 1, width: 1200, length: 6000, height: 2300, gap: 0,
        x: 0, y: 0, first: 1, orientation: 'longitudinal', direction: 'both', sides: 'none', racks: 1 };
    const [floor] = generateAisles({ ...input, type: 'floor-aisle' }, null, () => 'suelo');
    const [traffic] = generateAisles({ ...input, type: 'traffic' }, null, () => 'paso');
    assert.equal(floor.height, 2300);
    assert.equal(traffic.height, 0);
    assert.equal(makeObject('floor', 'Zona', 0, 0, null, 'zona').height, 0);
});

test('la rotación de un rack rota juntas la planta y sus posiciones', () => {
    const rack = makeObject('rack', 'R1', 3000, 4000, model, 'r1');
    rack.turn = 1;
    const plan = previewGeometry({ width: 15000, depth: 60000, height: 7000, models: [model], objects: [rack],
        pattern: '{rack}-{nivel}-{posicion}', links: [] }, 'N23');
    assert.deepEqual(rect(rack), { x: 3000, y: 4000, width: 1000, depth: 3000 });
    assert.equal(plan.features[3].y, 6000);
    assert.equal(plan.features[3].width, 1000);
});

test('la separación uniforme mide el hueco entre bordes y la calibración conserva el punto fijo', () => {
    const objects = [0, 2300, 8000].map((x, i) => ({ ...makeObject('rack', 'R', x, i * 1200, model, 'r' + i), width: 1000 }));
    const ids = new Set(objects.map((x) => x.id));
    assert.equal(arrange({ objects }, ids, 'x', true), true);
    assert.deepEqual(objects.map((x) => x.x), [0, 4000, 8000]);
    assert.equal(arrange({ objects }, ids, 'y'), true);
    assert.deepEqual(objects.map((x) => x.y), [0, 0, 0]);
    assert.deepEqual(applyScale({ x: 0, y: 0, width: 900, depth: 300 }, { x: 100, y: 100 }, { x: 400, y: 100 }, 600),
        { x: -100, y: -100, width: 1800, depth: 600 });
    assert.throws(() => applyScale({}, { x: 1, y: 1 }, { x: 1, y: 1 }, 500), /distintos/);
});

test('un hueco retirado no vuelve a aparecer en el rack hasta que se restaura', () => {
    const rack = legacyObject('rack', 'R1', 3000, 4000, model, 'r1');
    numberElements([rack]);
    const document = { width: 15000, depth: 60000, height: 7000, models: [model], objects: [rack],
        pattern: 'MAXIMO', links: [{ key: 'r1:2:1:1', location_id: 7 }],
        excluded_slots: ['r1:1:1:1'] };
    const plan = previewGeometry(document, 'N23');
    assert.equal(plan.features.filter((f) => f.type === 'slot').length, 14);
    assert.ok(!plan.features.some((f) => f.key === 'r1:1:1:1'));
    assert.equal(plan.features.find((f) => f.key === 'r1:2:1:1').location_id, 7);
    document.excluded_slots = [];
    assert.equal(previewGeometry(document, 'N23').features.find((f) => f.key === 'r1:1:1:1').code, 'N23E1R1H1');
});
