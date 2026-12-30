import assert from 'node:assert/strict';
import { test } from 'node:test';
import { attestReceiptCount, partitionReceiptLine, proposeReceiptBreakdown, sumReceiptBreakdown } from '../../../resources/js/receipt-workflow/quantities.js';

test('el total propone palés completos y pico sin presumir soportes físicos', () => {
    assert.deepEqual(proposeReceiptBreakdown(3750, 240), { full: 15, peaks: [150] });
    assert.deepEqual(proposeReceiptBreakdown(3750, 0), { full: 0, peaks: [] });
    assert.equal(sumReceiptBreakdown(15, 240, [90, 60]), 3750);
    assert.deepEqual(attestReceiptCount({ total: 3750, full: 15, unitsPerPallet: 240, peaks: [90, 60] }, 16, true),
        { accredited: 0, observed: 16 });
});

test('un recuento compatible exige confirmación y un recuento diferente se conserva como observado', () => {
    const line = { total: 720, full: 3, unitsPerPallet: 240, peaks: [] };
    assert.deepEqual(attestReceiptCount(line, 3, false), { accredited: 0, observed: 3 });
    assert.deepEqual(attestReceiptCount(line, 3, true), { accredited: 3, observed: 0 });
    assert.deepEqual(attestReceiptCount(line, 4, true), { accredited: 0, observed: 4 });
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
