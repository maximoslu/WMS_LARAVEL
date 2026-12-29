export const stateColors = {
    free: '#50cdb9', occupied: '#72a9fb', reserved: '#f1cc6c',
    blocked: '#f47c83', quarantine: '#bc9bf4', unknown: '#738997',
};

const structureColors = { zone: '#263f51', aisle: '#467080', rack: '#647a8a', dock: '#447d80' };
const elementColors = { 'floor-aisle': '#73a77d', 'rack-aisle': '#629bd8', traffic: '#d1b468', wall: '#bc9f95' };
const gridSize = 2000;
const floorStorage = new Set(['floor-aisle', 'floor']);

export class WarehouseScene {
    constructor(canvas, onPick) {
        this.canvas = canvas;
        this.context = canvas.getContext('2d');
        this.onPick = onPick;
        this.mode = '2d';
        this.angle = Math.PI / 5;
        this.structure = true;
        this.camera = { x: 0, y: 0, zoom: 1 };
        this.picks = [];
        new ResizeObserver(() => this.draw()).observe(canvas);

        canvas.addEventListener('pointerdown', (event) => {
            if (event.button !== 0 || this.pointer) return;
            this.pointer = { id: event.pointerId, x: event.offsetX, y: event.offsetY, px: event.offsetX, py: event.offsetY, moved: false };
            canvas.setPointerCapture(event.pointerId);
        });
        canvas.addEventListener('pointermove', (event) => {
            const pointer = this.pointer;
            if (pointer?.id !== event.pointerId) return;
            if (!pointer.moved && Math.hypot(event.offsetX - pointer.x, event.offsetY - pointer.y) < 4) return;
            pointer.moved = true;
            this.pan(event.offsetX - pointer.px, event.offsetY - pointer.py);
            pointer.px = event.offsetX;
            pointer.py = event.offsetY;
        });
        canvas.addEventListener('pointerup', (event) => {
            if (this.pointer?.id !== event.pointerId) return;
            if (!this.pointer.moved) this.pick(event.offsetX, event.offsetY, event);
            this.pointer = null;
        });
        canvas.addEventListener('lostpointercapture', () => { this.pointer = null; });
        canvas.addEventListener('wheel', (event) => {
            event.preventDefault();
            this.zoom(event.deltaY < 0 ? 1.15 : 1 / 1.15, event.offsetX, event.offsetY);
        }, { passive: false });
        canvas.addEventListener('keydown', (event) => {
            const arrows = { ArrowLeft: [30, 0], ArrowRight: [-30, 0], ArrowUp: [0, 30], ArrowDown: [0, -30] };
            if (arrows[event.key]) this.pan(...arrows[event.key]);
            else if (['+', '='].includes(event.key)) this.zoom(1.25);
            else if (event.key === '-') this.zoom(0.8);
            else return;
            event.preventDefault();
        });
    }

    pan(x, y) {
        this.camera.x += x;
        this.camera.y += y;
        this.draw();
    }

    zoom(factor, x = this.canvas.clientWidth / 2, y = this.canvas.clientHeight / 2) {
        const previous = this.camera.zoom;
        this.camera.zoom = Math.max(0.45, Math.min(7, previous * factor));
        const ratio = this.camera.zoom / previous;
        this.camera.x += (x - this.canvas.clientWidth / 2 - this.camera.x) * (1 - ratio);
        this.camera.y += (y - this.canvas.clientHeight / 2 - this.camera.y) * (1 - ratio);
        this.draw();
    }

    centerOn(feature) {
        if (!this.scale) return;
        const [x, y] = this.project([
            feature.x + feature.width / 2,
            feature.y + feature.depth / 2,
            feature.z + feature.height / 2,
        ]);
        this.pan(this.canvas.clientWidth / 2 - x, this.canvas.clientHeight / 2 - y);
    }

    fit() {
        this.camera = { x: 0, y: 0, zoom: 1 };
        this.draw();
    }

    orient(mode) {
        this.mode = mode;
        this.fit();
    }

    rotate(direction) {
        this.angle += direction * Math.PI / 12;
        this.draw();
    }

    point([x, y, z]) {
        if (this.mode === '2d') return [x, y];
        const sin = Math.sin(this.angle);
        const cos = Math.cos(this.angle);
        return [x * cos - y * sin, (x * sin + y * cos) * 0.53 - z * 0.82];
    }

    project(point) {
        const [x, y] = this.point(point);
        return [x * this.scale + this.originX, y * this.scale + this.originY];
    }

    path(points) {
        const path = new Path2D();
        points.forEach((point, index) => {
            const [x, y] = this.project(point);
            if (index === 0) path.moveTo(x, y);
            else path.lineTo(x, y);
        });
        path.closePath();
        return path;
    }

    polygon(points, fill, stroke, weight = 1) {
        const path = this.path(points);
        const ctx = this.context;
        if (fill) {
            ctx.fillStyle = fill;
            ctx.fill(path);
        }
        if (stroke) {
            ctx.strokeStyle = stroke;
            ctx.lineWidth = weight;
            ctx.stroke(path);
        }
        return path;
    }

