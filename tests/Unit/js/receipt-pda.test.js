import assert from 'node:assert/strict';
import test from 'node:test';
import { receiptScan, validateReceiptDraft } from '../../../resources/js/receipt-pda/draft.js';
import { createReceiptFlow } from '../../../resources/js/receipt-pda/flow.js';

const line = {
    id: 'R-1', kind: 'receipt', authorized: true, reviewed: true, ownsAssignment: true,
    articleCodes: ['REF-00123', '00012345600012'],
    requirements: { lot: true, expiry: true, bestBefore: true, serial: 'optional' },
};

const draft = {
    articleCode: '00012345600012', quantity: '0030', lot: '001-LOTE', expiry: '2027-12-31',
    bestBefore: '2027-11-30', serials: '',
};

function laboratory() {
    const identity = { active: true, client: 'C1', warehouse: 'N1', operator: 'O1', device: 'D1' };
    let scope = identity;
    let pending = null;
    let sequence = 0;
    let failures = [];
    const submissions = [];
    const recoveries = [];
    const commits = new Map();

    function makeFlow() {
        return createReceiptFlow({
            context: () => scope,
            pendingStore: { read: () => pending, write: record => { pending = record; } },
            uuid: () => 'ficticio-' + ++sequence,
            adapter: {
                async confirm(record) {
                    submissions.push(structuredClone(record));
                    const failure = failures.shift();
                    if (failure === 'before') throw new Error('red interrumpida');
                    if (failure === 'invalid') throw Object.assign(new Error('rechazo'), { status: 422, errors: { quantity: 'Corrige la cantidad.' } });
                    if (!commits.has(record.operationKey)) {
                        commits.set(record.operationKey, {
                            operationKey: record.operationKey, lineId: record.lineId, quantity: record.data.quantity,
                        });
                    }
                    if (failure === 'after') throw new Error('respuesta perdida');
                    if (failure === 'mismatch') return { lineId: 'otra-tarea' };
                    return commits.get(record.operationKey);
                },
                async recover(record) {
                    recoveries.push(structuredClone(record));
                    return commits.get(record.operationKey) ?? null;
                },
            },
        });
    }

    return {
        flow: makeFlow(),
        reload: makeFlow,
        fail: (...scenarios) => { failures = scenarios; },
        setScope: values => { scope = { ...identity, ...values }; },
        submissions, recoveries, commits,
    };
}

test('reutiliza Code 39 y conserva ceros, ASCII 29 y campos variables de GS1', () => {
    const raw = ']C101000123456000121000LOTE\u001d300030\u001d210007\u001d1727123115271130';
    assert.deepEqual(receiptScan(raw), {
        accepted: true,
        fields: {
            articleCode: '00012345600012', lot: '00LOTE', quantity: 30,
            serial: '0007', expiryLabel: '271231', bestBeforeLabel: '271130',
        },
        raw,
    });
    assert.equal(receiptScan(']A0*REF-00123*').fields.articleCode, 'REF-00123');
    assert.equal(receiptScan('000123').fields.articleCode, '000123');
});

test('rechaza GS1 con checksum roto o códigos de artículo contradictorios', () => {
    assert.equal(receiptScan('(01)00012345600013').accepted, false);
    assert.equal(receiptScan('(10)A(10)B').accepted, false);
});

test('valida una parcial con lote y dos fechas requeridas', () => {
    const result = validateReceiptDraft(draft, line);
    assert.equal(result.valid, true);
    assert.equal(result.data.quantity, 30);
    assert.equal(result.data.lot, '001-LOTE');
    const invalid = validateReceiptDraft({ ...draft, articleCode: '12345600012', quantity: '0',
        lot: '', expiry: '2027-02-29', bestBefore: '' }, line);
    assert.deepEqual(Object.keys(invalid.errors), ['articleCode', 'quantity', 'lot', 'expiry', 'bestBefore']);
});

test('aplica requerimiento de serie por unidad y rechaza duplicados o series no permitidas', () => {
    const serialLine = { ...line, requirements: { serial: 'required' } };
    assert.equal(validateReceiptDraft({ ...draft, quantity: '2', serials: '007\n008' }, serialLine).valid, true);
    assert.ok(validateReceiptDraft({ ...draft, quantity: '2', serials: '007\n007' }, serialLine).errors.serials);
    assert.ok(validateReceiptDraft({ ...draft, quantity: '2' }, serialLine).errors.serials);
    assert.ok(validateReceiptDraft({ ...draft, quantity: '2', serials: '007' }, serialLine).errors.serials);
    assert.ok(validateReceiptDraft({ ...draft, quantity: '1', serials: '007' },
        { ...line, requirements: { serial: 'off' } }).errors.serials);
});

