export const mm = (value) => Math.round(Number(value) * 1000);
export const m = (value) => value === null || value === undefined ? '' : value / 1000;
export const metric = (value) => new Intl.NumberFormat('es-ES', { maximumFractionDigits: 3 }).format(value);
export const uid = () => crypto.randomUUID();
const pad = (value) => String(value).padStart(2, '0');
const codePiece = (text) => String(text).toUpperCase().replace(/[^A-Z0-9]+/g, '-').replace(/^-|-$/g, '');
export const MAXIMO = 'MAXIMO';
export const floorStorage = new Set(['floor-aisle', 'floor']);
export const warehousePrefix = (code) => {
    const match = String(code).trim().match(/^(?:NAVE[ -]*|N)?0*([1-9][0-9]{0,5})(?:$|[- ])/i);
    return match ? 'N' + match[1] : '';
};
const families = {
    rack: 'E', aisle: 'C', 'floor-aisle': 'C', 'rack-aisle': 'C', traffic: 'C',
    wall: 'P', floor: 'U', slot: 'U',
};

export function numberElements(objects) {
    const used = new Map(Object.values(families).map((family) => [family, new Set()]));
    for (const object of objects) {
        const group = used.get(families[object.type]);
        if (group && object.number) group.add(Number(object.number));
    }
    const next = new Map();
    for (const object of objects) {
        const family = families[object.type];
        if (!family || object.number) continue;
        const group = used.get(family);
        let number = next.get(family) || 1;
        while (group.has(number)) number++;
        object.number = number;
        group.add(number);
        next.set(family, number + 1);
    }
}

export const dims = {
    aisle: [1800, 10000, 0], 'floor-aisle': [1800, 10000, 0], 'rack-aisle': [1800, 10000, 0],
    rack: [3000, 1000, 3500], floor: [3000, 2400, 0], wall: [3000, 200, 3000],
    receipt: [3600, 3000, 0], dispatch: [3600, 3000, 0], dock: [2700, 1500, 0],
    obstacle: [500, 500, 3000], traffic: [1600, 5000, 0], quarantine: [2400, 2000, 0],
    free: [3000, 3000, 0], slot: [1100, 1200, 1500],
};

export function rect(object, { x = 0, y = 0, width = object.width, depth = object.depth } = {}) {
    const w = object.width;
    const d = object.depth;
    const poses = [[x, y, width, depth], [d - y - depth, x, depth, width],
        [w - x - width, d - y - depth, width, depth], [y, w - x - width, depth, width]];
    const [left, top, spanX, spanY] = poses[object.turn || 0];
    return { x: object.x + left, y: object.y + top, width: spanX, depth: spanY };
}

function slotData(document, obj, key, level, position, warehouseCode, links, standardCode, overrides) {
    const tokens = { nave: codePiece(warehouseCode), calle: codePiece(obj.aisle || '00'), lado: obj.side || 'C',
        rack: codePiece(obj.label), nivel: level, posicion: position };
    const override = overrides.get(key);
    const proposal = document.pattern === MAXIMO ? standardCode
        : document.pattern.replace(/\{(\w+)\}/g, (match, token) => tokens[token] ?? match);
    const customCode = override?.code || (obj.id === key ? obj.code : null);
    return {
        key, object: obj.id, type: 'slot', element: 'slot', level, position,
        code: customCode || proposal || '', proposal: proposal || '', customCode,
        name: override?.name || (key === obj.id ? obj.label : obj.label + ' · Altura ' + Number(level) + ' · Rack ' + position),
        location_id: links.get(key) ?? null,
    };
}

export function previewGeometry(document, warehouseCode) {
    const models = new Map(document.models.map((model) => [model.id, model]));
    const links = new Map(document.links.map((link) => [link.key, link.location_id]));
    const overrides = new Map((document.overrides || []).map((entry) => [entry.key, entry]));
    const excluded = new Set(document.excluded_slots || []);
    const prefix = document.pattern === MAXIMO ? (document.prefix || warehousePrefix(warehouseCode)) : '';
    const features = [];
    for (const object of document.objects) {
        const elementCode = object.code || (prefix && families[object.type] && object.number ? prefix + families[object.type] + object.number : '');
        const box = { ...rect(object), z: object.z, height: object.height, label: object.label,
            object: object.id, element: object.type, element_code: elementCode };
        if (floorStorage.has(object.type) || object.type === 'slot') {
            features.push({ ...box, ...slotData(document, object, object.id, '01', '01', warehouseCode, links, elementCode, overrides), element: object.type });
            continue;
        }
        const type = ['rack-aisle', 'traffic'].includes(object.type) ? 'aisle' : object.type;
        features.push({ ...box, type: ['aisle', 'rack', 'dock'].includes(type) ? type : 'zone' });
        const model = object.type === 'rack' && models.get(object.model);
        if (!model || features.length + model.bays * model.positions * model.levels.length > 2500) continue;
        let z = object.z;
        const capacities = new Map((model.capacities || []).map((p) => [[p.bay, p.level, p.depth].join(':'), p.capacity]));
        model.levels.forEach((height, level) => {
            for (let bay = 0; bay < model.bays; bay++) {
                const x = Math.floor(object.width * bay / model.bays);
                for (let depth = 0; depth < model.positions; depth++) {
                    const y = Math.floor(object.depth * depth / model.positions);
                    const width = Math.floor(object.width * (bay + 1) / model.bays) - x;
                    const run = Math.floor(object.depth * (depth + 1) / model.positions) - y;
                    const key = [object.id, bay + 1, level + 1, depth + 1].join(':');
                    if (excluded.has(key)) continue;
                    const position = pad(bay + 1) + (model.positions > 1 ? '-' + pad(depth + 1) : '');
                    const code = elementCode ? elementCode + 'R' + (bay + 1) + 'H' + (level + 1)
                        + (model.positions > 1 ? 'D' + (depth + 1) : '') : '';
                    features.push({ ...rect(object, { x, y, width, depth: run }),
                        ...slotData(document, object, key, pad(level + 1), position, warehouseCode, links, code, overrides),
                        label: position + ' · N' + pad(level + 1), z, height,
                        capacity: capacities.get([bay + 1, level + 1, depth + 1].join(':')) ?? model.capacity ?? null });
                }
            }
            z += height;
        });
    }
    return { width: document.width, depth: document.depth, height: document.height, features };
}

