import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { as, call, json, revoke, start } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_DRAFT_EDIT_ID: id,
  MAXIMO_LAB_DRAFT_EDIT_REFERENCE: reference,
  MAXIMO_LAB_DRAFT_EDIT_OTHER_ID: otherId,
  MAXIMO_LAB_DRAFT_EDIT_OTHER_REFERENCE: otherReference,
  MAXIMO_LAB_DRAFT_EDIT_SKU: sku,
  MAXIMO_LAB_DRAFT_EDIT_NOTE: note,
  MAXIMO_LAB_DRAFT_EDIT_E2E: consumer,
} = process.env
for (const value of [id, otherId]) assert.match(value, /^[1-9][0-9]{0,18}$/)
assert.notEqual(id, otherId)
assert.ok(reference && otherReference && reference !== otherReference)
assert.match(sku, /^MOB-RL[0-9A-F]{8,12}-EDIT-A$/)
assert.equal(note, 'Nota editada en Mobile ' + sku.slice(0, -2))
assert.ok(consumer === '0' || consumer === '1', 'Modo del consumidor inesperado.')

const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}
const route = (draftId) => '/portal/order-drafts/' + draftId
const state = (draftId, actor, expected = 200) => call('GET', route(draftId) + '/edit-state', actor).then(response => json(response, expected))
const edit = (draftId, actor, idempotencyKey, body, expected) => call('POST', route(draftId) + '/edits', {
  ...actor, idempotencyKey, body,
}).then(response => json(response, expected))

try {
  const aurora = await account('aurora')
  const brisa = await account('brisa')
  const actor = json(await call('GET', '/me', aurora), 200)
  assert.ok(actor.capabilities.some(({ key }) => key === 'portal.drafts.edit'))
  assert.equal(json(await call('GET', route(id), aurora), 200).reference, reference)
  assert.equal(json(await call('GET', route(otherId), brisa), 200).reference, otherReference)
  const initial = await state(id, aurora)
  const unrelated = await state(otherId, brisa)
  assert.equal(initial.subjectId, id)
  assert.equal(unrelated.subjectId, otherId)
  assert.equal(initial.draft.lines.length, 1)
  assert.equal(initial.draft.lines[0].quantity, 5)
  assert.equal(json(await call('GET', route(id), aurora), 200).lines[0].sku, sku)
  assert.equal((await state(otherId, aurora, 404)).code, 'not_found')
  assert.equal((await state(id, brisa, 404)).code, 'not_found')

  const body = { version: initial.version, draft: { ...initial.draft, notes: note } }
  assert.equal((await edit(id, brisa, randomUUID(), body, 404)).code, 'not_found')
  assert.equal((await edit(otherId, aurora, randomUUID(), body, 404)).code, 'not_found')

  if (consumer !== '1') {
    const key = randomUUID()
    await assert.rejects(call('POST', route(id) + '/edits', {
      ...aurora, idempotencyKey: key, body, dropResponse: true,
    }), { code: 'LAB_RESPONSE_LOST' })
    const operation = '/portal/order-draft-edit-operations/' + key
    const receipt = json(await call('GET', operation, aurora), 200)
    assert.equal(receipt.key, key)
    assert.equal(receipt.operation, 'portal.order-draft.edit')
    assert.equal(receipt.subjectId, id)
    assert.deepEqual(await edit(id, aurora, key, body, 200), receipt)
    assert.equal((await edit(id, aurora, randomUUID(), body, 409)).code, 'draft_version_conflict')
    assert.equal(json(await call('GET', operation, brisa), 404).code, 'not_found')
    assert.deepEqual(await state(id, aurora), { subjectId: id, version: receipt.version, draft: body.draft })
  }
  assert.deepEqual(await state(otherId, brisa), unrelated)
  console.log(consumer === '1'
    ? 'Edición HTTPS: alcance verificado; el consumidor hará la escritura.'
    : 'Edición HTTPS: escritura, recuperación del comprobante y conflicto de versión verificados.')
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
