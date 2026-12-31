import assert from 'node:assert/strict'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_EXPERIENCE_OWNER_LOGIN: ownerLogin,
  MAXIMO_LAB_EXPERIENCE_DELEGATE_LOGIN: delegateLogin,
  MAXIMO_LAB_EXPERIENCE_CLIENT_ID: clientId,
  MAXIMO_LAB_EXPERIENCE_EARNED_KEY: earnedKey,
  MAXIMO_LAB_EXPERIENCE_POINTS: points,
} = process.env

const domain = '@mobile-lab.test'
const cohort = /^experience-(rl[0-9a-f]{8,12})-owner@mobile-lab\.test$/.exec(ownerLogin)?.[1]
assert.ok(cohort, 'Falta la cuenta titular de Experience de una cohorte sintética.')
assert.equal(delegateLogin, 'experience-' + cohort + '-delegate' + domain)
assert.match(clientId, /^[1-9][0-9]{0,18}$/)
assert.equal(earnedKey, 'first-step')
assert.match(points, /^[1-9][0-9]*$/)

const detail = '/portal/experience/recognition'
const capability = 'experience.recognition'
const sessions = []
async function actor(email) {
  const session = await start(email.slice(0, -domain.length))
  sessions.push(session)
  return as(session)
}

try {
  const owner = await actor(ownerLogin)
  const delegate = await actor(delegateLogin)
  const read = async (target, session, expected = 200) => json(await call('GET', target, session), expected)
  assert.deepEqual((await read('/me', owner)).capabilities.find(({ key }) => key === capability)?.clientIds, [clientId])
  assert.equal((await read('/me', delegate)).capabilities.some(({ key }) => key === capability), false)
  const overview = await read('/portal/experience', owner)
  assert.equal(overview.academyCompleted, 1)
  assert.equal(overview.points, Number(points))
  assert.equal((await read(detail, delegate, 403)).code, 'forbidden')

  const earned = await read(detail + '?status=earned&limit=1', owner)
  assert.equal(earned.state, 'available')
  assert.equal(earned.points, Number(points))
  assert.ok(earned.level)
  assert.equal(earned.nextPage, null)
  assert.deepEqual(earned.items.map(({ key, earned }) => [key, earned]), [[earnedKey, true]])
  assert.match(earned.items[0].earnedAt, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/)
  assert.equal(Object.hasOwn(earned, 'history'), false)

  const available = await read(detail + '?status=available&limit=1', owner)
  assert.deepEqual([available.page, available.nextPage], [1, 2])
  const next = await read(detail + '?status=available&page=2&limit=1', owner)
  for (const page of [available, next]) {
    assert.equal(page.items.length, 1)
    assert.equal(page.items[0].available, true)
    assert.equal(page.items[0].earned, false)
    assert.equal(page.items[0].earnedAt, null)
  }
  assert.notEqual(available.items[0].key, next.items[0].key)
  console.log('Experience HTTPS: un logro de Academia, lectura paginada y delegada sin acceso al detalle.')
} finally {
  await Promise.all(sessions.map(async (session) => status(await revoke(session), 204)))
}
