import { createScanner } from './scanner.js';

export function createPdaScanAdapter(terminal, options) {
    const scanner = createScanner(options);

    return {
        submit(raw, metadata) {
            const result = scanner.submit(raw, metadata);
            if (result.status === 'accepted') {
                terminal.dispatchEvent(new CustomEvent('pda:scan', { detail: { raw: result.reading.raw } }));
            }
            return result;
        },
        reset: scanner.reset,
    };
}
