import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { test } from 'node:test'
import { as, call, json, revoke, start, status } from './mobile-lab-http-client.mjs'

const pending = (session) => call('GET', '/receipts/pending', as(session)).then((response) => json(response, 200).items)
const pathTo = (receipt) => '/receipts/' + receipt.id + '/confirmation'
const operation = (key) => '/operations/' + key
const attempt = (session, receipt, key, custom = {}) =>
  call('POST', pathTo(receipt), { ...as(session), body: {}, idempotencyKey: key, ...custom })

function item(records, title) {
  const match = records.find((record) => record.title === title)
  assert.ok(match, 'Debe existir el borrador sintético ' + title)
  return match
}

const cohort = process.env.WMS_MOBILE_RECEIPT_COHORT
if (cohort !== undefined && !/^[A-Z0-9]{6,12}$/.test(cohort)) throw new Error('Cohorte no válida.')
const title = (client, n) => 'MOB-' + client + (cohort ? '-' + cohort : '') + '-ENT-0' + n

test('confirmación real por dos workers, permiso vigente y recuperación de recibos en MySQL', async () => {
  const a = await start('almacen')
  const b = await start('almacen2')
  const admin = await start('administracion')
  try {
    const queue = await pending(a)
    const first = item(queue, title('AURORA', 2))
    const second = item(queue, title('AURORA', 3))
    const third = item(queue, title('AURORA', 4))
    const foreign = item(await pending(admin), title('BRISA', 2))
    assert.equal(queue.some((record) => record.title.startsWith('MOB-BRISA')), false)
    const foreignDenied = await attempt(a, foreign, randomUUID())
    assert.equal(json(foreignDenied, 404).code, 'not_found')

    const firstKey = randomUUID()
    const invalid = await attempt(a, first, firstKey, { invalidJson: true })
    assert.equal(json(invalid, 422).code, 'validation_failed')
    const duplicate = await Promise.all([attempt(a, first, firstKey), attempt(a, first, firstKey)])
    assert.deepEqual([...new Set(duplicate.map((response) => response.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
    const receipt = json(duplicate[0], 200)
    assert.deepEqual(json(duplicate[1], 200), receipt)
    assert.equal(receipt.subjectId, first.id)
    assert.equal(receipt.key, firstKey)
    assert.equal(receipt.state, 'completed')
    assert.deepEqual(json(await call('GET', operation(firstKey), as(a)), 200), receipt)
    status(await call('GET', operation(firstKey), as(b)), 404)
    const keyConflict = await attempt(a, second, firstKey)
    assert.equal(json(keyConflict, 409).code, 'idempotency_conflict')

    const raceKeys = [randomUUID(), randomUUID()]
    const race = await Promise.all([
      attempt(a, second, raceKeys[0]),
      attempt(b, second, raceKeys[1]),
    ])
    assert.deepEqual([...new Set(race.map((response) => response.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
    assert.deepEqual(race.map((response) => response.status).sort(), [200, 409])
    const winner = race[0].status === 200 ? 0 : 1
    assert.deepEqual(json(await call('GET', operation(raceKeys[winner]), as(winner === 0 ? a : b)), 200), json(race[winner], 200))
    status(await call('GET', operation(raceKeys[1 - winner]), as(winner === 0 ? b : a)), 404)

    const lostKey = randomUUID()
    await assert.rejects(attempt(a, third, lostKey, { dropResponse: true }), { code: 'LAB_RESPONSE_LOST' })
    const recovered = json(await call('GET', operation(lostKey), as(a)), 200)
    assert.equal(recovered.subjectId, third.id)
    assert.deepEqual(json(await attempt(a, third, lostKey), 200), recovered)

    const [historyA, historyB] = await Promise.all([a, b].map(async (session) =>
      json(await call('GET', '/receipts/confirmation-history?limit=20', as(session)), 200).items))
    const bySubject = (history, subjectId) => history.find((entry) => entry.subjectId === subjectId)
    assert.deepEqual(bySubject(historyA, first.id), {
      subjectId: first.id,
      reference: first.title,
      recordedAt: receipt.recordedAt,
      correlationId: receipt.correlationId,
      state: 'completed',
    })
    assert.equal(bySubject(historyA, third.id)?.correlationId, recovered.correlationId)
    assert.equal(bySubject(historyB, first.id), undefined)
    assert.equal(bySubject(historyB, third.id), undefined)
    assert.equal(Boolean(bySubject(historyA, second.id)), winner === 0)
    assert.equal(Boolean(bySubject(historyB, second.id)), winner === 1)
    assert.equal(bySubject(historyA, foreign.id), undefined)
    assert.equal(bySubject(historyB, foreign.id), undefined)
    status(await call('GET', '/receipts/confirmation-history'), 401)

    const after = await pending(a)
    assert.equal(after.some((entry) => [first.id, second.id, third.id].includes(entry.id)), false)
    const otherClient = await pending(admin)
    assert.equal(otherClient.some((entry) => entry.id === foreign.id), true)
  } finally {
    await Promise.all([revoke(a), revoke(b), revoke(admin)])
  }
})
