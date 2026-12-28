import { createCameraScanner, inspectCamera } from './camera.js';
import { createScanFeedback } from './feedback.js';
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
    empty: 'Introduce un código.',
    'invalid-input': 'El código supera la longitud admitida o incluye caracteres inválidos.',
    'unsupported-aim': 'Formato de lector no admitido.',
    'invalid-code-39': 'Código Code 39 inválido.',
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
    const feedback = createScanFeedback();
    const captured = new Map();
    let readingInProgress = false;
    let markedField = input;

    function showReading(state, message, field = input) {
        status.dataset.state = state;
        status.textContent = message;
        markedField.removeAttribute('aria-invalid');
        markedField = field;
        if (state === 'invalid') field.setAttribute('aria-invalid', 'true');
    }

    function reject(message) {
        showReading('invalid', message, markedField);
        captured.delete(markedField);
        adapter.reset();
        if (!readingInProgress) void feedback.signal('invalid');
    }

    function read(raw, { source = 'manual', field = input, ...metadata } = {}) {
        if (!canCapture()) return;

        readingInProgress = true;
        let result;
        try {
            result = adapter.submit(raw, { ...metadata, source, field });
        } finally {
            readingInProgress = false;
        }

        if (result.status === 'duplicate') {
            if (source !== 'camera') {
                field.value = captured.get(field) ?? '';
                if (field === field.ownerDocument.activeElement) field.select();
            }
            showReading('duplicate', 'Lectura repetida omitida.', field);
            return result;
        }
        if (result.status === 'invalid') {
            if (source !== 'camera') {
                field.value = typeof raw === 'string' ? raw : '';
                if (field === field.ownerDocument.activeElement) field.select();
            }
            const reason = readingErrors[result.reason] ?? 'No se pudo interpretar el código.';
            const retry = result.reason === 'empty' ? '' : ' Repite la lectura o escribe el código.';
            showReading('invalid', reason + retry, field);
        } else if (status.dataset.state === 'accepted') {
            captured.set(field, field.value);
        }
        void feedback.signal(status.dataset.state);
        return result;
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
                if (canCapture() && !input.hidden) input.focus({ preventScroll: true });
            }
        },
    });

    function bindField(field) {
        bindScanInput(field, raw => read(raw, { source: 'keyboard', field }));
        field.addEventListener('input', () => {
            if (markedField === field && status.dataset.state !== 'idle') {
                showReading('idle', 'Pulsa Intro para leer el código.', field);
            }
        });
    }

    bindField(input);
    node('scan-read')?.addEventListener('click', () => {
        if (!canCapture()) return;
        input.focus({ preventScroll: true });
        read(input.value);
    });
    root.addEventListener('pda:scan', event => {
        const { raw, field = input } = event.detail ?? {};
        if (!canCapture() || typeof raw !== 'string' || raw.length > 512 || /[\r\n]/.test(raw)) return;
        captured.set(field, raw);
        field.value = raw;
        showReading('accepted', 'Código capturado. Revisa los datos del paso.', field);
        if (field === field.ownerDocument.activeElement) field.select();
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

    start.addEventListener('click', () => {
        if (!canCapture()) return;
        void feedback.prepare();
        void camera.start();
    });
    stop.addEventListener('click', () => {
        camera.stop();
        (canCapture() && !input.hidden ? input : start).focus({ preventScroll: true });
    });
    window.addEventListener('pagehide', camera.stop);
    input.ownerDocument.addEventListener?.('visibilitychange', () => {
        if (input.ownerDocument.hidden) camera.stop();
    });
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
            captured.clear();
            input.value = '';
            showReading('idle', 'Escanea o escribe el código del paso.');
        },
        read,
        reject,
        bindField,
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
