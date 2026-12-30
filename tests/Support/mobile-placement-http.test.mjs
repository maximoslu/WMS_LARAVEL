import assert from 'node:assert/strict'
import { test } from 'node:test'
import { as, call, json, revoke, start } from './mobile-lab-http-client.mjs'

const auroraStock = '/stock?query=MOB-AURORA-001'
const brisaStock = '/stock?query=MOB-BRISA-001'
const destinationCode = 'MOB-F3-PLACEMENT'

function stockId(response) {
  const row = response.items.find(item => /^[1-9][0-9]{0,18}$/.test(item.id) && item.registeredUnits > 0)
  assert.ok(row, 'El recinto no contiene la partida física sintética requerida.')
  return row.id
}

function placement(id, code) {
  return '/stock/' + encodeURIComponent(id) + '/placement?' + new URLSearchParams({ code })
}

async function sessions(context, names) {
  const active = []
  context.after(async () => {
    const closed = await Promise.allSettled(active.map(revoke))
    assert.ok(closed.every(result => result.status === 'fulfilled' && result.value.status === 204), 'Deben cerrarse las sesiones sintéticas.')
  })
  for (const name of names) active.push(await start(name))
  return active
}

test('Ubicación aplica CA privada, revisión, rol y ámbito del WMS de laboratorio', async (context) => {
  await assert.rejects(call('GET', '/environment', { trust: [] }), { code: /CERT|VERIFY/ })
  const environment = json(await call('GET', '/environment'), 200)
  assert.equal(environment.environment, 'laboratory')
  assert.equal(environment.apiRevision, 1)

  const [operator, owner, delegate, director] = await sessions(context, ['almacen', 'aurora', 'delegada', 'direccion'])
  const me = json(await call('GET', '/me', as(operator)), 200)
  assert.ok(me.capabilities.some(capability => capability.key === 'placements.read'))

  const stock = json(await call('GET', auroraStock, as(operator)), 200)
  const own = stockId(stock)
  const foreign = stockId(json(await call('GET', brisaStock, as(director)), 200))
  const current = placement(own, 'A')

  assert.equal(json(await call('GET', current), 401).code, 'session_revoked')
  assert.equal(json(await call('GET', current, { ...as(operator), revision: '2' }), 426).code, 'client_revision_unsupported')
  assert.equal(json(await call('GET', current, as(owner)), 403).code, 'forbidden')
  assert.equal(json(await call('GET', current, as(delegate)), 403).code, 'forbidden')
  assert.equal(json(await call('GET', placement(foreign, 'A'), as(operator)), 404).code, 'not_found')
  assert.equal(json(await call('GET', current, as(operator)), 404).code, 'not_found')
  assert.equal(json(await call('GET', placement(own, 'NAVE 38 - CALLE 2'), as(operator)), 422).code, 'validation_failed')
})

test('Retorna el destino sintético configurado y conserva las existencias', async (context) => {
  const [operator] = await sessions(context, ['almacen'])
  const before = json(await call('GET', auroraStock, as(operator)), 200)
  const own = stockId(before)
  const decision = json(await call('GET', placement(own, destinationCode), as(operator)), 200)
  assert.equal(decision.stockId, own)
  assert.equal(decision.origin.warehouseId, before.scope.warehouseId)
  assert.equal(decision.destination.warehouseId, before.scope.warehouseId)
  assert.equal(decision.destination.code, destinationCode)
  assert.notEqual(decision.origin.locationId, decision.destination.locationId)
  assert.equal(decision.capacity.status, 'review')
  assert.equal(decision.capacity.reason, 'capacity_pending')
  assert.deepEqual(Object.keys(decision.capacity).sort(), ['message', 'reason', 'status'])

  const after = json(await call('GET', auroraStock, as(operator)), 200)
  assert.deepEqual(after, before)
})
