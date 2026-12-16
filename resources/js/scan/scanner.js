import { decodeGs1, groupSeparator, Gs1Error } from './gs1.js';

const aimFormats = {
    ']C1': { format: 'code_128', gs1: true },
    ']d2': { format: 'data_matrix', gs1: true },
    ']Q3': { format: 'qr_code', gs1: true },
    ']e0': { format: 'gs1_databar', gs1: true },
    ']J1': { format: 'dot_code', gs1: true },
    ']A0': { format: 'code_39' },
    ']A1': { format: 'code_39' },
    ']C0': { format: 'code_128' },
    ']d1': { format: 'data_matrix' },
    ']Q1': { format: 'qr_code' },
    ']E0': { format: 'ean_upc' },
    ']E4': { format: 'ean_8' },
    ']I1': { format: 'itf' },
};

export function decodeBarcode(raw, { format = null, syntax = 'auto' } = {}) {
    if (typeof raw !== 'string' || raw.length > 512) {
        return { status: 'invalid', reason: 'invalid-input' };
    }
    let value = raw.trim();
    if (!value) {
        return { status: 'invalid', reason: 'empty' };
    }

    const aim = /^\][A-Za-z0-9][0-9]/.test(value) ? value.slice(0, 3) : null;
    const identified = aimFormats[aim];
    if (aim && !identified) {
        return { status: 'invalid', reason: 'unsupported-aim' };
    }
    if (identified) {
        value = value.slice(aim.length);
        format = identified.format;
    }
    if (!value || /[\u0000-\u001c\u001e-\u001f\u007f-\u009f]/.test(value)) {
        return { status: 'invalid', reason: 'invalid-input' };
    }

    if (syntax === 'gs1' || identified?.gs1 || value.includes(groupSeparator) || /^\(\d{2,4}\)/.test(value)) {
        try {
            const elements = decodeGs1(value);
            return { status: 'accepted', reading: { kind: 'gs1', value, elements, format, raw } };
        } catch (error) {
            if (!(error instanceof Gs1Error)) {
                throw error;
            }
            return { status: 'invalid', reason: error.code, ai: error.ai };
        }
    }

    if (/^\*[0-9A-Z .$/+%-]+\*$/.test(value)) {
        value = value.slice(1, -1);
        format ??= 'code_39';
    }
    if (format === 'code_39' && !/^[0-9A-Z .$/+%-]+$/.test(value)) {
        return { status: 'invalid', reason: 'invalid-code-39' };
    }
    if (/^WMS-/i.test(value)) {
        if (!/^WMS-[0-9A-F]{20}$/i.test(value)) {
            return { status: 'invalid', reason: 'invalid-logistic-unit' };
        }
        return {
            status: 'accepted',
            reading: { kind: 'logistic-unit', value: value.toUpperCase(), format, raw },
        };
    }

    return { status: 'accepted', reading: { kind: 'plain', value, format, raw } };
}

export function createScanner({ duplicateWindowMs = 350, now = () => performance.now() } = {}) {
    let last = null;

    return {
        submit(raw, { source = 'manual', ...options } = {}) {
            const result = decodeBarcode(raw, options);
            if (result.status !== 'accepted') {
                return result;
            }

            const reading = { ...result.reading, source };
            const key = reading.kind === 'gs1' ? JSON.stringify(reading.elements) : reading.value;
            const time = now();
            if (last?.key === key && time - last.time < duplicateWindowMs) {
                return { status: 'duplicate', reading };
            }

            last = { key, time };
            return { status: 'accepted', reading };
        },
        reset() {
            last = null;
        },
    };
}

export function bindScanInput(input, submit) {
    function onKeyDown(event) {
        if (event.isComposing || event.defaultPrevented) {
            return;
        }

        // Some USB readers are configured to transmit FNC1 as Ctrl+].
        if (event.ctrlKey && !event.altKey && !event.metaKey && (event.key === ']' || event.code === 'BracketRight')) {
            event.preventDefault();
            if (!event.repeat) {
                input.setRangeText(groupSeparator, input.selectionStart, input.selectionEnd, 'end');
            }
            return;
        }

        if (event.key !== 'Enter' || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
            return;
        }

        event.preventDefault();
        if (!event.repeat && input.value !== '') {
            const value = input.value;
            input.value = '';
            submit(value);
        }
    }

    input.addEventListener('keydown', onKeyDown);
    return () => input.removeEventListener('keydown', onKeyDown);
}
