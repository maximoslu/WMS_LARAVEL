import assert from 'node:assert/strict';
import test from 'node:test';
import { attachGuidedReceipt } from '../../../resources/js/receipt-pda/terminal.js';

test('la recepción indica el rechazo junto al lector y conserva una sola copia de una serie releída', () => {
    class Element extends EventTarget {
        value = '';
        textContent = '';
        disabled = false;
        removeAttribute() {}
        replaceChildren() { this.value = ''; }
        add(option) { this.value ||= option.value; }
    }

    const names = ['receipt', 'receipt-line', 'receipt-status', 'receipt-fields', 'receipt-confirm', 'receipt-save',
        'receipt-summary', 'receipt-location', 'receipt-reference', 'receipt-review', 'scan', 'scan-status',
        'damage-form', 'damage-note', 'damage-reason', 'damage-evidence', 'damage-save'];
    const elements = Object.fromEntries(names.map(name => [name, new Element()]));
    const fields = Object.fromEntries(['articleCode', 'quantity', 'lot', 'expiry', 'bestBefore', 'serials', 'condition']
        .map(name => [name, Object.assign(new Element(), {dataset: {field: name}})]));
    elements['receipt-fields'].querySelectorAll = () => Object.values(fields);
    const root = new EventTarget();
    root.querySelector = selector => elements[selector.slice(10, -1)];
    const originalOption = globalThis.Option;
    globalThis.Option = class {
        constructor(_label, value) { this.value = String(value); }
    };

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
        globalThis.Option = originalOption;
    }
});
