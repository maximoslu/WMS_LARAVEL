import {receiptScan, validateReceiptDraft} from './draft.js';

export function attachGuidedReceipt(root, send, canEdit) {
    const node = name => root.querySelector('[data-pda-' + name + ']');
    const panel = node('receipt');
    const select = node('receipt-line');
    const status = node('receipt-status');
    const fields = Object.fromEntries([...node('receipt-fields').querySelectorAll('[data-field]')]
        .map(field => [field.dataset.field, field]));
    let receipt;
    let drafts = new Map();
    let reviewed;

    function resetReview() {
        reviewed = null;
        node('receipt-confirm').disabled = true;
        node('receipt-save').hidden = true;
    }

    function showLine() {
        const line = receipt.lines.find(row => String(row.id) === select.value);
        if (!line) return;
        const summary = line.summary;
        node('receipt-summary').textContent = summary ? [
            'Esperadas ' + summary.expected_units, 'Recibidas ' + summary.received_units,
            'Pendientes ' + summary.pending_units, 'Admitidas ' + summary.admitted_units,
            'Exceso ' + summary.excess_units,
            ...('retained_units' in summary ? ['Retenidas ' + summary.retained_units,
                'Pendientes de retención ' + summary.pending_retention_units] : []),
        ].join(' · ') : '';
        node('receipt-location').textContent = line.location ?? 'Ubicación sin asignar';
        const draft = drafts.get(line.id);
        for (const [key, field] of Object.entries(fields)) {
            field.value = draft[key];
            field.removeAttribute('aria-invalid');
        }
        status.textContent = '';
        node('scan').value = '';
    }

    function set(snapshot, session) {
        receipt = snapshot;
        resetReview();
        drafts = new Map();
        select.replaceChildren();
        for (const field of Object.values(fields)) field.value = '';

        node('receipt-reference').textContent = '';
        node('receipt-summary').textContent = '';
        node('receipt-location').textContent = '';
        status.textContent = '';
        panel.hidden = !receipt;
        if (!receipt) return;

        panel.disabled = Boolean(receipt.block);
        node('receipt-reference').textContent = [receipt.notice, receipt.receipt, session.operator, receipt.received_on]
            .filter(Boolean).join(' · ');

        for (const line of receipt.lines) {
            select.add(new Option([line.sku, line.description, line.lot, line.location].filter(Boolean).join(' · '), line.id));
            drafts.set(line.id, {
                articleCode: '', quantity: String(line.quantity), lot: line.lot ?? '',
                expiry: line.shelf_life?.expiry === 'unknown' ? '' : line.shelf_life?.expiry ?? '',
                bestBefore: line.shelf_life?.best_before === 'unknown' ? '' : line.shelf_life?.best_before ?? '',
                serials: line.serials.join('\n'), condition: '',
            });
        }
        showLine();
        status.textContent = receipt.block ?? '';
    }

    select.addEventListener('change', () => {
        showLine();
        node('scan').focus();
    });
    panel.addEventListener('input', event => {
        const key = event.target.dataset.field;
        if (key) drafts.get(Number(select.value))[key] = event.target.value;
        resetReview();
    });

    root.addEventListener('pda:scan', event => {
        if (!receipt || panel.disabled || !canEdit()) return;
        const draft = drafts.get(Number(select.value));
        const line = receipt.lines.find(row => row.id === Number(select.value));
        const result = receiptScan(event.detail.raw);
        if (!result.accepted || !line || (result.fields.articleCode && !line.articleCodes.includes(result.fields.articleCode))) {
            status.textContent = result.error ?? 'El código no corresponde a la línea seleccionada.';
            draft.articleCode = '';
            fields.articleCode.value = '';
            resetReview();
            return;
        }
        const {articleCode, quantity, lot, serial, expiryLabel, bestBeforeLabel} = result.fields;
        if (lot && draft.lot && lot !== draft.lot) {
            for (const field of ['expiry', 'bestBefore', 'serials', 'condition']) fields[field].value = draft[field] = '';
        }
        for (const [key, value] of Object.entries({articleCode, quantity, lot})) {
            if (value !== undefined) fields[key].value = draft[key] = String(value);
        }
        if (serial) {
            const values = draft.serials.split(/\r?\n/).filter(Boolean);
            fields.serials.value = draft.serials = [...new Set([...values, serial])].join('\n');
        }
        const dates = [expiryLabel && 'Caducidad ' + expiryLabel, bestBeforeLabel && 'Consumo preferente ' + bestBeforeLabel].filter(Boolean);
        status.textContent = dates.length
            ? dates.join(' · ') + '. Comprueba e introduce las fechas de la etiqueta (AAMMDD).'
            : 'Código capturado. Revisa las unidades y el estado de la mercancía.';
        resetReview();
    });

    node('receipt-review').addEventListener('click', () => {
        if (!receipt || panel.disabled || !canEdit()) return;
        const lines = [];
        for (const line of receipt.lines) {
            const draft = drafts.get(line.id);
            const {data, errors} = validateReceiptDraft(draft, line);
            if (draft.condition !== 'intact') {
                errors.condition = draft.condition === 'damaged'
                    ? 'Segrega las unidades dañadas y tramita su cuarentena antes de confirmar.'
                    : 'Indica el estado físico de la mercancía.';
            }
            const field = Object.keys(errors)[0];
            if (field) {
                select.value = String(line.id);
                showLine();
                fields[field].setAttribute('aria-invalid', 'true');
                fields[field].focus();
                status.textContent = errors[field];
                return;
            }
            lines.push({
                id: line.id, article: data.articleCode, quantity: data.quantity, lot: data.lot || null,
                expiry: data.expiry || null, best_before: data.bestBefore || null,
                serials: data.serials, condition: draft.condition,
            });
        }
        reviewed = lines;
        status.textContent = 'Revisión lista. Confirma la entrada de ' + lines.reduce((total, line) => total + line.quantity, 0) + ' unidades.';
        node('receipt-confirm').disabled = false;
        node('receipt-confirm').focus();
    });

    node('receipt-confirm').addEventListener('click', () => {
        if (!reviewed || !canEdit()) return;
        send('confirm_step', reviewed);
    });

    node('receipt-save').addEventListener('click', () => {
        if (reviewed && canEdit()) send('review_receipt', reviewed);
    });

    return {set, requireAuthorization() {
        node('receipt-confirm').disabled = true;
        node('receipt-save').hidden = false;
        node('receipt-save').focus();
    }};
}

