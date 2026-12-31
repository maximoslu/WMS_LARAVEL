import assert from 'node:assert/strict'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const env = process.env
assert.equal(env.MAXIMO_LAB_RECEIPT_QUARANTINE_E2E, '1', 'Activa la cohorte sintética de retenciones.')
const pendingReference = env.MAXIMO_LAB_RECEIPT_QUARANTINE_PENDING_REFERENCE
const heldReference = env.MAXIMO_LAB_RECEIPT_QUARANTINE_HELD_REFERENCE
const otherReference = env.MAXIMO_LAB_RECEIPT_QUARANTINE_OTHER_REFERENCE
const primary = {
  clientId: env.MAXIMO_LAB_RECEIPT_QUARANTINE_CLIENT_ID,
  warehouseId: env.MAXIMO_LAB_RECEIPT_QUARANTINE_WAREHOUSE_ID,
}
const control = {
  clientId: env.MAXIMO_LAB_RECEIPT_QUARANTINE_OTHER_CLIENT_ID,
  warehouseId: env.MAXIMO_LAB_RECEIPT_QUARANTINE_OTHER_WAREHOUSE_ID,
}
for (const value of [...Object.values(primary), ...Object.values(control)]) assert.match(value, /^[1-9][0-9]{0,17}$/)
assert.notEqual(primary.clientId, control.clientId)
assert.notEqual(primary.warehouseId, control.warehouseId)
assert.match(pendingReference, /^MOB-RL[0-9A-F]{8,12}-QUAR-PENDING$/)
assert.equal(heldReference, pendingReference.replace(/-PENDING$/, '-HELD'))
assert.equal(otherReference, pendingReference.replace(/-PENDING$/, '-OTHER'))
assert.equal(env.MAXIMO_LAB_RECEIPT_QUARANTINE_PENDING_UNITS, '4')
assert.equal(env.MAXIMO_LAB_RECEIPT_QUARANTINE_HELD_UNITS, '6')
const totals = { pendingCases: 1, pendingUnits: 4, heldCases: 1, heldUnits: 6 }

const support = pathToFileURL(resolve('tests/Support/mobile-lab-http-client.mjs'))
const { as, call, json, revoke, start } = await import(support.href)
const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}
const list = (actor, scope, page = 1) => call(
  'GET', '/receipts/quarantines?' + new URLSearchParams({ ...scope, limit: 1, page }), actor,
)

try {
  const operator = await account('almacen')
  const other = await account('almacen2')
  const office = await account('administracion')
  const permission = json(await call('GET', '/me', operator), 200).capabilities.find(({ key }) => key === 'receipts.quarantine.read')
  assert.ok(permission?.scopes.some(({ clientId, warehouseId }) => clientId === primary.clientId && warehouseId === primary.warehouseId))
  assert.ok(!permission?.scopes.some(({ clientId, warehouseId }) => clientId === control.clientId && warehouseId === control.warehouseId))
  const first = json(await list(operator, primary), 200)
  const second = json(await list(operator, primary, 2), 200)
  assert.deepEqual(first.totals, totals)
  assert.deepEqual(second.totals, totals)
  assert.equal(first.nextPage, 2)
  assert.equal(second.nextPage, null)
  for (const page of [first, second]) {
    assert.equal(page.clientId, primary.clientId)
    assert.equal(page.warehouseId, primary.warehouseId)
    assert.equal(page.items.length, 1)
    assert.ok(!Object.hasOwn(page.items[0], 'reason'))
    assert.ok(!Object.hasOwn(page.items[0], 'evidencePath'))
  }
  const cases = [...first.items, ...second.items]
  const pending = cases.find(({ receiptReference }) => receiptReference === pendingReference)
  const held = cases.find(({ receiptReference }) => receiptReference === heldReference)
  assert.equal(pending?.state, 'pending')
  assert.equal(pending.units, 4)
  assert.equal(pending.heldAt, null)
  assert.equal(held?.state, 'held')
  assert.equal(held.units, 6)
  assert.match(held.heldAt, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/)
  assert.deepEqual(json(await list(office, primary), 200).totals, totals)
  assert.equal(json(await list(operator, control), 404).code, 'not_found')
  assert.equal(json(await list(other, primary), 404).code, 'not_found')
  const outside = json(await list(other, control), 200)
  assert.deepEqual(outside.totals, { pendingCases: 1, pendingUnits: 3, heldCases: 0, heldUnits: 0 })
  assert.equal(outside.items[0]?.receiptReference, otherReference)
  console.log('Cola de retenciones HTTPS acreditada. Totales de daño pendiente y stock retenido con pareja exacta.')
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
