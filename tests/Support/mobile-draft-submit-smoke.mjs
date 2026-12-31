import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_DRAFT_SUBMIT_ID: id,
  MAXIMO_LAB_DRAFT_SUBMIT_REFERENCE: reference,
  MAXIMO_LAB_DRAFT_SUBMIT_OTHER_ID: otherId,
  MAXIMO_LAB_DRAFT_SUBMIT_OTHER_REFERENCE: otherReference,
  MAXIMO_LAB_DRAFT_SUBMIT_SKU: sku,
} = process.env
for (const value of [id, otherId]) assert.match(value, /^[1-9][0-9]{0,18}$/)
assert.notEqual(id, otherId)
assert.ok(reference && otherReference && reference !== otherReference)
assert.match(sku, /^MOB-RL[0-9A-F]{8,12}-SUBMIT-A$/)

const sessions = new Set()

async function account(actor) {
  const session = await start(actor)
  sessions.add(session)
  return session
}

const route = (draftId) => '/portal/order-drafts/' + draftId
const read = async (target, session, expected = 200) => json(await call('GET', target, as(session)), expected)
const state = (draftId, session, expected = 200) => read(route(draftId) + '/submit-state', session, expected)
const send = (draftId, session, idempotencyKey, body, dropResponse = false) => call('POST', route(draftId) + '/submissions', {
  ...as(session), idempotencyKey, body, dropResponse,
})

try {
  const aurora = await account('aurora')
  const brisa = await account('brisa')
  const actor = await read('/me', aurora)
  assert.ok(actor.capabilities.some(({ key }) => key === 'portal.drafts.submit'))

  const draft = await read(route(id), aurora)
  const control = await read(route(otherId), brisa)
  assert.equal(draft.reference, reference)
  assert.equal(control.reference, otherReference)
  assert.equal(draft.lineCount, 1)
  assert.equal(draft.lines[0].sku, sku)
  assert.match(draft.lines[0].quantityLabel, /^5\s/)
  const reviewed = await state(id, aurora)
  const controlState = await state(otherId, brisa)
  assert.equal(reviewed.subjectId, id)
  assert.equal(controlState.subjectId, otherId)
  assert.match(reviewed.version, /^[0-9a-f]{64}$/)
  assert.ok(reviewed.scheduleWarning === null || typeof reviewed.scheduleWarning === 'string')

  assert.equal((await state(otherId, aurora, 404)).code, 'not_found')
  assert.equal((await state(id, brisa, 404)).code, 'not_found')
  const body = { version: reviewed.version }
  assert.equal(json(await send(otherId, aurora, randomUUID(), { version: controlState.version }), 404).code, 'not_found')
  assert.equal(json(await send(id, brisa, randomUUID(), body), 404).code, 'not_found')

  if (process.env.MAXIMO_LAB_DRAFT_SUBMIT_E2E === '1') {
    console.log('Envío HTTPS: ámbito verificado; el consumidor realizará el único envío autorizado.')
  } else {
    const key = randomUUID()
    const operation = '/portal/order-draft-submit-operations/' + key
    await assert.rejects(send(id, aurora, key, body, true), { code: 'LAB_RESPONSE_LOST' })
    status(await revoke(aurora), 204)
    sessions.delete(aurora)
    const resumed = await account('aurora')
    const receipt = await read(operation, resumed)
    assert.equal(receipt.key, key)
    assert.equal(receipt.operation, 'portal.order-draft.submit')
    assert.equal(receipt.state, 'completed')
    assert.equal(receipt.subjectId, id)
    assert.equal(receipt.orderId, 'pedido-' + id)
    assert.ok(receipt.reference)
    assert.match(receipt.recordedAt, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/)
    assert.ok(receipt.scheduleWarning === null || typeof receipt.scheduleWarning === 'string')
    assert.deepEqual(json(await send(id, resumed, key, body), 200), receipt)
    assert.equal(json(await send(id, resumed, randomUUID(), body), 409).code, 'draft_already_submitted')
    assert.equal((await read(operation, brisa, 404)).code, 'not_found')
    assert.equal((await read(route(id), resumed, 404)).code, 'not_found')

    const orderPath = '/orders/' + receipt.orderId
    const confirmed = await read(orderPath, resumed)
    assert.equal(confirmed.order.reference, receipt.reference)
    assert.equal(confirmed.order.status, 'pending')
    assert.equal(confirmed.items.length, 1)
    assert.equal(confirmed.items[0].sku, sku)
    assert.equal(confirmed.items[0].requestedUnits, 5)
    assert.equal(confirmed.items[0].reservedUnits, 0)
    assert.equal(confirmed.items[0].servedUnits, 0)
    assert.equal((await read(orderPath, brisa, 404)).code, 'not_found')
    assert.deepEqual(await read(route(otherId), brisa), control)
    const unchanged = await state(otherId, brisa)
    assert.equal(unchanged.subjectId, controlState.subjectId)
    assert.equal(unchanged.version, controlState.version)
    console.log('Envío HTTPS: pedido pendiente, comprobante recuperado en una sesión nueva y controles de ámbito verificados.')
  }
} finally {
  await Promise.allSettled(Array.from(sessions, revoke))
}