    rectangle({ x, y, width, depth }, z = 0) {
        return [[x, y, z], [x + width, y, z], [x + width, y + depth, z], [x, y + depth, z]];
    }

    pick(x, y, event) {
        const device = window.devicePixelRatio || 1;
        const hit = [...this.picks].reverse().find(({ path }) => this.context.isPointInPath(path, x * device, y * device));
        const point = this.mode === '2d' && this.scale
            ? [(x - this.originX) / this.scale, (y - this.originY) / this.scale] : null;
        this.onPick(hit?.feature ?? null, point, event);
    }

    draw() {
        const w = this.canvas.clientWidth;
        const h = this.canvas.clientHeight;
        if (!w || !h || !this.context) return;
        const ratio = window.devicePixelRatio || 1;
        if (this.canvas.width !== Math.round(w * ratio) || this.canvas.height !== Math.round(h * ratio)) {
            this.canvas.width = Math.round(w * ratio);
            this.canvas.height = Math.round(h * ratio);
        }
        const ctx = this.context;
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.clearRect(0, 0, w, h);
        ctx.fillStyle = '#0f2233';
        ctx.fillRect(0, 0, w, h);
        this.picks = [];

        const geometry = this.geometry;
        if (!geometry) {
            this.scale = null;
            ctx.fillStyle = '#c9deeb';
            ctx.font = '600 14px system-ui';
            ctx.textAlign = 'center';
            ctx.fillText('No hay un plano configurado para esta nave', w / 2, h / 2);
            return;
        }

        const floor = this.rectangle({ x: 0, y: 0, width: geometry.width, depth: geometry.depth });
        const bounds = [...floor, ...floor.map(([x, y]) => [x, y, geometry.height])].map((point) => this.point(point));
        const xs = bounds.map(([x]) => x);
        const ys = bounds.map(([, y]) => y);
        const padding = Math.min(38, w * 0.09, h * 0.12);
        this.scale = Math.min((w - padding * 2) / Math.max(1, Math.max(...xs) - Math.min(...xs)),
            (h - padding * 2) / Math.max(1, Math.max(...ys) - Math.min(...ys))) * this.camera.zoom;
        this.originX = w / 2 + this.camera.x - (Math.min(...xs) + Math.max(...xs)) / 2 * this.scale;
        this.originY = h / 2 + this.camera.y - (Math.min(...ys) + Math.max(...ys)) / 2 * this.scale;

        this.polygon(floor, '#183245', '#557b8e');
        if (this.structure) {
            this.fillStructure(geometry, ['zone', 'aisle', 'dock']);
        }
        this.grid(geometry);
        if (this.structure) this.fillStructure(geometry, ['rack']);

        const slots = geometry.features.filter((feature) => feature.type === 'slot' && this.slotVisible(feature));
        if (this.mode === '3d') {
            const depth = (item) => (item.x + item.width / 2) * Math.sin(this.angle) + (item.y + item.depth / 2) * Math.cos(this.angle);
            slots.sort((a, b) => depth(a) - depth(b) || a.z - b.z);
        } else {
            slots.sort((a, b) => b.z - a.z);
        }

        slots.forEach((feature) => this.drawSlot(feature));
        if (this.structure) this.drawStructureLabels(geometry);
        this.drawReplay(slots);
    }

    grid({ width, depth }) {
        const size = Math.max(gridSize, Math.ceil(Math.max(width, depth) / 80 / gridSize) * gridSize);
        const ctx = this.context;
        ctx.strokeStyle = '#6f9ca425';
        ctx.lineWidth = 1;
        ctx.beginPath();
        const line = (a, b) => { ctx.moveTo(...this.project(a)); ctx.lineTo(...this.project(b)); };
        for (let x = size; x < width; x += size) line([x, 0, 0], [x, depth, 0]);
        for (let y = size; y < depth; y += size) line([0, y, 0], [width, y, 0]);
        ctx.stroke();
    }

    fillStructure(geometry, types) {
        const shelves = new Map();
        if (this.mode === '3d' && types.includes('rack')) {
            for (const feature of geometry.features) {
                if (feature.type !== 'slot' || !feature.object) continue;
                if (!shelves.has(feature.object)) shelves.set(feature.object, new Set());
                shelves.get(feature.object).add(feature.z);
            }
        }
        for (const feature of geometry.features.filter(({ type }) => types.includes(type))) {
            const z = this.mode === '3d' ? feature.z : 0;
            const color = elementColors[feature.element] ?? structureColors[feature.type];
            const highlight = this.issues?.has(feature.object) ? '#ff8e88' : this.selectedObjects?.has(feature.object) ? '#dcf6ff' : color;
            const path = this.polygon(this.rectangle(feature, z), color + '54', highlight);
            if (this.pickStructure) this.picks.push({ path, feature });
            if (this.mode === '3d' && feature.type === 'rack' && feature.height > 0) {
                this.frame(feature, shelves.get(feature.object), highlight);
            }
            if (this.mode === '3d' && (feature.element === 'wall' || floorStorage.has(feature.element)) && feature.height > 0) {
                const top = this.rectangle(feature, z + feature.height);
                const base = this.rectangle(feature, z);
                this.polygon(top, color, highlight);
                for (const [i, j] of [[0, 1], [1, 2], [2, 3], [3, 0]]) {
                    this.polygon([base[i], base[j], top[j], top[i]], color + '78', highlight);
                }
            }
        }
    }

