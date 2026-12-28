import assert from 'node:assert/strict';
import test from 'node:test';
import { attachGuidedReceipt } from '../../../resources/js/receipt-pda/terminal.js';

function receiptDom() {
    class Element extends EventTarget {
        value = '';
        textContent = '';
        disabled = false;
        children = [];
        removeAttribute() {}
        focus() {}
        replaceChildren() { this.value = ''; this.children = []; }
        add(option) { this.value ||= option.value; }
        append(child) { this.children.push(child); }
        click() { this.dispatchEvent(new Event('click')); }
    }

    const names = ['receipt', 'receipt-line', 'receipt-status', 'receipt-fields', 'receipt-confirm', 'receipt-save',
        'receipt-summary', 'receipt-location', 'receipt-reference', 'receipt-review', 'scan', 'scan-status',
        'damage-form', 'damage-note', 'damage-reason', 'damage-evidence', 'damage-save', 'receipt-suggest',
        'receipt-destinations', 'receipt-suggestion-status'];
    const elements = Object.fromEntries(names.map(name => [name, new Element()]));
    const fields = Object.fromEntries(['articleCode', 'quantity', 'lot', 'expiry', 'bestBefore', 'serials', 'condition', 'locationCode']
        .map(name => [name, Object.assign(new Element(), {dataset: {field: name}})]));
    elements['receipt-fields'].querySelectorAll = () => Object.values(fields);
    const root = new EventTarget();
    root.querySelector = selector => elements[selector.slice(10, -1)];
    const originalOption = globalThis.Option;
    const originalDocument = globalThis.document;
    globalThis.Option = class {
        constructor(_label, value) { this.value = String(value); }
    };
    globalThis.document = {createElement: () => new Element()};

    return {root, elements, fields, restore() {
        globalThis.Option = originalOption;
        globalThis.document = originalDocument;
    }};
}

test('la recepción indica el rechazo junto al lector y conserva una sola copia de una serie releída', () => {
    const {root, elements, fields, restore} = receiptDom();
    try {
        const send = () => assert.fail('Escanear no debe confirmar ni guardar');
        const receipt = attachGuidedReceipt(root, send, send, () => true, () => {});
        receipt.set({lines: [{id: 1, sku: 'REF-00123', articleCodes: ['REF-00123', '00012345600012'],
            quantity: 2, lot: '00LOTE', serials: []}]}, {});
        const scan = raw => root.dispatchEvent(new CustomEvent('pda:scan', {detail: {raw}}));
        const scanStatus = elements['scan-status'];

        elements['receipt-status'].textContent = 'Revisión anterior.';
        scan('REF-AJENA');
        assert.equal(scanStatus.textContent, 'El código no corresponde a la línea seleccionada.');
        assert.equal(elements['receipt-status'].textContent, '');
        assert.equal(fields.articleCode.value, '');
        assert.equal(fields.quantity.value, '2');
        assert.equal(elements['receipt-confirm'].disabled, true);

        scan('(01)00012345600012(21)LAB-001');
        assert.equal(scanStatus.textContent, 'Código capturado. Revisa las unidades y el estado de la mercancía.');
        assert.equal(fields.serials.value, 'LAB-001');

        scan('(01)00012345600012(21)LAB-001');
        assert.equal(scanStatus.textContent, 'Esta serie ya está en la línea. No se ha añadido otra.');
        assert.equal(fields.serials.value, 'LAB-001');
        assert.equal(elements['receipt-confirm'].disabled, true);

        scan('(01)00012345600012(10)NUEVO-LOTE(21)LAB-001');
        assert.equal(scanStatus.textContent, 'Código capturado. Revisa las unidades y el estado de la mercancía.');
        assert.equal(fields.lot.value, 'NUEVO-LOTE');
        assert.equal(fields.serials.value, 'LAB-001');
    } finally {
        restore();
    }
});

test('la recepción descarta destinos obsoletos y lleva al comando solo el destino revisado explícitamente', async () => {
    const {root, elements, fields, restore} = receiptDom();
    try {
        const choices = {recommendations: [{code: 'DEST-LAB', status: 'eligible', message: 'Compatible con la carga.'}]};
        const requests = [];
        const commands = [];
        const receipt = attachGuidedReceipt(root, (...args) => commands.push(args), () => {},
            () => true, () => {}, (lineId, quantity) => new Promise(resolve => requests.push({lineId, quantity, resolve})));
        const scan = raw => root.dispatchEvent(new CustomEvent('pda:scan', {detail: {raw}}));
        const snapshot = {lines: [{id: 1, sku: 'REF-00123', articleCodes: ['REF-00123'],
            quantity: 2, lot: '00LOTE', serials: []}]};
        receipt.set(snapshot, {});
        elements['receipt-suggest'].click();
        assert.equal(requests[0].lineId, 1);
        assert.equal(requests[0].quantity, 2);
        receipt.set(snapshot, {});
        requests[0].resolve(choices);
        await Promise.resolve();
        assert.equal(elements['receipt-destinations'].children.length, 0);

        elements['receipt-suggest'].click();
        requests[1].resolve(choices);
        await Promise.resolve();
        assert.equal(fields.locationCode.value, '');
        elements['receipt-destinations'].children[0].click();
        scan('REF-00123');
        assert.equal(fields.locationCode.value, 'DEST-LAB');

        const input = new Event('input');
        Object.defineProperty(input, 'target', {value: fields.condition});
        fields.condition.value = 'intact';
        elements.receipt.dispatchEvent(input);
        elements['receipt-review'].click();
        assert.match(elements['receipt-status'].textContent, /DEST-LAB/);
        assert.equal(commands.length, 0);
        elements['receipt-confirm'].click();
        assert.equal(commands[0][0], 'confirm_step');
        assert.equal(commands[0][1][0].location_code, 'DEST-LAB');
    } finally {
        restore();
    }
});
