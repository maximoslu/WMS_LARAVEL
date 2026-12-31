import assert from 'node:assert/strict'
import { resolve } from 'node:path'
import { pathToFileURL } from 'node:url'

const names = [
  'BOOKING_ID', 'BOOKING_REFERENCE', 'BOOKING_OTHER_ID', 'BOOKING_OTHER_REFERENCE', 'BOOKING_DATE',
  'BLIND_COUNT_ID', 'BLIND_COUNT_OTHER_ID', 'BLIND_COUNT_LINE_ID', 'BLIND_COUNT_SKU',
  'BLIND_COUNT_LOCATION', 'BLIND_COUNT_WAREHOUSE', 'BLIND_COUNT_LOT',
]
const fixture = Object.fromEntries(names.map(name => [name, process.env['MAXIMO_LAB_' + name]]))
assert.ok(Object.values(fixture).every(Boolean), 'Falta el manifiesto sintético de Agenda e inventario.')
for (const name of names.filter(name => name.endsWith('_ID'))) assert.match(fixture[name], /^[1-9][0-9]{0,17}$/)
assert.match(fixture.BOOKING_DATE, /^\d{4}-\d{2}-\d{2}$/)

const support = pathToFileURL(resolve('tests/Support/mobile-lab-http-client.mjs'))
const { as, call, json, revoke, start } = await import(support.href)
const sessions = []
async function account(actor) {
  const session = await start(actor)
  sessions.push(session)
  return as(session)
}
const query = reference => '/bookings?' + new URLSearchParams({ query: reference })

