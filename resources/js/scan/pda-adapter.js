import { createScanner } from './scanner.js';

export function createPdaScanAdapter(terminal, options) {
    const scanner = createScanner(options);

    return {
        submit(raw, { field, ...metadata } = {}) {
            const result = scanner.submit(raw, metadata);
            if (result.status === 'accepted') {
                const detail = { raw: result.reading.raw };
                if (field) detail.field = field;
                terminal.dispatchEvent(new CustomEvent('pda:scan', { detail }));
            }
            return result;
        },
        reset: scanner.reset,
    };
}
