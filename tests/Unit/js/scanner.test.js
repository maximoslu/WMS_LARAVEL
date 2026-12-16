import assert from 'node:assert/strict';
import test from 'node:test';
import { createPdaScanAdapter } from '../../../resources/js/scan/pda-adapter.js';
import { bindScanInput, createScanner, decodeBarcode } from '../../../resources/js/scan/scanner.js';

const gtin = '00012345600012';
const unit = 'WMS-0001020304050607080A';
const separator = '\u001d';

test('la captura conserva los ceros, los espacios del valor crudo y los caracteres de un código normal', () => {
    const raw = '  000042-ab  ';
    const { status, reading } = decodeBarcode(raw);
    assert.equal(status, 'accepted');
    assert.equal(reading.kind, 'plain');
    assert.equal(reading.value, '000042-ab');
    assert.equal(reading.raw, raw);
    assert.equal(decodeBarcode(']E000012345600012').reading.value, gtin);
});

test('acepta matrícula existente con lector Code 39, asteriscos y entrada manual', () => {
    const decoded = decodeBarcode(`]A0*${unit}*`);
    assert.equal(decoded.reading.kind, 'logistic-unit');
    assert.equal(decoded.reading.format, 'code_39');
    assert.equal(decoded.reading.value, unit);
    assert.equal(decodeBarcode(unit.toLowerCase()).reading.value, unit);
    assert.equal(decodeBarcode('WMS-000Z').reason, 'invalid-logistic-unit');
    assert.equal(decodeBarcode(']A0*ABC').reason, 'invalid-code-39');
});

test('no convierte un identificador numérico no etiquetado en una cadena de elementos GS1', () => {
    const raw = `01${gtin}`;
    assert.equal(decodeBarcode(raw).reading.kind, 'plain');
    assert.deepEqual(decodeBarcode(raw, { syntax: 'gs1' }).reading.elements, [{ ai: '01', value: gtin }]);
});

test('decodifica GS1 desde distintos identificadores AIM, GS, FNC1 textual y HRI', () => {
    const elements = [{ ai: '01', value: gtin }, { ai: '10', value: '00LOTE' }, { ai: '21', value: '0003' }];
    for (const raw of [
        `]C101${gtin}1000LOTE${separator}210003`,
        `]d201${gtin}1000LOTE<GS>210003`,
        `]Q301${gtin}1000LOTE<FNC1>210003`,
        `]e001${gtin}1000LOTE${separator}210003`,
        `${separator}01${gtin}1000LOTE${separator}210003`,
        `(01)${gtin}(10)00LOTE(21)0003`,
    ]) {
        const { status, reading } = decodeBarcode(raw);
        assert.equal(status, 'accepted', raw);
        assert.deepEqual(reading.elements, elements);
        assert.equal(reading.raw, raw);
    }
});

test('conserva longitud y ceros en SSCC, serie, peso y caducidad; separa un AI no predefinido', () => {
    const raw = `]C100000123456000000012310300012317271231422724${separator}21001`;
    assert.deepEqual(decodeBarcode(raw).reading.elements, [
        { ai: '00', value: '000123456000000012' },
        { ai: '3103', value: '000123' },
        { ai: '17', value: '271231' },
        { ai: '422', value: '724' },
        { ai: '21', value: '001' },
    ]);
    assert.equal(decodeBarcode(raw.replace(separator, '')).reason, 'gs1-invalid-value');
});

test('no busca identificadores dentro de un campo variable sin separador', () => {
    const { reading } = decodeBarcode(']C110LOTE21ABC');
    assert.deepEqual(reading.elements, [{ ai: '10', value: 'LOTE21ABC' }]);
    assert.deepEqual(decodeBarcode(']C110LOTE(XX)').reading.elements, [{ ai: '10', value: 'LOTE(XX)' }]);
});

test('acepta texto de lote con el alfabeto GS1 y rechaza espacios dentro del campo', () => {
    assert.equal(decodeBarcode(']C110AB%/+_-').status, 'accepted');
    assert.equal(decodeBarcode(']C110AB CD').reason, 'gs1-invalid-value');
});

