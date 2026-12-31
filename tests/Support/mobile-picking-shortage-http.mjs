import assert from 'node:assert/strict'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const env = process.env
assert.equal(env.MAXIMO_LAB_PICKING_SHORTAGE_E2E, '1', 'Activa la cohorte sintética de faltante de picking.')
const sku = env.MAXIMO_LAB_PICKING_SHORTAGE_SKU
const lot = env.MAXIMO_LAB_PICKING_SHORTAGE_LOT
const location = env.MAXIMO_LAB_PICKING_SHORTAGE_LOCATION
const runId = env.MAXIMO_LAB_PICKING_SHORTAGE_RUN_ID
const clientId = env.MAXIMO_LAB_PICKING_SHORTAGE_CLIENT_ID
const warehouseId = env.MAXIMO_LAB_PICKING_SHORTAGE_WAREHOUSE_ID
const reference = env.MAXIMO_LAB_PICKING_SHORTAGE_REFERENCE
const planned = Number(env.MAXIMO_LAB_PICKING_SHORTAGE_PLANNED_UNITS)
for (const id of [runId, clientId, warehouseId]) assert.match(id, /^[1-9][0-9]{0,17}$/)
assert.match(sku, /^MOB-RL[0-9A-F]{8,12}-PICK-SHORT$/)
assert.equal(lot, sku)
assert.equal(location, sku + '-A')
assert.equal(planned, 9)
assert.equal(env.MAXIMO_LAB_PICKING_SHORTAGE_PICKED_UNITS, '6')
assert.equal(env.MAXIMO_LAB_PICKING_SHORTAGE_REASON, 'Solo seis unidades encontradas')
assert.ok(reference?.length)

const support = pathToFileURL(resolve('tests/Support/mobile-lab-http-client.mjs'))
const { as, call, json, revoke, start } = await import(support.href)
const path = '/tasks/picking/' + runId
const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}

try {
  const owner = await account('almacen')
  const other = await account('almacen2')
  const capability = json(await call('GET', '/me', owner), 200).capabilities.find(({ key }) => key === 'picking.shortage')
  assert.ok(capability?.scopes.some((pair) => pair.clientId === clientId && pair.warehouseId === warehouseId))
  const context = json(await call('GET', path + '/execution', owner), 200)
  assert.equal(context.runId, runId)
  assert.equal(context.phase, 'claim')
  assert.equal(context.plannedUnits, planned)
  const detail = json(await call('GET', path, owner), 200)
  assert.equal(detail.orderReference, reference)
  assert.equal(detail.clientId, clientId)
  assert.equal(detail.warehouseId, warehouseId)
  assert.equal(detail.steps.length, 1)
  const [step] = detail.steps
  assert.equal(step.id, context.stepId)
  assert.equal(step.sku, sku)
  assert.equal(step.lot, lot)
  assert.equal(step.location?.code, location)
  assert.equal(step.plannedUnits, planned)
  assert.equal(step.reservation.status, 'active')
  assert.equal(step.reservation.remainingUnits, planned)
  assert.equal(json(await call('GET', path + '/execution', other), 404).code, 'not_found')
  console.log('Contexto HTTPS de faltante acreditado. Preparación reservada para la escritura única del consumidor.')
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
