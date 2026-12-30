import assert from 'node:assert/strict'
import { as, call, json, revoke, start } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_SHIPMENT_ID: id,
  MAXIMO_LAB_SHIPMENT_OTHER_ID: otherId,
  MAXIMO_LAB_SHIPMENT_REFERENCE: reference,
  MAXIMO_LAB_SHIPMENT_OTHER_REFERENCE: otherReference,
  MAXIMO_LAB_SHIPMENT_SKU: sku,
} = process.env
for (const value of [id, otherId]) assert.match(value, /^expedicion-[1-9][0-9]{0,18}$/)
for (const value of [reference, otherReference, sku]) assert.match(value, /^MOB-RL[0-9A-F]{8,12}-EXP-[AB]$/)
assert.notEqual(reference, otherReference)
assert.notEqual(id, otherId)

const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}
const list = (value) => '/shipments?' + new URLSearchParams({ query: value })
const detail = (value, page = 1) => '/shipments/' + value + '?' + new URLSearchParams({ page, limit: 1 })

try {
  const aurora = await account('aurora')
  const brisa = await account('brisa')
  const own = json(await call('GET', list(reference), aurora), 200).items
  assert.equal(own.length, 1)
  assert.equal(own[0].id, id)
  assert.equal(own[0].reference, reference)
  assert.deepEqual(json(await call('GET', list(otherReference), aurora), 200).items, [])
  assert.deepEqual(json(await call('GET', list(reference), brisa), 200).items, [])
  assert.equal(json(await call('GET', detail(otherId), aurora), 404).code, 'not_found')
  assert.equal(json(await call('GET', detail(id), brisa), 404).code, 'not_found')

  const first = json(await call('GET', detail(id), aurora), 200)
  assert.equal(first.shipment.id, id)
  assert.equal(first.shipment.reference, reference)
  assert.equal(first.items.length, 1)
  assert.equal(first.items[0].sku, sku)
  assert.equal(first.items[0].loadedUnits, 16)
  assert.equal(first.nextPage, 2)
  const second = json(await call('GET', detail(id, 2), aurora), 200)
  assert.equal(second.items.length, 1)
  assert.equal(second.items[0].loadedUnits, null)
  assert.equal(second.nextPage, null)
  assert.equal(json(await call('GET', detail(otherId), brisa), 200).shipment.reference, otherReference)
  console.log('Expedición HTTPS: carga de 16 unidades, paginación y aislamiento de titulares comprobados.')
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
