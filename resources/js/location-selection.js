import '../css/location-selection.css';

const selector = '[data-location-selection]';
const format = new Intl.NumberFormat('es-ES');

function setupLocationSelection(root) {
    const dialog = document.querySelector('[data-location-review]');
    const confirmButton = dialog.querySelector('[data-confirm-selection]');
    const notice = document.querySelector('[data-location-notice]');
    const key = 'maximo.ubicaciones.seleccion:' + root.dataset.filters;
    const titles = { activate: 'Activar ubicaciones', deactivate: 'Desactivar ubicaciones', retire: 'Eliminar ubicaciones' };
    let all = false;
    let ids = new Set();
    let excluded = new Set();
    let review = null;
    let pending = false;
    let reviewTrigger = null;

    try {
        const saved = JSON.parse(sessionStorage.getItem(key) ?? 'null');
        if (saved && Array.isArray(saved.ids) && Array.isArray(saved.excluded)) {
            all = saved.all === true;
            ids = new Set(saved.ids);
            excluded = new Set(saved.excluded);
        }
    } catch { /* La selección sigue funcionando si el navegador bloquea el almacenamiento. */ }

    function showNotice(message, error = false) {
        notice.className = 'alert ' + (error ? 'alert-error' : 'alert-success');
        notice.textContent = message;
        notice.hidden = false;
    }

    function syncSelection() {
        const total = Number(root.dataset.total);
        const count = all ? Math.max(0, total - excluded.size) : ids.size;
        const checkboxes = [...root.querySelectorAll('[data-select-location]')];
        checkboxes.forEach((box) => {
            const id = Number(box.value);
            box.checked = all ? !excluded.has(id) : ids.has(id);
        });
        const page = root.querySelector('[data-select-page]');
        if (page) {
            const checked = checkboxes.filter((box) => box.checked).length;
            page.checked = checked === checkboxes.length;
            page.indeterminate = checked > 0 && checked < checkboxes.length;
        }
        const counter = root.querySelector('[data-selection-count]');
        if (counter) counter.textContent = format.format(count) + ' seleccionadas';
        const clear = root.querySelector('[data-clear-selection]');
        if (clear) clear.hidden = count === 0;
        const selectAll = root.querySelector('[data-select-filter]');
        if (selectAll) {
            selectAll.disabled = pending || (all && excluded.size === 0);
            selectAll.textContent = all && excluded.size === 0 ? 'Todo el filtro seleccionado' : 'Seleccionar todo el filtro';
        }
        root.querySelectorAll('[data-bulk-action]').forEach((button) => { button.disabled = pending || count === 0; });
        root.querySelectorAll('[data-row-action]').forEach((button) => { button.disabled = pending; });
        try {
            sessionStorage.setItem(key, JSON.stringify({ all, ids: [...ids], excluded: [...excluded] }));
        } catch { /* La selección se mantiene en esta página. */ }
    }

    function setChecked(id, checked) {
        const set = all ? excluded : ids;
        if (all ? !checked : checked) set.add(id);
        else set.delete(id);
    }

    async function request(url, data) {
        const response = await fetch(url, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.token },
            body: JSON.stringify(data),
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.message || 'No se pudo completar la operación.');
        return payload;
    }

    function fillRows(element, lines) {
        element.replaceChildren(...lines.map((line) => {
            const li = document.createElement('li');
            li.textContent = line;
            return li;
        }));
        element.hidden = lines.length === 0;
    }

    async function preview(action, singleId, trigger) {
        if (pending) return;
        pending = true;
        syncSelection();
        notice.hidden = true;
        const target = singleId
            ? { all: false, ids: [singleId], excluded: [] }
            : { all, ids: [...ids], excluded: [...excluded] };
        const selection = { action, ...target, filters: JSON.parse(root.dataset.filters) };

        try {
            const impact = await request(root.dataset.preview, selection);
            review = { ...selection, token: impact.token, confirm_stock: action === 'retire' && impact.batches > 0 };
            reviewTrigger = trigger;
            dialog.querySelector('[data-review-title]').textContent = titles[action];
            dialog.querySelector('[data-review-summary]').textContent = format.format(impact.locations) + ' ubicaciones · '
                + format.format(impact.occupied) + ' ocupadas · ' + format.format(impact.units) + ' unidades en '
                + format.format(impact.batches) + ' partidas · ' + format.format(impact.reservations) + ' reservas ('
                + format.format(impact.reserved_units) + ' uds.) · ' + format.format(impact.tasks) + ' tareas afectadas';
            fillRows(dialog.querySelector('[data-review-warehouses]'), impact.warehouses.map((site) => (
                site.name + ' (' + site.code + '): ' + format.format(site.locations) + ' ubicaciones, '
                + format.format(site.occupied) + ' ocupadas'
                + (action === 'retire' ? '. Destino: ' + site.destination : '')
            )));
            const batches = (impact.merchandise ?? []).map((batch) => (
                [batch.sku, batch.client, batch.lot, format.format(batch.units) + ' uds.'].filter(Boolean).join(' · ')
            ));
            const remaining = impact.merchandise_total - batches.length;
            if (remaining > 0) batches.push(format.format(remaining) + ' referencias o lotes adicionales');
            fillRows(dialog.querySelector('[data-review-stock]'), batches);
            dialog.querySelector('[data-review-question]').textContent = review.confirm_stock
                ? 'Estas ubicaciones contienen mercancía. ¿Deseas trasladarla a SIN UBICAR y eliminar las ubicaciones seleccionadas?'
                : action === 'deactivate' && impact.occupied > 0
                    ? 'La mercancía permanecerá en sus huecos. Las ubicaciones desactivadas dejarán de estar disponibles para nuevas operaciones. ¿Deseas continuar?'
                    : '¿Deseas continuar con la selección revisada?';
            const conflicts = dialog.querySelector('[data-review-conflicts]');
            const blocked = action === 'retire' ? Object.entries(impact.blockers) : [];
            conflicts.textContent = blocked.map(([label, count]) => label + ': ' + format.format(count)).join(' · ');
            conflicts.hidden = blocked.length === 0;
            confirmButton.hidden = blocked.length > 0;
            confirmButton.disabled = false;
            dialog.showModal();
        } catch (error) {
            showNotice(error.message, true);
            trigger?.focus();
        } finally {
            pending = false;
            syncSelection();
        }
    }

    function bind() {
        root.addEventListener('change', (event) => {
            if (event.target.matches('[data-select-page]')) {
                root.querySelectorAll('[data-select-location]').forEach((box) => setChecked(Number(box.value), event.target.checked));
            } else if (event.target.matches('[data-select-location]')) {
                setChecked(Number(event.target.value), event.target.checked);
            } else return;
            syncSelection();
        });

        root.addEventListener('click', (event) => {
            const button = event.target.closest('button');
            if (!button) return;
            if (button.matches('[data-select-filter], [data-clear-selection]')) {
                all = button.matches('[data-select-filter]');
                ids.clear();
                excluded.clear();
                syncSelection();
            } else if (button.dataset.bulkAction || button.dataset.rowAction) {
                preview(button.dataset.bulkAction || button.dataset.rowAction, Number(button.dataset.rowId), button);
            }
        });

        syncSelection();
    }

    async function refresh() {
        const response = await fetch(window.location.href, { cache: 'no-store' });
        if (!response.ok) throw new Error('No se pudo actualizar la tabla.');
        const replacement = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector(selector);
        if (!replacement) throw new Error('No se pudo actualizar la tabla.');
        if (response.redirected) window.history.replaceState(null, '', response.url);
        root.replaceWith(replacement);
        root = replacement;
        bind();
        (root.querySelector('[data-select-page]') ?? document.querySelector('[data-location-notice]')).focus();
    }

    dialog.addEventListener('cancel', (event) => {
        if (pending) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        review = null;
        if (reviewTrigger?.isConnected) reviewTrigger.focus();
    });
    confirmButton.addEventListener('click', async () => {
        if (!review || pending) return;
        confirmButton.disabled = true;
        const cancel = dialog.querySelector('[value="cancel"]');
        cancel.disabled = true;
        pending = true;
        try {
            const result = await request(root.dataset.apply, review);
            all = false;
            ids.clear();
            excluded.clear();
            dialog.close();
            showNotice(result.message);
            try {
                await refresh();
            } catch {
                showNotice(result.message + ' Recarga la página para ver el catálogo actualizado.');
            }
        } catch (error) {
            dialog.close();
            showNotice(error.message, true);
        } finally {
            pending = false;
            confirmButton.disabled = false;
            cancel.disabled = false;
            syncSelection();
        }
    });

    bind();
}

document.querySelectorAll(selector).forEach(setupLocationSelection);
