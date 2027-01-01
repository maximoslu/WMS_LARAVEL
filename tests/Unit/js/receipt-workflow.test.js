import assert from 'node:assert/strict';
import { test } from 'node:test';
import { attestReceiptCount, partitionReceiptLine, proposeReceiptBreakdown, receiptQuantityChanges, sumReceiptBreakdown } from '../../../resources/js/receipt-workflow/quantities.js';

test('el total propone palés completos y pico sin presumir soportes físicos', () => {
    assert.deepEqual(proposeReceiptBreakdown(3750, 240), { full: 15, peaks: [150] });
    assert.deepEqual(proposeReceiptBreakdown(3750, 0), { full: 0, peaks: [] });
    assert.equal(sumReceiptBreakdown(15, 240, [90, 60]), 3750);
    assert.deepEqual(attestReceiptCount({ total: 3750, full: 15, unitsPerPallet: 240, peaks: [90, 60] }, 16, false),
        { accredited: 0, observed: 16 });
});

test('un recuento compatible exige confirmación y un recuento diferente se conserva como observado', () => {
    const line = { total: 720, full: 3, unitsPerPallet: 240, peaks: [] };
    assert.deepEqual(attestReceiptCount(line, 3, false), { accredited: 0, observed: 3 });
    assert.deepEqual(attestReceiptCount(line, 3, true), { accredited: 3, observed: 0 });
    assert.deepEqual(attestReceiptCount(line, 4, true), { accredited: 0, observed: 4 });
});

test('introduce 1900 unidades o diez palés y conserva los dos picos al cambiar de modo', () => {
    const initial = { total: 1900, full: 0, unitsPerPallet: 190, peaks: [] };
    const pallets = receiptQuantityChanges(initial, 'total', 'quantity');
    assert.deepEqual(pallets, { full: 10, peaks: [] });
    assert.deepEqual(receiptQuantityChanges(initial, 'total'), pallets);
    assert.deepEqual(receiptQuantityChanges({ ...initial, ...pallets }, 'breakdown', 'mode'), {});
    assert.deepEqual(receiptQuantityChanges({ ...initial, ...pallets, total: 0 }, 'breakdown', 'breakdown'), { total: 1900 });

    const withPeaks = { ...initial, ...pallets, peaks: [20, 30] };
    assert.deepEqual(receiptQuantityChanges(withPeaks, 'breakdown', 'breakdown'), { total: 1950 });
    const saved = { ...withPeaks, total: 1950 };
    assert.deepEqual(receiptQuantityChanges(saved, 'total', 'mode'), {});
    assert.deepEqual(receiptQuantityChanges(saved, 'breakdown', 'mode'), {});
});

test('mantiene el total sin paletizado y recupera su desglose al informar unidades por palé', () => {
    const line = { total: 1950, full: 0, unitsPerPallet: 0, peaks: [] };
    assert.deepEqual(receiptQuantityChanges(line, 'breakdown', 'mode'), {});
    assert.deepEqual(receiptQuantityChanges({ ...line, unitsPerPallet: 190 }, 'breakdown', 'units'), { full: 10, peaks: [50] });
    assert.deepEqual(receiptQuantityChanges({ ...line, total: 50 }, 'breakdown', 'breakdown'), { total: 0 });
});

test('el modo total conserva la distribución declarada de 11000 y sus dos picos de 500', () => {
    const line = { total: 11000, full: 10, unitsPerPallet: 1000, peaks: [500, 500] };
    assert.deepEqual(proposeReceiptBreakdown(line.total, line.unitsPerPallet), { full: 11, peaks: [] });
    for (const reason of ['quantity', 'units', 'breakdown', 'mode', 'catalog']) {
        assert.deepEqual(receiptQuantityChanges(line, 'total', reason, true), {});
    }
    assert.deepEqual(receiptQuantityChanges(line, 'breakdown', 'mode', true), {});
    assert.deepEqual(attestReceiptCount(line, 12, false), { accredited: 0, observed: 12 });
    assert.deepEqual(attestReceiptCount(line, 12, true), { accredited: 12, observed: 0 });
    assert.deepEqual(attestReceiptCount(line, 11, true), { accredited: 11, observed: 0 });
    assert.deepEqual(attestReceiptCount(line, 10, true), { accredited: 0, observed: 10 });
    assert.deepEqual(attestReceiptCount({ ...line, total: 10900 }, 12, true), { accredited: 0, observed: 12 });
});

test('el modo por palés conserva los picos cuando su suma alcanza o supera un palé completo', () => {
    const line = { total: 12000, full: 12, unitsPerPallet: 1000, peaks: [500, 500] };
    assert.deepEqual(receiptQuantityChanges(line, 'breakdown', 'breakdown', true), { total: 13000 });
    assert.deepEqual(attestReceiptCount({ ...line, total: 13000 }, 14, true), { accredited: 14, observed: 0 });
    const larger = { ...line, total: 14000, peaks: [700, 500, 800] };
    assert.deepEqual(receiptQuantityChanges(larger, 'breakdown', 'breakdown', true), { total: 14000 });
    assert.deepEqual(receiptQuantityChanges(larger, 'total', 'mode', true), {});
    assert.deepEqual(attestReceiptCount(larger, 15, true), { accredited: 15, observed: 0 });
});

test('el reparto de palés y picos conserva unidades y respeta el pico que se eligió', () => {
    const source = { total: 3750, full: 15, unitsPerPallet: 240, peaks: [90, 60], accredited: 0, serials: [] };
    const { remaining, moved } = partitionReceiptLine(source, { fullOrUnits: 5, peakIndexes: [1], serials: [] });
    assert.deepEqual(moved, { total: 1260, full: 5, peaks: [60], accredited: 0, serials: [] });
    assert.deepEqual(remaining, { total: 2490, full: 10, peaks: [90], accredited: 0, serials: [] });
    assert.throws(() => partitionReceiptLine(source, { fullOrUnits: 15, peakIndexes: [0, 1], serials: [] }), /elige una parte/i);
    assert.throws(() => partitionReceiptLine({ ...source, total: 3600 }, { fullOrUnits: 5, peakIndexes: [], serials: [] }), /concilia/i);
});

test('el reparto de palés completos conserva la evidencia y distribuye series sin duplicarlas', () => {
    const source = { total: 4, full: 2, unitsPerPallet: 2, peaks: [], accredited: 2, serials: ['A', 'B', 'C', 'D'] };
    const { remaining, moved } = partitionReceiptLine(source, { fullOrUnits: 1, peakIndexes: [], serials: ['c', 'd'] });
    assert.deepEqual(moved, { total: 2, full: 1, peaks: [], accredited: 1, serials: ['C', 'D'] });
    assert.deepEqual(remaining, { total: 2, full: 1, peaks: [], accredited: 1, serials: ['A', 'B'] });
    assert.throws(() => partitionReceiptLine(source, { fullOrUnits: 1, peakIndexes: [], serials: ['C', 'C'] }), /series/i);
    assert.throws(() => partitionReceiptLine(source, { fullOrUnits: 1, peakIndexes: [], serials: ['X', 'Y'] }), /series/i);
});

test('el reparto de unidades sueltas conserva cantidades sin inventar paletizado', () => {
    const source = { total: 27, full: 0, unitsPerPallet: 0, peaks: [], accredited: 0, serials: [] };
    const { remaining, moved } = partitionReceiptLine(source, { fullOrUnits: 8, peakIndexes: [], serials: [] });
    assert.equal(remaining.total, 19);
    assert.deepEqual(moved, { total: 8, full: 0, peaks: [], accredited: 0, serials: [] });
});