test('rechaza longitud, alfabeto, checksum, separadores incorrectos e identificadores no admitidos', () => {
    const invalid = [
        ['(01)00012345600013', 'gs1-invalid-check-digit'],
        ['(01)123', 'gs1-invalid-value'],
        ['(37)00ABC', 'gs1-invalid-value'],
        ['(240)', 'gs1-invalid-value'],
        [`(10)${'A'.repeat(21)}`, 'gs1-invalid-value'],
        [`]C110ABC${separator}`, 'gs1-invalid-separator'],
        [`]C110ABC${separator}${separator}21XYZ`, 'gs1-invalid-separator'],
        ['(99)TEST', 'gs1-unsupported-ai'],
        [']C155ABC', 'gs1-unsupported-ai'],
        [']Z7AB', 'unsupported-aim'],
        [`X\nY`, 'invalid-input'],
        ['X'.repeat(513), 'invalid-input'],
        [123, 'invalid-input'],
        [' ', 'empty'],
    ];
    for (const [raw, reason] of invalid) {
        assert.equal(decodeBarcode(raw).reason, reason, raw);
    }
});

test('omite el mismo código en una ráfaga y permite códigos consecutivos y repeticiones posteriores', () => {
    let time = 0;
    const scanner = createScanner({ now: () => time });
    assert.equal(scanner.submit('0007', { source: 'keyboard' }).status, 'accepted');
    time = 100;
    assert.equal(scanner.submit('0007', { source: 'camera' }).status, 'duplicate');
    assert.equal(scanner.submit('0008').status, 'accepted');
    assert.equal(scanner.submit('0007').status, 'accepted');
    time = 450;
    assert.equal(scanner.submit('0007').status, 'accepted');
    scanner.reset();
    assert.equal(scanner.submit('0007').status, 'accepted');
});

test('la detección de duplicados usa elementos GS1 equivalentes y una lectura errónea no rompe la ráfaga', () => {
    const scanner = createScanner({ now: () => 1 });
    assert.equal(scanner.submit(`]C101${gtin}10LOTE${separator}21004`).status, 'accepted');
    assert.equal(scanner.submit('(01)0').status, 'invalid');
    assert.equal(scanner.submit(`(01)${gtin}(10)LOTE(21)004`).status, 'duplicate');
});

class ScanField extends EventTarget {
    value = '';
    selectionStart = 0;
    selectionEnd = 0;

    setRangeText(text, start, end) {
        this.value = this.value.slice(0, start) + text + this.value.slice(end);
    }

    keydown(properties) {
        const event = Object.assign(new Event('keydown', { cancelable: true }), properties);
        this.dispatchEvent(event);
        return event;
    }
}

test('el input consume Enter una vez y queda libre para el siguiente código', () => {
    const input = new ScanField();
    const captured = [];
    const dispose = bindScanInput(input, value => captured.push(value));
    input.value = '0001';
    assert.equal(input.keydown({ key: 'Enter' }).defaultPrevented, true);
    assert.equal(input.value, '');
    input.keydown({ key: 'Enter', repeat: true });
    input.value = '0002';
    input.keydown({ key: 'Enter' });
    input.keydown({ key: 'Enter' });
    dispose();
    input.value = '0003';
    assert.equal(input.keydown({ key: 'Enter' }).defaultPrevented, false);
    assert.deepEqual(captured, ['0001', '0002']);
});

test('el input respeta composición y modificadores y transforma Ctrl+] en GS sin perder caracteres', () => {
    const input = new ScanField();
    const captured = [];
    bindScanInput(input, value => captured.push(value));
    input.value = '10LOTE2101';
    input.selectionStart = input.selectionEnd = 6;
    assert.equal(input.keydown({ key: 'Enter', isComposing: true }).defaultPrevented, false);
    assert.equal(input.keydown({ key: 'Enter', ctrlKey: true }).defaultPrevented, false);
    assert.equal(input.keydown({ key: ']', ctrlKey: true, repeat: true }).defaultPrevented, true);
    assert.equal(input.value, '10LOTE2101');
    assert.equal(input.keydown({ key: ']', ctrlKey: true }).defaultPrevented, true);
    input.keydown({ key: 'Enter' });
    assert.deepEqual(captured, [`10LOTE${separator}2101`]);
});

test('el adaptador PDA emite exactamente pda:scan con el valor crudo, solo después de aceptar', () => {
    const terminal = new EventTarget();
    const events = [];
    terminal.addEventListener('pda:scan', event => events.push(event.detail));
    const adapter = createPdaScanAdapter(terminal, { now: () => 0 });
    const raw = `]C101${gtin}10000${separator}210003`;
    assert.equal(adapter.submit(raw, { source: 'camera' }).status, 'accepted');
    assert.equal(adapter.submit(raw, { source: 'camera' }).status, 'duplicate');
    assert.equal(adapter.submit('(01)0').status, 'invalid');
    assert.deepEqual(events, [{ raw }]);
    adapter.reset();
    assert.equal(adapter.submit(raw, { source: 'keyboard' }).status, 'accepted');
    assert.deepEqual(events, [{ raw }, { raw }]);
});
