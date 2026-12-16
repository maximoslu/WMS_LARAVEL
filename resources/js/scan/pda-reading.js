import { createCameraScanner, inspectCamera } from './camera.js';
import { createPdaScanAdapter } from './pda-adapter.js';
import { bindScanInput, decodeBarcode } from './scanner.js';

const cameraMessages = {
    checking: 'Comprobando compatibilidad…',
    'requesting-permission': 'Esperando permiso de cámara…',
    scanning: 'Acerca un código a la cámara.',
    'multiple-codes': 'Deja un solo código en la imagen.',
    'insecure-context': 'La cámara requiere una conexión segura.',
    unsupported: 'Este navegador no permite escanear con cámara.',
    'unsupported-format': 'La cámara no admite los formatos de lectura del terminal.',
    'permission-denied': 'Permiso de cámara denegado.',
    'no-camera': 'No hay una cámara disponible.',
    'camera-busy': 'No se pudo acceder a la cámara.',
    'camera-ended': 'La cámara se desconectó.',
};

const readingErrors = {
    'gs1-invalid-check-digit': 'Dígito de control GS1 incorrecto.',
    'gs1-invalid-value': 'Campo GS1 con longitud o caracteres inválidos.',
    'gs1-invalid-separator': 'Separador GS1 inválido.',
    'gs1-unsupported-ai': 'Identificador de aplicación GS1 no admitido.',
    'invalid-logistic-unit': 'Matrícula WMS inválida.',
};

export function attachPdaReading(root, canCapture) {
    const node = name => root.querySelector('[data-pda-' + name + ']');
    const input = node('scan');
    const status = node('scan-status');
    const start = node('camera-start');
    const stop = node('camera-stop');
    const preview = node('camera-preview');
    const cameraStatus = node('camera-status');
    const adapter = createPdaScanAdapter(root);
    let captured = '';

    function read(raw, metadata) {
        if (!canCapture()) return;

        const result = adapter.submit(raw, metadata);
        if (result.status === 'duplicate' && metadata.source === 'keyboard') {
            input.value = captured;
            input.select();
        }
        if (result.status === 'invalid') {
            if (metadata.source === 'keyboard') {
                input.value = raw;
                input.select();
            }
            const reason = readingErrors[result.reason] ?? 'No se pudo interpretar el código.';
            status.textContent = reason + ' Repite la lectura o escribe el código.';
        }
    }

    const camera = createCameraScanner({
        video: preview,
        onRead: read,
        onState({ state, reason }) {
            const active = ['checking', 'requesting-permission', 'scanning', 'multiple-codes'].includes(state);
            start.disabled = active;
            stop.hidden = !active;
            preview.hidden = state !== 'scanning' && state !== 'multiple-codes';
            cameraStatus.textContent = state === 'stopped' ? '' : (cameraMessages[reason ?? state] ?? 'La cámara no está disponible.');
            if (state === 'unavailable' || state === 'error') {
                cameraStatus.textContent += ' Escribe el código o usa un lector.';
                start.focus();
            }
        },
    });

    bindScanInput(input, raw => read(raw, { source: 'keyboard' }));
    root.addEventListener('pda:scan', event => {
        const raw = event.detail?.raw;
        if (!canCapture() || typeof raw !== 'string' || raw.length > 512 || /[\r\n]/.test(raw)) return;
        captured = raw;
        input.value = raw;
        status.textContent = 'Código capturado. Confirma el paso cuando esté listo.';
        if (input === input.ownerDocument.activeElement) input.select();
    });

    // A reader may type while the confirmation button has keyboard focus.
    for (const button of root.querySelectorAll('[data-pda-scan-handoff]')) {
        button.addEventListener('keydown', event => {
            if (!canCapture() || event.isComposing || event.key.length !== 1 || event.key === ' '
                || event.ctrlKey || event.altKey || event.metaKey) return;

            event.preventDefault();
            input.value = event.key;
            input.focus();
        });
    }

    start.addEventListener('click', () => { if (canCapture()) camera.start(); });
    stop.addEventListener('click', () => { camera.stop(); start.focus(); });
    window.addEventListener('pagehide', camera.stop);
    inspectCamera().then(capability => {
        if (!capability.available) {
            cameraStatus.textContent = cameraMessages[capability.reason] + ' Escribe el código o usa un lector.';
            start.hidden = true;
        }
    });

    return {
        reset() {
            camera.stop();
            adapter.reset();
            captured = '';
            input.value = '';
            status.textContent = 'Escanea o escribe el código del paso.';
        },
        stopCamera: camera.stop,
    };
}

export function codeForPdaConfirmation(raw) {
    const code = raw.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
    const result = decodeBarcode(code);
    if (result.status === 'accepted' && (result.reading.kind === 'logistic-unit'
        || (result.reading.kind === 'plain' && result.reading.format))) {
        return result.reading.value;
    }
    return code;
}
