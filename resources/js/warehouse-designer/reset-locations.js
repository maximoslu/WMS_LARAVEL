import { dispatchBlockingRows } from '../location-retirement-preview.js';

export function bindLocationReset(byId, api, savedVersion, complete, status) {
    const button = byId('reset');
    const dialog = byId('reset-dialog');
    const form = byId('reset-form');
    const mode = byId('reset-mode');
    const review = byId('reset-preview');
    const result = byId('reset-result');
    const confirmation = byId('reset-confirm');
    const stockConsent = byId('reset-stock-consent');
    const error = byId('reset-error');
    const apply = byId('reset-apply');
    let preview;
    let busy = false;

    function clear() {
        preview = null;
        confirmation.hidden = confirmation.disabled = apply.hidden = apply.disabled = true;
        form.elements.confirmation.value = '';
        form.elements.exclusive_window.checked = false;
        form.elements.confirm_stock.checked = false;
        stockConsent.hidden = form.elements.confirm_stock.disabled = true;
        result.replaceChildren();
        error.textContent = '';
    }

    function previewList(label, codes) {
        const details = document.createElement('details');
        const title = document.createElement('summary');
        title.textContent = label + ' (' + codes.length + ')';
        const list = document.createElement('p');
        list.textContent = codes.join(', ') || 'Ninguna';
        details.append(title, list);
        return details;
    }

    function show(data) {
        const source = document.createElement('p');
        source.textContent = data.version > 0 ? 'Borrador guardado v' + data.version + ' · ' + data.warehouse.name
            : 'Plano conservado · ' + data.warehouse.name;
        const amounts = document.createElement('p');
        const impact = data.impact;
        amounts.textContent = 'Ubicaciones ocupadas: ' + impact.occupied + ' · Partidas afectadas: ' + impact.batches
            + ' · Unidades: ' + impact.units + ' · Reservas: ' + impact.reservations + ' (' + impact.reserved_units
            + ' uds.) · Tareas: ' + impact.tasks + ' · Destino: SIN UBICAR de ' + data.warehouse.name + '.';
        const selected = impact.selected_locations.map(({ code, id }) => code + ' (#' + id + ')');
        result.append(source, amounts, previewList('Ubicaciones que se retirarán', selected), previewList('Ubicaciones nuevas', data.create));
        if (impact.merchandise.length) {
            const rows = impact.merchandise.map(batch => [batch.client, batch.sku, batch.lot, batch.units + ' uds.'].filter(Boolean).join(' · '));
            result.append(previewList('Mercancía afectada · ' + impact.merchandise_total + ' referencias/lotes', rows));
        }
        const blockers = Object.entries(data.blockers);
        if (!blockers.length) {
            confirmation.hidden = confirmation.disabled = apply.hidden = apply.disabled = false;
            stockConsent.hidden = form.elements.confirm_stock.disabled = impact.occupied === 0;
            form.elements.confirm_stock.required = impact.occupied > 0;
            return;
        }
        const list = document.createElement('ul');
        for (const [label, count] of blockers) {
            const item = document.createElement('li');
            item.textContent = label + ' (' + count + ')';
            list.append(item);
        }
        list.append(...dispatchBlockingRows(impact.blocking_dispatches));
        result.append(list);
    }

    button.addEventListener('click', () => {
        try {
            savedVersion();
            form.reset();
            clear();
            dialog.showModal();
        } catch (failure) {
            status(failure.message, true);
        }
    });
    mode.addEventListener('change', clear);
    byId('reset-cancel').addEventListener('click', () => { if (!busy) dialog.close(); });
    dialog.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });

    review.addEventListener('click', async () => {
        clear();
        busy = mode.disabled = review.disabled = true;
        try {
            const version = savedVersion();
            if (mode.value === 'plan' && !version) throw new Error('Guarda el plano como borrador antes de reiniciar desde él.');
            const data = await api(button.dataset.preview, { mode: mode.value, version });
            preview = { mode: mode.value, version, token: data.token };
            show(data);
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            busy = mode.disabled = review.disabled = false;
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || apply.disabled || !preview) return;
        const values = new FormData(form);
        busy = mode.disabled = review.disabled = apply.disabled = true;
        try {
            if (savedVersion() !== preview.version) throw new Error('El borrador cambió. Vuelve a revisar.');
            const response = await api(button.dataset.execute, {
                ...preview, confirmation: values.get('confirmation'), exclusive_window: values.has('exclusive_window'),
                confirm_stock: values.has('confirm_stock'),
            });
            dialog.close();
            await complete(response);
        } catch (failure) {
            clear();
            if (dialog.open) error.textContent = failure.message;
            else status('El reinicio se completó. Recarga el diseñador para actualizar la vista.', true);
        } finally {
            busy = mode.disabled = review.disabled = false;
        }
    });
}
