import { createReceiptFlow } from '/resources/js/receipt-pda/flow.js';
import { mountReceiptStep } from '/resources/js/receipt-pda/step.js';

const root = document.querySelector('[data-pda-terminal]');
const one = selector => root.querySelector(selector);
const read = (key, fallback) => JSON.parse(sessionStorage.getItem('u052-demo-' + key) ?? JSON.stringify(fallback));
const save = (key, value) => sessionStorage.setItem('u052-demo-' + key, JSON.stringify(value));

const identity = { active: true, client: 'demo-client', warehouse: 'nave-02', operator: 'lucia', device: 'pda-01' };
let scope = identity;
const line = {
    id: 'demo-R-018-1', kind: 'receipt', authorized: true, reviewed: true, ownsAssignment: true,
    articleCodes: ['REF-00123', '00012345600012'],
    requirements: { lot: true, expiry: true, bestBefore: false, serial: 'optional' },
};
let loseResponse = false;

const adapter = {
    async confirm(record) {
        const receipts = read('receipts', {});
        let receipt = receipts[record.operationKey];
        if (!receipt) {
            receipt = {
                operationKey: record.operationKey,
                lineId: record.lineId,
                quantity: record.data.quantity,
                receivedAt: '16 dic 2026 · 09:14',
                operator: 'Lucía Martín',
            };
            receipts[record.operationKey] = receipt;
            save('receipts', receipts);
        }
        if (loseResponse) {
            loseResponse = false;
            throw new Error('Respuesta simulada perdida después de registrar.');
        }
        return receipt;
    },
    async recover(record) {
        return read('receipts', {})[record.operationKey] ?? null;
    },
};

function totals() {
    const confirmed = Object.values(read('receipts', {})).reduce((count, receipt) => count + receipt.quantity, 0);
    line.pendingUnits = Math.max(60 - confirmed, 0);
    one('[data-total="received"]').textContent = 40 + confirmed;
    one('[data-total="remaining"]').textContent = line.pendingUnits;
    one('[data-total="admitted"]').textContent = 25 + confirmed;
}

const flow = createReceiptFlow({
    context: () => scope,
    adapter,
    pendingStore: {
        read: () => read('pending', null),
        write: value => save('pending', value),
    },
});
const refresh = mountReceiptStep(root, {
    line: () => line, context: () => scope, flow,
    onReceipt(receipt) {
        totals();
        one('[data-receipt-stamp]').textContent = receipt.receivedAt + ' · ' + receipt.operator;
    },
});

root.querySelector('.receipt-fixtures').addEventListener('click', event => {
    const scenario = event.target.dataset.scenario;
    if (!scenario) return;
    if (scenario === 'loss') loseResponse = true;
    if (scenario === 'session') scope = { ...identity, active: false };
    if (scenario === 'device') scope = { ...identity, device: 'pda-02' };
    if (scenario === 'restore') scope = identity;
    line.authorized = scope.device === identity.device;
    if (scenario === 'proposal') line.reviewed = !line.reviewed;

    const messages = {
        loss: 'La próxima respuesta se perderá. El comprobante seguirá consultable.',
        session: 'Sesión caducada. Identifícate para continuar.',
        device: 'Otro dispositivo. La recepción pendiente queda en el dispositivo original.',
        restore: 'Sesión original restaurada.',
        proposal: line.reviewed ? 'Entrada revisada para esta tarea.' : 'Propuesta pendiente de revisar en Entradas.',
    };
    one('[data-receipt-status]').textContent = messages[scenario];
    one('[data-receipt-origin]').textContent = line.reviewed
        ? 'Entrada revisada para esta tarea.' : 'Propuesta pendiente de revisar en Entradas.';
    refresh();
});
totals();
refresh();