    drawStructureLabels(geometry) {
        for (const feature of geometry.features) {
            const storage = floorStorage.has(feature.element);
            const name = storage ? feature.display_name || feature.name || feature.label : feature.label;
            if (!name || (feature.type === 'slot' && !storage)) continue;
            const span = Math.max(feature.width, feature.depth) * this.scale;
            if (span < 37) continue;
            const raised = storage || ['rack', 'wall'].includes(feature.element ?? feature.type);
            const z = this.mode === '3d' ? feature.z + (raised ? feature.height + 350 : 0) : 0;
            const code = storage && feature.location_id ? feature.code || feature.label : feature.element_code;
            const label = code && code !== name ? code + ' · ' + name : name;
            this.label(label, [feature.x + feature.width / 2, feature.y + feature.depth / 2, z],
                '#f0f7fc', Math.max(108, span * 0.84), 11, '#0f2233');
        }
    }

    frame(feature, levels = [], color = '#678797') {
        const floor = this.rectangle(feature, feature.z);
        const top = this.rectangle(feature, feature.z + feature.height);
        this.polygon(top, null, color, 1.5);
        for (const z of levels) {
            this.polygon(this.rectangle(feature, z), null, color, 1.25);
        }
        const ctx = this.context;
        ctx.strokeStyle = color;
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        floor.forEach((point, index) => {
            ctx.moveTo(...this.project(point));
            ctx.lineTo(...this.project(top[index]));
        });
        ctx.stroke();
    }

    drawSlot(feature) {
        const ctx = this.context;
        const paint = this.paint(feature);
        const selected = this.selected != null && this.selected === feature.location_id;
        const stroke = this.issues?.has(feature.object) ? '#ff8e88' : selected ? '#f5ffff' : '#102232';
        ctx.globalAlpha = paint.dim ? 0.22 : 1;
        const surface = this.rectangle(feature, this.mode === '3d' ? feature.z + feature.height : 0);
        if (this.mode === '3d' && feature.height > 0) {
            const base = this.rectangle(feature, feature.z);
            const faces = [0, 1, 2, 3].filter((i) => {
                const from = this.point(surface[i]);
                const to = this.point(surface[(i + 1) % 4]);
                return to[0] < from[0];
            });
            for (const i of faces) {
                const j = (i + 1) % 4;
                const face = this.polygon([surface[i], surface[j], base[j], base[i]], paint.color + '78', stroke);
                this.picks.push({ path: face, feature });
            }
        }
        const top = this.polygon(surface, paint.color, stroke, selected ? 2 : 1);
        this.picks.push({ path: top, feature });

        if (!(this.structure && floorStorage.has(feature.element)) && feature.width * this.scale > 23 && (!paint.dim || selected) && (!this.detailLabels || this.detailLabels(feature))) {
            this.label(paint.label, [feature.x + feature.width / 2, feature.y + feature.depth / 2, surface[0][2]],
                '#12253a', feature.width * this.scale * 0.78, feature.width * this.scale > 60 ? 10 : 8);
        }
        ctx.globalAlpha = 1;
    }

    label(label, position, color, width, size, outline = null) {
        const ctx = this.context;
        const [x, y] = this.project(position);
        ctx.fillStyle = color;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.font = '650 ' + size + 'px system-ui';
        if (outline) {
            ctx.strokeStyle = outline;
            ctx.lineWidth = 3;
            ctx.strokeText(label, x, y, width);
        }
        ctx.fillText(label, x, y, width);
    }

    drawReplay(slots) {
        if (!this.replay) return;
        const location = (id) => slots.find(({ location_id }) => id === location_id);
        const center = (slot) => this.project([slot.x + slot.width / 2, slot.y + slot.depth / 2,
            this.mode === '3d' ? slot.z + slot.height : 0]);
        const start = location(this.replay.from);
        const end = location(this.replay.to) ?? location(this.replay.location);
        const ctx = this.context;
        ctx.strokeStyle = '#fff';
        ctx.lineWidth = 3;
        ctx.setLineDash([6, 5]);
        if (start && end && start !== end) {
            ctx.beginPath();
            ctx.moveTo(...center(start));
            ctx.lineTo(...center(end));
            ctx.stroke();
        }
        ctx.setLineDash([]);
        for (const slot of new Set([start, end].filter(Boolean))) {
            ctx.beginPath();
            ctx.arc(...center(slot), 8, 0, Math.PI * 2);
            ctx.stroke();
        }
    }
}
