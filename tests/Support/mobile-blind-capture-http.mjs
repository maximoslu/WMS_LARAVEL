import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const { WMS_MOBILE_BLIND_CAPTURE_HTTP: enabled, MAXIMO_LAB_BLIND_COUNT_OTHER_ID: countId,
  MAXIMO_LAB_BLIND_COUNT_OTHER_LINE_ID: lineId, MAXIMO_LAB_BLIND_COUNT_SKU: sku,
  MAXIMO_LAB_BLIND_COUNT_LOCATION: location, MAXIMO_LAB_BLIND_COUNT_LOT: lot } = process.env
assert.equal(enabled, '1')
assert.match(countId, /^[1-9][0-9]{0,17}$/)
assert.match(lineId, /^[1-9][0-9]{0,17}$/)
assert.match(sku, /^MOB-RL[0-9A-F]{8,12}-INV$/)
const prefix = sku.slice(0, -4)
assert.equal(location, prefix + '-CIEGO')
assert.equal(lot, prefix + '-LOT')

const support = pathToFileURL(resolve('tests/Support/mobile-lab-http-client.mjs'))
const { as, call, json, revoke, start } = await import(support.href)
const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}

try {
  const first = await account('almacen2')
  const second = await account('almacen2')
  const wrong = await account('almacen')
  const base = '/inventory/blind-counts'
  const line = base + '/' + countId + '/lines/' + lineId
  assert.ok(json(await call('GET', '/me', first), 200).capabilities.some(entry => entry.key === 'blind-counts.capture'))
  const context = json(await call('GET', line + '/reading-context', first), 200)
  assert.deepEqual(context, { countId, lineId, round: 1, version: 1, requiresSerials: false })
  assert.equal(json(await call('GET', line + '/reading-context', wrong), 404).code, 'not_found')

  const key = randomUUID()
  const operation = base + '/reading-operations/' + key
  const body = { version: context.version, round: context.round, location, item: sku, lot, physical: 11 }
  const write = actor => call('POST', line + '/readings', { ...actor, idempotencyKey: key, body })
  const results = await Promise.all([write(first), write(second)])
  assert.deepEqual([...new Set(results.map(result => result.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
  const receipts = results.map(result => json(result, 200))
  assert.deepEqual(receipts[0], receipts[1])
  assert.deepEqual(Object.keys(receipts[0]).sort(), [
    'correlationId', 'countId', 'lineId', 'operationKey', 'recordedAt', 'round', 'state', 'version',
  ])
  assert.equal(receipts[0].operationKey, key)
  assert.equal(receipts[0].state, 'recorded')
  await revoke(sessions[0])
  const resumed = await account('almacen2')
  assert.deepEqual(json(await call('GET', operation, resumed), 200), receipts[0])
  assert.equal(json(await call('GET', operation, wrong), 404).code, 'not_found')
  assert.equal(json(await call('POST', line + '/readings', { ...resumed, idempotencyKey: randomUUID(), body }), 409).code, 'reading_unavailable')
  assert.equal(json(await call('POST', line + '/readings', {
    ...resumed, idempotencyKey: key, body: { ...body, physical: 12 },
  }), 409).code, 'idempotency_conflict')
  console.log('Captura ciega HTTPS: dos procesos PHP, dos sesiones, un recibo, recuperación y colisiones comprobadas.')
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
