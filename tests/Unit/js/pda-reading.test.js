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

test('la captura del terminal conserva foco, repite el código en otro paso e ignora eventos fuera del paso', () => {
    const document = { activeElement: null };
    class Element extends EventTarget {
        value = '';
        ownerDocument = document;
        focus() { document.activeElement = this; }
        select() { this.selected = this.value; }
        key(key) {
            const event = Object.assign(new Event('keydown', { cancelable: true }), { key });
            this.dispatchEvent(event);
            return event;
        }
    }

    const names = ['scan', 'scan-status', 'confirm', 'receipt-confirm', 'receipt-save',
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

        input.focus();
        input.value = '00042';
        assert.equal(input.key('Enter').defaultPrevented, true);
        assert.equal(input.value, '00042');
        assert.equal(input.selected, '00042');
        assert.equal(document.activeElement, input);
        input.key('Enter');
        assert.equal(scans, 1);
        assert.equal(input.value, '00042');

        for (const button of [confirm, elements['receipt-confirm'], elements['receipt-save']]) {
            button.focus();
            assert.equal(button.key('0').defaultPrevented, true);
            assert.equal(document.activeElement, input);
        }
        input.value = '00043';
        input.key('Enter');
        assert.equal(scans, 2);
        assert.equal(input.value, '00043');

        reading.reset();
        input.value = '00043';
        input.key('Enter');
        assert.equal(scans, 3);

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
