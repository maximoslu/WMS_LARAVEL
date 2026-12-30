import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { test } from 'node:test'
import { as, call, credentials, json, revoke, start, status } from './mobile-lab-http-client.mjs'

test('descubrimiento y TLS del recinto con revisión mínima', async () => {
  const environment = json(await call('GET', '/environment'), 200)
  assert.equal(environment.environment, 'laboratory')
  assert.equal(environment.apiRevision, 1)
  await assert.rejects(call('GET', '/environment', { trust: [] }), {
    code: /UNABLE_TO_VERIFY_LEAF_SIGNATURE|UNABLE_TO_GET_ISSUER_CERT_LOCALLY|SELF_SIGNED_CERT_IN_CHAIN/,
  })
  const incompatible = json(await call('POST', '/auth/sessions', { body: {}, revision: '0' }), 426)
  assert.equal(incompatible.code, 'client_revision_unsupported')
})

test('inactivo y contraseña incorrecta producen la misma respuesta segura', async () => {
  const disabled = json(await call('POST', '/auth/sessions', { body: credentials('inactivo') }), 401)
  const wrong = json(await call('POST', '/auth/sessions', { body: credentials('aurora', randomUUID(), randomUUID()) }), 401)
  assert.equal(disabled.code, 'invalid_credentials')
  assert.equal(wrong.code, disabled.code)
  assert.deepEqual(Object.keys(disabled).sort(), ['code', 'correlationId'])
})

test('titulares solo consultan y descargan albaranes de su cliente activo', async () => {
  const aurora = await start('aurora')
  const brisa = await start('brisa')
  try {
    const a = json(await call('GET', '/me', as(aurora)), 200)
    const b = json(await call('GET', '/me', as(brisa)), 200)
    assert.equal(a.role, 'cliente')
    assert.equal(b.role, 'cliente')
    assert.notEqual(a.actorId, b.actorId)
    assert.notDeepEqual(a.capabilities, b.capabilities)
    const pa = json(await call('GET', '/documents?limit=1', as(aurora)), 200)
    const pb = json(await call('GET', '/documents?limit=1', as(brisa)), 200)
    assert.equal(pa.items.length, 1)
    assert.equal(pb.items.length, 1)
    assert.notEqual(pa.items[0].id, pb.items[0].id)
    const foreign = json(await call('GET', '/documents?query=brisa', as(aurora)), 200)
    assert.equal(foreign.items.length, 0)
    assert.equal(json(await call('GET', '/documents/' + pb.items[0].id + '/content', as(aurora)), 404).code, 'not_found')
    assert.equal(json(await call('GET', '/documents/' + pa.items[0].id + '/content', as(brisa)), 404).code, 'not_found')
    const own = status(await call('GET', '/documents/' + pa.items[0].id + '/content', as(aurora)), 200)
    assert.match(own.body, /ficticio.*MOB-AURORA/)
    assert.equal(Buffer.byteLength(own.body), pa.items[0].sizeBytes)
    assert.match(own.headers['content-type'], /^text\/plain\b/)
  } finally {
    await Promise.all([revoke(aurora), revoke(brisa)])
  }
})

test('delegación limitada y ámbitos de roles internos según WMS', async () => {
  const delegate = await start('delegada')
  const director = await start('direccion')
  const administration = await start('administracion')
  const warehouse = await start('almacen')
  try {
    const limited = json(await call('GET', '/me', as(delegate)), 200)
    assert.equal(limited.capabilities.some((capability) => capability.key === 'documents.read'), false)
    assert.equal(json(await call('GET', '/documents', as(delegate)), 403).code, 'forbidden')
    for (const [session, expected] of [[director, 'superadmin'], [administration, 'administracion'], [warehouse, 'almacen']]) {
      const identity = json(await call('GET', '/me', as(session)), 200)
      assert.equal(identity.role, expected)
    }
  } finally {
    await Promise.all([revoke(delegate), revoke(director), revoke(administration), revoke(warehouse)])
  }
})

test('una renovación simultánea rota una sola vez y permite revocar la familia', async () => {
  const original = await start('aurora')
  const body = { refreshToken: original.refreshToken, installationId: original.installationId }
  const simultaneous = await Promise.all([
    call('POST', '/auth/sessions/refresh', { body }),
    call('POST', '/auth/sessions/refresh', { body }),
  ])
  assert.deepEqual(simultaneous.map((response) => response.status).sort(), [200, 401])
  const latest = json(simultaneous.find((response) => response.status === 200), 200)
  assert.notEqual(latest.installationId, undefined)
  assert.equal(latest.installationId, original.installationId)
  assert.equal(original.refreshToken !== latest.refreshToken, true)
  status(await call('GET', '/me', as(latest)), 200)
  status(await revoke(latest), 204)
  assert.equal(json(await call('GET', '/me', as(latest)), 401).code, 'session_revoked')
  const renewed = json(await call('POST', '/auth/sessions/refresh', {
    body: { refreshToken: latest.refreshToken, installationId: latest.installationId },
  }), 401)
  assert.equal(renewed.code, 'session_revoked')
})

test('MFA real con código de la cuenta sintética de laboratorio', { skip: !process.env.WMS_MOBILE_TEST_OTP }, async () => {
  const input = credentials('mfa')
  const challenge = json(await call('POST', '/auth/sessions', { body: input }), 202)
  assert.ok(challenge.methods.includes('totp'))
  assert.equal('accessToken' in challenge, false)
  const inputMfa = { challengeId: challenge.id, installationId: input.installation.id, method: 'totp', code: process.env.WMS_MOBILE_TEST_OTP }
  const rejected = await call('POST', '/auth/sessions/mfa', { body: { ...inputMfa, installationId: randomUUID() } })
  assert.equal(json(rejected, 401).code, 'invalid_mfa')
  const session = json(await call('POST', '/auth/sessions/mfa', { body: inputMfa }), 201)
  try {
    assert.equal(json(await call('GET', '/me', as(session)), 200).role, 'cliente')
    assert.equal(json(await call('POST', '/auth/sessions/mfa', { body: inputMfa }), 401).code, 'invalid_mfa')
  } finally {
    await revoke(session)
  }
})