test('advierte sobre exceso con un pendiente autorizado y no deduce cantidades ausentes', () => {
    assert.ok(validateReceiptDraft(draft, { ...line, pendingUnits: 20 }).errors.quantity);
    assert.equal(validateReceiptDraft(draft, { ...line, pendingUnits: 20, excessApproved: true }).valid, true);
    assert.equal(validateReceiptDraft(draft, line).valid, true);
});

test('bloquea propuestas sin revisar, tareas ajenas y tomas no vigentes', async () => {
    const lab = laboratory();
    for (const change of [{ reviewed: false }, { authorized: false }, { ownsAssignment: false }, { kind: 'dispatch' }]) {
        assert.equal((await lab.flow.confirm({ ...line, ...change }, draft)).state, 'blocked');
    }
    assert.equal(lab.submissions.length, 0);
});

test('un doble clic concurrente produce un envío y otro parcial explícito recibe un UUID nuevo', async () => {
    const lab = laboratory();
    const [first, repeated] = await Promise.all([lab.flow.confirm(line, draft), lab.flow.confirm(line, draft)]);
    assert.equal(first.state, 'confirmed');
    assert.equal(repeated.state, 'busy');
    assert.equal(lab.commits.size, 1);
    const second = await lab.flow.confirm(line, { ...draft, quantity: '30' });
    assert.equal(second.state, 'confirmed');
    assert.notEqual(first.receipt.operationKey, second.receipt.operationKey);
});

test('respuesta perdida después del commit: recupera tras recargar sin crear otro movimiento', async () => {
    const lab = laboratory();
    lab.fail('after');
    assert.equal((await lab.flow.confirm(line, draft)).state, 'uncertain');
    const restored = lab.reload();
    assert.equal((await restored.confirm(line, { ...draft, quantity: '20' })).state, 'pending');
    assert.equal((await restored.recover(line)).state, 'confirmed');
    assert.deepEqual(lab.submissions, lab.recoveries);
    assert.equal(lab.commits.size, 1);
});

test('pérdida antes de commit: consulta sin recibo y reenvía el mismo UUID y los mismos datos', async () => {
    const lab = laboratory();
    lab.fail('before');
    assert.equal((await lab.flow.confirm(line, draft)).state, 'uncertain');
    assert.equal((await lab.flow.recover(line)).state, 'missing');
    assert.equal((await lab.flow.retry(line)).state, 'confirmed');
    assert.deepEqual(lab.submissions[0], lab.submissions[1]);
    assert.equal(lab.commits.size, 1);
});

test('sesión caducada y otros ámbitos no pueden consultar o reenviar la operación pendiente', async () => {
    const lab = laboratory();
    lab.fail('after');
    await lab.flow.confirm(line, draft);

    for (const scope of [{ active: false }, { device: 'D2' }, { operator: 'O2' }, { warehouse: 'N2' }, { client: 'C2' }]) {
        lab.setScope(scope);
        assert.equal(lab.flow.pendingState(line), 'blocked');
        assert.equal((await lab.flow.recover(line)).state, 'blocked');
        assert.equal((await lab.flow.retry(line)).state, 'blocked');
    }
    assert.equal(lab.recoveries.length, 0);
    lab.setScope({});
    assert.equal((await lab.flow.recover({ ...line, id: 'otra-tarea' })).state, 'blocked');
    assert.equal((await lab.flow.recover(line)).state, 'confirmed');
});

test('una respuesta de otro paso conserva el UUID y un rechazo definitivo permite editar', async () => {
    const wrong = laboratory();
    wrong.fail('mismatch');
    assert.equal((await wrong.flow.confirm(line, draft)).state, 'uncertain');
    assert.equal((await wrong.flow.recover(line)).state, 'confirmed');

    const rejected = laboratory();
    rejected.fail('invalid');
    const result = await rejected.flow.confirm(line, draft);
    assert.deepEqual(result, { state: 'rejected', errors: { quantity: 'Corrige la cantidad.' } });
    assert.equal(rejected.flow.pendingState(line), 'none');
    assert.equal((await rejected.flow.confirm(line, { ...draft, quantity: '20' })).state, 'confirmed');
});
