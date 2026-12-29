import assert from 'node:assert/strict';
import test from 'node:test';
import { applyScale, arrange, generateAisles, makeObject, numberElements, previewGeometry, rect } from '../../../resources/js/warehouse-designer/layout.js';
import { matchLocationPairs, putOverride } from '../../../resources/js/warehouse-designer/catalog.js';

const model = { id: 'm', width: 3000, depth: 1000, height: 4000, bays: 3, positions: 1, levels: [700, 700, 700, 700, 700] };

test('MAXIMO distingue ubicaciones, calles y paredes, y añade profundidad cuando procede', () => {
    const objects = [makeObject('rack', 'Estantería', 0, 0, model, 'rack'),
        makeObject('floor-aisle', 'Suelo', 0, 3000, null, 'suelo'),
        makeObject('rack-aisle', 'Estantes', 0, 6000, null, 'estantes'),
        makeObject('traffic', 'Pasillo', 0, 9000, null, 'circulacion'), makeObject('wall', 'Pared', 0, 10000, null, 'pared')];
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
    document.objects.push(makeObject('floor', 'Palés en suelo', 3000, 13000, null, 'floor1'));
    numberElements(document.objects);
    putOverride(document, 'rack:1:1:2', { code: 'N19ALTERNATIVO', name: 'Hueco profundo' });
    const updated = previewGeometry(document, 'X');
    assert.equal(updated.features[2].code, 'N19ALTERNATIVO');
    assert.equal(updated.features[2].name, 'Hueco profundo');
    assert.equal(updated.features.at(-1).code, 'N19U1');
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
    const rack = makeObject('rack', 'R1', 3000, 4000, model, 'r1');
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
