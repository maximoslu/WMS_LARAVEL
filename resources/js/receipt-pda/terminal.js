import {receiptScan, validateReceiptDraft} from './draft.js';

export function attachGuidedReceipt(root, send, saveDamage, canEdit, resetReading, recommendDestinations, rejectReading) {
    const node = name => root.querySelector('[data-pda-' + name + ']');
    const panel = node('receipt');
    const select = node('receipt-line');
    const status = node('receipt-status');
    const scanStatus = node('scan-status');
    const fields = Object.fromEntries([...node('receipt-fields').querySelectorAll('[data-field]')]
        .map(field => [field.dataset.field, field]));
    let receipt;
    let drafts = new Map();
    let reviewed;
    let damageAttempt;
    let recommendationRequest = 0;
    const suggestButton = node('receipt-suggest');
    const suggestions = node('receipt-destinations');
    const suggestionStatus = node('receipt-suggestion-status');

    function clearSuggestions(line) {
        recommendationRequest++;
        if (!suggestButton) return;
        const segregated = line?.pending_retention != null || drafts.get(line?.id)?.condition === 'damaged';
        suggestButton.hidden = !line || segregated;
        suggestButton.disabled = false;
        fields.locationCode.disabled = Boolean(segregated);
        suggestions.hidden = true;
        suggestions.replaceChildren();
        suggestionStatus.textContent = '';
    }

    function showDamage(line) {
        const pending = line?.pending_retention;
        const documenting = pending == null && drafts.get(line?.id)?.condition === 'damaged';
        node('damage-form').hidden = !documenting;
        node('damage-note').hidden = pending == null && !documenting;
        node('damage-note').textContent = pending != null
            ? pending + ' unidades segregadas con evidencia. Quedarán retenidas al contabilizar.'
            : 'Registra la línea segregada completa. Si la composición difiere del albarán, corrígela en Entradas antes de registrar el daño.';
    }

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
            field.readOnly = key !== 'articleCode' && line.pending_retention != null;
        }
        fields.condition.disabled = line.pending_retention != null;
        showDamage(line);
        clearSuggestions(line);
        status.textContent = '';
        node('scan').value = '';
    }

    function set(snapshot, session) {
        receipt = snapshot;
        resetReview();
        drafts = new Map();
        clearSuggestions(null);
        select.replaceChildren();
        for (const field of Object.values(fields)) field.value = '';
        node('damage-reason').value = '';
        node('damage-evidence').value = '';
        damageAttempt = null;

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
                articleCode: '', quantity: String(line.quantity), lot: line.lot ?? '', locationCode: '',
                physicalPalletCount: String(line.physical_pallet_count ?? ''),
                expiry: line.shelf_life?.expiry === 'unknown' ? '' : line.shelf_life?.expiry ?? '',
                bestBefore: line.shelf_life?.best_before === 'unknown' ? '' : line.shelf_life?.best_before ?? '',
                serials: line.serials.join('\n'), condition: line.pending_retention != null ? 'damaged' : '',
            });
        }
        showLine();
        status.textContent = receipt.block ?? '';
    }

    select.addEventListener('change', () => {
        node('damage-reason').value = '';
        node('damage-evidence').value = '';
        damageAttempt = null;
        showLine();
        resetReading();
        node('scan').focus();
    });
    panel.addEventListener('input', event => {
        const key = event.target.dataset.field;
        if (key) drafts.get(Number(select.value))[key] = event.target.value;
        const line = receipt.lines.find(row => row.id === Number(select.value));
        if (key === 'condition') {
            showDamage(line);
            if (event.target.value === 'damaged' && fields.locationCode) {
                drafts.get(line.id).locationCode = fields.locationCode.value = '';
            }
        }
        if (key === 'quantity' || key === 'condition' || key === 'physicalPalletCount') clearSuggestions(line);
        resetReview();
    });

    suggestButton?.addEventListener('click', async () => {
        if (!canEdit()) return;
        const line = receipt.lines.find(row => row.id === Number(select.value));
        if (!line) return;
        const input = drafts.get(line.id).quantity.trim();
        const quantity = Number(input);
        clearSuggestions(line);
        if (!/^\d+$/.test(input) || !Number.isSafeInteger(quantity) || quantity <= 0 || quantity > 4294967294) {
            suggestionStatus.textContent = 'Indica las unidades recibidas para consultar destinos.';
            fields.quantity.focus();
            return;
        }
        const requested = recommendationRequest;
        suggestButton.disabled = true;
        suggestionStatus.textContent = 'Consultando destinos…';
        try {
            const result = await recommendDestinations(line.id, quantity, drafts.get(line.id).physicalPalletCount);
            if (requested !== recommendationRequest || !canEdit()) return;
            for (const candidate of result.recommendations) {
                const eligible = candidate.status === 'eligible';
                const choice = document.createElement(eligible ? 'button' : 'p');
                choice.className = eligible ? 'pda-button pda-button--secondary' : 'pda-help';
                choice.textContent = candidate.code + ' · ' + candidate.message;
                if (eligible) {
                    choice.type = 'button';
                    choice.addEventListener('click', () => {
                        if (requested !== recommendationRequest || !canEdit()) return;
                        fields.locationCode.value = drafts.get(line.id).locationCode = candidate.code;
                        resetReview();
                        fields.locationCode.focus();
                    });
                }
                suggestions.append(choice);
            }
            suggestions.hidden = result.recommendations.length === 0;
            suggestionStatus.textContent = result.recommendations.some(row => row.status === 'eligible')
                ? 'Elige el destino o escanea su código. La capacidad se comprueba al confirmar.'
                : 'No hay destinos acreditados para esta carga. Revisa la ubicación del albarán.';
        } catch (error) {
            if (requested === recommendationRequest) {
                suggestionStatus.textContent = error.message || 'No se pudieron consultar destinos. Reintenta o usa el código de ubicación.';
            }
        } finally {
            if (requested === recommendationRequest) suggestButton.disabled = false;
        }
    });

    root.addEventListener('pda:scan', event => {
        if (!receipt || panel.disabled || !canEdit()) return;
        const draft = drafts.get(Number(select.value));
        const line = receipt.lines.find(row => row.id === Number(select.value));
        const result = receiptScan(event.detail.raw);
        status.textContent = '';
        if (!result.accepted || !line || (result.fields.articleCode && !line.articleCodes.includes(result.fields.articleCode))) {
            scanStatus.textContent = result.error ?? 'El código no corresponde a la línea seleccionada.';
            rejectReading?.(scanStatus.textContent);
            draft.articleCode = '';
            fields.articleCode.value = '';
            resetReview();
            return;
        }
        const {articleCode, quantity, lot, serial, expiryLabel, bestBeforeLabel} = result.fields;
        if (line.pending_retention == null && lot && draft.lot && lot !== draft.lot) {
            for (const field of ['expiry', 'bestBefore', 'serials', 'condition']) fields[field].value = draft[field] = '';
            showDamage(line);
        }
        for (const [key, value] of Object.entries({articleCode, quantity, lot})) {
            if (value !== undefined && !fields[key].readOnly) fields[key].value = draft[key] = String(value);
        }
        if (quantity !== undefined) clearSuggestions(line);
        let repeatedSerial = false;
        if (serial && !fields.serials.readOnly) {
            const values = draft.serials.split(/\r?\n/).filter(Boolean);
            repeatedSerial = values.includes(serial);
            fields.serials.value = draft.serials = [...new Set([...values, serial])].join('\n');
        }
        const dates = [expiryLabel && 'Caducidad ' + expiryLabel, bestBeforeLabel && 'Consumo preferente ' + bestBeforeLabel].filter(Boolean);
        const nextStep = dates.length
            ? dates.join(' · ') + '. Comprueba e introduce las fechas de la etiqueta (AAMMDD).'
            : 'Código capturado. Revisa las unidades y el estado de la mercancía.';
        const duplicateNotice = 'Esta serie ya está en la línea. No se ha añadido otra.';
        scanStatus.textContent = repeatedSerial
            ? [duplicateNotice, dates.length ? nextStep : ''].filter(Boolean).join(' ')
            : nextStep;
        resetReview();
    });

    node('receipt-review').addEventListener('click', () => {
        if (!receipt || panel.disabled || !canEdit()) return;
        const lines = [];
        for (const line of receipt.lines) {
            const draft = drafts.get(line.id);
            const {data, errors} = validateReceiptDraft(draft, line);
            const counted = draft.physicalPalletCount.trim();
            if (counted && (!/^\d+$/.test(counted) || Number(counted) < 1 || Number(counted) > 2147483647)) {
                errors.physicalPalletCount = 'Indica un número entero de palés mayor que cero.';
            }
            if (draft.condition === 'damaged' && line.pending_retention == null) {
                errors.condition = 'Registra la evidencia de la línea dañada antes de confirmar.';
            } else if (!draft.condition) {
                errors.condition = 'Indica el estado físico de la mercancía.';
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
                ...(draft.condition === 'intact' ? {physical_pallet_count: counted ? Number(counted) : null} : {}),
                ...(draft.locationCode.trim() ? {location_code: draft.locationCode.trim()} : {}),
            });
        }
        reviewed = lines;
        const destinations = lines.filter(line => line.location_code)
            .map(line => line.quantity + ' uds. → ' + line.location_code);
        status.textContent = 'Revisión lista. Confirma la entrada de ' + lines.reduce((total, line) => total + line.quantity, 0)
            + ' unidades.' + (destinations.length ? ' Destinos indicados: ' + destinations.join(' · ') + '.' : '');
        node('receipt-confirm').disabled = false;
        node('receipt-confirm').focus();
    });

    node('damage-save').addEventListener('click', () => {
        if (!canEdit()) return;
        const line = receipt.lines.find(row => row.id === Number(select.value));
        const draft = drafts.get(line.id);
        const reason = node('damage-reason').value.trim();
        const evidence = node('damage-evidence').files[0];
        if (draft.condition !== 'damaged' || line.pending_retention != null) return;
        if (draft.quantity !== String(line.quantity)) {
            status.textContent = 'Separa el daño en una línea cuya cantidad coincida con las unidades segregadas.';
            return;
        }
        if (!reason || !evidence) {
            status.textContent = 'Indica el motivo y adjunta la evidencia de la línea.';
            (reason ? node('damage-evidence') : node('damage-reason')).focus();
            return;
        }
        if (damageAttempt?.reason !== reason || damageAttempt?.evidence !== evidence) {
            damageAttempt = {reason, evidence, operation_key: crypto.randomUUID()};
        }
        const body = new FormData();
        body.set('line_id', line.id);
        body.set('quantity', line.quantity);
        body.set('reason', reason);
        body.set('evidence', evidence);
        body.set('operation_key', damageAttempt.operation_key);
        saveDamage(body);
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
