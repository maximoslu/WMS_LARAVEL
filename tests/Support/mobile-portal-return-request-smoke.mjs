import assert from 'node:assert/strict'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_OWNER_LOGIN: ownerLogin,
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_DELEGATE_LOGIN: delegateLogin,
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_OTHER_LOGIN: otherLogin,
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_CLIENT_ID: clientId,
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_SHIPMENT_ID: shipmentId,
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_SHIPMENT_REFERENCE: reference,
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_ARTICLE: article,
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_LOT: lot,
  MAXIMO_LAB_PORTAL_RETURN_REQUEST_AVAILABLE_UNITS: availableUnits,
} = process.env

const domain = '@mobile-lab.test'
const cohort = /^returns-(rl[0-9a-f]{8,12})-owner@mobile-lab\.test$/.exec(ownerLogin)?.[1]
assert.ok(cohort, 'Falta la cuenta titular de devoluciones de una cohorte sintética.')
assert.equal(delegateLogin, 'returns-' + cohort + '-delegate' + domain)
assert.equal(otherLogin, 'returns-' + cohort + '-other' + domain)
assert.match(clientId, /^[1-9][0-9]{0,18}$/)
assert.match(shipmentId, /^expedicion-[1-9][0-9]{0,18}$/)
assert.equal(reference, 'SAL-MOB-' + cohort.toUpperCase() + '-RET-A')
assert.equal(article, 'MOB-' + cohort.toUpperCase() + '-RET-A')
assert.equal(lot, article)
assert.equal(availableUnits, '8')

const shipment = '/shipments/' + shipmentId
const options = shipment + '/return-options'
const capability = 'portal.returns.request'
const sessions = []
async function actor(email) {
  const session = await start(email.slice(0, -domain.length))
  sessions.push(session)
  return as(session)
}
const read = async (target, session, expected = 200) => json(await call('GET', target, session), expected)

try {
  const owner = await actor(ownerLogin)
  const delegate = await actor(delegateLogin)
  const other = await actor(otherLogin)
  assert.deepEqual((await read('/me', owner)).capabilities.find(({ key }) => key === capability)?.clientIds, [clientId])
  assert.equal((await read('/me', delegate)).capabilities.some(({ key }) => key === capability), false)
  const detail = await read(shipment, owner)
  assert.equal(detail.shipment.reference, reference)
  assert.equal(detail.items.length, 1)
  assert.equal(detail.items[0].loadedUnits, 8)
  const page = await read(options, owner)
  assert.deepEqual([page.shipmentId, page.expeditionReference, page.page, page.nextPage], [shipmentId, reference, 1, null])
  assert.equal(page.items.length, 1)
  assert.match(page.items[0].id, /^partida-[1-9][0-9]{0,18}$/)
  assert.deepEqual([page.items[0].article, page.items[0].lot, page.items[0].requestableUnits], [article, lot, Number(availableUnits)])
  assert.equal((await read('/portal/returns', owner)).items.length, 0)
  assert.equal((await read(options, delegate, 403)).code, 'forbidden')
  assert.equal((await read(options, other, 404)).code, 'not_found')
  console.log('Solicitud de devolución HTTPS: expedición y cupo sintéticos, delegación de consulta y aislamiento por cliente.')
} finally {
  const closures = await Promise.allSettled(sessions.map(async (session) => status(await revoke(session), 204)))
  if (closures.some(({ status }) => status === 'rejected')) throw new Error('No se pudieron cerrar todas las sesiones del ensayo.')
}
