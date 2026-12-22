import { stateColors } from '../warehouse-visual/scene.js';
import { metric, rect } from './layout.js';

const colors = {
    aisle: '#38677f', 'floor-aisle': '#72a372', 'rack-aisle': '#678fb8', wall: '#bc9f95',
    rack: '#5295cf', floor: '#58a2a3', receipt: '#9884d8', dispatch: '#6a8cc7',
    dock: '#67bbbf', obstacle: '#d06672', traffic: '#d2ad60', quarantine: '#b991e9', free: '#5d9d90', slot: '#85a9af',
};

export class PlanCanvas {
    constructor(canvas, background, callbacks) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.background = background;
        this.callbacks = callbacks;
        this.camera = { x: 0, y: 0, zoom: 1 };
        this.observer = new ResizeObserver(() => this.draw());
        this.observer.observe(canvas);

        canvas.addEventListener('wheel', (event) => {
            if (!this.data?.width) return;
            event.preventDefault();
            const p = this.screen(event);
            this.zoom(event.deltaY < 0 ? 1.18 : 1 / 1.18, p);
        }, { passive: false });
        canvas.addEventListener('dragover', (event) => { if (this.data?.width) event.preventDefault(); });
        canvas.addEventListener('drop', (event) => {
            event.preventDefault();
            if (this.data?.width) this.callbacks.drop(event.dataTransfer.getData('text/plain'), this.world(this.screen(event)));
        });
        canvas.addEventListener('pointerdown', (event) => {
            if (![0, 1].includes(event.button) || !this.data?.width || this.drag) return;
            const screen = this.screen(event);
            const world = this.world(screen);
            const pan = this.canvas.dataset.pan === 'true' || event.button === 1;
            this.drag = { id: event.pointerId, screen, world, pan, current: screen, moved: false };
            if (!pan) {
                this.drag.target = this.callbacks.pick(world, event, this.scale);
            }
            this.canvas.setPointerCapture(event.pointerId);
        });
        canvas.addEventListener('pointermove', (event) => {
            if (!this.scale || !this.data?.width) return;
            const screen = this.screen(event);
            this.callbacks.hover(this.world(screen));
            const drag = this.drag;
            if (!drag || drag.id !== event.pointerId) return;
            if (!drag.moved && Math.hypot(screen.x - drag.screen.x, screen.y - drag.screen.y) < 3) return;
            drag.moved = true;
            if (drag.pan) {
                this.camera.x += screen.x - drag.current.x;
                this.camera.y += screen.y - drag.current.y;
            } else if (drag.target) {
                const p = this.world(screen);
                this.callbacks.move(drag.target, p.x - drag.world.x, p.y - drag.world.y);
            }
            drag.current = screen;
            this.draw();
        });
        const finish = (event) => {
            if (this.drag?.id !== event.pointerId) return;
            const previous = this.drag;
            this.drag = null;
            if (previous.moved && previous.target) this.callbacks.commit(previous.target);
        };
        canvas.addEventListener('pointerup', finish);
        canvas.addEventListener('pointercancel', finish);
        canvas.addEventListener('lostpointercapture', finish);
    }

    screen(event) {
        const bounds = this.canvas.getBoundingClientRect();
        return { x: event.clientX - bounds.left, y: event.clientY - bounds.top };
    }

    world(point) {
        if (this.turn) return { x: (this.originY - point.y) / this.scale, y: (point.x - this.originX) / this.scale };
        return { x: (point.x - this.originX) / this.scale, y: (point.y - this.originY) / this.scale };
    }

    project(x, y) {
        return this.turn ? [this.originX + y * this.scale, this.originY - x * this.scale]
            : [this.originX + x * this.scale, this.originY + y * this.scale];
    }

    screenRect(rect) {
        const [x0, y0] = this.project(rect.x, rect.y);
        const [x1, y1] = this.project(rect.x + rect.width, rect.y + rect.depth);
        return [Math.min(x0, x1), Math.min(y0, y1), Math.abs(x1 - x0), Math.abs(y1 - y0)];
    }

    fit() {
        this.camera = { x: 0, y: 0, zoom: 1 };
        this.draw();
    }

    zoom(factor, point = { x: this.canvas.clientWidth / 2, y: this.canvas.clientHeight / 2 }) {
        const old = this.camera.zoom;
        this.camera.zoom = Math.max(.45, Math.min(20, old * factor));
        const ratio = this.camera.zoom / old;
        this.camera.x += (point.x - this.canvas.clientWidth / 2 - this.camera.x) * (1 - ratio);
        this.camera.y += (point.y - this.canvas.clientHeight / 2 - this.camera.y) * (1 - ratio);
        this.draw();
    }

    draw() {
        const { canvas, ctx } = this;
        const w = canvas.clientWidth;
        const h = canvas.clientHeight;
        if (!w || !h) return;
        const ratio = window.devicePixelRatio || 1;
        if (canvas.width !== Math.round(w * ratio) || canvas.height !== Math.round(h * ratio)) {
            canvas.width = Math.round(w * ratio);
            canvas.height = Math.round(h * ratio);
        }
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.clearRect(0, 0, w, h);
        const plan = this.data;
        if (!plan?.width || !plan.depth) {
            ctx.fillStyle = '#c9deeb';
            ctx.font = '600 15px system-ui';
            ctx.textAlign = 'center';
            ctx.fillText('Introduce las medidas de la nave para empezar', w / 2, h / 2);
            return;
        }
        this.turn = this.viewTurn ?? (plan.depth > plan.width && w > h);
        const spanX = this.turn ? plan.depth : plan.width;
        const spanY = this.turn ? plan.width : plan.depth;
        this.scale = Math.min((w - 60) / spanX, (h - 62) / spanY) * this.camera.zoom;
        const width = spanX * this.scale;
        const depth = spanY * this.scale;
        this.originX = (w - width) / 2 + this.camera.x;
        this.originY = (h - depth) / 2 + this.camera.y + (this.turn ? depth : 0);
        const x = this.originX;
        const y = this.originY - (this.turn ? depth : 0);
        const visible = plan.background?.visible;
        this.background.hidden = !visible;
        if (visible && this.background.firstElementChild) {
            const bg = plan.background;
            const [bx, by] = this.project(bg.x, bg.y);
            Object.assign(this.background.firstElementChild.style, {
                left: bx + 'px', top: by + 'px', transform: this.turn ? 'rotate(-90deg)' : 'none',
                width: bg.width * this.scale + 'px', height: bg.depth * this.scale + 'px', opacity: bg.opacity / 100,
            });
        }
        ctx.fillStyle = visible ? '#1b354655' : '#1a3749';
        ctx.fillRect(x, y, width, depth);
        ctx.strokeStyle = '#8badbd';
        ctx.lineWidth = 1.4;
        ctx.strokeRect(x, y, width, depth);
        this.grid(x, y, spanX, spanY, w, h);
        for (const object of plan.objects) {
            const [left, top, span, run] = this.screenRect(rect(object));
            const color = colors[object.type] ?? colors.free;
            ctx.fillStyle = color + '64';
            ctx.fillRect(left, top, span, run);
            ctx.strokeStyle = this.issues?.has(object.id) ? '#ff8e88' : color;
            ctx.lineWidth = this.issues?.has(object.id) ? 3 : 1;
            ctx.strokeRect(left, top, span, run);
            const feature = this.structures.get(object.id);
            if (Math.max(span, run) > 27 && Math.min(span, run) > 7) {
                ctx.save();
                ctx.translate(left + span / 2, top + run / 2);
                if (run > span * 1.6) ctx.rotate(-Math.PI / 2);
                ctx.font = '700 11px system-ui';
                ctx.fillStyle = '#f2f8fc';
                ctx.strokeStyle = '#102331';
                ctx.lineWidth = 3;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                const label = feature?.element_code ? feature.element_code + ' · ' + object.label : object.label;
                ctx.strokeText(label, 0, 0, Math.max(span, run) - 5);
                ctx.fillText(label, 0, 0, Math.max(span, run) - 5);
                ctx.restore();
            }
        }
        if (this.slotsVisible) {
            for (const slot of this.geometry.features.filter((f) => f.type === 'slot' && f.level === '01')) {
                const [left, top, span, run] = this.screenRect(slot);
                ctx.globalAlpha = this.callbacks.visible(slot) ? .65 : .16;
                ctx.fillStyle = stateColors[this.callbacks.state(slot)];
                ctx.fillRect(left + 1, top + 1, Math.max(0, span - 2), Math.max(0, run - 2));
            }
            ctx.globalAlpha = 1;
        }
        for (const object of plan.objects.filter((item) => this.selection.has(item.id))) {
            const box = rect(object);
            const [left, top, span, run] = this.screenRect(box);
            const handle = this.project(box.x + box.width, box.y + box.depth);
            ctx.strokeStyle = '#d7fcf4';
            ctx.lineWidth = 2;
            ctx.strokeRect(left, top, span, run);
            ctx.fillStyle = '#d7fcf4';
            ctx.fillRect(handle[0] - 4, handle[1] - 4, 8, 8);
        }
        if (this.calibration) {
            const point = this.calibration;
            ctx.beginPath();
            ctx.arc(...this.project(point.x, point.y), 5, 0, Math.PI * 2);
            ctx.fillStyle = '#ffc579';
            ctx.fill();
        }
    }

    grid(x, y, width, depth, w, h) {
        const ctx = this.ctx;
        const step = [250, 500, 1000, 2000, 5000, 10000, 20000, 50000, 100000].find((s) => s * this.scale >= 27) ?? 100000;
        ctx.font = '10px system-ui';
        ctx.fillStyle = '#a4bfcd';
        for (let offset = 0; offset <= width; offset += step) {
            const xx = x + offset * this.scale;
            if (xx < 0 || xx > w) continue;
            ctx.fillRect(xx, y - 5, 1, 5);
            ctx.textAlign = 'center';
            ctx.fillText(metric(offset / 1000), xx, y - 9);
        }
        for (let offset = 0; offset <= depth; offset += step) {
            const yy = y + offset * this.scale;
            if (yy < 0 || yy > h) continue;
            ctx.fillRect(x - 5, yy, 5, 1);
            ctx.textAlign = 'end';
            ctx.fillText(metric((this.turn ? depth - offset : offset) / 1000), x - 8, yy + 3);
        }
        ctx.strokeStyle = '#adc3ce28';
        ctx.lineWidth = 1;
        ctx.beginPath();
        for (let offset = step; offset < width; offset += step) {
            const at = x + offset * this.scale;
            ctx.moveTo(at, y);
            ctx.lineTo(at, y + depth * this.scale);
        }
        for (let offset = step; offset < depth; offset += step) {
            const at = y + offset * this.scale;
            ctx.moveTo(x, at);
            ctx.lineTo(x + width * this.scale, at);
        }
        ctx.stroke();
    }
}
