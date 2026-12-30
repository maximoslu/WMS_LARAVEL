import assert from 'node:assert/strict'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const env = process.env
assert.equal(env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_E2E, '1', 'Activa la cohorte sintética de conciliación.')
const reference = env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_REFERENCE
const otherReference = env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_OTHER_REFERENCE
const sku = env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_SKU
const location = env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_LOCATION
const first = {
  clientId: env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_CLIENT_ID,
  warehouseId: env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_WAREHOUSE_ID,
}
const second = {
  clientId: env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_OTHER_CLIENT_ID,
  warehouseId: env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_OTHER_WAREHOUSE_ID,
}
for (const value of [reference, otherReference]) assert.match(value, /^PICK-SHORT-[1-9][0-9]{0,18}$/)
assert.notEqual(reference, otherReference)
for (const value of [...Object.values(first), ...Object.values(second)]) assert.match(value, /^[1-9][0-9]{0,17}$/)
assert.notEqual(first.clientId, second.clientId)
assert.notEqual(first.warehouseId, second.warehouseId)
assert.match(sku, /^MOB-RL[0-9A-F]{8,12}-PICK-REVIEW$/)
assert.equal(location, sku + '-A')

const support = pathToFileURL(resolve('tests/Support/mobile-lab-http-client.mjs'))
const { as, call, json, revoke, start } = await import(support.href)
const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}
const read = (actor, code, scope) => call('GET', '/tasks/picking/shortages/' + code + '?' + new URLSearchParams(scope), actor)

try {
  const office = await account('administracion')
  const warehouse = await account('almacen')
  const capability = json(await call('GET', '/me', office), 200).capabilities.find(({ key }) => key === 'picking.shortages.read')
  for (const pair of [first, second]) {
    assert.ok(capability?.scopes.some(({ clientId, warehouseId }) => clientId === pair.clientId && warehouseId === pair.warehouseId))
  }
  const main = json(await read(office, reference, first), 200)
  assert.equal(main.reference, reference)
  assert.equal(main.clientId, first.clientId)
  assert.equal(main.warehouseId, first.warehouseId)
  assert.equal(main.sku, sku)
  assert.equal(main.location, location)
  assert.equal(main.orderReference, env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_ORDER_REFERENCE)
  assert.equal(main.pickedUnits, Number(env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_PICKED_UNITS))
  assert.equal(main.missingUnits, Number(env.MAXIMO_LAB_PICKING_SHORTAGE_REVIEW_MISSING_UNITS))
  assert.equal(main.reconciliation.state, 'reconciled')
  assert.match(main.reconciliation.reconciledAt, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/)
  assert.ok(!Object.hasOwn(main, 'reason'))
  assert.deepEqual(json(await read(office, otherReference, second), 200).reconciliation, {
    state: 'reported', reconciledAt: null,
  })
  assert.equal(json(await read(office, reference, second), 404).code, 'not_found')
  assert.equal(json(await read(warehouse, reference, first), 403).code, 'forbidden')
  console.log('Conciliación de faltante acreditada en HTTPS. Pareja exacta y rol de Administración verificados.')
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
