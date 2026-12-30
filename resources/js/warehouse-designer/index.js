import '../../css/warehouse-designer.css';
import { WarehouseScene, stateColors } from '../warehouse-visual/scene.js';
import { applyScale, arrange, COMPACT, elementNumber, floorStorage, generateAisles, m, makeObject, MAXIMO, metric, mm, normalizePrefix, numberElements, prefixExamples, previewGeometry, rect, uid, warehousePrefix } from './layout.js';
import { matchLocationPairs, putOverride, removePlanObjects } from './catalog.js';
import { palletColor, palletFacts } from './capacity.js';
import { aisleFields, assignValues, editorDialog, modelFields, options } from './dialogs.js';
import { PlanCanvas } from './plan.js';
import { bindLocationReset } from './reset-locations.js';

const root = document.querySelector('[data-designer]');
if (root) mount(root);

function mount(root) {
    const byId = (id) => root.querySelector('#wd-' + id);
    const room = byId('room');
    const prefixInput = byId('prefix');
    const element = byId('element');
    const bgForm = byId('background-form');
    const dialog = byId('dialog');
    const openDialog = editorDialog(dialog);
    const selection = new Set();
    const groups = new Map([...root.querySelectorAll('[data-object]')].map((e) => [e.dataset.object, e.textContent.trim()]));
    const state = {
        document: null, baseline: null, geometry: null, version: 0, latest: 0, history: [],
        published: 0, published_targets: [], prefixDraft: null, occupancy: {}, locations: [], catalog: new Map(), objects: new Map(), stockRequest: 0, detailRequest: 0,
        past: [], future: [], mode: '2d', slot: null, inspector: 'room', calibrate: null, palletLayer: false, pallet_capacity: {},
    };
    const plan = new PlanCanvas(byId('plan'), byId('background'), {
        pick, move, commit, drop, hover,
        color: displayColor, visible: visibleSlot, label: (feature) => feature.key ? slotCode(feature) : feature.element_code,
    });
    const scene = new WarehouseScene(byId('scene'), (picked, point, event) => {
        if (!picked) return;
        const multiple = event && (event.shiftKey || event.ctrlKey || event.metaKey);
        if (!multiple) selection.clear();
        if (multiple && selection.has(picked.object)) selection.delete(picked.object);
        else selection.add(picked.object);
        state.slot = selection.has(picked.object) ? picked.key ?? null : null;
        state.inspector = 'selection';
        render();
        showStock();
    });
    scene.pickStructure = true;
    scene.paint = (f) => ({ color: displayColor(f), label: slotCode(f), dim: !visibleSlot(f) });
    scene.slotVisible = (f) => !f.level || !byId('filter-level').value || f.level === byId('filter-level').value;
    scene.detailLabels = (f) => f.key === state.slot || Boolean(byId('filter-level').value) || scene.camera.zoom >= 2;

    function copy() { return structuredClone(state.document); }
    function dirty() { return JSON.stringify(state.document) !== JSON.stringify(state.baseline); }
    function selected() { return state.document?.objects.find((item) => selection.has(item.id)); }
    function currentSlot() { return state.geometry?.features.find((entry) => entry.key === state.slot); }
    function slotCode(entry) { return entry.customCode || state.catalog.get(entry.location_id)?.code || entry.code; }
    function planPrefix() { return normalizePrefix(state.document.prefix) || warehousePrefix(root.dataset.code); }
    function elementSlot(object) { return state.geometry?.features.find((entry) => entry.key === object.id); }
    function recordedPalletCapacity(object) { return state.pallet_capacity?.[elementSlot(object)?.location_id]; }

    async function api(url, data, method = 'POST') {
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf };
        const config = { method: data === undefined ? 'GET' : method, headers };
        if (data instanceof FormData) config.body = data;
        else if (data !== undefined) {
            headers['Content-Type'] = 'application/json';
            config.body = JSON.stringify(data);
        }
        const res = await fetch(url, config);
        const body = await res.json().catch(() => ({}));
        if (!res.ok) {
            const message = Object.values(body.errors || {}).flat().find(Boolean) || body.message;
            throw new Error(message || 'El servidor no pudo completar la operación (' + res.status + ').');
        }
        return body;
    }

    function status(message, error = false) {
        byId('status').textContent = message;
        byId('status').dataset.error = String(error);
    }

    function tryAction(action) {
        return async (event) => {
            if (!state.document) return;
            try { await action(event); } catch (e) { status(e.message, true); }
        };
    }

    function on(id, action, event = 'click') { byId(id).addEventListener(event, tryAction(action)); }

    function remember(before) {
        state.past.push(before);
        if (state.past.length > 60) state.past.shift();
        state.future = [];
    }

    function change(action) {
        const before = copy();
        action(state.document);
        if (!planPrefix() && state.document.pattern !== MAXIMO) {
            const existing = new Set(before.objects.map((object) => object.id));
            for (const object of state.document.objects) {
                if (!existing.has(object.id)) delete object.code_style;
            }
        }
        numberElements(state.document.objects, state.document.pattern === MAXIMO);
        remember(before);
        render();
    }

    function buildGeometry() {
        state.geometry = previewGeometry(state.document, root.dataset.code);
        state.objects = new Map(state.document.objects.map((object) => [object.id, object]));
        plan.data = state.document;
        plan.selection = selection;
        plan.geometry = state.geometry;
        plan.structures = new Map(state.geometry.features.filter((feature) => !feature.key || feature.key === feature.object)
            .map((feature) => [feature.object, feature]));
        plan.slotsVisible = true;
        const keys = new Set(state.geometry.features.map((feature) => feature.key).filter(Boolean));
        state.linkIssues = state.document.links.filter((link) => !keys.has(link.key) || state.catalogLoaded && !state.catalog.has(link.location_id))
            .map((link) => ({ ...link, object: link.key.split(':')[0], missingSlot: !keys.has(link.key) }));
        const issues = new Set(state.linkIssues.map((link) => link.object));
        plan.issues = scene.issues = issues;
        scene.geometry = state.geometry;
        scene.selected = currentSlot()?.location_id || null;
        scene.selectedObjects = selection;
    }

    function render() {
        if (!state.document) return;
        buildGeometry();
        const doc = state.document;
        const chosen = selected();
        const active = state.inspector === 'selection';
        byId('size').textContent = doc.width && doc.depth
            ? metric(m(doc.width)) + ' × ' + metric(m(doc.depth)) + ' m · ' + metric(doc.width * doc.depth / 1000000) + ' m²'
            : 'Introduce las dimensiones medidas de la planta.';
        byId('badge').textContent = dirty() ? 'Cambios sin guardar'
            : 'Borrador ' + state.version + (state.published ? ' · Publicado v' + state.published : '');
        byId('save').disabled = !dirty() || state.version !== state.latest;
        byId('review').disabled = state.version !== state.latest;
        byId('undo').disabled = !state.past.length;
        byId('redo').disabled = !state.future.length;
        const publishedSelection = state.published_targets.filter(({ object }) => selection.has(object));
        byId('remove').disabled = !chosen || (publishedSelection.length > 0 && state.version !== state.latest);
        byId('remove').textContent = publishedSelection.length === 1 ? 'Eliminar ubicación'
            : publishedSelection.length > 1 ? 'Eliminar ubicaciones' : 'Eliminar del plano';
        byId('recover').hidden = state.version === state.latest;
        byId('room').hidden = active && Boolean(chosen);
        byId('element').hidden = !active || !chosen || selection.size !== 1;
        byId('elements-actions').hidden = !chosen || !active;
        byId('apply-element').hidden = selection.size !== 1;
        root.querySelectorAll('[data-align]').forEach((button) => { button.disabled = selection.size < 2; });
        root.querySelectorAll('[data-space]').forEach((button) => { button.disabled = selection.size < 3; });
        byId('edit-selection').setAttribute('aria-pressed', String(active && Boolean(chosen)));
        byId('edit-room').setAttribute('aria-pressed', String(!active || !chosen));
        byId('2d').setAttribute('aria-pressed', String(state.mode === '2d'));
        byId('3d').setAttribute('aria-pressed', String(state.mode === '3d'));
        byId('camera').hidden = state.mode !== '3d';
        byId('turn-plan').hidden = state.mode !== '2d';
        byId('plan').hidden = state.mode !== '2d';
        byId('scene').hidden = state.mode !== '3d';
        byId('pallet-layer').setAttribute('aria-pressed', String(state.palletLayer));
        byId('stock-legend').hidden = state.palletLayer;
        byId('pallet-legend').hidden = !state.palletLayer;
        const patterns = room.elements.namedItem('pattern');
        patterns.options[1]?.remove();
        if (doc.pattern !== MAXIMO) patterns.add(new Option('Nomenclatura del borrador anterior', doc.pattern));
        assignValues(room, { ...doc, prefix: state.prefixDraft ?? (doc.prefix ?? (doc.pattern === MAXIMO ? planPrefix() : '')),
            width: m(doc.width), depth: m(doc.depth), height: m(doc.height) });
        renderPrefixExamples();
        if (chosen) renderProperties(chosen);
        modelList();
        front(chosen);
        renderSlot();
        renderIssues();
        renderBackground();
        if (state.mode === '3d') scene.draw();
        else plan.draw();
    }

    function writeText(target, text) {
        if (target.textContent !== text) target.textContent = text;
    }

    function renderPrefixExamples() {
        const examples = prefixExamples(prefixInput.value);
        byId('review-prefix').disabled = !examples.length || state.version !== state.latest;
        writeText(room.elements.namedItem('pattern').options[0], examples.length ? 'MAXIMO · ' + examples[0] : 'MAXIMO');
        writeText(byId('prefix-examples'), examples.length ? examples.join(' · ') : 'Introduce un prefijo válido para ver ejemplos.');
    }

    function renderProperties(object) {
        const type = element.elements.namedItem('type');
        const slot = elementSlot(object);
        const override = state.document.overrides?.find((entry) => entry.key === object.id);
        const capacity = recordedPalletCapacity(object);
        const configured = Object.hasOwn(object, 'pallet_capacity') ? object.pallet_capacity : capacity?.max ?? null;
        type.disabled = !['aisle', 'floor-aisle', 'rack-aisle', 'traffic'].includes(object.type);
        byId('element-type').hidden = type.disabled;
        byId('element-type-caption').hidden = !type.disabled;
        writeText(byId('element-type-caption'), groups.get(object.type) ?? '');
        assignValues(element, { ...object, code: override?.code ?? object.code ?? '', x: m(object.x), y: m(object.y), z: m(object.z),
            width: m(object.width), depth: m(object.depth), height: m(object.height), pallet_capacity: configured > 0 ? configured : null });
        togglePropertyType(object.type);

        const code = slot ? slotCode(slot) : state.geometry.features.find((entry) => entry.object === object.id)?.element_code;
        const codeNote = byId('element-code');
        codeNote.hidden = !code;
        writeText(codeNote, code ? 'Código en el plano · ' + code : '');
        const applyCompact = byId('apply-compact-code');
        applyCompact.hidden = !slot?.compactCode || slot.compactCode === code;
        applyCompact.dataset.code = slot?.compactCode ?? '';
        const area = object.width * object.depth / 1000000;
        const volume = area * m(object.height);
        writeText(byId('element-area'), metric(area) + ' m²' + (volume > 0 ? ' · ' + metric(volume) + ' m³' : ''));
        const facts = palletFacts(capacity, configured, Boolean(slot?.location_id));
        for (const [field, value] of Object.entries(facts)) writeText(byId('capacity-' + field), value);
    }

    function togglePropertyType(type) {
        byId('element-height-label').textContent = floorStorage.has(type) ? 'Altura útil (m)' : 'Altura (m)';
        byId('element-height-help').hidden = !floorStorage.has(type);
        byId('element-capacity').hidden = element.elements.namedItem('pallet_capacity').disabled = type !== 'floor-aisle';
    }

    function placeHistory() {
        options(byId('history'), state.history.map((rev) => [rev.version,
            'Borrador ' + rev.version + ' · ' + new Date(rev.created_at).toLocaleString('es-ES')]), 'Último borrador');
        byId('history').value = state.version && state.version !== state.latest ? state.version : '';
    }

    async function load(version, rebase = null, prefixDraft = null) {
        const edits = rebase && dirty() ? {
            document: rebase(copy()),
            past: state.past.map((doc) => rebase(structuredClone(doc))),
            future: state.future.map((doc) => rebase(structuredClone(doc))),
        } : null;
        const data = await api(root.dataset.state + (version ? '?version=' + encodeURIComponent(version) : ''));
        Object.assign(state, { ...data, published: data.published_version, baseline: structuredClone(data.document), pallet_capacity: data.pallet_capacity ?? {},
            past: [], future: [], slot: null, calibrate: null, prefixDraft, ...edits });
        selection.clear();
        placeHistory();
        render();
        status(data.version ? 'Borrador recuperado.' : 'Configura la nave o continúa desde su plano publicado.');
        if (state.mode === '3d') scene.fit();
        else plan.fit();
    }

    async function save() {
        if (state.version !== state.latest) throw new Error('Recupera primero esta revisión como nuevo borrador.');
        if (!state.document.width || !state.document.depth || !state.document.height) throw new Error('Aplica primero las dimensiones de la nave.');
        if (!dirty() && state.version) return;
        const data = await api(root.dataset.save, { document: state.document, version: state.version });
        state.document = data.document;
        state.baseline = copy();
        state.version = state.latest = data.version;
        state.history.unshift({ version: data.version, created_at: new Date().toISOString() });
        placeHistory();
        render();
        status('Borrador ' + state.version + ' guardado. Las ubicaciones operativas se conservan.');
    }

    function modelList() {
        const target = byId('models');
        const nodes = state.document.models.map((model) => {
            const row = document.createElement('div');
            row.className = 'wd-model';
            const insert = button(model.name, () => add('model:' + model.id));
            insert.draggable = true;
            insert.addEventListener('dragstart', (e) => e.dataTransfer.setData('text/plain', 'model:' + model.id));
            const edit = button('Editar', () => editModel(model));
            edit.title = 'Editar ' + model.name;
            row.append(insert, edit);
            return row;
        });
        // Keep focused controls stable when the model list has not changed.
        const etag = JSON.stringify(state.document.models);
        if (target.dataset.etag !== etag) {
            target.replaceChildren(...nodes);
            target.dataset.etag = etag;
        }
    }

    function front(object) {
        const model = state.document.models.find((m) => m.id === object?.model);
        byId('front').hidden = !model || state.inspector !== 'selection';
        const excluded = state.document.excluded_slots || [];
        byId('restore-slots').hidden = !model || !excluded.some((key) => key.startsWith(object.id + ':'));
        if (!model) return;
        const slots = state.geometry.features.filter((f) => f.object === object.id && f.type === 'slot');
        const grid = byId('front-grid');
        grid.style.gridTemplateColumns = 'repeat(' + model.bays * model.positions + ', minmax(44px, 1fr))';
        slots.sort((a, b) => Number(b.level) - Number(a.level) || a.position.localeCompare(b.position));
        grid.replaceChildren(...slots.map((slot) => {
            const node = button(slot.level + ' / ' + slot.position, () => selectSlot(slot));
            node.title = slotCode(slot);
            node.style.setProperty('--wd-slot-color', stateColors[slotState(slot)]);
            node.setAttribute('aria-label', 'Nivel ' + slot.level + ', posición ' + slot.position + ', ' + slotCode(slot));
            return node;
        }));
    }

    function renderSlot() {
        const slot = currentSlot();
        byId('slot').hidden = !slot || state.inspector !== 'selection';
        if (!slot) return;
        byId('slot-caption').textContent = slotCode(slot) + ' · ' + (slot.location_id ? 'Vinculada' : 'Pendiente de publicar')
            + (slot.capacity == null ? '' : ' · Capacidad declarada ' + slot.capacity);
        const print = byId('print');
        const exists = state.catalog.get(slot.location_id);
        byId('unlink').disabled = !slot.location_id || (state.baseline?.links || []).some((link) => link.key === slot.key && link.location_id === slot.location_id);
        print.hidden = !exists;
        if (exists) print.href = locationUrl(root.dataset.label, exists.id);
    }

    function renderBackground() {
        const bg = state.document.background;
        const frame = byId('background');
        bgForm.hidden = !bg;
        plan.calibration = state.calibrate?.first ?? null;
        if (!bg) {
            frame.replaceChildren();
            return;
        }
        assignValues(bgForm, { ...bg, x: m(bg.x), y: m(bg.y), width: m(bg.width), depth: m(bg.depth) });
        ['x', 'y', 'width', 'depth'].forEach((key) => { bgForm.elements.namedItem(key).disabled = bg.locked; });
        byId('calibrate').disabled = bg.locked || !bg.visible;
        if (frame.dataset.asset === bg.asset && frame.firstElementChild) return;
        const url = root.dataset.assets.replace('__ASSET__', encodeURIComponent(bg.asset));
        const pdf = bg.asset.endsWith('.pdf');
        const node = document.createElement(pdf ? 'iframe' : 'img');
        if (pdf) {
            node.title = 'Plano PDF';
            node.tabIndex = -1;
        } else node.alt = '';
        node.src = url + (pdf ? '#page=1&toolbar=0&navpanes=0&view=Fit' : '');
        frame.replaceChildren(node);
        frame.dataset.asset = bg.asset;
    }

    async function refreshStock() {
        const turn = ++state.stockRequest;
        const url = new URL(root.dataset.map);
        if (byId('client').value) url.searchParams.set('client', byId('client').value);
        if (byId('sku').value.trim()) url.searchParams.set('sku', byId('sku').value.trim());
        const res = await api(url);
        if (turn !== state.stockRequest) return;
        state.locations = res.locations;
        state.catalog = new Map(res.locations.map((location) => [location.id, location]));
        state.catalogLoaded = true;
        state.occupancy = res.occupancy;
        const client = byId('client');
        const old = client.value;
        options(client, res.clients.map((entry) => [entry.id, entry.name]), 'Todos autorizados');
        client.value = old;
        options(byId('location-codes'), res.locations.map((location) => [location.code, location.name ?? '']));
        render();
    }

    function slotState(slot) {
        const entry = state.catalog.get(slot.location_id);
        return entry?.active ? state.occupancy[entry.id]?.state || 'unknown' : 'unknown';
    }

    function displayColor(slot) {
        return state.palletLayer && slot.element === 'floor-aisle'
            ? palletColor(state.pallet_capacity?.[slot.location_id])
            : stateColors[slotState(slot)];
    }

    function visibleSlot(slot) {
        const filter = byId('filter-state').value;
        const normalAisle = (value) => String(value ?? '').trim().toUpperCase().replace(/^0+(?=\d+$)/, '');
        const aisle = normalAisle(byId('filter-aisle').value);
        if (filter && filter !== slotState(slot)) return false;
        const location = state.catalog.get(slot.location_id);
        const object = state.objects.get(slot.object);
        const floorAisle = object?.type === 'floor-aisle' && object.code_style === COMPACT ? elementNumber(object) : object?.aisle;
        if (aisle && normalAisle(location?.aisle) !== aisle && normalAisle(floorAisle) !== aisle) return false;
        return !byId('client').value && !byId('sku').value.trim() || Boolean(state.occupancy[slot.location_id]?.matches);
    }

    function locationUrl(base, id) { return base.replace(/\/0(?=\/|$)/, '/' + id); }

    function selectSlot(slot) {
        state.slot = slot.key;
        render();
        showStock();
    }

    async function showStock(page = 1) {
        const chosen = currentSlot();
        const turn = ++state.detailRequest;
        const block = byId('stock-detail');
        if (page === 1) block.replaceChildren();
        if (!chosen?.location_id) return;
        try {
            const data = await api(locationUrl(root.dataset.detail, chosen.location_id) + '?page=' + page);
            if (turn !== state.detailRequest) return;
            if (!data.batches.length && page === 1) block.append(document.createTextNode('Sin partidas visibles.'));
            for (const batch of data.batches) {
                const line = document.createElement('p');
                line.textContent = [batch.client, batch.sku, batch.lot, batch.units + ' uds.', batch.reserved + ' reservadas',
                    batch.pallets + ' palés completos', batch.labels.join(', ')].filter(Boolean).join(' · ');
                block.append(line);
            }
            if (data.more) {
                const next = button('Ver más partidas', () => { next.remove(); showStock(page + 1); });
                block.append(next);
            }
        } catch (e) {
            if (turn === state.detailRequest) status(e.message, true);
        }
    }

    function button(text, fn) {
        const node = document.createElement('button');
        node.type = 'button';
        node.textContent = text;
        node.addEventListener('click', tryAction(fn));
        return node;
    }

    function pointIn(point, object) {
        const r = rect(object);
        return point.x >= r.x && point.x <= r.x + r.width && point.y >= r.y && point.y <= r.y + r.depth;
    }

    function pick(point, event, scale) {
        if (state.calibrate) {
            if (!state.calibrate.first) {
                state.calibrate.first = point;
                plan.calibration = point;
                plan.draw();
                status('Marca el segundo punto de la distancia de referencia.');
            } else {
                const first = state.calibrate.first;
                state.calibrate = null;
                plan.calibration = null;
                const form = openDialog('Calibrar escala', 'Aplicar escala', (data) => {
                    change((doc) => { doc.background = applyScale(doc.background, first, point, mm(data.get('distance'))); });
                    status('Escala de fondo actualizada.');
                }, '<label>Distancia real entre puntos (m)<input name="distance" inputmode="decimal" required></label>');
                form.elements.namedItem('distance').focus();
            }
            return null;
        }
        let hit = null;
        let resize = false;
        const current = selected();
        if (current && selection.size === 1) {
            const r = rect(current);
            if (Math.hypot(point.x - (r.x + r.width), point.y - (r.y + r.depth)) <= 10 / scale) {
                hit = current;
                resize = true;
            }
        }
        hit ||= [...state.document.objects].reverse().find((object) => pointIn(point, object));
        byId('plan').focus({ preventScroll: true });
        if (event.shiftKey || event.ctrlKey || event.metaKey) {
            if (hit && selection.has(hit.id)) selection.delete(hit.id);
            else if (hit) selection.add(hit.id);
        } else if (!hit || !selection.has(hit.id)) {
            selection.clear();
            if (hit) selection.add(hit.id);
        }
        state.inspector = hit ? 'selection' : 'room';
        state.slot = hit ? state.geometry.features.find((f) => f.key === hit.id)?.key ?? null : null;
        render();
        showStock();
        if (!hit || !selection.has(hit.id)) return null;
        return { before: copy(), selected: [...selection], resize };
    }

    function move(gesture, dx, dy) {
        const step = 250;
        const offset = (v) => Math.round(v / step) * step;
        const selectedIds = new Set(gesture.selected);
        for (const object of state.document.objects) {
            if (!selectedIds.has(object.id)) continue;
            const old = gesture.before.objects.find((entry) => entry.id === object.id);
            if (gesture.resize) {
                const swap = old.turn % 2;
                object.width = Math.max(step, old.width + offset(swap ? dy : dx));
                object.depth = Math.max(step, old.depth + offset(swap ? dx : dy));
            } else {
                object.x = Math.max(0, old.x + offset(dx));
                object.y = Math.max(0, old.y + offset(dy));
            }
        }
        buildGeometry();
    }

    function commit(gesture) {
        if (JSON.stringify(gesture.before) !== JSON.stringify(state.document)) remember(gesture.before);
        render();
    }

    function hover(point) {
        byId('coordinates').textContent = 'X ' + metric(m(Math.round(point.x))) + ' m · Y ' + metric(m(Math.round(point.y))) + ' m';
    }

    function drop(type, point) {
        try { add(type, point); } catch (e) { status(e.message, true); }
    }

    function add(value, point = { x: 1000, y: 1000 }) {
        if (!state.document.width || !state.document.depth) throw new Error('Aplica primero las dimensiones de la nave.');
        const type = value.startsWith('model:') ? 'rack' : value;
        if (!groups.has(type)) return;
        const model = type === 'rack' ? state.document.models.find((entry) => entry.id === value.slice(6)) || state.document.models[0] : null;
        if (type === 'rack' && !model) { editModel(null); return; }
        const index = state.document.objects.length + 1;
        const object = makeObject(type, groups.get(type) + ' ' + index, Math.max(0, Math.round(point.x / 250) * 250),
            Math.max(0, Math.round(point.y / 250) * 250), model);
        numberElements([...state.document.objects.map((entry) => ({ ...entry })), object], state.document.pattern === MAXIMO);
        if (type === 'floor-aisle') object.label = 'Calle ' + object.number;
        if (type === 'floor') object.label = 'Zona ' + object.number;
        if (type === 'rack') object.label = 'Estantería ' + object.number;
        selection.clear();
        selection.add(object.id);
        state.slot = floorStorage.has(type) || type === 'slot' ? object.id : null;
        state.inspector = 'selection';
        change((doc) => { doc.objects.push(object); });
    }

    function editModel(existing) {
        const form = openDialog(existing ? 'Editar modelo de rack' : 'Nuevo modelo de rack', 'Guardar modelo', (data) => {
            const levels = String(data.get('levels')).split(';').map(mm);
            const height = mm(data.get('height'));
            const width = mm(data.get('width')), depth = mm(data.get('depth'));
            const maxKg = data.get('max_kg') === '' ? null : mm(data.get('max_kg')) / 1000;
            if (width <= 0 || depth <= 0 || maxKg < 0) throw new Error('Revisa la anchura, la longitud y el peso máximo del rack.');
            if (!levels.length || levels.some((level) => !Number.isInteger(level) || level <= 0)
                || levels.reduce((sum, level) => sum + level, 0) > height) {
                throw new Error('Las alturas de los niveles deben ser positivas y caber en el rack.');
            }
            const model = { id: existing?.id ?? uid(), name: data.get('name'), width, depth,
                height, bays: Number(data.get('bays')), positions: Number(data.get('positions')), levels,
                capacity: data.get('capacity') === '' ? null : Number(data.get('capacity')),
                max_kg: maxKg, storage: data.get('storage'), face: data.get('face'),
                capacities: [] };
            const keys = new Set();
            for (const row of String(data.get('capacities')).split(/\r?\n/).filter((line) => line.trim())) {
                const parts = row.split(';').map((part) => part.trim());
                const [bay, level, depth, capacity] = parts.map(Number);
                const key = [bay, level, depth].join(':');
                if (parts.length !== 4 || parts.some((item) => !/^\d+$/.test(item)) || keys.has(key)
                    || bay < 1 || bay > model.bays || level < 1 || level > levels.length
                    || depth < 1 || depth > model.positions || capacity > 10000000) {
                    throw new Error('Revisa las capacidades por posición y elimina duplicidades.');
                }
                keys.add(key);
                model.capacities.push({ bay, level, depth, capacity });
            }
            change((doc) => {
                if (existing) {
                    const index = doc.models.findIndex(({ id }) => id === existing.id);
                    doc.models[index] = model;
                } else doc.models.push(model);
            });
        }, modelFields);
        if (existing) assignValues(form, { ...existing, width: m(existing.width), depth: m(existing.depth),
            height: m(existing.height), levels: existing.levels.map((level) => String(m(level)).replace('.', ',')).join('; '),
            capacities: (existing.capacities || []).map((entry) => [entry.bay, entry.level, entry.depth, entry.capacity].join('; ')).join('\n') });
        else assignValues(form, { bays: 1, positions: 1 });
    }

    function bulkAisles() {
        const form = openDialog('Generar calles', 'Añadir al plano', (inputs) => {
            const o = Object.fromEntries(inputs);
            const model = state.document.models.find(({ id }) => id === o.model);
            const aisles = generateAisles({ ...o, count: Number(o.count), first: Number(o.first), racks: Number(o.racks),
                width: mm(o.width), length: mm(o.length), height: o.height === undefined ? 0 : mm(o.height), gap: mm(o.gap), x: mm(o.x), y: mm(o.y) }, model);
            const doc = state.document;
            if (aisles.some((element) => {
                const r = rect(element); return r.x < 0 || r.y < 0 || r.x + r.width > doc.width || r.y + r.depth > doc.depth
                    || element.z + element.height > doc.height;
            })) throw new Error('El grupo se sale de la nave. Revisa el inicio, las medidas y la separación.');
            change((draft) => draft.objects.push(...aisles));
            status(o.count + ' calles o pasillos añadidos al plano.');
        }, aisleFields);
        assignValues(form, { count: 15, first: 1, width: 0.6, length: 10, gap: 0.3, height: 0, x: 0.5, y: 1, racks: 1 });
        options(form.elements.namedItem('model'), state.document.models.map((m) => [m.id, m.name]), 'Seleccionar modelo');
        const type = form.elements.namedItem('type');
        const height = form.elements.namedItem('height');
        const toggleHeight = () => { height.disabled = height.parentElement.hidden = !floorStorage.has(type.value); };
        type.addEventListener('change', toggleHeight);
        toggleHeight();
    }

    function bulkRacks() {
        const form = openDialog('Alinear grupo de racks', 'Añadir racks', (input) => {
            const o = Object.fromEntries(input);
            const model = state.document.models.find((m) => m.id === o.model);
            if (!model) throw new Error('Selecciona un modelo de rack.');
            const x = mm(o.x), y = mm(o.y), gap = mm(o.gap);
            if (x < 0 || y < 0 || gap < 0) throw new Error('Revisa las coordenadas iniciales y la separación de los racks.');
            const vertical = o.axis === 'y';
            const turn = vertical ? 1 : 0;
            const prefix = 'R' + (state.document.objects.length + 1) + '-';
            const rows = Array.from({ length: Number(o.count) }, (_, i) => {
                const spacing = i * (model.width + gap);
                return { ...makeObject('rack', prefix + (i + 1), vertical ? x : x + spacing, vertical ? y + spacing : y, model),
                    turn, aisle: o.aisle, side: o.side };
            });
            if (rows.some((row) => {
                const r = rect(row); return r.x + r.width > state.document.width || r.y + r.depth > state.document.depth;
            })) throw new Error('El grupo de racks se sale de la planta.');
            change((doc) => doc.objects.push(...rows));
        }, '<div class="wd-fields"><label>Modelo<select name="model" required></select></label>'
            + '<label>Número de racks<input name="count" type="number" min="1" max="80" required></label>'
            + '<label>Inicio X (m)<input name="x" inputmode="decimal" required></label>'
            + '<label>Inicio Y (m)<input name="y" inputmode="decimal" required></label>'
            + '<label>Separación (m)<input name="gap" inputmode="decimal" required></label>'
            + '<label>Alinear en<select name="axis"><option value="x">X</option><option value="y">Y</option></select></label>'
            + '<label>Calle<input name="aisle" maxlength="30"></label>'
            + '<label>Lateral<select name="side"><option value="C">Centro</option><option value="I">Izquierdo</option><option value="D">Derecho</option></select></label></div>');
        options(form.elements.namedItem('model'), state.document.models.map((m) => [m.id, m.name]), 'Seleccionar modelo');
        assignValues(form, { count: 3, x: 1, y: 15, gap: 1 });
    }

    function bind(key, location) {
        if (location && state.document.links.some((entry) => entry.key !== key && entry.location_id === location.id)) {
            throw new Error('La ubicación ya está vinculada.');
        }
        change((doc) => {
            doc.links = doc.links.filter((entry) => entry.key !== key);
            if (location) {
                doc.links.push({ key, location_id: location.id });
            }
        });
        showStock();
    }

    function locate(key, object = key?.split(':')[0]) {
        if (!state.objects.has(object)) return;
        selection.clear();
        selection.add(object);
        state.slot = state.geometry.features.some((feature) => feature.key === key) ? key : null;
        state.inspector = 'selection';
        state.mode = '2d';
        render();
        byId('plan').focus({ preventScroll: true });
        showStock();
    }

    function repairLink(entry) {
        const location = state.catalog.get(entry.location_id);
        const empty = state.geometry.features.filter((slot) => slot.key && !slot.location_id);
        if (!location || !empty.length) throw new Error('Dibuja o libera primero una posición de destino para este vínculo.');
        empty.sort((a, b) => Number(b.object === entry.object) - Number(a.object === entry.object));
        const form = openDialog('Trasladar vínculo de ' + location.code, 'Vincular al borrador', (input) => {
            const key = input.get('key');
            if (!empty.some((slot) => slot.key === key)) throw new Error('Indica la posición de destino.');
            change((doc) => {
                doc.links = doc.links.filter((link) => link.location_id !== location.id);
                doc.links.push({ key, location_id: location.id });
            });
            locate(key);
        }, '<label>Posición del plano<select name="key" required></select></label>');
        options(form.elements.namedItem('key'), empty.map((slot) => [slot.key,
            (state.objects.get(slot.object)?.label ?? '') + ' · ' + (slot.code || slot.position)]), 'Seleccionar posición');
    }

    function renderIssues() {
        const block = byId('link-issues');
        block.hidden = state.linkIssues.length === 0;
        if (block.hidden) return;
        const heading = document.createElement('strong');
        heading.textContent = 'Vínculos por resolver · ' + state.linkIssues.length;
        const list = document.createElement('ul');
        for (const entry of state.linkIssues) {
            const row = document.createElement('li');
            const label = state.objects.get(entry.object)?.label || 'Elemento retirado';
            const location = state.catalog.get(entry.location_id);
            row.textContent = label + ' · ' + (location?.code ?? 'Ubicación no disponible')
                + (entry.missingSlot ? ' · posición retirada' : '');
            if (state.objects.has(entry.object)) row.append(' ', button('Localizar', () => locate(entry.key, entry.object)));
            if (entry.missingSlot && location) row.append(' ', button('Trasladar vínculo', () => repairLink(entry)));
            row.append(' ', button('Quitar vínculo', () => bind(entry.key, null)));
            list.append(row);
        }
        block.replaceChildren(heading, list);
    }

    function editCatalog() {
        const slot = currentSlot();
        if (!slot) return;
        const current = state.catalog.get(slot.location_id);
        const override = (state.document.overrides || []).find((item) => item.key === slot.key);
        const form = openDialog('Nombre y código de ubicación', 'Guardar en borrador', (input) => {
            const code = String(input.get('code')).trim().toUpperCase();
            const name = String(input.get('name')).trim();
            change((doc) => {
                putOverride(doc, slot.key, { code, name });
                if (slot.key === slot.object) {
                    const object = state.objects.get(slot.object);
                    if (!code) delete object.code;
                    else if (code === slot.compactCode) object.code_style = COMPACT;
                }
            });
        }, '<p>Deja un campo vacío para conservar el valor del catálogo en una ubicación vinculada.</p>'
            + '<label>Nuevo nombre<input name="name" maxlength="100"></label>'
            + '<label>Nuevo código<input name="code" maxlength="48"></label>');
        const name = form.elements.namedItem('name');
        const code = form.elements.namedItem('code');
        name.value = override?.name ?? '';
        name.placeholder = current?.name || slot.name;
        code.value = override?.code ?? slot.customCode ?? '';
        code.placeholder = current?.code || slot.code;
        if (slot.compactCode && slot.compactCode !== slotCode(slot)) {
            const apply = button('Usar ' + slot.compactCode, () => { code.value = slot.compactCode; code.focus(); });
            code.parentElement.after(apply);
        }
    }

    function bulkLink() {
        openDialog('Vincular ubicaciones existentes', 'Preparar vínculos', (input) => {
            const links = matchLocationPairs(String(input.get('pairs')), state.locations,
                state.geometry.features.filter((slot) => slot.key), state.document.links);
            const added = links.length - state.document.links.length;
            change((doc) => { doc.links = links; });
            status(added + ' vínculos añadidos al borrador.');
        }, '<label>Una pareja por línea, código existente; código del plano<textarea name="pairs" rows="9" required placeholder="ANTIGUO-01;N23-E01-01-01"></textarea></label>');
    }

    function reorganize() {
        const rows = state.geometry.features.filter((slot) => slot.key && state.catalog.has(slot.location_id) && (slot.compactCode || slot.proposal))
            .map((slot) => ({ slot, old: state.catalog.get(slot.location_id), proposal: slot.compactCode || slot.proposal }))
            .filter(({ slot, old, proposal }) => proposal !== old.code || slot.name !== old.name);
        openDialog('Equivalencias del catálogo', 'Preparar equivalencias', rows.length ? (input) => {
            const keys = new Set(input.getAll('slot'));
            if (!keys.size) throw new Error('Marca las equivalencias que has revisado.');
            change((doc) => {
                for (const { slot, proposal } of rows.filter(({ slot }) => keys.has(slot.key))) {
                    putOverride(doc, slot.key, { code: proposal, name: slot.name });
                    if (slot.key === slot.object && proposal === slot.compactCode) state.objects.get(slot.object).code_style = COMPACT;
                }
            });
            status(keys.size + ' equivalencias anotadas. Revisa la publicación para confirmarlas.');
        } : null, (body) => {
            const note = document.createElement('p');
            note.textContent = rows.length ? 'Marca sólo las ubicaciones contrastadas. Cada equivalencia conserva el identificador de stock.'
                : 'No hay ubicaciones vinculadas con una propuesta MAXIMO distinta.';
            const list = document.createElement('div');
            list.className = 'wd-equivalence';
            for (const { slot, old, proposal } of rows) {
                const label = document.createElement('label');
                label.className = 'wd-check';
                const check = document.createElement('input');
                check.type = 'checkbox';
                check.name = 'slot';
                check.value = slot.key;
                label.append(check, old.code + ' · ' + (old.name || '') + ' → ' + proposal + ' · ' + slot.name);
                list.append(label);
            }
            body.append(note, list);
        });
    }

    function operationDetails(rows) {
        const details = document.createElement('dl');
        details.className = 'wd-operation-details';
        for (const [label, value] of rows) {
            const term = document.createElement('dt');
            const description = document.createElement('dd');
            term.textContent = label;
            description.textContent = value;
            details.append(term, description);
        }
        return details;
    }

    function operationNote(body, text, warning = false) {
        const paragraph = document.createElement('p');
        if (warning) paragraph.className = 'wd-operation-warning';
        paragraph.textContent = text;
        body.append(paragraph);
    }

    function explainPending(body, pending) {
        if (pending || dirty()) {
            operationNote(body, 'Los demás cambios del borrador se conservan para que puedas revisarlos por separado.');
        }
    }

    async function reviewRetirement(objects, locations) {
        if (state.version !== state.latest) throw new Error('Abre el borrador vigente antes de eliminar una ubicación.');
        const request = { version: state.version, object_ids: objects, location_ids: locations };
        const data = await api(root.dataset.retirePreview, request);
        const blockers = Object.entries(data.impact.blockers);
        const warehouse = data.warehouse.name;
        const singular = data.locations.length === 1;
        openDialog(singular ? 'Eliminar ubicación' : 'Eliminar ubicaciones', 'Confirmar eliminación', blockers.length ? null : async () => {
            await api(root.dataset.retire, { ...request, token: data.token, confirmed: true });
            await load(null, (doc) => removePlanObjects(doc, objects, locations), state.prefixDraft);
            await refreshStock();
            status(singular ? 'Ubicación eliminada del catálogo de ' + warehouse + '.' : 'Ubicaciones eliminadas del catálogo de ' + warehouse + '.');
        }, (body) => {
            const rows = [['Almacén', warehouse]];
            for (const { name, code } of data.locations) {
                rows.push(['Ubicación', name || code], ['Código', code]);
            }
            if (data.impact.occupied) {
                rows.push(['Mercancía afectada', metric(data.impact.units) + (data.impact.units === 1 ? ' unidad' : ' unidades')]);
                rows.push(['Destino de la mercancía', warehouse + ' — SIN UBICAR']);
            }
            body.append(operationDetails(rows));
            if (!data.impact.occupied) operationNote(body, singular ? 'No contiene mercancía.' : 'Las ubicaciones no contienen mercancía.');
            const destination = warehouse.startsWith('Almacén') ? 'al ' + warehouse : 'a ' + warehouse;
            operationNote(body, 'Esta operación afecta únicamente ' + destination + '.', true);
            explainPending(body, data.pending_draft);
            if (blockers.length) {
                operationNote(body, 'Resuelve los impedimentos indicados antes de repetir la revisión.', true);
                const list = document.createElement('ul');
                for (const [reason, count] of blockers) {
                    const item = document.createElement('li');
                    item.textContent = reason + ' (' + count + ')';
                    list.append(item);
                }
                body.append(list);
            }
            if (data.impact.reservations || data.impact.tasks) {
                const details = document.createElement('details');
                const heading = document.createElement('summary');
                heading.textContent = 'Detalles de la operación';
                details.append(heading, operationDetails([
                    ['Reservas asociadas', metric(data.impact.reservations)],
                    ['Tareas afectadas', metric(data.impact.tasks)],
                ]));
                body.append(details);
            }
        });
        byId('dialog-close').textContent = 'Cancelar';
    }

    async function reviewPrefix() {
        if (state.version !== state.latest) throw new Error('Abre el borrador vigente antes de cambiar el prefijo.');
        const prefix = normalizePrefix(prefixInput.value);
        if (!prefix) throw new Error('Introduce un prefijo de 1 a 12 letras o números.');
        const request = { version: state.version, prefix };
        const data = await api(root.dataset.prefixPreview, request);
        const allowed = data.conflicts.length === 0 && !data.already_current;
        openDialog('Cambiar prefijo de ubicaciones', 'Confirmar cambio de prefijo', allowed ? async () => {
            await api(root.dataset.prefixApply, { ...request, token: data.token, confirmed: true });
            await load(null, (doc) => ({ ...doc, prefix: data.after }));
            await refreshStock();
            status('Prefijo ' + data.after + ' aplicado en ' + data.warehouse.name + '.');
        } : null, (body) => {
            body.append(operationDetails([
                ['Almacén', data.warehouse.name],
                ['Prefijo actual', data.before ?? 'Sin definir'],
                ['Nuevo prefijo', data.after],
            ]));
            explainPending(body, data.pending_draft);
            if (data.already_current) operationNote(body, 'Este es el prefijo vigente de la nave.');
            if (data.catalog_changes.length) {
                const list = document.createElement('ul');
                list.className = 'wd-review';
                for (const entry of data.catalog_changes) {
                    const row = document.createElement('li');
                    row.textContent = [entry.name, entry.before.code + ' → ' + entry.after.code].filter(Boolean).join(' · ');
                    list.append(row);
                }
                body.append(list);
                operationNote(body, 'Los códigos anteriores se conservan para búsquedas en el catálogo y lecturas con la PDA.');
            }
            for (const conflict of data.conflicts) {
                operationNote(body, [conflict.code, conflict.message].filter(Boolean).join(' · '), true);
            }
        });
        byId('dialog-close').textContent = 'Cancelar';
    }

    async function review(candidate = copy()) {
        const version = state.version;
        if (version !== state.latest) throw new Error('Recupera primero esta revisión como nuevo borrador.');
        if (!candidate.width || !candidate.depth || !candidate.height) throw new Error('Aplica primero las dimensiones de la nave.');
        const data = await api(root.dataset.preview, { document: candidate, version });
        const prefixChange = data.prefix_change;
        const capacityChanges = data.capacity_changes ?? [];
        const confirmCapacity = capacityChanges.some((entry) => entry.requires_confirmation);
        const allowed = data.conflicts.length === 0 && !data.already_published && data.detached.length === 0;
        const retiring = data.detached.length > 0;
        const title = 'Aplicar cambios en nave y catálogo';
        const text = documentText(data, retiring);
        openDialog(title, 'Confirmar cambios', allowed ? async (input) => {
            const result = await api(root.dataset.publish, { confirmed: true, document: candidate, version, token: data.token,
                ...(input.has('catalog_confirmed') ? { catalog_confirmed: true } : {}),
                ...(input.has('confirm_prefix') ? { confirm_prefix: true } : {}),
                ...(input.has('confirm_capacity') ? { confirm_capacity: true } : {}) });
            await load(null, null, state.prefixDraft);
            await refreshStock();
            status('Plano v' + result.published_version + ' aplicado. ' + result.created + ' altas, ' + result.updated
                + ' actualizadas.');
        } : null, (body) => {
            const question = document.createElement('p');
            question.textContent = text;
            body.append(question);
            if (prefixChange) {
                const change = document.createElement('p');
                change.textContent = 'Prefijo de ubicaciones · ' + (prefixChange.before || 'Sin definir') + ' → ' + prefixChange.after;
                body.append(change);
            }
            if (data.catalog_changes.some(({ before, after }) => before.code !== after.code)) {
                const compatibility = document.createElement('p');
                compatibility.textContent = 'Los códigos anteriores se conservan para búsquedas en el catálogo y lecturas con la PDA.';
                body.append(compatibility);
            }
            const wrapper = document.createElement('div');
            wrapper.className = 'wd-review';
            if (capacityChanges.length) {
                const details = document.createElement('details');
                details.open = true;
                const heading = document.createElement('summary');
                heading.textContent = 'Cambios de capacidad · ' + capacityChanges.length;
                const rows = document.createElement('ul');
                const pallets = (maximum) => maximum == null ? 'Sin definir' : metric(maximum) + ' palés';
                for (const entry of capacityChanges) {
                    const row = document.createElement('li');
                    const stock = entry.occupied == null
                        ? (entry.identified > 0 ? metric(entry.identified) + ' identificados · total sin acreditar' : 'Ocupación pendiente de acreditar')
                        : metric(entry.occupied) + ' palés almacenados';
                    const committed = entry.committed == null ? '' : ' · ' + metric(entry.committed) + ' plazas comprometidas';
                    row.textContent = entry.code + ' · ' + pallets(entry.before) + ' → ' + pallets(entry.after) + ' · ' + stock + committed;
                    if (entry.requires_confirmation) {
                        row.className = 'wd-danger';
                        row.append(' · Requiere confirmar la reducción');
                    }
                    rows.append(row);
                }
                details.append(heading, rows);
                wrapper.append(details);
            }
            for (const [key, title] of Object.entries({ new: 'Nuevas', linked: 'Identificadores conservados', modified: 'Geometría modificada',
                catalog_changes: 'Equivalencias del catálogo',
                detached: 'Ubicaciones con retirada pendiente', occupied: 'Ocupadas o reservadas afectadas', conflicts: 'Conflictos y duplicidades',
                warnings: 'Advertencias de circulación' })) {
                const entries = data[key];
                if (!entries.length) continue;
                const section = document.createElement('details');
                section.open = Boolean(entries.length && ['new', 'catalog_changes', 'detached', 'conflicts', 'occupied'].includes(key));
                const summary = document.createElement('summary');
                summary.textContent = title + ' · ' + entries.length;
                section.append(summary);
                if (key === 'conflicts') section.className = 'wd-danger';
                const list = document.createElement('ul');
                for (const entry of entries) {
                    const row = document.createElement('li');
                    row.textContent = typeof entry === 'string' ? entry : [entry.code, entry.message].filter(Boolean).join(' · ');
                    if (key === 'catalog_changes') {
                        const desc = (side) => [side.code, side.name, side.aisle, side.rack, side.level, side.position].filter(Boolean).join(' · ');
                        row.textContent = desc(entry.before) + ' → ' + desc(entry.after) + (entry.occupied ? ' · Ocupada o reservada' : '');
                    }
                    if (key === 'conflicts' && entry.object && state.objects.has(entry.object)) {
                        row.append(' ', button('Localizar', () => { dialog.close(); locate(entry.key, entry.object); }));
                    }
                    if (key === 'conflicts' && ['missing_slot', 'detached_location'].includes(entry.kind) && state.catalog.has(entry.location_id)) {
                        row.append(' ', button('Trasladar vínculo', () => { dialog.close(); repairLink(entry); }));
                    } else if (key === 'conflicts' && entry.key && entry.location_id) {
                        row.append(' ', button('Vincular existente', () => {
                            const location = state.locations.find((l) => l.id === entry.location_id);
                            if (!location) return;
                            state.slot = entry.key;
                            bind(entry.key, location);
                            dialog.close();
                        }));
                    }
                    if (key === 'conflicts' && ['missing_slot', 'missing_location'].includes(entry.kind)) {
                        row.append(' ', button('Quitar vínculo del borrador', () => { dialog.close(); bind(entry.key, null); }));
                    }
                    list.append(row);
                }
                section.append(list);
                wrapper.append(section);
            }
            body.append(wrapper);
            if (allowed && prefixChange) {
                const approval = document.createElement('label');
                approval.className = 'wd-check';
                const check = document.createElement('input');
                check.type = 'checkbox';
                check.name = 'confirm_prefix';
                check.required = true;
                approval.append(check, ' Confirmo el nuevo prefijo de esta nave y los cambios de códigos automáticos indicados.');
                body.append(approval);
            }
            if (allowed && data.catalog_changes.length) {
                const approval = document.createElement('label');
                approval.className = 'wd-check';
                const check = document.createElement('input');
                check.type = 'checkbox';
                check.required = true;
                check.name = 'catalog_confirmed';
                approval.append(check, ' Confirmo las equivalencias y el cambio de etiquetas de las ubicaciones afectadas.');
                body.append(approval);
            }
            if (allowed && confirmCapacity) {
                const approval = document.createElement('label');
                approval.className = 'wd-check';
                const check = document.createElement('input');
                check.type = 'checkbox';
                check.name = 'confirm_capacity';
                check.required = true;
                approval.append(check, ' Confirmo la reducción de capacidad. La mercancía permanece en la calle y las entradas quedan sujetas al nuevo límite.');
                body.append(approval);
            }
        });
        byId('dialog-close').textContent = 'Cancelar';
    }

    function documentText(data, retiring) {
        if (data.already_published) return 'El plano y el catálogo ya están sincronizados.';
        if (retiring) return 'Para retirar estas ubicaciones selecciona cada elemento y usa Eliminar ubicación. Después podrás volver a revisar el borrador.';
        if (data.prefix_change) return 'Revisa el nuevo prefijo y las equivalencias de las ubicaciones afectadas.';
        if (data.new.length) return '¿Deseas crear las ubicaciones correspondientes a este elemento?';
        return '¿Deseas aplicar los cambios del plano y el catálogo?';
    }

    prefixInput.addEventListener('input', () => {
        state.prefixDraft = prefixInput.value;
        renderPrefixExamples();
    });
    on('review-prefix', reviewPrefix);
    on('room', (event) => {
        event.preventDefault();
        const input = Object.fromEntries(new FormData(room));
        const width = mm(input.width), depth = mm(input.depth), height = mm(input.height);
        if (width < 1 || width > 1000000 || depth < 1 || depth > 1000000 || height < 1 || height > 100000) {
            throw new Error('Revisa la anchura, la longitud y la altura útil de la nave.');
        }
        delete input.prefix;
        change((doc) => Object.assign(doc, input, { width, depth, height }));
        plan.fit();
    }, 'submit');
    on('element', (event) => {
        event.preventDefault();
        const obj = selected();
        const input = Object.fromEntries(new FormData(element));
        for (const axis of ['x', 'y', 'z', 'width', 'depth', 'height']) input[axis] = mm(input[axis]);
        if (input.x < 0 || input.y < 0 || input.z < 0 || input.width < 1 || input.depth < 1 || input.height < 0 || input.height > 100000) {
            throw new Error('Revisa la posición y las dimensiones del elemento.');
        }
        const type = input.type ?? obj.type;
        const capacity = input.pallet_capacity ? Number(input.pallet_capacity) : null;
        const previousCapacity = obj.pallet_capacity ?? (recordedPalletCapacity(obj)?.max || null);
        delete input.pallet_capacity;
        if (type === 'floor-aisle' && (Object.hasOwn(obj, 'pallet_capacity') || capacity !== previousCapacity)) {
            input.pallet_capacity = capacity;
        }
        const override = state.document.overrides?.find((entry) => entry.key === obj.id);
        const code = input.code.trim().toUpperCase() || null;
        const codeChanged = code !== (override?.code ?? obj.code ?? null);
        if (codeChanged) {
            input.code = code;
            if (code && code === elementSlot(obj)?.compactCode) input.code_style = COMPACT;
        } else delete input.code;
        if (type === 'floor-aisle' && obj.type !== type && planPrefix()) {
            input.code_style = COMPACT;
            input.number = null;
        }
        const previousLabel = obj.label;
        change((doc) => {
            Object.assign(obj, input);
            if (obj.type !== 'floor-aisle') delete obj.pallet_capacity;
            if (obj.type === 'slot' || floorStorage.has(obj.type)) {
                if (previousLabel !== obj.label || (codeChanged && override?.code)) {
                    putOverride(doc, obj.id, { code: codeChanged ? null : override?.code, name: previousLabel !== obj.label ? obj.label : override?.name });
                }
            }
        });
    }, 'submit');
    on('element-type', (event) => togglePropertyType(event.target.value), 'change');
    on('apply-compact-code', (event) => {
        const code = element.elements.namedItem('code');
        code.value = event.target.dataset.code;
        code.focus();
    });
    on('edit-room', () => { state.inspector = 'room'; render(); });
    on('edit-selection', () => { state.inspector = 'selection'; render(); });
    if (byId('reset')) {
        bindLocationReset(byId, api, () => {
            if (dirty() || state.version !== state.latest) throw new Error('Guarda el borrador vigente antes de reiniciar.');
            return state.version;
        }, async (result) => {
            await load();
            await refreshStock();
            status('Reinicio completado. Ubicaciones retiradas (' + result.retired + ') · Nuevas (' + result.created
                + ') · Partidas que pasaron a estar sin hueco (' + result.unlocated + '). Respaldo interno ' + result.backup + '.');
        }, status);
    }
    on('save', save);
    on('review', () => review());
    on('new-model', () => editModel(null));
    on('bulk-aisles', bulkAisles);
    on('bulk-racks', bulkRacks);
    on('bulk-link', bulkLink);
    on('equivalences', reorganize);
    on('edit-catalog', editCatalog);
    on('history', async () => {
        if (dirty() && !window.confirm('¿Abrir otra versión y descartar los cambios sin guardar?')) {
            placeHistory();
            return;
        }
        await load(byId('history').value);
    }, 'change');
    on('recover', async () => {
        state.version = state.latest;
        state.baseline = null;
        await save();
    });
    on('rotate', () => change((doc) => doc.objects.filter((obj) => selection.has(obj.id)).forEach((obj) => { obj.turn = (obj.turn + 1) % 4; })));
    on('remove', async () => {
        const objects = [...selection];
        const targets = state.published_targets.filter(({ object }) => selection.has(object));
        if (!targets.length) {
            selection.clear();
            state.slot = null;
            change((doc) => removePlanObjects(doc, objects));
            return;
        }
        if (new Set(targets.map(({ object }) => object)).size !== objects.length) {
            throw new Error('Selecciona por separado las ubicaciones publicadas y los elementos del plano.');
        }
        await reviewRetirement(objects, targets.map(({ location_id }) => location_id));
    });
    on('restore-slots', () => {
        const object = selected();
        change((doc) => { doc.excluded_slots = doc.excluded_slots.filter((key) => !key.startsWith(object.id + ':')); });
    });
    on('duplicate', () => {
        const duplicates = state.document.objects.filter((obj) => selection.has(obj.id))
            .map((obj) => ({ ...obj, id: uid(), label: (obj.label.slice(0, 40) + ' copia ' + String(state.document.objects.length + 1)),
                code_style: COMPACT, code: null, number: null, aisle: obj.type === 'floor-aisle' ? '' : obj.aisle,
                x: obj.x + rect(obj).width + 250 }));
        selection.clear();
        duplicates.forEach((obj) => selection.add(obj.id));
        state.slot = null;
        change((doc) => doc.objects.push(...duplicates));
    });
    root.querySelectorAll('[data-align], [data-space]').forEach((node) => {
        node.addEventListener('click', tryAction(() => {
            if (!arrange(copy(), selection, node.dataset.align ?? node.dataset.space, Boolean(node.dataset.space))) {
                throw new Error('Selecciona suficientes elementos con espacio para distribuirlos.');
            }
            change((doc) => arrange(doc, selection, node.dataset.align ?? node.dataset.space, Boolean(node.dataset.space)));
        }));
    });
    on('undo', () => {
        if (!state.past.length) return;
        state.future.push(copy());
        state.document = state.past.pop();
        render();
    });
    on('redo', () => {
        if (!state.future.length) return;
        state.past.push(copy());
        state.document = state.future.pop();
        render();
    });
    root.addEventListener('keydown', (event) => {
        if (dialog.open || event.target.closest('input,textarea,select,[contenteditable="true"]')) return;
        if (event.key === 'Delete' && selection.size) {
            event.preventDefault();
            byId('remove').click();
            return;
        }
        if (!(event.ctrlKey || event.metaKey)) return;
        if (['z', 'y'].includes(event.key.toLowerCase())) {
            event.preventDefault();
            byId(event.key.toLowerCase() === 'y' || event.shiftKey ? 'redo' : 'undo').click();
        }
    });
    root.querySelectorAll('[data-object]').forEach((target) => {
        target.addEventListener('click', tryAction(() => add(target.dataset.object)));
        target.addEventListener('dragstart', (event) => event.dataTransfer.setData('text/plain', target.dataset.object));
    });

    on('2d', () => { state.mode = '2d'; render(); });
    on('3d', () => { state.mode = '3d'; scene.mode = '3d'; render(); });
    on('fit', () => (state.mode === '3d' ? scene : plan).fit());
    on('plus', () => (state.mode === '3d' ? scene : plan).zoom(1.25));
    on('minus', () => (state.mode === '3d' ? scene : plan).zoom(.8));
    on('pan', () => {
        const next = byId('pan').getAttribute('aria-pressed') !== 'true';
        byId('pan').setAttribute('aria-pressed', String(next));
        byId('plan').dataset.pan = String(next);
    });
    on('turn-plan', () => { plan.viewTurn = !plan.turn; plan.fit(); });
    on('left', () => scene.rotate(-1));
    on('right', () => scene.rotate(1));
    on('top', () => scene.orient('2d'));
    on('iso', () => scene.orient('3d'));
    on('3d', () => {
        const levels = [...new Set(state.geometry.features.map((f) => f.level).filter(Boolean))].sort();
        options(byId('filter-level'), levels.map((value) => [value, value]), 'Todos');
    });
    on('filter-level', () => scene.draw(), 'change');
    on('pallet-layer', () => { state.palletLayer = !state.palletLayer; render(); });
    on('stock-filters', async (event) => { event.preventDefault(); await refreshStock(); }, 'submit');
    on('filter-state', () => render(), 'change');
    on('filter-aisle', () => render(), 'input');
    on('link', () => {
        const entry = byId('link-code').value.trim().toUpperCase();
        const matches = state.locations.filter((location) => location.code.toUpperCase() === entry);
        if (matches.length !== 1) throw new Error('Selecciona un código único del catálogo de esta nave.');
        bind(state.slot, matches[0]);
    });
    on('unlink', () => bind(state.slot, null));

    on('file', async () => {
        const file = byId('file').files[0];
        if (!file) return;
        if (!state.document.width) throw new Error('Configura primero las medidas de la nave.');
        const input = new FormData();
        input.set('plan', file);
        const result = await api(root.dataset.upload, input);
        let depth = state.document.depth;
        if (result.kind !== 'pdf') {
            const img = await createImageBitmap(file);
            depth = Math.round(state.document.width * img.height / img.width);
            img.close();
        }
        change((doc) => {
            doc.background = { asset: result.asset, x: 0, y: 0, width: doc.width, depth, opacity: 60, visible: true, locked: false };
        });
        status('Fondo cargado. Calibra su escala con una distancia conocida.');
    }, 'change');
    on('background-form', (event) => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(bgForm));
        change((doc) => {
            if (!doc.background.locked) {
                for (const key of ['x', 'y', 'width', 'depth']) doc.background[key] = mm(values[key]);
            }
            Object.assign(doc.background, { opacity: Number(values.opacity), locked: Boolean(values.locked), visible: Boolean(values.visible) });
        });
    }, 'submit');
    on('calibrate', () => {
        state.calibrate = { first: null };
        state.mode = '2d';
        byId('plan').dataset.pan = 'false';
        byId('pan').setAttribute('aria-pressed', 'false');
        render();
        status('Marca el primer punto sobre el fondo del plano.');
    });

    load().then(refreshStock).catch((e) => status(e.message, true));
}
