import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

assert.equal(process.env.WMS_MOBILE_PUTAWAY_CONFIRM_HTTP, '1')
const fixture = JSON.parse(process.env.WMS_MOBILE_PUTAWAY_HTTP_FIXTURE ?? 'null')
assert.ok(fixture, 'Falta la tarea sintética de ubicación.')
for (const name of ['taskId', 'clientId', 'warehouseId', 'destinationId']) assert.match(fixture[name], /^[1-9][0-9]{0,17}$/)
assert.equal(fixture.location, '7')
assert.match(fixture.unit, /^WMS-[0-9A-F]{20}$/)
assert.deepEqual(fixture.serials, ['01001', '01002'])

const support = pathToFileURL(resolve('tests/Support/mobile-lab-http-client.mjs'))
const { as, call, json, revoke, start } = await import(support.href)
const path = '/tasks/putaway/' + fixture.taskId
const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}
const action = (actor, operationKey, body) => call('POST', path + '/actions', { ...actor, idempotencyKey: operationKey, body })
try {
  const actor = await account('almacen2')
  const capability = json(await call('GET', '/me', actor), 200).capabilities.find(entry => entry.key === 'putaway.confirm')
  assert.ok(capability?.scopes.some(scope => scope.clientId === fixture.clientId && scope.warehouseId === fixture.warehouseId))
  const unclaimed = json(await call('GET', path, actor), 200)
  assert.equal(unclaimed.phase, 'claim')
  const assignmentId = randomUUID()
  const assignment = json(await call('POST', path + '/assignment', {
    ...actor, idempotencyKey: assignmentId, body: { version: unclaimed.version },
  }), 200)
  const starting = json(await action(actor, randomUUID(), {
    action: 'start', assignmentId, version: assignment.version,
  }), 200)
  const choosing = json(await call('GET', path, actor), 200)
  assert.equal(choosing.destination.id, fixture.destinationId)
  assert.equal(choosing.serialCount, 2)

  const scans = { destinationId: fixture.destinationId, unit: fixture.unit, serials: fixture.serials }
  const issued = json(await action(actor, randomUUID(), { action: 'issue', assignmentId, version: starting.version, ...scans }), 200)
  assert.equal(issued.movementId, null)
  const confirming = { action: 'confirm', assignmentId, version: issued.version, ...scans, location: fixture.location }
  const key = randomUUID()
  const wires = await Promise.all([action(actor, key, confirming), action(actor, key, confirming)])
  assert.deepEqual([...new Set(wires.map(wire => wire.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
  const [accepted, replay] = wires.map(response => json(response, 200))
  assert.deepEqual(accepted, replay)
  assert.equal(accepted.operationKey, key)
  assert.equal(accepted.correlationId, key)
  assert.match(accepted.movementId, /^[1-9][0-9]*$/)
  assert.equal(json(await action(actor, randomUUID(), confirming), 409).code, 'conflict')

  const resumed = await account('almacen2')
  const foreign = await account('almacen')
  assert.deepEqual(json(await call('GET', path + '/operations/' + key, resumed), 200), accepted)
  assert.equal(json(await call('GET', path + '/operations/' + key, foreign), 404).code, 'not_found')
  const closed = json(await action(actor, randomUUID(), { action: 'close', assignmentId, version: accepted.version }), 200)
  assert.equal(closed.taskStatus, 'closed')
  assert.deepEqual(json(await call('GET', path + '/operations/' + key, resumed), 200), accepted)
  console.log('Ubicación HTTPS: dos procesos PHP, un movimiento, un recibo, recuperación en otra familia y cierre.')
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
