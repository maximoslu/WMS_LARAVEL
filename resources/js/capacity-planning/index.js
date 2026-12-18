import '../../css/capacity-planning.css';
import { WarehouseScene } from '../warehouse-visual/scene';

const form = document.querySelector('[data-capacity-form]');
const results = document.querySelector('[data-capacity-results]');
const byId = (id) => document.getElementById('cp-' + id);

if (form) initProfile();
if (results) initMap();

function initProfile() {
    const client = byId('client');
    const item = byId('item');
    let counter = 0;
    async function readItems(selected) {
        const request = ++counter;
        item.replaceChildren(new Option('Sin artículo', ''));
        if (!client.value) return;
        try {
            const response = await fetch(form.dataset.itemsUrl + '/clientes/' + client.value + '/articulos', { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const options = await response.json();
            if (request !== counter) return;
            item.append(...options.map(({ id, sku, description }) => new Option(sku + ' · ' + (description ?? ''), id)));
            if (selected) item.value = selected;
        } catch {
            if (request === counter) byId('profile-status').textContent = 'No se pudieron consultar los artículos de ese cliente.';
        }
    }
    client.addEventListener('change', () => readItems());
    readItems(item.dataset.selected);
}

function initMap() {
    const sites = JSON.parse(byId('sites').textContent);
    const reasons = JSON.parse(byId('reasons').textContent);
    const site = byId('site');
    const location = byId('location');
    const level = byId('level');
    const selected = () => sites[Number(site.value)];
    const number = new Intl.NumberFormat('es-ES', { maximumFractionDigits: 2 });
    const scene = new WarehouseScene(byId('canvas'), (feature) => {
        if (feature) selectSlot(feature.location_id, feature);
    });
    let measured = null;

    scene.paint = (feature) => {
        const info = selected().locations[feature.location_id];
        if (!info) return { color: '#728291', label: feature.label };
        const color = info.projected ? '#50cdb9' : info.available ? '#83b5fa'
            : ['unknown', 'unidentified'].includes(info.reason) ? '#728291' : '#f7898d';
        return { color, label: info.code };
    };
    scene.slotVisible = (feature) => level.value === '' || Number(level.value) === feature.z;

    function selectSlot(id, feature) {
        const info = selected().locations[id];
        scene.selected = id;
        location.value = id === null ? '' : String(id);
        const box = byId('slot');
        if (!info) {
            box.textContent = 'Selecciona un hueco para ver su capacidad y restricciones.';
        } else {
            const title = document.createElement('div');
            title.className = 'cp-slot-title';
            title.textContent = info.code + ' · ' + info.zone;
            const metrics = document.createElement('p');
            metrics.textContent = 'Ocupadas identificadas: ' + (info.observed ?? 'sin determinar') + ' · acreditadas: ' +
                (info.accredited ?? 'sin acreditar') + ' · disponibles: ' + info.available + ' · asignadas: ' + info.projected;
            const restriction = document.createElement('p');
            restriction.textContent = (reasons[info.reason] ?? info.reason) +
                (feature ? ' · cota ' + number.format(feature.z / 1000) + ' m · altura ' + number.format(feature.height / 1000) + ' m' : ' · sin coordenadas');
            box.replaceChildren(title, metrics, restriction);
        }

        if (measured && feature) {
            measured.push(feature);
            byId('distance').textContent = 'Selecciona un segundo hueco.';
            if (measured.length === 2) {
                const [a, b] = measured;
                const x = Math.abs(a.x + a.width / 2 - b.x - b.width / 2);
                const y = Math.abs(a.y + a.depth / 2 - b.y - b.depth / 2);
                byId('distance').textContent = number.format((x + y) / 1000) + ' m de referencia ortogonal en planta. Transitabilidad sin verificar.';
                measured = null;
            }
        }
        scene.draw();
    }

    function chooseLevel() {
        const heights = [...new Set((scene.geometry?.features ?? []).filter(({ type }) => type === 'slot').map(({ z }) => z))].sort((a, b) => a - b);
        level.replaceChildren(new Option('Todos', ''), ...heights.map((height) => new Option(number.format(height / 1000) + ' m', height)));
        if (scene.mode === '2d' && heights.length > 1) level.value = String(heights[0]);
    }

    function chooseSite() {
        const current = selected();
        scene.geometry = current.plan?.geometry;
        byId('source').textContent = current.plan
            ? (current.plan.scenario ? 'Distribución hipotética · ' + current.plan.scenario : 'Plano WMS · ' + current.plan.geometry.source)
                + ' · versión ' + current.plan.version
            : 'No hay geometría para esta nave. La capacidad acreditada se consulta en la tabla.';
        location.replaceChildren(new Option('Selecciona un hueco', ''), ...Object.values(current.locations)
            .sort((a, b) => a.code.localeCompare(b.code, 'es', { numeric: true }))
            .map(({ id, code }) => new Option(code, id)));
        for (const section of document.querySelectorAll('[data-site-detail]')) section.hidden = section.dataset.siteDetail !== site.value;
        measured = null;
        byId('distance').textContent = '';
        chooseLevel();
        selectSlot(null, null);
        scene.fit();
    }

    function orient(mode) {
        byId('2d').setAttribute('aria-pressed', String(mode === '2d'));
        byId('3d').setAttribute('aria-pressed', String(mode === '3d'));
        byId('rotate').hidden = mode === '2d';
        scene.orient(mode);
        chooseLevel();
        scene.draw();
    }

    byId('2d').addEventListener('click', () => orient('2d'));
    byId('3d').addEventListener('click', () => orient('3d'));
    byId('rotate').addEventListener('click', () => scene.rotate(1));
    byId('zoom-in').addEventListener('click', () => scene.zoom(1.25));
    byId('zoom-out').addEventListener('click', () => scene.zoom(0.8));
    byId('fit').addEventListener('click', () => scene.fit());
    byId('measure').addEventListener('click', () => {
        if (!scene.geometry) {
            byId('distance').textContent = 'La nave necesita coordenadas para medir.';
            return;
        }
        measured = [];
        byId('distance').textContent = 'Selecciona dos huecos con coordenadas.';
    });
    level.addEventListener('change', () => scene.draw());
    site.addEventListener('change', chooseSite);
    location.addEventListener('change', () => {
        const id = Number(location.value) || null;
        const feature = scene.geometry?.features.find(({ location_id }) => location_id === id);
        if (feature && level.value !== '') level.value = String(feature.z);
        selectSlot(id, feature);
    });
    chooseSite();
}
