import assert from 'node:assert/strict';
import test from 'node:test';
import { createCameraScanner, inspectCamera } from '../../../resources/js/scan/camera.js';

const image = rawValue => ({ rawValue, format: 'code_39' });

function laboratory({ frames = [], formats = ['code_39', 'aztec', 'code_128'], permission, playError } = {}) {
    const track = Object.assign(new EventTarget(), {
        stops: 0,
        stop() { this.stops++; },
    });
    const stream = { getTracks: () => [track], getVideoTracks: () => [track] };
    const video = {
        readyState: 2,
        srcObject: null,
        pauses: 0,
        pause() { this.pauses++; },
        async play() { if (playError) { throw playError; } },
    };
    const timers = new Map();
    const constraints = [];
    const reads = [];
    const states = [];
    let timerId = 0;

    const platform = {
        isSecureContext: true,
        BarcodeDetector: class {
            static async getSupportedFormats() { return formats; }
            async detect() {
                const frame = frames.shift() ?? [];
                if (frame instanceof Error) {
                    throw frame;
                }
                return frame;
            }
        },
        navigator: {
            mediaDevices: {
                async getUserMedia(request) {
                    constraints.push(request);
                    return permission ? permission(stream) : stream;
                },
            },
        },
        setTimeout(callback) {
            timers.set(++timerId, callback);
            return timerId;
        },
        clearTimeout(id) { timers.delete(id); },
    };

    return {
        video, platform, constraints, reads, states, track, stream, timers,
        camera: createCameraScanner({
            video,
            platform,
            onRead: (raw, metadata) => reads.push({ raw, ...metadata }),
            onState: state => states.push(state),
        }),
        async frame() {
            const [id, callback] = timers.entries().next().value;
            timers.delete(id);
            await callback();
        },
    };
}

test('detecta restricciones y formatos sin solicitar acceso a cámara', async () => {
    for (const [platform, reason] of [
        [{}, 'insecure-context'],
        [{ isSecureContext: true }, 'unsupported'],
        [laboratory({ formats: ['aztec'] }).platform, 'unsupported-format'],
    ]) {
        assert.deepEqual(await inspectCamera(platform), { available: false, reason });
    }

    const lab = laboratory();
    assert.deepEqual(await inspectCamera(lab.platform), { available: true, formats: ['code_39', 'code_128'] });
    assert.equal(lab.constraints.length, 0);
});

test('la alternativa se informa si falta navegador compatible, sin pedir cámara', async () => {
    const lab = laboratory({ formats: [] });
    await lab.camera.start();
    assert.deepEqual(lab.states.at(-1), { state: 'unavailable', reason: 'unsupported-format' });
    assert.equal(lab.constraints.length, 0);
});

for (const [errorName, reason] of [
    ['NotAllowedError', 'permission-denied'],
    ['NotFoundError', 'no-camera'],
    ['NotReadableError', 'camera-busy'],
]) {
    test(`distingue ${errorName} y ofrece alternativa manual`, async () => {
        const lab = laboratory({ permission: async () => { throw new DOMException('Error simulado', errorName); } });
        await lab.camera.start();
        assert.deepEqual(lab.states.at(-1), { state: 'error', reason });
        assert.equal(lab.video.srcObject, null);
        assert.equal(lab.timers.size, 0);
    });
}

test('un código sostenido se entrega una sola vez; una lectura diferente pasa de inmediato', async () => {
    const lab = laboratory({ frames: [
        [image('000A')], [image('000A')], [], [image('000A')], [image('000B')], [], [], [image('000B')],
    ] });
    await lab.camera.start();
    await lab.camera.start();
    assert.deepEqual(lab.constraints, [{ video: { facingMode: { ideal: 'environment' } }, audio: false }]);
    for (let index = 0; index < 8; index++) {
        await lab.frame();
    }
    assert.deepEqual(lab.reads.map(read => read.raw), ['000A', '000B', '000B']);
    assert.equal(lab.reads[0].source, 'camera');
    assert.equal(lab.reads[0].format, 'code_39');
    lab.camera.stop();
    assert.equal(lab.track.stops, 1);
    assert.equal(lab.video.srcObject, null);
    assert.equal(lab.timers.size, 0);
});

test('evita seleccionar arbitrariamente un código cuando hay varios', async () => {
    const lab = laboratory({ frames: [[image('A'), image('B')], [image('B')]] });
    await lab.camera.start();
    await lab.frame();
    assert.equal(lab.states.at(-1).state, 'multiple-codes');
    assert.deepEqual(lab.reads, []);
    await lab.frame();
    assert.equal(lab.states.at(-1).state, 'scanning');
    assert.equal(lab.reads[0].raw, 'B');
    lab.camera.stop();
});

test('la cámara se libera al fallar la detección o al terminar la pista', async () => {
    const failed = laboratory({ frames: [new Error('detector desconectado')] });
    await failed.camera.start();
    await failed.frame();
    assert.deepEqual(failed.states.at(-1), { state: 'error', reason: 'detection-failed' });
    assert.equal(failed.track.stops, 1);
    assert.equal(failed.video.srcObject, null);

    const ended = laboratory();
    await ended.camera.start();
    ended.track.dispatchEvent(new Event('ended'));
    assert.deepEqual(ended.states.at(-1), { state: 'error', reason: 'camera-ended' });
    assert.equal(ended.track.stops, 1);
});

test('si se detiene durante el permiso, una pista que llegue después se cierra sin mostrarla', async () => {
    let grant;
    const lab = laboratory({ permission: stream => new Promise(resolve => { grant = () => resolve(stream); }) });
    const starting = lab.camera.start();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(lab.states.at(-1).state, 'requesting-permission');
    lab.camera.stop();
    grant();
    await starting;
    assert.equal(lab.states.at(-1).state, 'stopped');
    assert.equal(lab.track.stops, 1);
    assert.equal(lab.video.srcObject, null);
});

test('detener con una detección en curso ignora el resultado tardío', async () => {
    let resolveFrame;
    const lab = laboratory({ frames: [new Promise(resolve => { resolveFrame = resolve; })] });
    await lab.camera.start();
    const frame = lab.frame();
    lab.camera.stop();
    resolveFrame([image('000A')]);
    await frame;
    assert.deepEqual(lab.reads, []);
    assert.equal(lab.timers.size, 0);
});

test('una vista previa que no se puede reproducir también libera la cámara', async () => {
    const lab = laboratory({ playError: new Error('vídeo no disponible') });
    await lab.camera.start();
    assert.deepEqual(lab.states.at(-1), { state: 'error', reason: 'camera-error' });
    assert.equal(lab.track.stops, 1);
    assert.equal(lab.video.srcObject, null);
});
