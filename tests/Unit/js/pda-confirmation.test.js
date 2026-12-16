import assert from 'node:assert/strict';
import test from 'node:test';
import {confirmationInput, matchesStepReceipt, mayHaveCommitted, readPdaResponse} from '../../../resources/js/pda-confirmation.js';

test('a replaced or interrupted response cannot clear the pending confirmation', async () => {
    await assert.rejects(readPdaResponse(new Response('<html>Interrupción</html>', {
        status: 200, headers: {'Content-Type': 'text/html'},
    })), mayHaveCommitted);
    await assert.rejects(readPdaResponse(new Response('{"receipt":', {
        headers: {'Content-Type': 'application/json'},
    })), mayHaveCommitted);
    await assert.rejects(readPdaResponse(Response.json({message: 'Tiempo de espera'}, {status: 408})), mayHaveCommitted);
    assert.equal(mayHaveCommitted(new TypeError('Failed to fetch')), true);
});

test('a definitive application rejection keeps its HTTP status and validation message', async () => {
    await assert.rejects(readPdaResponse(Response.json({
        errors: {code: ['La ubicación no corresponde.']},
    }, {status: 422})), error => error.status === 422 && error.message === 'La ubicación no corresponde.' && !mayHaveCommitted(error));
});

test('the receipt must acknowledge the same step, action, version and UUID', async () => {
    const record = {task: 12, body: {action: 'confirm_step', step_id: 24, version: 5, operation_key: 'issued'}};
    const receipt = {task_id: 12, step_id: 24, version: 6, step_status: 'confirmed', confirmation: {operation_key: 'issued'}};
    const response = await readPdaResponse(Response.json({receipt}));
    assert.equal(matchesStepReceipt(response.receipt, record), true);
    for (const change of [{task_id: 13}, {step_id: 25}, {version: 7}, {step_status: 'in_progress'}, {confirmation: {operation_key: 'other'}}]) {
        assert.equal(matchesStepReceipt({...receipt, ...change}, record), false);
    }
    assert.equal(matchesStepReceipt(undefined, record), false);
});

test('receipts from the terminal before U04.5 are still recoverable', () => {
    const record = {task: 12, body: {action: 'start_step', step_id: 24, version: 5, operation_key: 'issued'}};
    assert.equal(matchesStepReceipt({task_id: 12, step_id: 24, version: 6, step_status: 'in_progress'}, record), true);
});

test('a saved receipt review acknowledges its UUID without confirming a physical step', () => {
    const record = {task: 12, body: {action: 'review_receipt', step_id: 24, version: 5, operation_key: 'issued'}};
    const step = {task_id: 12, step_id: 24, version: 6, step_status: 'in_progress'};
    assert.equal(matchesStepReceipt(step, record), false);
    assert.equal(matchesStepReceipt({...step, confirmation: {operation_key: 'issued'}}, record), true);
    assert.equal(matchesStepReceipt({...step, step_status: 'confirmed', confirmation: {operation_key: 'issued'}}, record), false);
});

test('normalizes GS1 counts but preserves zeros in article, location and lot identifiers', () => {
    const elements = [{ai: '01', value: '08412345678905'}, {ai: '10', value: '0003'},
        {ai: '414', value: '0001234567895'}, {ai: '30', value: '001800'}, {ai: '37', value: '1800'}];
    const decode = () => ({status: 'accepted', reading: {kind: 'gs1', elements}});
    assert.deepEqual(confirmationInput('GS1', decode), {
        observations: {article: '08412345678905', lot: '0003', location: '0001234567895', quantity_units: 1800},
    });
});

test('preserves plain and WMS identifiers and rejects conflicting or invalid GS1 counts', () => {
    assert.deepEqual(confirmationInput('001234'), {code: '001234'});
    const code = 'WMS-00000000000000000001';
    const wms = () => ({status: 'accepted', reading: {kind: 'logistic-unit', value: code}});
    assert.deepEqual(confirmationInput(code, wms), {observations: {logistic_unit: code}});
    const input = values => confirmationInput('GS1', () => ({status: 'accepted', reading: {kind: 'gs1', elements: values}}));
    assert.throws(() => input([{ai: '30', value: '0000'}]), /cantidad fuera del rango/);
    assert.throws(() => input([{ai: '30', value: '1800'}, {ai: '37', value: '1801'}]), /valores distintos/);
    assert.throws(() => confirmationInput('GS1', () => ({status: 'invalid'})), /Código no válido/);
});