export function makeObject(type, label, x, y, model = null, id = uid()) {
    const [width, depth, height] = model ? [model.width, model.depth, model.height] : dims[type];
    return { id, type, label, x, y, z: 0, width, depth, height, turn: 0,
        model: model?.id ?? null, aisle: '', side: 'C', direction: 'both' };
}

export function generateAisles(options, model = null, nextId = uid) {
    const { count, width, length, gap, x, y, first, orientation, direction, sides, racks, height = 0 } = options;
    if (!Number.isSafeInteger(height) || height < 0 || height > 100000) throw new Error('Revisa la altura útil.');
    if (![count, width, length, gap, x, y, first, racks].every(Number.isSafeInteger) || count < 1 || count > 100
        || racks < 1 || racks > 80 || count * racks * 2 > 900 || width < 1 || length < 1 || gap < 0 || first < 1) {
        throw new Error('Revisa la cantidad, el inicio y las medidas de las calles.');
    }
    const result = [];
    const longitudinal = orientation === 'longitudinal';
    const useModel = sides !== 'none';
    if (useModel && (!model || model.width * racks > length || (count > 1 && model.depth * (sides === 'both' ? 2 : 1) > gap))) {
        throw new Error('Elige un modelo y deja separación suficiente para las estanterías.');
    }
    for (let i = 0; i < count; i++) {
        const num = pad(first + i);
        const left = x + (longitudinal ? i * (width + gap) : 0);
        const top = y + (longitudinal ? 0 : i * (width + gap));
        const type = options.type || 'aisle';
        const labels = { 'floor-aisle': 'Calle de suelo', 'rack-aisle': 'Calle de estanterías', traffic: 'Pasillo', aisle: 'Calle' };
        result.push({ ...makeObject(type, labels[type] + ' ' + num, left, top, null, nextId()),
            width: longitudinal ? width : length, depth: longitudinal ? length : width,
            height: floorStorage.has(type) ? height : 0, aisle: num, direction });
        if (!useModel) continue;
        const rackSides = sides === 'both' ? ['I', 'D'] : [sides === 'left' ? 'I' : 'D'];
        for (const side of rackSides) {
            for (let rack = 0; rack < racks; rack++) {
                const transverse = side === 'I' ? -model.depth : width;
                const along = rack * model.width;
                result.push({ ...makeObject('rack', 'R' + pad(rack + 1),
                    left + (longitudinal ? transverse : along), top + (longitudinal ? along : transverse), model, nextId()),
                    aisle: num, side, turn: longitudinal ? 1 : 0 });
            }
        }
    }
    return result;
}

export function arrange(document, selected, axis, spacing = false) {
    const objects = document.objects.filter((object) => selected.has(object.id)).sort((a, b) => a[axis] - b[axis]);
    if (objects.length < (spacing ? 3 : 2)) return false;
    const length = axis === 'x' ? 'width' : 'depth';
    const start = objects[0][axis];
    if (!spacing) {
        objects.forEach((object) => { object[axis] = start; });
        return true;
    }
    const end = objects.at(-1)[axis] + rect(objects.at(-1))[length];
    const total = objects.reduce((sum, object) => sum + rect(object)[length], 0);
    const gap = (end - start - total) / (objects.length - 1);
    if (gap < 0) return false;
    let offset = start;
    objects.forEach((object) => {
        object[axis] = Math.round(offset);
        offset += rect(object)[length] + gap;
    });
    return true;
}

export function applyScale(background, first, second, known) {
    const distance = Math.hypot(second.x - first.x, second.y - first.y);
    if (!Number.isFinite(known) || known <= 0 || distance < 1) throw new Error('Indica dos puntos distintos y una distancia positiva.');
    const ratio = known / distance;
    return {
        ...background,
        width: Math.round(background.width * ratio),
        depth: Math.round(background.depth * ratio),
        x: Math.round(first.x + (background.x - first.x) * ratio),
        y: Math.round(first.y + (background.y - first.y) * ratio),
    };
}
