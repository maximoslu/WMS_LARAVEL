import test from 'node:test';
import assert from 'node:assert/strict';
import { orderStockLineKey, orderStockOptions } from '../../../resources/js/order-stock-selector.js';

const reference = {
    item_id: 15, sku: 'REF-015', description: 'Referencia de prueba', units_per_pallet: 100,
    allows_units: true, allows_pallets: true, allows_deficit: false,
    boxes: [{ name: 'Caja A', units_per_box: 12 }],
    batches: [
        { id: 8, lot: 'NO LOTE', units: 125, pallets: 1, peaks: { 1: 25 }, units_per_pallet: 100 },
        { id: 9, lot: 'L-002', units: 110, pallets: 1, peaks: { 2: 10 }, units_per_pallet: 100 },
        { id: 10, lot: 'NO LOTE', units: 90, pallets: 0, peaks: { 3: 40, 4: 50 }, units_per_pallet: 100 },
    ],
};

test('separates any lot, no lot and an exact batch', () => {
    const anyLot = orderStockOptions(reference, '', null);
    const noLot = orderStockOptions(reference, 'NO LOTE', null);
    const manual = orderStockOptions(reference, 'NO LOTE', reference.batches[2]);
    assert.equal(anyLot.find((choice) => choice.line_type === 'unit').quantity_max, 325);
    assert.equal(noLot.find((choice) => choice.line_type === 'unit').quantity_max, 215);
    assert.equal(noLot.find((choice) => choice.line_type === 'peak').quantity_max, 3);
    assert.equal(manual.find((choice) => choice.stock_peak_index === 4).units_per_peak, 50);
    assert.equal(manual.find((choice) => choice.stock_peak_index === 4).stock_pallet_id, 10);
    assert.equal(manual.find((choice) => choice.line_type === 'box').quantity_max, 7);
    assert.notEqual(orderStockLineKey(anyLot[0]), orderStockLineKey(noLot[0]));
    assert.notEqual(orderStockLineKey(manual[1]), orderStockLineKey(manual[2]));
});

test('counts whole boxes by batch and honors unit deficit only for unspecific demand', () => {
    assert.equal(orderStockOptions(reference, '', null).find((choice) => choice.line_type === 'box').quantity_max, 26);
    const deficit = { ...reference, allows_deficit: true, allows_pallets: false, batches: [] };
    assert.deepEqual(orderStockOptions(deficit, 'NO LOTE', null), []);
    const [option] = orderStockOptions(deficit, '', null);
    assert.equal(option.line_type, 'unit');
    assert.equal(option.quantity_max, null);
});

test('keeps the alias origin and totals only boxes with the same factor', () => {
    const mixed = {
        ...reference,
        boxes: [{ name: 'Caja A', units_per_box: 12 }, { name: 'Caja A', units_per_box: 10 }],
        batches: [
            { ...reference.batches[0], item_id: 18, boxes: [{ name: 'Caja A', units_per_box: 12 }] },
            { ...reference.batches[1], item_id: 15, boxes: [{ name: 'Caja A', units_per_box: 10 }] },
        ],
    };
    const manual = orderStockOptions(mixed, '', mixed.batches[0]);
    assert.equal(manual[0].item_id, 18);
    const boxes = orderStockOptions(mixed, '', null).filter((choice) => choice.line_type === 'box');
    assert.deepEqual(boxes.map((box) => [box.box_factor, box.quantity_max]), [[12, 10], [10, 11]]);
    assert.notEqual(orderStockLineKey(boxes[0]), orderStockLineKey(boxes[1]));
});
