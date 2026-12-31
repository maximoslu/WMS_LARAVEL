import assert from 'node:assert/strict'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_LOCATION_CAPACITY_OWNER_LOGIN: ownerLogin,
  MAXIMO_LAB_LOCATION_CAPACITY_CONTROL_LOGIN: controlLogin,
  MAXIMO_LAB_LOCATION_CAPACITY_CLIENT_ID: clientId,
  MAXIMO_LAB_LOCATION_CAPACITY_WAREHOUSE_ID: warehouseId,
  MAXIMO_LAB_LOCATION_CAPACITY_SHARED_WAREHOUSE_ID: sharedWarehouseId,
  MAXIMO_LAB_LOCATION_CAPACITY_KNOWN_CODE: knownCode,
  MAXIMO_LAB_LOCATION_CAPACITY_PENDING_CODE: pendingCode,
  MAXIMO_LAB_LOCATION_CAPACITY_QUERY: query,
} = process.env

const domain = '@mobile-lab.test'
assert.equal(ownerLogin, 'administracion' + domain)
assert.equal(controlLogin, 'almacen' + domain)
for (const id of [clientId, warehouseId, sharedWarehouseId]) assert.match(id, /^[1-9][0-9]{0,18}$/)
assert.notEqual(warehouseId, sharedWarehouseId)
assert.match(query, /^MOB-RL[0-9A-F]{8,12}-CAP-CALLE$/)
assert.equal(knownCode, query + '-1')
assert.equal(pendingCode, query + '-2')

const mode = process.argv[2] ?? 'open'
assert.ok(['open', 'closed'].includes(mode))
const capability = 'location-capacity.read'
const sessions = []
async function actor(email) {
  const session = await start(email.slice(0, -domain.length))
  sessions.push(session)
  return as(session)
}

const endpoint = (extra = {}) => '/executive/location-capacity?' + new URLSearchParams({ clientId, warehouseId, ...extra })
const read = async (target, session, expected = 200) => json(await call('GET', target, session), expected)
const scopes = (user) => user.capabilities.find(({ key }) => key === capability)?.scopes ?? []
const covers = (grants, id) => grants.some((grant) => grant.clientId === clientId && grant.warehouseId === id)

try {
  const owner = await actor(ownerLogin)
  const grants = scopes(await read('/me', owner))
  assert.equal(covers(grants, sharedWarehouseId), false)

  if (mode === 'closed') {
    assert.equal(covers(grants, warehouseId), false)
    assert.equal(Object.hasOwn(await read(endpoint(), owner, 404), 'items'), false)
    console.log('Capacidad HTTPS: ámbito dedicado retirado con el perfil operativo intacto.')
  } else {
    assert.equal(covers(grants, warehouseId), true)
    const page1 = await read(endpoint({ query: query.toLowerCase(), limit: '1' }), owner)
    assert.deepEqual([page1.clientId, page1.warehouseId, page1.page, page1.nextPage], [clientId, warehouseId, 1, 2])
    assert.equal(page1.items.length, 1)
    const known = page1.items[0]
    assert.deepEqual([known.code, known.status, known.occupiedPercent], [knownCode, 'attention', '75'])
    assert.deepEqual(known.metrics.logisticUnits, { applicable: true, total: '24', occupied: '18', available: '6', committed: '0' })

    const page2 = await read(endpoint({ query, page: '2', limit: '1' }), owner)
    assert.deepEqual([page2.page, page2.nextPage], [2, null])
    assert.equal(page2.items.length, 1)
    const pending = page2.items[0]
    assert.deepEqual([pending.code, pending.status, pending.occupiedPercent], [pendingCode, 'pending', null])
    assert.deepEqual(pending.metrics.logisticUnits, { applicable: true, total: '24', occupied: null, available: null, committed: '0' })

    const filtered = await read(endpoint({ query: pendingCode }), owner)
    assert.deepEqual(filtered.items.map(({ code }) => code), [pendingCode])
    assert.deepEqual((await read(endpoint({ query: query + '-0' }), owner)).items, [])
    assert.equal(Object.hasOwn(await read(endpoint({ warehouseId: sharedWarehouseId }), owner, 404), 'items'), false)

    const control = await actor(controlLogin)
    assert.deepEqual(scopes(await read('/me', control)), [])
    assert.equal(Object.hasOwn(await read(endpoint(), control, 403), 'items'), false)
    console.log('Capacidad HTTPS: 18/24 acreditados, histórico pendiente, filtro y página, control de nave compartida y perfil.')
  }
} finally {
  await Promise.all(sessions.map(async (session) => status(await revoke(session), 204)))
}
