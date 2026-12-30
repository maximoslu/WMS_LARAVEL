import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { as, call, json, revoke, start } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_PACKING_PARCEL_E2E: enabled,
  MAXIMO_LAB_PACKING_PARCEL_JOB_ID: job,
  MAXIMO_LAB_PACKING_PARCEL_REFERENCE: reference,
  MAXIMO_LAB_PACKING_PARCEL_SKU: sku,
  MAXIMO_LAB_PACKING_PARCEL_UNITS: units,
} = process.env
assert.equal(enabled, '1')
assert.match(job ?? '', /^[1-9][0-9]{0,17}$/)
assert.match(sku ?? '', /^MOB-RL[0-9A-F]{8,12}-PACK/)
assert.equal(units, '2')

const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return session
}

const path = '/tasks/packing/' + job
const operationKey = randomUUID()
const operation = path + '/parcel-operations/' + operationKey

try {
  const first = await account('almacen')
  const parallel = await account('almacen')
  const other = await account('almacen2')
  const context = json(await call('GET', path + '/parcel-context', as(first)), 200)
  assert.equal(context.jobId, job)
  assert.equal(context.orderReference, reference)
  const line = context.lines.find((candidate) => candidate.sku === sku)
  assert.equal(line?.remainingUnits, 5)
  const input = {
    lineId: line.id, quantityUnits: 2, packaging: 'box',
    weightGrams: 1200, lengthMm: 300, widthMm: 200, heightMm: 150,
  }
  const register = (session, body = input) => call('POST', path + '/parcels', {
    ...as(session), idempotencyKey: operationKey, body,
  })
  const replies = await Promise.all([register(first), register(parallel)])
  assert.deepEqual([...new Set(replies.map((reply) => reply.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
  const [receipt, repeat] = replies.map((reply) => json(reply, 200))
  assert.deepEqual(receipt, repeat)
  assert.equal(receipt.operationKey, operationKey)
  assert.equal(receipt.quantityUnits, 2)
  assert.match(receipt.labelCode, /^PKG-[0-9A-F]{32}$/)

  const next = await account('almacen')
  assert.deepEqual(json(await call('GET', operation, as(next)), 200), receipt)
  assert.equal(json(await call('GET', operation, as(other)), 404).code, 'not_found')
  assert.equal(json(await register(next, { ...input, quantityUnits: 1 }), 409).code, 'idempotency_conflict')
  const jobAfter = json(await call('GET', path, as(next)), 200)
  assert.equal(jobAfter.parcels, 2)
  assert.equal(jobAfter.remainingUnits, 3)
  console.log('Packing HTTPS: dos procesos PHP, un bulto, un comprobante y tres unidades pendientes.')
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
