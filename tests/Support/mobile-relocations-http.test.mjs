import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { test } from 'node:test'
import { as, call, json, revoke, start } from './mobile-lab-http-client.mjs'

const cohort = process.env.WMS_MOBILE_RELOCATION_COHORT
if (process.env.WMS_MOBILE_RELOCATION_ISOLATED_HTTP !== '1' || !/^RL[0-9A-F]{8,12}$/.test(cohort ?? '')) {
  throw new Error('Ejecuta esta aceptación únicamente en los procesos y el MySQL exclusivos de reubicación.')
}
const prefix = 'MOB-' + cohort

async function actor(context, name) {
  const session = await start(name)
  context.after(async () => {
    assert.equal((await revoke(session)).status, 204, 'Debe cerrarse la sesión sintética.')
  })
  return session
}

async function batch(session, label) {
  const sku = prefix + '-' + label
  const result = json(await call('GET', '/stock?' + new URLSearchParams({ query: sku }), as(session)), 200)
  const records = result.items.filter(item => item.sku === sku)
  assert.equal(records.length, 1, 'Debe existir una sola partida sintética por caso.')
  assert.match(records[0].id, /^[1-9][0-9]{0,18}$/)
  assert.equal(records[0].registeredUnits, 7)
  return records[0]
}

async function preflight(session, stock, suffix) {
  const value = json(await call(
    'GET', '/stock/' + stock.id + '/placement?' + new URLSearchParams({ code: prefix + '-' + suffix }), as(session),
  ), 200)
  assert.equal(value.capacity.status, 'eligible')
  assert.match(value.relocationPrecondition, /^[0-9a-f]{64}$/)
  return {
    clientId: value.clientId,
    originWarehouseId: value.origin.warehouseId,
    originLocationId: value.origin.locationId,
    destinationWarehouseId: value.destination.warehouseId,
    destinationLocationId: value.destination.locationId,
    precondition: value.relocationPrecondition,
  }
}

function confirm(session, id, key, body) {
  return call('POST', '/stock/' + id + '/relocations', { ...as(session), idempotencyKey: key, body })
}

function recover(session, key) {
  return call('GET', '/stock/relocations/' + key, as(session))
}

test('dos peticiones simultáneas con el mismo UUID devuelven un recibo recuperable', async (context) => {
  const operator = await actor(context, 'almacen')
  const earlier = await batch(operator, 'REPLAY')
  const body = await preflight(operator, earlier, 'A')
  const key = randomUUID()
  const confirmations = await Promise.all([confirm(operator, earlier.id, key, body), confirm(operator, earlier.id, key, body)])
  const [first, repeated] = confirmations.map(response => json(response, 200))
  assert.equal(first.operation, 'stock.relocate')
  assert.equal(first.key, key)
  assert.deepEqual(repeated, first)
  const newSession = await actor(context, 'almacen')
  const anotherOperator = await actor(context, 'almacen2')
  assert.deepEqual(json(await recover(newSession, key), 200), first)
  assert.equal(json(await recover(anotherOperator, key), 404).code, 'not_found')
  assert.equal(json(await confirm(newSession, earlier.id, key, { ...body, precondition: '0'.repeat(64) }), 409).code, 'idempotency_conflict')
  assert.deepEqual(await batch(newSession, 'REPLAY'), earlier)
})

test('dos UUID con el mismo origen verificado producen un traslado sin duplicar la partida', async (context) => {
  const first = await actor(context, 'almacen')
  const second = await actor(context, 'almacen2')
  const earlier = await batch(first, 'RACE')
  const [left, right] = await Promise.all([preflight(first, earlier, 'A'), preflight(second, earlier, 'B')])
  const keys = [randomUUID(), randomUUID()]
  const answers = await Promise.all([confirm(first, earlier.id, keys[0], left), confirm(second, earlier.id, keys[1], right)])
  const winner = answers.findIndex(answer => answer.status === 200)
  assert.ok(winner >= 0, 'Un traslado debe confirmarse.')
  const runnerUp = 1 - winner
  assert.equal(json(answers[runnerUp], 409).code, 'stock_changed')
  const owners = [first, second]
  assert.deepEqual(json(await recover(owners[winner], keys[winner]), 200), json(answers[winner], 200))
  assert.equal(json(await recover(owners[runnerUp], keys[runnerUp]), 404).code, 'not_found')
  assert.deepEqual(await batch(first, 'RACE'), earlier)
})
