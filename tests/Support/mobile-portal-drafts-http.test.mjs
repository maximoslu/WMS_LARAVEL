import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { test } from 'node:test'
import { as, call, json, revoke, start } from './mobile-lab-http-client.mjs'

const draft = '/portal/order-drafts'
const receipt = (key) => '/portal/order-draft-operations/' + key

test('borrador de laboratorio simultáneo, recuperación y aislamiento por solicitante', async () => {
  const cohort = process.env.WMS_MOBILE_DRAFT_FIXTURE_COHORT ?? ''
  assert.match(cohort, /^PD[A-Z0-9]{4,10}$/, 'Indica una cohorte nueva reservada para este ensayo.')
  const environment = json(await call('GET', '/environment'), 200)
  assert.equal(environment.environment, 'laboratory')
  const aurora = await start('aurora')
  let brisa
  let resumed
  try {
    brisa = await start('brisa')
    const first = randomUUID()
    const request = { ...as(aurora), idempotencyKey: first, body: { notes: 'MOB-DRAFT-' + cohort + '-RACE' } }
    const responses = await Promise.all([call('POST', draft, request), call('POST', draft, request)])
    const workers = new Set(responses.map((response) => response.headers['x-wms-mobile-lab-worker']))
    assert.deepEqual(workers, new Set(['a', 'b']))
    const [winner, replay] = responses.map((response) => json(response, 201))
    assert.equal(winner.key, first)
    assert.deepEqual(replay, winner)
    assert.equal(json(await call('POST', draft, { ...request, body: { notes: 'OTRA REFERENCIA' } }), 409).code,
      'idempotency_conflict')
    assert.equal(json(await call('GET', receipt(first), as(brisa)), 404).code, 'not_found')

    const second = randomUUID()
    await assert.rejects(call('POST', draft, {
      ...as(aurora), idempotencyKey: second, dropResponse: true, body: { notes: 'MOB-DRAFT-' + cohort + '-LOST' },
    }), { code: 'LAB_RESPONSE_LOST' })
    resumed = await start('aurora')
    const reconstructed = json(await call('GET', receipt(second), as(resumed)), 200)
    assert.equal(reconstructed.key, second)
    assert.equal(reconstructed.operation, 'portal.order-draft.create')
    assert.equal(reconstructed.state, 'completed')
    assert.notEqual(reconstructed.subjectId, winner.subjectId)
  } finally {
    await Promise.all([aurora, brisa, resumed].filter(Boolean).map(revoke))
  }
})
