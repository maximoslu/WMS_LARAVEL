function indexUnique(rows, key) {
    const index = new Map();
    for (const row of rows) {
        const code = row[key]?.trim().toUpperCase();
        if (code) index.set(code, index.has(code) ? null : row);
    }
    return index;
}

export function matchLocationPairs(text, locations, slots, current) {
    const byExisting = indexUnique(locations, 'code');
    const byPlan = indexUnique(slots, 'code');
    const links = new Map(current.map((link) => [link.key, link.location_id]));
    const assigned = new Set(links.values());
    const lines = text.split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
    if (!lines.length || lines.length > 2500) throw new Error('Introduce entre 1 y 2.500 equivalencias.');
    for (const [i, line] of lines.entries()) {
        const [from, to, extra] = line.split(';').map((code) => code.trim().toUpperCase());
        const location = byExisting.get(from);
        const slot = byPlan.get(to);
        if (extra !== undefined || !location || !slot) {
            throw new Error('Fila ' + (i + 1) + ': indica un código existente y una posición única del plano separados por punto y coma.');
        }
        if (links.get(slot.key) === location.id) continue;
        if (links.has(slot.key) || assigned.has(location.id)) {
            throw new Error('Fila ' + (i + 1) + ': uno de los extremos ya está vinculado. Revísalo en el plano.');
        }
        links.set(slot.key, location.id);
        assigned.add(location.id);
    }
    return Array.from(links, ([key, location_id]) => ({ key, location_id }));
}

export function removePlanObjects(document, objects, retiredLocations = []) {
    const removed = new Set(objects);
    const retired = new Set(retiredLocations);
    const retiredKeys = new Set(document.links.filter(({ location_id }) => retired.has(location_id)).map(({ key }) => key));
    const keep = (key) => !removed.has(key.split(':')[0]) && !retiredKeys.has(key);
    document.objects = document.objects.filter(({ id }) => !removed.has(id));
    document.links = document.links.filter(({ key }) => keep(key));
    if (document.overrides) document.overrides = document.overrides.filter(({ key }) => keep(key));
    if (document.excluded_slots) document.excluded_slots = document.excluded_slots.filter(keep);
    return document;
}

export function putOverride(document, key, values) {
    const items = (document.overrides || []).filter((entry) => entry.key !== key);
    if (values.code || values.name) items.push({ key, code: values.code || null, name: values.name || null });
    document.overrides = items;
}
