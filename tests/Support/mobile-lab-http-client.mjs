// Prueba de aceptación de red ejecutable contra el recinto Mobile exclusivamente.
import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { request } from 'node:https'
import { resolve } from 'node:path'

const lab = resolve('../LAB/WMS-MOBILE')
const ca = await readFile(resolve(lab, 'tls/lab-ca.pem'))
const credential = (await readFile(resolve(lab, 'private/fixture-password.txt'), 'utf8')).trim()
if (credential.length < 20) throw new Error('Falta la credencial sintética del recinto.')

export function call(method, endpoint, { body, token, revision = '1', trust = ca, origin, idempotencyKey, dropResponse, invalidJson } = {}) {
  const payload = invalidJson ? "{" : body === undefined ? undefined : JSON.stringify(body)
  return new Promise((resolveResponse, reject) => {
    const transport = request({
      protocol: 'https:',
      hostname: 'localhost',
      family: 4,
      port: 18191,
      ca: trust,
      method,
      path: '/api/mobile/v1' + endpoint,
      headers: {
        Accept: 'application/json',
        'X-Mobile-Revision': revision,
        ...(token ? { Authorization: 'Bearer ' + token } : {}),
        ...(payload ? { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(payload) } : {}),
        ...(origin ? { Origin: origin } : {}),
        ...(idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {}),
      },
    }, (response) => {
      if (dropResponse && (response.statusCode === 200 || response.statusCode === 201)) {
        response.destroy()
        const error = new Error('Respuesta descartada después de la confirmación.')
        error.code = 'LAB_RESPONSE_LOST'
        reject(error)
        return
      }
      const chunks = []
      let size = 0
      response.on('data', (chunk) => {
        size += chunk.length
        if (size > 11 * 1024 * 1024) transport.destroy(new Error('Respuesta excede el límite de prueba.'))
        else chunks.push(chunk)
      })
      response.on('error', reject)
      response.on('end', () => resolveResponse({
        status: response.statusCode,
        headers: response.headers,
        body: Buffer.concat(chunks).toString('utf8'),
      }))
    })
    transport.setTimeout(8000, () => transport.destroy(new Error('El recinto no respondió a tiempo.')))
    transport.on('error', reject)
    transport.end(payload)
  })
}

export function status(response, expected) {
  assert.equal(response.status, expected, 'Estado de respuesta inesperado.')
  assert.match(String(response.headers['x-correlation-id']), /^[A-Za-z0-9_-]{1,128}$/)
  assert.match(String(response.headers['cache-control']), /no-store/i)
  return response
}

export function json(response, expected) {
  status(response, expected)
  assert.match(String(response.headers['content-type']), /^application\/json\b/)
  return JSON.parse(response.body)
}

export function credentials(actor, id = randomUUID(), password = credential) {
  return { login: actor + '@mobile-lab.test', installation: { platform: 'web', id }, password }
}

export async function start(actor) {
  return json(await call('POST', '/auth/sessions', { body: credentials(actor) }), 201)
}

export function as(session) {
  return { token: session.accessToken }
}

export function revoke(session) {
  return call('DELETE', '/auth/sessions/current', as(session))
}
