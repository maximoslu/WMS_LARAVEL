// Aceptación de lecturas en el recinto WMS-MOBILE por TLS con CA propia.
import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { request } from 'node:https'
import { resolve } from 'node:path'
import { test } from 'node:test'

const fixture = resolve('../LAB/WMS-MOBILE')
const ca = await readFile(resolve(fixture, 'tls/lab-ca.pem'))
const credential = (await readFile(resolve(fixture, 'private/fixture-password.txt'), 'utf8')).trim()
if (credential.length < 20) throw new Error('Credencial sintética de laboratorio ausente.')

function call(method, route, { token, data } = {}) {
  const payload = data === undefined ? undefined : JSON.stringify(data)
  return new Promise((ok, fail) => {
    const client = request({
      hostname: 'localhost', family: 4, port: 18191, ca, method, path: '/api/mobile/v1' + route,
      headers: {
        Accept: 'application/json',
        'X-Mobile-Revision': '1',
        ...(token ? { Authorization: 'Bearer ' + token } : {}),
        ...(payload ? { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(payload) } : {}),
      },
    }, result => {
      let body = ''
      result.setEncoding('utf8')
      result.on('data', chunk => {
        body += chunk
        if (body.length > 1024 * 1024) client.destroy(new Error('Respuesta excede el límite.'))
      })
      result.on('error', fail)
      result.on('end', () => ok({
        status: result.statusCode,
        headers: result.headers,
        json: body ? JSON.parse(body) : undefined,
      }))
    })
    client.setTimeout(8000, () => client.destroy(new Error('Tiempo agotado en el recinto.')))
    client.on('error', fail)
    client.end(payload)
  })
}

async function start(actor) {
  const login = await call('POST', '/auth/sessions', {
    data: { login: actor + '@mobile-lab.test', password: credential, installation: { platform: 'web', id: randomUUID() } },
  })
  assert.equal(login.status, 201)
  return { token: login.json.accessToken }
}

async function read(endpoint, actor, status = 200) {
  const result = await call('GET', endpoint, actor)
  assert.equal(result.status, status, endpoint + ' respondió con ' + (result.json?.code ?? 'estado inesperado'))
  assert.match(result.headers['cache-control'] ?? '', /no-store/i)
  assert.match(result.headers['x-correlation-id'] ?? '', /^[A-Za-z0-9_-]+$/)
  return result.json
}

test('Titulares ven únicamente sus existencias, referencias, albaranes y progreso', async () => {
  const aurora = await start('aurora')
  const brisa = await start('brisa')
  try {
    const a = await read('/stock?query=MOB-AURORA', aurora)
    const b = await read('/stock?query=MOB-BRISA', brisa)
    assert.ok(a.items.some(row => row.registeredUnits === 125 && row.availableUnits === 125))
    assert.ok(a.items.some(row => row.registeredUnits === 20 && row.availableUnits === 0))
    assert.ok(b.items.some(row => row.registeredUnits === 222))
    assert.deepEqual((await read('/stock?query=MOB-BRISA', aurora)).items, [])
    assert.deepEqual((await read('/stock?page=2', aurora)).items, [])
    assert.deepEqual((await read('/receipts?query=MOB-BRISA', aurora)).items, [])
    assert.equal((await read('/receipts?query=MOB-AURORA', aurora)).items[0].reference, 'MOB-AURORA-ENT-01')
    assert.ok((await read('/incidents', brisa)).items.some(row => row.hasIncident))
    assert.deepEqual((await read('/incidents', aurora)).items, [])
    const overview = await read('/portal/overview', aurora)
    assert.equal(typeof overview.incidentCount, 'number')
    const experience = await read('/portal/experience', aurora)
    assert.equal(typeof experience.academyTotal, 'number')
    const orders = (await read('/orders?query=MOB-AURORA-PED-02', aurora)).items
    assert.equal(orders.length, 1)
    assert.ok(orders[0].progress.requested_units > 0)
    assert.equal(orders[0].progress.served_units, 0)
    assert.deepEqual((await read('/orders?query=MOB-BRISA-PED-02', aurora)).items, [])
    assert.deepEqual((await read('/orders?query=MOB-AURORA-PED-01', aurora)).items, [])
    assert.equal((await read('/orders?query=' + encodeURIComponent(orders[0].reference), aurora)).items[0].id, orders[0].id)
    await read('/shipments', aurora)
    await read('/executive', aurora, 403)
  } finally {
    await call('DELETE', '/auth/sessions/current', aurora)
    await call('DELETE', '/auth/sessions/current', brisa)
  }
})

test('Dirección consulta indicadores y el almacén usa la pareja cliente/nave vigente', async () => {
  const root = await start('direccion')
  const operator = await start('almacen')
  const office = await start('administracion')
  try {
    const executive = await read('/executive?month=2026-12', root)
    assert.equal(executive.from, '2026-12-01')
    assert.ok(executive.limitations.length > 0)
    assert.equal(typeof executive.receipts, 'number')
    await read('/stock?query=MOB-AURORA', root)
    const scopes = await read('/me', operator)
    const stockPermission = scopes.capabilities.find(value => value.key === 'stock.read')
    assert.ok(stockPermission)
    const current = await read('/stock', operator)
    assert.ok(stockPermission.clientIds.includes(current.scope.clientId))
    assert.ok(stockPermission.warehouseIds.includes(current.scope.warehouseId))
    await read('/stock?clientId=999999&warehouseId=999999', operator, 403)
    await read('/alerts', operator)
    assert.deepEqual((await read('/receipts?query=MOB-BRISA', operator)).items, [])
    assert.ok((await read('/receipts?query=MOB-AURORA', operator)).items.length > 0)
    await read('/executive', operator, 403)
    const report = await read('/executive?month=2026-12', office)
    assert.ok(report.scope.clientId !== null && report.scope.warehouseId !== null)
    await read('/executive?clientId=999999&warehouseId=999999', office, 403)
  } finally {
    await call('DELETE', '/auth/sessions/current', root)
    await call('DELETE', '/auth/sessions/current', operator)
    await call('DELETE', '/auth/sessions/current', office)
  }
})
