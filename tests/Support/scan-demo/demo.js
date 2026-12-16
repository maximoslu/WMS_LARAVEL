import { createCameraScanner } from '/scan/camera.js';
import { bindScanInput, createScanner } from '/scan/scanner.js';

const scanner = createScanner();
const form = document.querySelector('#scan-form');
const input = document.querySelector('#scan-value');
const status = document.querySelector('#reading-status');
const readings = document.querySelector('#readings');
const startCamera = document.querySelector('#start-camera');
const stopCamera = document.querySelector('#stop-camera');
const cameraStatus = document.querySelector('#camera-status');
const video = document.querySelector('#preview');

const samples = {
    zeros: '0000042185',
    code39: ']A0*WMS-0001020304050607080A*',
    gs1: ']C1010001234560001210LOTE-DEMO\u001d210007',
    invalid: '(01)00012345600013',
};

const invalidMessages = {
    'gs1-invalid-check-digit': 'Dígito de control GS1 incorrecto',
    'gs1-invalid-value': 'Campo GS1 con longitud o caracteres inválidos',
    'gs1-unsupported-ai': 'Identificador GS1 fuera del perfil admitido',
    'gs1-invalid-separator': 'Separador GS1 inválido',
    'invalid-logistic-unit': 'Matrícula WMS inválida',
    'invalid-code-39': 'Contenido Code 39 inválido',
};

function showReading(value, options) {
    const result = scanner.submit(value, options);
    if (result.status === 'invalid') {
        const message = invalidMessages[result.reason] ?? 'Código inválido';
        status.textContent = result.ai ? `${message} (AI ${result.ai}).` : `${message}.`;
        return;
    }
    if (result.status === 'duplicate') {
        status.textContent = 'Lectura repetida omitida.';
        return;
    }

    const { reading } = result;
    const displayed = reading.elements?.map(({ ai, value }) => `(${ai}) ${value}`).join(' · ') ?? reading.value;
    const item = document.createElement('li');
    item.textContent = displayed;
    readings.prepend(item);
    if (readings.children.length > 10) {
        readings.lastElementChild.remove();
    }
    status.textContent = 'Lectura registrada en la demostración.';
}

bindScanInput(input, value => showReading(value, { source: 'keyboard' }));
form.addEventListener('submit', event => {
    event.preventDefault();
    showReading(input.value, { source: 'manual' });
    input.value = '';
    input.focus();
});

document.querySelectorAll('[data-sample]').forEach(button => {
    button.addEventListener('click', () => {
        showReading(samples[button.dataset.sample], { source: 'manual' });
        input.focus();
    });
});

const cameraMessages = {
    checking: 'Comprobando compatibilidad.',
    'requesting-permission': 'Esperando permiso de cámara.',
    scanning: 'Acerca un código a la cámara.',
    'multiple-codes': 'Deja un solo código en la imagen.',
    stopped: 'Cámara detenida.',
    'insecure-context': 'La cámara requiere HTTPS o un origen local seguro.',
    unsupported: 'Este navegador no ofrece detección por cámara.',
    'unsupported-format': 'La detección disponible no admite los formatos del almacén.',
    'permission-denied': 'Permiso de cámara denegado.',
    'no-camera': 'No hay una cámara disponible.',
    'camera-busy': 'No se pudo acceder a la cámara.',
    'camera-ended': 'La cámara se desconectó.',
    'detection-failed': 'No se pudo leer la imagen de la cámara.',
};

const camera = createCameraScanner({
    video,
    onRead: showReading,
    onState({ state, reason }) {
        const running = ['checking', 'requesting-permission', 'scanning', 'multiple-codes'].includes(state);
        startCamera.disabled = running;
        stopCamera.disabled = !running;
        video.hidden = state !== 'scanning' && state !== 'multiple-codes';
        const message = cameraMessages[reason ?? state] ?? 'La cámara no está disponible.';
        cameraStatus.textContent = running || state === 'stopped' ? message : `${message} Puedes introducir el código arriba.`;
        if (!running) {
            input.focus();
        }
    },
});

startCamera.addEventListener('click', () => camera.start());
stopCamera.addEventListener('click', () => camera.stop());
window.addEventListener('pagehide', () => camera.stop());
