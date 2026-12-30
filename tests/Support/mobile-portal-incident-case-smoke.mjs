import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const {
  MAXIMO_LAB_PORTAL_INCIDENT_CASE_E2E: consumer,
  MAXIMO_LAB_PORTAL_INCIDENT_CASE_OWNER_LOGIN: ownerLogin,
  MAXIMO_LAB_PORTAL_INCIDENT_CASE_DELEGATE_LOGIN: delegateLogin,
  MAXIMO_LAB_PORTAL_INCIDENT_CASE_CONTROL_LOGIN: controlLogin,
  MAXIMO_LAB_PORTAL_INCIDENT_CASE_CLIENT_ID: clientId,
  MAXIMO_LAB_PORTAL_INCIDENT_CASE_SUBJECT: subject,
  MAXIMO_LAB_PORTAL_INCIDENT_CASE_BODY: body,
} = process.env

const cohort = /^Incidencia sintética MOB-(RL[0-9A-F]{8,12})-CASE$/.exec(subject)?.[1]
assert.ok(cohort)
assert.equal(body, 'Revisar el embalaje de prueba MOB-' + cohort + '-CASE.')
assert.match(clientId, /^[1-9][0-9]{0,18}$/)
assert.ok(consumer === '0' || consumer === '1', 'Modo del consumidor inesperado.')
const domain = '@mobile-lab.test'
for (const [type, login] of Object.entries({ owner: ownerLogin, delegate: delegateLogin, control: controlLogin })) {
  assert.equal(login, 'cases-' + cohort.toLowerCase() + '-' + type + domain)
}

const active = new Set()
async function account(login) {
  const session = await start(login.slice(0, -domain.length))
  active.add(session)
  return session
}

const route = '/portal/incident-cases'
const operation = (key) => '/portal/incident-case-operations/' + key
const capability = 'portal.incident-cases.create'
const command = { subject, body }
const send = (session, idempotencyKey, input = command) => call('POST', route, {
  ...as(session), idempotencyKey, body: input,
})
const read = async (target, session, expected = 200) => json(await call('GET', target, as(session)), expected)

try {
  const owner = await account(ownerLogin)
  const delegate = await account(delegateLogin)
  const control = await account(controlLogin)
  const outside = await account('aurora' + domain)
  for (const actor of [owner, delegate]) {
    const identity = await read('/me', actor)
    assert.deepEqual(identity.capabilities.find(({ key }) => key === capability)?.clientIds, [clientId])
  }
  for (const actor of [control, outside]) {
    const identity = await read('/me', actor)
    assert.equal(identity.capabilities.some(({ key }) => key === capability), false)
  }
  assert.equal(json(await send(control, randomUUID()), 403).code, 'forbidden')
  assert.equal(json(await send(outside, randomUUID()), 404).code, 'not_found')

  if (consumer === '1') {
    console.log('Casos HTTPS: piloto y delegación verificados. El consumidor realizará el único guardado.')
  } else {
    const key = randomUUID()
    const parallel = await account(ownerLogin)
    const replies = await Promise.all([send(owner, key), send(parallel, key)])
    assert.deepEqual([...new Set(replies.map((reply) => reply.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
    const [original, duplicate] = replies.map((reply) => json(reply, 201))
    assert.deepEqual(original, duplicate)
    for (const actor of [owner, parallel]) {
      status(await revoke(actor), 204)
      active.delete(actor)
    }
    const resumed = await account(ownerLogin)
    const receipt = await read(operation(key), resumed)
    assert.deepEqual(receipt, original)
    assert.equal(receipt.key, key)
    assert.equal(receipt.operation, 'portal.incident-case.create')
    assert.equal(receipt.state, 'completed')
    assert.match(receipt.subjectId, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
    assert.match(receipt.recordedAt, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/)
    assert.equal(Object.hasOwn(receipt, 'body'), false)
    assert.equal(json(await send(resumed, key, { ...command, body: command.body + ' Cambio.' }), 409).code, 'idempotency_conflict')
    assert.equal((await read(operation(key), delegate, 404)).code, 'not_found')
    assert.equal((await read(operation(key), control, 403)).code, 'forbidden')
    assert.equal((await read(operation(key), outside, 404)).code, 'not_found')
    console.log('Casos HTTPS: dos procesos PHP, un solo caso y comprobante recuperado tras abrir otra sesión.')
  }
} finally {
  await Promise.allSettled(Array.from(active, revoke))
}
