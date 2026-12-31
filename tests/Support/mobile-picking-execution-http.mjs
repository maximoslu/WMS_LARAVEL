import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const mode = process.env.WMS_MOBILE_PICKING_EXECUTE_HTTP
assert.ok(['read', 'write'].includes(mode), 'Activa la ventana sintética de picking.')
const fixture = JSON.parse(process.env.WMS_MOBILE_PICKING_EXECUTE_FIXTURE ?? 'null')
assert.ok(fixture, 'Falta el manifiesto sintético de picking.')
for (const name of ['pickingId', 'pickingClientId', 'pickingWarehouseId']) assert.match(fixture[name], /^[1-9][0-9]{0,17}$/)
assert.match(fixture.pickingSku, /^MOB-RL[0-9A-F]{8,12}-PICK-EXEC$/)
assert.equal(fixture.pickingLot, fixture.pickingSku)
assert.equal(fixture.pickingLocation, fixture.pickingSku + '-A')
assert.equal(fixture.pickingUnits, 9)

const support = pathToFileURL(resolve('tests/Support/mobile-lab-http-client.mjs'))
const { as, call, json, revoke, start } = await import(support.href)
const path = '/tasks/picking/' + fixture.pickingId
const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}
const action = (actor, operationKey, body) => call('POST', path + '/actions', { ...actor, idempotencyKey: operationKey, body })
try {
  const owner = await account('almacen')
  const other = await account('almacen2')
  const canExecute = json(await call('GET', '/me', owner), 200).capabilities.find(entry => entry.key === 'picking.execute')
  assert.ok(canExecute?.scopes.some(scope => scope.clientId === fixture.pickingClientId && scope.warehouseId === fixture.pickingWarehouseId))
  const context = json(await call('GET', path + '/execution', owner), 200)
  assert.equal(context.phase, 'claim')
  assert.equal(context.plannedUnits, fixture.pickingUnits)
  assert.equal(json(await call('GET', path + '/execution', other), 404).code, 'not_found')
  if (mode === 'write') {
    const assignmentId = randomUUID()
    const acquired = json(await call('POST', path + '/assignment', {
      ...owner, idempotencyKey: assignmentId, body: { version: context.version },
    }), 200)
    const started = json(await action(owner, randomUUID(), { action: 'start', assignmentId, version: acquired.version }), 200)
    const issued = json(await action(owner, randomUUID(), { action: 'issue', assignmentId, version: started.version }), 200)
    const confirmedKey = randomUUID()
    const input = {
      action: 'confirm', assignmentId, version: issued.version, quantityUnits: fixture.pickingUnits,
      article: fixture.pickingSku, location: fixture.pickingLocation, lot: fixture.pickingLot,
    }
    const replies = await Promise.all([action(owner, confirmedKey, input), action(owner, confirmedKey, input)])
    assert.deepEqual([...new Set(replies.map(reply => reply.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
    const [confirmed, replay] = replies.map(reply => json(reply, 200))
    assert.deepEqual(confirmed, replay)
    assert.equal(confirmed.pickedUnits, 9)
    assert.equal(confirmed.packingJobId, null)
    const newFamily = await account('almacen')
    assert.deepEqual(json(await call('GET', path + '/operations/' + confirmedKey, newFamily), 200), confirmed)
    assert.equal(json(await call('GET', path + '/operations/' + confirmedKey, other), 404).code, 'not_found')
    const closeKey = randomUUID()
    const closed = json(await action(owner, closeKey, { action: 'close', assignmentId, version: confirmed.version }), 200)
    assert.equal(closed.taskStatus, 'closed')
    assert.match(closed.packingJobId, /^[1-9][0-9]*$/)
    assert.deepEqual(json(await call('GET', path + '/operations/' + closeKey, newFamily), 200), closed)
    console.log('Picking ejecutable HTTPS: confirmación única, recuperación y cierre a packing.')
  } else {
    console.log('Contexto HTTPS de picking acreditado. La preparación queda reservada al consumidor.')
  }
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
