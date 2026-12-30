import assert from 'node:assert/strict'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_PORTAL_RETURNS_MODE: mode,
  MAXIMO_LAB_PORTAL_RETURNS_OWNER_LOGIN: ownerLogin,
  MAXIMO_LAB_PORTAL_RETURNS_DELEGATE_LOGIN: delegateLogin,
  MAXIMO_LAB_PORTAL_RETURNS_CONTROL_LOGIN: controlLogin,
  MAXIMO_LAB_PORTAL_RETURNS_OTHER_LOGIN: otherLogin,
  MAXIMO_LAB_PORTAL_RETURNS_CLIENT_ID: clientId,
  MAXIMO_LAB_PORTAL_RETURNS_OTHER_CLIENT_ID: otherId,
  MAXIMO_LAB_PORTAL_RETURNS_REFERENCES: encodedReferences,
  MAXIMO_LAB_PORTAL_RETURNS_OTHER_REFERENCE: otherReference,
  MAXIMO_LAB_PORTAL_RETURNS_DETAIL_ID: detailId,
} = process.env

const domain = '@mobile-lab.test'
const cohort = /^returns-(rl[0-9a-f]{8,12})-owner@mobile-lab\.test$/.exec(ownerLogin)?.[1]
assert.ok(cohort, 'Falta la cuenta titular de devoluciones de una cohorte sintética.')
assert.ok(mode === 'general' || mode === 'pilot')
for (const [kind, login] of Object.entries({ delegate: delegateLogin, control: controlLogin, other: otherLogin })) {
  assert.equal(login, 'returns-' + cohort + '-' + kind + domain)
}
assert.match(clientId, /^[1-9][0-9]{0,18}$/)
assert.match(otherId, /^[1-9][0-9]{0,18}$/)
assert.notEqual(clientId, otherId)
const prefix = 'MOB-' + cohort.toUpperCase() + '-RET-'
const references = JSON.parse(encodedReferences)
assert.deepEqual(references, [7, 6, 5, 4, 3, 2, 1].map((n) => prefix + 'A-0' + n))
assert.equal(otherReference, prefix + 'B-01')
assert.match(detailId, /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i)

const route = '/portal/returns'
const detailRoute = route + '/' + detailId
const sessions = []
async function actor(email) {
  const session = await start(email.slice(0, -domain.length))
  sessions.push(session)
  return as(session)
}
const read = async (target, session, expected = 200) => json(await call('GET', target, session), expected)
const capability = async (session, permission = 'portal.returns.read') =>
  (await read('/me', session)).capabilities.find(({ key }) => key === permission)

function assertPage(page, number, nextPage, expected) {
  assert.equal(page.page, number)
  assert.equal(page.nextPage, nextPage)
  assert.deepEqual(page.items.map(({ reference }) => reference), expected)
  for (const item of page.items) {
    assert.deepEqual(Object.keys(item).sort(), ['createdAt', 'id', 'linesCount', 'reference', 'state', 'stateLabel'])
    assert.equal(item.state, 'requested')
    assert.equal(item.linesCount, 1)
  }
}

try {
  const owner = await actor(ownerLogin)
  const delegate = await actor(delegateLogin)
  const control = await actor(controlLogin)
  const other = await actor(otherLogin)
  assert.equal(await capability(control), undefined)
  assert.equal((await read(route, control, 403)).code, 'forbidden')
  assert.equal((await read(detailRoute, control, 403)).code, 'forbidden')
  if (mode === 'general') {
    for (const session of [owner, delegate]) {
      assert.deepEqual((await capability(session))?.clientIds, [clientId])
      assertPage(await read(route + '?page=1&limit=6', session), 1, 2, references.slice(0, 6))
      assertPage(await read(route + '?page=2&limit=6', session), 2, null, references.slice(6))
      assert.deepEqual((await capability(session, 'portal.returns.detail'))?.clientIds, [clientId])
      const detail = await read(detailRoute, session)
      assert.equal(detail.summary.reference, references[0])
      assert.equal(detail.summary.id, detailId)
      assert.equal(detail.expeditionReference, 'SAL-' + prefix + 'A')
      assert.equal(detail.lines.length, 1)
      assert.equal(detail.lines[0].expectedUnits, 1)
      assert.equal(detail.lines[0].receivedUnits, null)
      assert.equal(detail.communications.length, 1)
      assert.equal(detail.communications[0].message, 'Devolución sintética de una unidad')
    }
    assert.deepEqual((await capability(other))?.clientIds, [otherId])
    assertPage(await read(route, other), 1, null, [otherReference])
    assert.equal((await read(detailRoute, other, 404)).code, 'not_found')
  } else {
    for (const session of [owner, delegate, other]) {
      assert.equal(await capability(session), undefined)
      assert.equal(await capability(session, 'portal.returns.detail'), undefined)
      assert.equal((await read(route, session, 404)).code, 'not_found')
      assert.equal((await read(detailRoute, session, 404)).code, 'not_found')
    }
  }
  console.log('Devoluciones HTTPS: consulta y aislamiento verificados en modo ' + mode + '.')
} finally {
  const outcomes = await Promise.allSettled(sessions.map(async (session) => status(await revoke(session), 204)))
  if (outcomes.some((result) => result.status === 'rejected')) throw new Error('No se pudieron cerrar todas las sesiones del ensayo.')
}
