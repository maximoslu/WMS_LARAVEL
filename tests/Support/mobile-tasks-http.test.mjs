// Prueba TLS sobre Laravel/MySQL exclusivamente con tareas sintéticas del recinto.
import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { test } from 'node:test'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const raceTask = process.env.WMS_MOBILE_TASK_RACE_ID
const lossTask = process.env.WMS_MOBILE_TASK_LOSS_ID
for (const id of [raceTask, lossTask]) {
  if (typeof id !== 'string' || !/^[1-9]\d{0,14}$/.test(id)) throw new Error('Id de tarea sintética no suministrado.')
}
if (raceTask === lossTask) throw new Error('Proporciona tareas sintéticas independientes.')

function route(task, suffix = '') {
  return '/tasks/' + task + suffix
}

function claim(task, session, key, version, dropResponse = false) {
  return call('POST', route(task, '/assignment'), {
    ...as(session), body: { version }, idempotencyKey: key, dropResponse,
  })
}

test('dos trabajadores PHP y operarios del mismo ámbito compiten por una única asignación', async () => {
  const people = await Promise.all(['almacen', 'almacen2'].map(async actor => ({
    actor,
    session: await start(actor),
    key: randomUUID(),
  })))
  try {
    const queue = json(await call('GET', '/tasks?available=1', as(people[0].session)), 200)
    const preflight = await call('OPTIONS', route(raceTask, '/assignment'), { origin: 'capacitor://localhost' })
    status(preflight, 204)
    assert.match(preflight.headers['access-control-allow-headers'] ?? '', /Idempotency-Key/i)
    const expected = queue.items.find(row => row.id === raceTask)
    assert.ok(expected, 'La tarea del recinto debe aparecer disponible en Aurora.')
    const attempts = await Promise.all(people.map(person => claim(raceTask, person.session, person.key, expected.version)))
    assert.equal(new Set(attempts.map(result => result.headers['x-wms-mobile-lab-worker'])).size, 2)
    assert.deepEqual(attempts.map(result => result.status).sort(), [200, 409])

    const winnerIndex = attempts.findIndex(result => result.status === 200)
    const winner = people[winnerIndex]
    const loser = people[1 - winnerIndex]
    const acquisition = json(attempts[winnerIndex], 200)

    assert.equal(acquisition.version, expected.version + 1)
    assert.equal(acquisition.key, winner.key)
    assert.equal(acquisition.assignment.status, 'current')
    const recovered = json(await call('GET', route(raceTask, '/operations/' + winner.key), as(winner.session)), 200)
    assert.deepEqual(recovered, acquisition)
    status(await call('GET', route(raceTask, '/operations/' + winner.key), as(loser.session)), 404)
    assert.deepEqual(json(await claim(raceTask, winner.session, winner.key, expected.version), 200), acquisition)
    status(await claim(raceTask, winner.session, winner.key, expected.version + 1), 409)
    status(await call('POST', route(raceTask, '/assignment'), {
      ...as(winner.session), body: { version: expected.version, unexpected: true }, idempotencyKey: winner.key,
    }), 422)
  } finally {
    await Promise.all(people.map(person => revoke(person.session)))
  }
})

test('recupera un recibo perdido tras confirmar, conserva la familia tras renovar y aísla un nuevo acceso', async () => {
  let session = await start('almacen')
  let another
  const key = randomUUID()
  try {
    const queue = json(await call('GET', '/tasks?available=1', as(session)), 200)
    const task = queue.items.find(row => row.id === lossTask)
    assert.ok(task)
    await assert.rejects(claim(lossTask, session, key, task.version, true), { code: 'LAB_RESPONSE_LOST' })

    const recovered = json(await call('GET', route(lossTask, '/operations/' + key), as(session)), 200)
    const view = json(await call('GET', route(lossTask), as(session)), 200)
    assert.equal(recovered.version, task.version + 1)
    assert.equal(view.version, recovered.version)
    assert.equal(view.assignment.id, key)

    const old = session
    session = json(await call('POST', '/auth/sessions/refresh', {
      body: { refreshToken: session.refreshToken, installationId: session.installationId },
    }), 200)
    status(await call('GET', route(lossTask, '/operations/' + key), as(old)), 401)
    const renewed = json(await call('POST', route(lossTask, '/assignment/renew'), {
      ...as(session), body: { assignmentId: key },
    }), 200)
    assert.equal(renewed.status, 'current')
    assert.equal(renewed.id, key)
    assert.equal(json(await call('GET', route(lossTask, '/operations/' + key), as(session)), 200).recordedAt, recovered.recordedAt)

    another = await start('almacen')
    status(await call('GET', route(lossTask, '/operations/' + key), as(another)), 404)
    status(await call('POST', route(lossTask, '/assignment/renew'), {
      ...as(another), body: { assignmentId: key },
    }), 409)
    assert.equal(json(await call('GET', route(lossTask), as(session)), 200).version, task.version + 1)
  } finally {
    await revoke(session)
    if (another) await revoke(another)
  }
})
