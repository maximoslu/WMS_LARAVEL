import assert from 'node:assert/strict';
import test from 'node:test';
import { applyScale, arrange, generateAisles, makeObject, previewGeometry, rect } from '../../../resources/js/warehouse-designer/layout.js';

const model = { id: 'm', width: 3000, depth: 1000, height: 4000, bays: 3, positions: 1, levels: [700, 700, 700, 700, 700] };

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
