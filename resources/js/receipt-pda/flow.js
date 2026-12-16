import { mayHaveCommitted } from '../pda-confirmation.js';
import { validateReceiptDraft } from './draft.js';

function scopeOf(context) {
    const scope = [context?.client, context?.warehouse, context?.operator, context?.device];
    return context?.active && scope.every(id => typeof id === 'string' && id !== '') ? JSON.stringify(scope) : null;
}

function canConfirm(line) {
    return line?.authorized === true && line.kind === 'receipt'
        && line.reviewed === true && line.ownsAssignment === true;
}

// The terminal supplies scope/assignment. The adapter supplies the authoritative receipt.
export function createReceiptFlow({ context, adapter, pendingStore, uuid = () => crypto.randomUUID() }) {
    let pending = pendingStore.read();
    let busy = false;

    function sameContext(line, record) {
        const scope = scopeOf(context());
        return Boolean(scope && scope === record.scope && line?.id === record.lineId);
    }

    function save(record) {
        pendingStore.write(record);
        pending = record;
    }

    async function perform(line, record, action, original = false) {
        busy = true;
        try {
            const receipt = await adapter[action](structuredClone(record));
            if (!sameContext(line, record)) return { state: 'blocked' };
            if (action === 'recover' && receipt === null) return { state: 'missing' };
            if (receipt?.operationKey !== record.operationKey || receipt.lineId !== record.lineId
                || receipt.quantity !== record.data.quantity) {
                return { state: 'uncertain' };
            }
            save(null);
            return { state: 'confirmed', receipt };
        } catch (error) {
            if (!sameContext(line, record) || [401, 403, 419].includes(error.status)) return { state: 'blocked' };
            if (original && !mayHaveCommitted(error) && error.status === 422) {
                save(null);
                return { state: 'rejected', errors: error.errors ?? {} };
            }
            return { state: 'uncertain' };
        } finally {
            busy = false;
        }
    }

    return {
        pendingState(line) {
            if (!pending) return 'none';
            return sameContext(line, pending) ? 'visible' : 'blocked';
        },
        async confirm(line, draft) {
            if (busy) return { state: 'busy' };
            if (pending) return { state: sameContext(line, pending) ? 'pending' : 'blocked' };
            const scope = scopeOf(context());
            if (!scope || !canConfirm(line)) return { state: 'blocked' };
            const validation = validateReceiptDraft(draft, line);
            if (!validation.valid) return { state: 'rejected', errors: validation.errors };
            const record = { operationKey: uuid(), scope, lineId: line.id, data: validation.data };
            save(record);
            return perform(line, record, 'confirm', true);
        },
        async recover(line) {
            if (busy) return { state: 'busy' };
            if (!pending || !sameContext(line, pending) || line?.authorized !== true) return { state: 'blocked' };
            return perform(line, pending, 'recover');
        },
        async retry(line) {
            if (busy) return { state: 'busy' };
            if (!pending || !sameContext(line, pending) || !canConfirm(line)) return { state: 'blocked' };
            return perform(line, pending, 'confirm');
        },
    };
}
