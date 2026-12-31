import assert from 'node:assert/strict'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const mode = process.argv[2]
assert.ok(mode === 'grouped' || mode === 'stable', 'Selecciona la variante del recinto.')
const support = pathToFileURL(resolve('tests/Support/mobile-lab-http-client.mjs'))
const { as, call, json, revoke, start } = await import(support.href)

const sessions = []
try {
  const operator = await start('almacen')
  sessions.push(operator)
  const owner = await start('aurora')
  sessions.push(owner)
  const identities = await Promise.all([0, 1].map(() => call('GET', '/me', as(operator))))
  assert.deepEqual([...new Set(identities.map((result) => result.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
  const operatorCapabilities = identities.map((result) => json(result, 200).capabilities)
  const ownerCapabilities = json(await call('GET', '/me', as(owner)), 200).capabilities
  const draft = ownerCapabilities.find((entry) => entry.key === 'portal.order-drafts')
  const entries = (capabilities, key) => capabilities.find((entry) => entry.key === key)

  if (mode === 'grouped') {
    for (const capabilities of operatorCapabilities) {
      assert.ok(entries(capabilities, 'stock.relocate'))
      assert.ok(entries(capabilities, 'notifications.inbound'))
      assert.ok(entries(capabilities, 'putaway.read')?.scopes.length > 0)
    }
    assert.equal(draft?.clientIds?.length, 1)
    assert.equal(entries(ownerCapabilities, 'notifications.inbound'), undefined)
    const { clientId, warehouseId } = entries(operatorCapabilities[0], 'putaway.read').scopes[0]
    const pair = new URLSearchParams({ clientId, warehouseId }).toString()
    for (const path of ['/stock/relocations/history', '/tasks/putaway?' + pair, '/notifications']) {
      assert.ok(Array.isArray(json(await call('GET', path, as(operator)), 200).items))
    }
    assert.ok(Array.isArray(json(await call('GET', '/portal/order-draft-options?query=MOB', as(owner)), 200).items))
    console.log('Perfil agrupado HTTPS: reubicación con historial, ubicación por pareja, portal y bandeja activos.')
  } else {
    for (const capabilities of operatorCapabilities) {
      for (const key of ['stock.relocate', 'notifications.inbound', 'putaway.read', 'packing.read']) assert.equal(entries(capabilities, key), undefined)
    }
    assert.equal(draft, undefined)
    for (const path of ['/stock/relocations/history', '/tasks/putaway', '/notifications', '/tasks/packing']) {
      assert.equal(json(await call('GET', path, as(operator)), 404).code, 'not_found')
    }
    assert.equal(json(await call('GET', '/portal/order-draft-options', as(owner)), 404).code, 'not_found')
    console.log('Perfil estable HTTPS: reubicación, ubicación, portal, bandeja y packing cerrados.')
  }
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