try {
  const owner = await account('aurora')
  const delegate = await account('delegada')
  const first = await account('almacen')
  const other = await account('almacen2')
  const identities = await Promise.all([0, 1].map(() => call('GET', '/me', first)))
  assert.deepEqual([...new Set(identities.map(result => result.headers['x-wms-mobile-lab-worker']))].sort(), ['a', 'b'])
  for (const result of identities) assert.ok(json(result, 200).capabilities.some(entry => entry.key === 'blind-counts.read'))
  assert.ok(json(await call('GET', '/me', owner), 200).capabilities.some(entry => entry.key === 'bookings.read'))

  const owned = json(await call('GET', query(fixture.BOOKING_REFERENCE), owner), 200).items
  assert.equal(owned.length, 1)
  assert.equal(owned[0].id, fixture.BOOKING_ID)
  const booking = json(await call('GET', '/bookings/' + fixture.BOOKING_ID, owner), 200)
  assert.equal(booking.reference, fixture.BOOKING_REFERENCE)
  assert.equal(booking.scheduledDate, fixture.BOOKING_DATE)
  assert.equal(booking.loadingDock, 'Muelle de ensayo A')
  assert.deepEqual(json(await call('GET', query(fixture.BOOKING_OTHER_REFERENCE), owner), 200).items, [])
  assert.equal(json(await call('GET', '/bookings/' + fixture.BOOKING_OTHER_ID, owner), 404).code, 'not_found')
  assert.equal(json(await call('GET', '/bookings', delegate), 403).code, 'forbidden')

  const counts = '/inventory/blind-counts'
  const queue = json(await call('GET', counts, first), 200).items
  assert.ok(queue.some(item => item.id === fixture.BLIND_COUNT_ID))
  assert.ok(!queue.some(item => item.id === fixture.BLIND_COUNT_OTHER_ID))
  const detail = json(await call('GET', counts + '/' + fixture.BLIND_COUNT_ID, first), 200)
  assert.equal(detail.count.pendingLines, 1)
  assert.equal(detail.count.warehouseName, fixture.BLIND_COUNT_WAREHOUSE)
  assert.deepEqual(detail.items, [{
    id: fixture.BLIND_COUNT_LINE_ID, location: fixture.BLIND_COUNT_LOCATION, sku: fixture.BLIND_COUNT_SKU,
    lot: fixture.BLIND_COUNT_LOT, logisticUnit: null, round: 1, requiresSerials: false,
  }])
  assert.equal(json(await call('GET', counts + '/' + fixture.BLIND_COUNT_OTHER_ID, first), 404).code, 'not_found')
  assert.equal(json(await call('GET', counts + '/' + fixture.BLIND_COUNT_ID, other), 404).code, 'not_found')
  assert.equal(json(await call('GET', counts + '/' + fixture.BLIND_COUNT_OTHER_ID, other), 200).count.pendingLines, 1)
  console.log('Agenda e inventario ciego HTTPS: ámbito titular, delegado y asignaciones cruzadas comprobados.')

  if (process.env.MAXIMO_LAB_DISPATCH_LOADING_E2E === '1') {
    const {
      MAXIMO_LAB_DISPATCH_LOADING_ID: id, MAXIMO_LAB_DISPATCH_LOADING_OTHER_ID: otherId,
      MAXIMO_LAB_DISPATCH_LOADING_CLIENT_ID: clientId, MAXIMO_LAB_DISPATCH_LOADING_WAREHOUSE_ID: warehouseId,
      MAXIMO_LAB_DISPATCH_LOADING_OTHER_WAREHOUSE_ID: otherWarehouseId,
      MAXIMO_LAB_DISPATCH_LOADING_VEHICLE: vehicle, MAXIMO_LAB_DISPATCH_LOADING_OTHER_VEHICLE: otherVehicle,
      MAXIMO_LAB_DISPATCH_LOADING_REFERENCE: reference, MAXIMO_LAB_DISPATCH_LOADING_PENDING_CODE: pendingCode,
      MAXIMO_LAB_DISPATCH_LOADING_VERIFIED_CODE: verifiedCode, MAXIMO_LAB_DISPATCH_LOADING_OTHER_CODE: otherCode,
    } = process.env
    for (const entry of [id, otherId, clientId, warehouseId, otherWarehouseId]) assert.match(entry, /^[1-9][0-9]{0,17}$/)
    for (const code of [pendingCode, verifiedCode, otherCode]) assert.match(code, /^[A-Z0-9-]{1,120}$/)
    assert.ok(reference && vehicle && otherVehicle && id !== otherId && warehouseId !== otherWarehouseId)
    const capability = json(identities[0], 200).capabilities.find(entry => entry.key === 'dispatch-loading.read')
    assert.ok(capability?.scopes.some(scope => scope.clientId === clientId && scope.warehouseId === warehouseId))
    assert.ok(!capability.scopes.some(scope => scope.clientId === clientId && scope.warehouseId === otherWarehouseId))
    const endpoint = '/tasks/dispatch-loading'
    const list = (site) => endpoint + '?' + new URLSearchParams({ clientId, warehouseId: site })
    const own = json(await call('GET', list(warehouseId), first), 200)
    assert.equal(own.items.length, 1)
    assert.deepEqual([own.items[0].id, own.items[0].vehiclePlate, own.items[0].status], [id, vehicle, 'loading'])
    assert.deepEqual([own.items[0].units, own.items[0].verifiedUnits], [2, 1])
    assert.equal(json(await call('GET', list(otherWarehouseId), first), 404).code, 'not_found')
    assert.equal(json(await call('GET', list(warehouseId), owner), 403).code, 'forbidden')
    assert.equal(json(await call('GET', list(otherWarehouseId), other), 200).items[0].vehiclePlate, otherVehicle)
    const manifest = endpoint + '/' + id
    const view = json(await call('GET', manifest + '?limit=1&page=2', first), 200)
    assert.equal(view.shipments[0].reference, reference)
    assert.equal(view.nextPage, null)
    assert.equal(json(await call('GET', endpoint + '/' + otherId, first), 404).code, 'not_found')
    const lookup = (code) => call('POST', manifest + '/lookup', { ...first, body: { code } })
    const pending = json(await lookup(pendingCode), 200)
    assert.deepEqual([pending.code, pending.kind, pending.quantityUnits, pending.verified], [pendingCode, 'bulto', 5, false])
    const verified = json(await lookup(verifiedCode), 200)
    assert.deepEqual([verified.code, verified.kind, verified.quantityUnits, verified.verified], [verifiedCode, 'matricula', 10, true])
    assert.equal(json(await lookup(otherCode), 404).code, 'not_found')
    console.log('Carga HTTPS: alcance, dos salidas y cotejo de lectura existente comprobados.')
  }

  if (process.env.MAXIMO_LAB_INVENTORY_MOVEMENTS_E2E === '1') {
    const {
      MAXIMO_LAB_INVENTORY_MOVEMENTS_CLIENT_ID: clientId, MAXIMO_LAB_INVENTORY_MOVEMENTS_WAREHOUSE_ID: warehouseId,
      MAXIMO_LAB_INVENTORY_MOVEMENTS_OTHER_WAREHOUSE_ID: otherWarehouseId, MAXIMO_LAB_INVENTORY_MOVEMENTS_DATE: date,
      MAXIMO_LAB_INVENTORY_MOVEMENTS_MOVEMENT_ID: id, MAXIMO_LAB_INVENTORY_MOVEMENTS_OTHER_MOVEMENT_ID: otherId,
      MAXIMO_LAB_INVENTORY_MOVEMENTS_TYPE: type, MAXIMO_LAB_INVENTORY_MOVEMENTS_CONFIDENCE: confidence,
      MAXIMO_LAB_INVENTORY_MOVEMENTS_DELTA: delta, MAXIMO_LAB_INVENTORY_MOVEMENTS_OTHER_DELTA: otherDelta,
    } = process.env
    for (const value of [clientId, warehouseId, otherWarehouseId, delta, otherDelta]) assert.match(value, /^[1-9][0-9]{0,17}$/)
    for (const value of [id, otherId]) assert.match(value, /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/)
    assert.match(date, /^\d{4}-\d{2}-\d{2}$/)
    assert.equal(type, 'receipt')
    assert.equal(confidence, 'exact')
    assert.notEqual(warehouseId, otherWarehouseId)
    assert.notEqual(id, otherId)
    const administrator = await account('administracion')
    const director = await account('direccion')
    const scopes = json(await call('GET', '/me', administrator), 200).capabilities
      .find(entry => entry.key === 'inventory-movements.read')?.scopes ?? []
    assert.ok(scopes.some(scope => scope.clientId === clientId && scope.warehouseId === warehouseId))
    assert.ok(!scopes.some(scope => scope.clientId === clientId && scope.warehouseId === otherWarehouseId))
    assert.ok(!json(identities[0], 200).capabilities.some(entry => entry.key === 'inventory-movements.read'))
    const list = (site, filters = {}) => '/inventory/movements?' + new URLSearchParams({ clientId, warehouseId: site, from: date, to: date, type, limit: 1, ...filters })
    const primary = json(await call('GET', list(warehouseId), administrator), 200)
    assert.equal(primary.nextPage, null)
    assert.equal(primary.items.length, 1)
    const item = primary.items[0]
    assert.deepEqual(Object.keys(item).sort(), ['confidence', 'effectiveAt', 'fromWarehouseId', 'id', 'itemId', 'toWarehouseId', 'type', 'unitsDelta'])
    assert.deepEqual([item.id, item.type, item.confidence, item.unitsDelta], [id, type, confidence, delta])
    assert.deepEqual([item.effectiveAt.slice(0, 10), item.fromWarehouseId, item.toWarehouseId], [date, null, warehouseId])
    assert.deepEqual(json(await call('GET', list(warehouseId, { type: 'dispatch' }), administrator), 200).items, [])
    const nextDay = new Date(Date.parse(date + 'T00:00:00Z') + 86_400_000).toISOString().slice(0, 10)
    assert.deepEqual(json(await call('GET', list(warehouseId, { from: nextDay, to: nextDay }), administrator), 200).items, [])
    assert.equal(json(await call('GET', list(otherWarehouseId), administrator), 404).code, 'not_found')
    assert.equal(json(await call('GET', list(warehouseId), first), 403).code, 'forbidden')
    const otherResult = json(await call('GET', list(otherWarehouseId), director), 200).items
    assert.equal(otherResult.length, 1)
    assert.deepEqual([otherResult[0].id, otherResult[0].unitsDelta, otherResult[0].confidence], [otherId, otherDelta, confidence])
    console.log('Histórico HTTPS: dos asientos exactos, filtros y aislamiento de Administración y Almacén comprobados.')
  }

  if (process.env.MAXIMO_LAB_PACKING_ID) {
    const { MAXIMO_LAB_PACKING_ID: id, MAXIMO_LAB_PACKING_OTHER_ID: otherId,
      MAXIMO_LAB_PACKING_REFERENCE: reference, MAXIMO_LAB_PACKING_OTHER_REFERENCE: otherReference,
      MAXIMO_LAB_PACKING_PARCELS: parcels, MAXIMO_LAB_PACKING_REMAINING_UNITS: remaining } = process.env
    for (const entry of [id, otherId, parcels]) assert.match(entry, /^[1-9][0-9]{0,17}$/)
    assert.match(remaining, /^(0|[1-9][0-9]{0,17})$/)
    assert.ok(reference && otherReference && reference !== otherReference && id !== otherId)
    for (const result of identities) assert.ok(json(result, 200).capabilities.some(entry => entry.key === 'packing.read'))

    const endpoint = '/tasks/packing'
    const queue = json(await call('GET', endpoint, first), 200).items
    assert.ok(queue.some(row => row.id === id && row.reference === reference && row.parcels === Number(parcels)))
    assert.ok(!queue.some(row => row.id === otherId || row.reference === otherReference))
    const detail = json(await call('GET', endpoint + '/' + id, first), 200)
    assert.equal(detail.status, 'pending')
    assert.equal(detail.parcels, Number(parcels))
    assert.equal(detail.remainingUnits, Number(remaining))
    assert.equal(json(await call('GET', endpoint + '/' + otherId, first), 404).code, 'not_found')
    assert.equal(json(await call('GET', endpoint + '/' + id, other), 404).code, 'not_found')
    assert.equal(json(await call('GET', endpoint + '/' + otherId, other), 200).reference, otherReference)
    assert.equal(json(await call('GET', endpoint, owner), 403).code, 'forbidden')
    console.log('Packing HTTPS: bulto y unidades pendientes comprobados; ámbitos cruzados ocultos.')

    const creation = json(identities[0], 200).capabilities.find(entry => entry.key === 'packing.parcel.create')
    const contextPath = endpoint + '/' + id + '/parcel-context'
    if (process.env.MAXIMO_LAB_PACKING_PARCEL_E2E === '1') {
      const { MAXIMO_LAB_PACKING_CLIENT_ID: clientId, MAXIMO_LAB_PACKING_WAREHOUSE_ID: warehouseId,
        MAXIMO_LAB_PACKING_PARCEL_SKU: sku } = process.env
      assert.ok(creation?.scopes.some(scope => scope.clientId === clientId && scope.warehouseId === warehouseId))
      const context = json(await call('GET', contextPath, first), 200)
      assert.deepEqual([context.jobId, context.clientId, context.warehouseId, context.orderReference], [id, clientId, warehouseId, reference])
      assert.equal(context.lines.length, 1)
      assert.equal(context.lines[0].sku, sku)
      assert.equal(context.lines[0].remainingUnits, Number(remaining))
      assert.equal(json(await call('GET', contextPath, other), 404).code, 'not_found')
      assert.equal(json(await call('GET', contextPath, owner), 403).code, 'forbidden')
      console.log('Alta de bulto HTTPS: contexto y alcance comprobados antes del consumidor.')
    } else {
      assert.equal(creation, undefined)
      assert.equal(json(await call('GET', contextPath, first), 404).code, 'not_found')
    }

    const confirmation = json(identities[0], 200).capabilities.find(entry => entry.key === 'packing.confirm')
    const confirmationPath = endpoint + '/' + id + '/confirmation-context'
    if (process.env.MAXIMO_LAB_PACKING_CONFIRM_E2E === '1') {
      const { MAXIMO_LAB_PACKING_CLIENT_ID: clientId, MAXIMO_LAB_PACKING_WAREHOUSE_ID: warehouseId } = process.env
      assert.ok(confirmation?.scopes.some(scope => scope.clientId === clientId && scope.warehouseId === warehouseId))
      const context = json(await call('GET', confirmationPath, first), 200)
      assert.deepEqual([context.jobId, context.clientId, context.warehouseId, context.orderReference], [id, clientId, warehouseId, reference])
      assert.equal(context.state, 'pending')
      assert.equal(context.parcels, 2)
      assert.equal(context.remainingUnits, 0)
      assert.match(context.precondition, /^[0-9a-f]{64}$/)
      assert.equal(json(await call('GET', confirmationPath, other), 404).code, 'not_found')
      assert.equal(json(await call('GET', confirmationPath, owner), 403).code, 'forbidden')
      console.log('Confirmación de Packing HTTPS: dos bultos, saldo cero y precondición comprobados antes del consumidor.')
    } else {
      assert.equal(confirmation, undefined)
      assert.equal(json(await call('GET', confirmationPath, first), 404).code, 'not_found')
    }
  }

  if (process.env.MAXIMO_LAB_PICKING_ID) {
    const { MAXIMO_LAB_PICKING_ID: id, MAXIMO_LAB_PICKING_CLIENT_ID: clientId, MAXIMO_LAB_PICKING_WAREHOUSE_ID: warehouseId,
      MAXIMO_LAB_PICKING_LOCATION: location, MAXIMO_LAB_PICKING_ORDER_REFERENCE: reference, MAXIMO_LAB_PICKING_UNITS: units } = process.env
    for (const entry of [id, clientId, warehouseId, units]) assert.match(entry, /^[1-9][0-9]{0,17}$/)
    const endpoint = '/tasks/picking?' + new URLSearchParams({ clientId, warehouseId, limit: 1 })
    const authorized = json(await call('GET', endpoint, first), 200)
    assert.equal(authorized.items[0].id, id)
    assert.equal(authorized.items[0].orderReference, reference)
    assert.equal(authorized.items[0].nextLocation, location)
    assert.equal(authorized.workload.remainingUnits, Number(units))
    assert.deepEqual(json(await call('GET', endpoint, other), 200), {
      items: [], page: 1, nextPage: null, workload: { tasks: 0, remainingUnits: 0, atRisk: 0 },
    })
    assert.equal(json(await call('GET', endpoint, owner), 403).code, 'forbidden')
    if (process.env.MAXIMO_LAB_PICKING_DETAIL_E2E === '1') {
      const detailPath = '/tasks/picking/' + id
      const detail = json(await call('GET', detailPath, first), 200)
      assert.equal(detail.orderReference, reference)
      assert.equal(detail.clientId, clientId)
      assert.equal(detail.warehouseId, warehouseId)
      assert.deepEqual(detail.progress, { totalSteps: 1, confirmedSteps: 0, plannedUnits: Number(units), pickedUnits: 0 })
      assert.equal(detail.steps[0].id, detail.nextStepId)
      assert.equal(detail.steps[0].sku, process.env.MAXIMO_LAB_PICKING_SKU)
      assert.equal(detail.steps[0].location.code, location)
      assert.equal(detail.steps[0].reservation.status, 'active')
      assert.equal(json(await call('GET', detailPath, other), 404).code, 'not_found')
    }
    console.log('Picking HTTPS: preparación, ubicación, carga y asignación del operario comprobadas.')
  }
} finally {
  await Promise.allSettled(sessions.map(revoke))
}
