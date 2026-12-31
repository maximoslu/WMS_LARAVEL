import assert from 'node:assert/strict'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_BLIND_COUNT_START_OWNER_LOGIN: ownerLogin,
  MAXIMO_LAB_BLIND_COUNT_START_COUNTER_LOGIN: counterLogin,
  MAXIMO_LAB_BLIND_COUNT_START_RECOUNTER_LOGIN: recounterLogin,
  MAXIMO_LAB_BLIND_COUNT_START_OPERATION_KEY: key,
  MAXIMO_LAB_BLIND_COUNT_START_CLIENT_ID: clientId,
  MAXIMO_LAB_BLIND_COUNT_START_WAREHOUSE_ID: warehouseId,
  MAXIMO_LAB_BLIND_COUNT_START_COUNT_ID: countId,
  MAXIMO_LAB_BLIND_COUNT_START_LINE_ID: lineId,
  MAXIMO_LAB_BLIND_COUNT_START_COUNTER_ID: counterId,
  MAXIMO_LAB_BLIND_COUNT_START_RECOUNTER_ID: recounterId,
  MAXIMO_LAB_BLIND_COUNT_START_ZONE: zone,
} = process.env

const mode = process.argv[2]
assert.ok(['open', 'closed'].includes(mode))
const domain = '@mobile-lab.test'
assert.equal(ownerLogin, 'administracion' + domain)
assert.equal(counterLogin, 'almacen' + domain)
assert.equal(recounterLogin, 'almacen2' + domain)
for (const id of [clientId, warehouseId, countId, lineId, counterId, recounterId]) assert.match(id, /^[1-9][0-9]{0,17}$/)
assert.match(key, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
assert.match(zone, /^MOB-RL[0-9A-F]{8,12}-BSTART-Z1$/)

const sessions = []
async function actor(email) {
  const session = await start(email.slice(0, -domain.length))
  sessions.push(session)
  return as(session)
}
const count = '/inventory/blind-counts/' + countId
const receiptPath = '/inventory/blind-counts/start-operations/' + key + '?' + new URLSearchParams({ clientId, warehouseId })
const read = async (target, session, expected = 200) => json(await call('GET', target, session), expected)

try {
  const supervisor = await actor(ownerLogin)
  const counter = await actor(counterLogin)
  const recounter = await actor(recounterLogin)
  if (mode === 'open') {
    const receipt = await read(receiptPath, supervisor)
    assert.deepEqual([receipt.operationKey, receipt.countId, receipt.clientId, receipt.warehouseId], [key, countId, clientId, warehouseId])
    assert.deepEqual([receipt.zone, receipt.counterId, receipt.recounterId, receipt.state], [zone, counterId, recounterId, 'created'])
    assert.equal((await read(receiptPath, counter, 403)).code, 'forbidden')

    const first = await read(count, counter)
    assert.deepEqual([first.count.id, first.count.pendingLines, first.items.length], [countId, 1, 1])
    assert.deepEqual(Object.keys(first.items[0]).sort(), ['id', 'location', 'logisticUnit', 'lot', 'requiresSerials', 'round', 'sku'])
    assert.deepEqual([first.items[0].id, first.items[0].round, first.items[0].requiresSerials], [lineId, 1, false])
    const second = await read(count, recounter)
    assert.deepEqual([second.count.id, second.count.pendingLines, second.items], [countId, 0, []])
    for (const view of [first, second]) {
      assert.deepEqual(Object.keys(view.count).sort(), ['clientId', 'clientName', 'id', 'pendingLines', 'warehouseId', 'warehouseName'])
    }
    console.log('Alta ciega HTTPS: mismo acuse en otra sesión, primera ronda disponible y segunda asignada a la espera, sin teóricos.')
  } else {
    assert.equal((await read(receiptPath, supervisor, 404)).code, 'not_found')
    for (const session of [counter, recounter]) {
      const response = await call('GET', count, session)
      assert.ok([403, 404].includes(response.status))
      status(response, response.status)
    }
    console.log('Alta ciega HTTPS: acceso de supervisión y de ambos operarios retirado.')
  }
} finally {
  const closures = await Promise.allSettled(sessions.map(async (session) => status(await revoke(session), 204)))
  if (closures.some(({ status }) => status === 'rejected')) throw new Error('No se pudieron cerrar todas las sesiones del ensayo.')
}
