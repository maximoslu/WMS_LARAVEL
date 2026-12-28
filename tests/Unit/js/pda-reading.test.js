import assert from 'node:assert/strict';
import test from 'node:test';
import { attachPdaReading, codeForPdaConfirmation } from '../../../resources/js/scan/pda-reading.js';

test('la confirmación conserva el GS1 crudo y elimina el transporte del lector para códigos simples', () => {
    const gs1 = ']C101000123456000121000LOTE\u001d210009';
    assert.equal(codeForPdaConfirmation(gs1), gs1);
    assert.equal(codeForPdaConfirmation('000123'), '000123');
    assert.equal(codeForPdaConfirmation(']A0*WMS-0001020304050607080A*'), 'WMS-0001020304050607080A');
    assert.equal(codeForPdaConfirmation(']A0*A-03-02*'), 'A-03-02');
    assert.equal(codeForPdaConfirmation(']C110A\u001d'), ']C110A\u001d');
});

test('la captura conserva foco, diferencia errores, admite lectura manual e ignora eventos fuera del paso', () => {
    const document = { activeElement: null };
    class Element extends EventTarget {
        value = '';
        dataset = {};
        attributes = new Map();
        ownerDocument = document;
        focus() { document.activeElement = this; }
        select() { this.selected = this.value; }
        setAttribute(name, value) { this.attributes.set(name, value); }
        removeAttribute(name) { this.attributes.delete(name); }
        key(key) {
            const event = Object.assign(new Event('keydown', { cancelable: true }), { key });
            this.dispatchEvent(event);
            return event;
        }
    }

    const names = ['scan', 'scan-status', 'scan-read', 'confirm', 'receipt-confirm', 'receipt-save',
        'camera-start', 'camera-stop', 'camera-preview', 'camera-status'];
    const elements = Object.fromEntries(names.map(name => [name, new Element()]));
    const root = new EventTarget();
    root.querySelector = selector => elements[selector.slice(10, -1)];
    root.querySelectorAll = () => [elements.confirm, elements['receipt-confirm'], elements['receipt-save']];
    const originalWindow = globalThis.window;
    globalThis.window = new EventTarget();

    try {
        let eligible = true;
        let scans = 0;
        let submissions = 0;
        root.addEventListener('pda:scan', () => scans++);
        root.addEventListener('submit', () => submissions++);
        const reading = attachPdaReading(root, () => eligible);
        const input = elements.scan;
        const confirm = elements.confirm;
        const status = elements['scan-status'];

        input.focus();
        input.value = '00042';
        assert.equal(input.key('Enter').defaultPrevented, true);
        assert.equal(input.value, '00042');
        assert.equal(input.selected, '00042');
        assert.equal(document.activeElement, input);
        assert.equal(status.dataset.state, 'accepted');
        input.key('Enter');
        assert.equal(scans, 1);
        assert.equal(input.value, '00042');
        assert.equal(status.dataset.state, 'duplicate');

        input.value = 'WMS-INCORRECTO';
        input.key('Enter');
        assert.equal(scans, 1);
        assert.equal(status.dataset.state, 'invalid');
        assert.match(status.textContent, /Matrícula WMS inválida/);
        assert.equal(input.attributes.get('aria-invalid'), 'true');
        assert.equal(input.selected, 'WMS-INCORRECTO');

        for (const button of [confirm, elements['receipt-confirm'], elements['receipt-save']]) {
            button.focus();
            assert.equal(button.key('0').defaultPrevented, true);
            assert.equal(document.activeElement, input);
        }
        input.value = '00043';
        elements['scan-read'].dispatchEvent(new Event('click'));
        assert.equal(scans, 2);
        assert.equal(input.value, '00043');
        assert.equal(input.attributes.has('aria-invalid'), false);

        root.addEventListener('pda:scan', () => reading.reject('El código pertenece a otra ubicación.'), { once: true });
        reading.read('00044', { source: 'camera' });
        assert.equal(status.dataset.state, 'invalid');
        assert.match(status.textContent, /otra ubicación/);
        reading.read('00044', { source: 'camera' });
        assert.equal(status.dataset.state, 'accepted');

        reading.reset();
        input.value = '00043';
        input.key('Enter');
        assert.equal(scans, 5);

        const first = new Element();
        const second = new Element();
        reading.bindField(first);
        reading.bindField(second);
        let target;
        root.addEventListener('pda:scan', event => { target = event.detail.field; });
        first.focus();
        first.value = 'A-01';
        first.key('Enter');
        assert.equal(target, first);
        second.focus();
        second.value = 'A-01';
        second.key('Enter');
        assert.equal(target, first);
        assert.equal(second.value, '');
        assert.equal(status.dataset.state, 'duplicate');
        second.value = 'A-02';
        second.key('Enter');
        assert.equal(target, second);
        assert.equal(second.value, 'A-02');

        const raw = ']C11000LOTE\u001d210009';
        root.dispatchEvent(new CustomEvent('pda:scan', { detail: { raw } }));
        assert.equal(input.value, raw);
        eligible = false;
        root.dispatchEvent(new CustomEvent('pda:scan', { detail: { raw: 'BLOCKED' } }));
        assert.equal(input.value, raw);
        assert.equal(submissions, 0);
    } finally {
        globalThis.window = originalWindow;
    }
});
