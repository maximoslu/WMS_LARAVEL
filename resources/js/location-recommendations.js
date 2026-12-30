import '../css/location-recommendations.css';

const selector = '[data-location-recommendations]';
const state = new WeakMap();
const pendingWarnings = new WeakMap();

const metricLabels = {
    product_units: 'Unidades de producto',
    logistic_units: 'Plazas logísticas',
    weight_g: 'Peso (g)',
    volume_cm3: 'Volumen (cm³)',
    length_mm: 'Largo (mm)',
    width_mm: 'Ancho (mm)',
    height_mm: 'Altura (mm)',
};

function statusLabel(result) {
    if (result.status === 'eligible') return '✓ Compatible';
    if (result.status === 'review') return '? Datos pendientes';
    if (['blocked', 'quarantine', 'inactive', 'held', 'pilot'].includes(result.reason)) return '× Bloqueada';
    if (['insufficient_capacity', 'full', 'saturated'].includes(result.reason)) return '× Capacidad insuficiente';
    return '× Incompatible';
}

function recommendationContext(panel) {
    const form = panel.closest('form');
    const operation = panel.dataset.locationRecommendations;
    const value = (root, field) => root.querySelector(field)?.value || '';
    const data = {
        operation,
        client_id: value(form, '[name="client_id"]'),
        warehouse_id: value(panel, '[data-recommendation-warehouse]'),
    };

    if (operation === 'receipt') {
        const row = panel.closest('[data-line-row]');
        data.warehouse_id = value(row, '[data-line-warehouse]') || data.warehouse_id;
        data.item_id = value(row, '[data-line-item-id]');
        data.quantity = value(row, '[data-line-quantity]');
        data.physical_pallet_count = value(row, '[data-line-physical-pallet-count]');
        data.units_per_pallet = value(row, '[data-line-units]');
        return data;
    }

    data.item_id = value(form, '[name="item_id"]');
    data.stock_pallet_id = value(form, '[name="stock_pallet_id"]:checked');

    if (operation === 'split') {
        const row = panel.closest('[data-relocation-allocation-row]');
        data.quantity = value(row, '[data-allocation-pallets]');
        data.logistic_unit_codes = value(row, '[name$="[logistic_unit_codes]"]');
    }

    return data;
}

function destinationField(panel) {
    switch (panel.dataset.locationRecommendations) {
        case 'receipt': return panel.closest('[data-line-row]').querySelector('[data-line-location]');
        case 'split': return panel.closest('[data-relocation-allocation-row]').querySelector('[data-allocation-location]');
        case 'whole': return panel.closest('[data-relocation-panel]').querySelector('[data-whole-destination]');
        default: return null;
    }
}

function availableOption(panel, locationId) {
    const field = destinationField(panel);
    return field && [...field.options].find((option) => (
        option.value === String(locationId) && !option.disabled && !option.hidden
    ));
}

function setNotice(panel, message) {
    panel.querySelector('[data-recommendation-status]').textContent = message;
}

function clearResults(panel) {
    const results = panel.querySelector('[data-recommendation-results]');
    results.replaceChildren();
    results.hidden = true;
}

function fillWarehouses(panel, response) {
    const field = panel.querySelector('[data-recommendation-warehouse]');
    field.replaceChildren(...response.warehouses.map((warehouse) => new Option(warehouse.name, warehouse.id)));
    field.value = String(response.warehouse_id ?? '');
    panel.querySelector('[data-recommendation-warehouse-field]').hidden = response.warehouses.length === 0;
}

function resultRow(panel, result) {
    const row = document.createElement('li');
    row.className = 'wms-location-recommendations__result wms-location-recommendations__result--' + result.status;
    const copy = document.createElement('div');
    const status = document.createElement('span');
    const name = document.createElement('strong');
    const explanation = document.createElement('p');
    status.className = 'status-chip';
    status.textContent = statusLabel(result);
    name.textContent = result.code;
    explanation.textContent = result.message;
    copy.append(status, name, explanation);

    const facts = [
        metricLabels[result.metric],
        result.source,
        result.revision == null ? null : 'Revisión ' + result.revision,
    ].filter(Boolean);
    if (facts.length > 0) {
        const detail = document.createElement('small');
        detail.textContent = facts.join(' · ');
        copy.append(detail);
    }
    row.append(copy);

    if (result.status === 'eligible' && availableOption(panel, result.id)) {
        const use = document.createElement('button');
        use.type = 'button';
        use.className = 'button-secondary';
        use.textContent = 'Elegir ' + result.code;
        use.dataset.recommendationUse = result.id;
        row.append(use);
    }

    return row;
}

async function query(panel, button) {
    invalidateResults(panel);
    clearResults(panel);
    const context = recommendationContext(panel);
    if (!context.client_id || !context.item_id || (context.operation !== 'receipt' && !context.stock_pallet_id)) {
        setNotice(panel, context.operation === 'receipt'
            ? 'Selecciona el cliente y un artículo del catálogo.'
            : 'Selecciona una partida para reubicar.');
        return;
    }
    if (context.operation !== 'whole' && !(Number(context.quantity) > 0)) {
        setNotice(panel, 'Indica la cantidad de la carga que quieres consultar.');
        return;
    }

    const signature = JSON.stringify(context);
    button.setAttribute('aria-disabled', 'true');
    setNotice(panel, 'Consultando huecos…');

    try {
        const response = await fetch(panel.dataset.endpoint, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': panel.closest('form').querySelector('[name="_token"]').value,
            },
            body: signature,
            credentials: 'same-origin',
        });
        if (!panel.isConnected || signature !== JSON.stringify(recommendationContext(panel))) {
            setNotice(panel, 'La carga ha cambiado. Consulta de nuevo.');
            return;
        }

        if (response.status === 403 || response.status === 404) {
            fillWarehouses(panel, { warehouses: [] });
            setNotice(panel, 'La carga o la nave no está disponible en tu ámbito.');
            return;
        }
        if (response.status === 422) {
            const error = await response.json();
            setNotice(panel, Object.values(error.errors ?? {}).flat()[0] || 'Comprueba la carga e inténtalo de nuevo.');
            return;
        }
        if (!response.ok) throw new Error('Consulta no disponible.');

        const payload = await response.json();
        if (signature !== JSON.stringify(recommendationContext(panel))) {
            setNotice(panel, 'La carga ha cambiado. Consulta de nuevo.');
            return;
        }

        fillWarehouses(panel, payload);
        panel.dataset.recommendationClient = context.client_id;
        const results = panel.querySelector('[data-recommendation-results]');
        results.append(...payload.recommendations.map((result) => resultRow(panel, result)));
        results.hidden = payload.recommendations.length === 0;
        state.set(panel, JSON.stringify(recommendationContext(panel)));

        if (results.hidden) {
            setNotice(panel, 'Sin ubicaciones para esta consulta.');
        } else {
            const time = new Intl.DateTimeFormat('es-ES', { timeStyle: 'short' }).format(new Date(payload.observed_at));
            const compatible = payload.recommendations.some((result) => result.status === 'eligible');
            setNotice(panel, 'Consulta ' + time + ' · ' + (compatible
                ? 'Puedes elegir un destino y revisar el formulario antes de confirmar.'
                : 'No hay ubicaciones recomendadas para esta carga.'));
        }
    } catch {
        setNotice(panel, 'No se pudo consultar la capacidad. Inténtalo de nuevo.');
    } finally {
        button.removeAttribute('aria-disabled');
    }
}

function invalidateResults(panel) {
    const context = recommendationContext(panel);
    if (panel.dataset.recommendationClient && panel.dataset.recommendationClient !== context.client_id) {
        fillWarehouses(panel, { warehouses: [] });
        delete panel.dataset.recommendationClient;
    }
    const previous = state.get(panel);
    if (previous && previous !== JSON.stringify(recommendationContext(panel))) {
        state.delete(panel);
        clearResults(panel);
        setNotice(panel, 'La carga o la nave ha cambiado. Consulta de nuevo.');
    }
}

async function warnAtDestination(panel) {
    const warning = panel.nextElementSibling;
    const field = destinationField(panel);
    if (!warning?.matches('[data-capacity-warning]') || !field) return;

    pendingWarnings.get(panel)?.abort();
    warning.hidden = true;
    const context = {...recommendationContext(panel), destination_id: field.value, warehouse_id: ''};
    if (!context.destination_id || !context.client_id || !context.item_id) return;
    if (context.operation !== 'receipt' && !context.stock_pallet_id) return;
    if (context.operation !== 'whole' && !(Number(context.quantity) > 0)) return;

    const request = new AbortController();
    pendingWarnings.set(panel, request);
    try {
        const response = await fetch(panel.dataset.endpoint, {
            method: 'POST', credentials: 'same-origin', signal: request.signal,
            headers: {
                Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': panel.closest('form').querySelector('[name="_token"]').value,
            },
            body: JSON.stringify(context),
        });
        if (!response.ok) return;
        const {recommendations} = await response.json();
        if (request.signal.aborted || !panel.isConnected) return;
        const result = recommendations[0];
        const workflow = Boolean(panel.closest('[data-receipt-workflow]'));
        const spaces = workflow && result
            ? Number.isInteger(result.pallets_available)
                ? `Capacidad disponible: ${new Intl.NumberFormat('es-ES').format(result.pallets_available)} ${result.pallets_available === 1 ? 'plaza' : 'plazas'}.`
                : 'Plazas en palés sin determinar.'
            : '';
        const limitation = result?.warning ?? (result?.status !== 'eligible' && (workflow || result?.metric === 'logistic_units') ? result?.message : '');
        const text = [spaces, limitation].filter(Boolean).join(' ');
        warning.textContent = text;
        warning.hidden = !text;
    } catch (error) {
        if (error.name !== 'AbortError') warning.hidden = true;
    }
}

document.addEventListener('click', (event) => {
    const panel = event.target.closest(selector);
    if (!panel) return;

    const queryButton = event.target.closest('[data-recommendation-query]');
    if (queryButton) {
        if (queryButton.getAttribute('aria-disabled') !== 'true') query(panel, queryButton);
        return;
    }

    const useButton = event.target.closest('[data-recommendation-use]');
    if (!useButton) return;

    invalidateResults(panel);
    if (!state.has(panel)) return;
    const option = availableOption(panel, useButton.dataset.recommendationUse);
    if (!option) {
        setNotice(panel, 'La ubicación ya no está disponible en este formulario. Consulta de nuevo.');
        return;
    }

    const field = destinationField(panel);
    field.value = option.value;
    field.dispatchEvent(new Event('change', { bubbles: true }));
    field.focus();
    setNotice(panel, 'Ubicación seleccionada en el formulario. Revisa y confirma la operación cuando corresponda.');
});

document.addEventListener('toggle', (event) => {
    if (event.target.matches(selector + '[open]')) invalidateResults(event.target);
}, true);

for (const eventName of ['input', 'change']) {
    document.addEventListener(eventName, (event) => {
        const form = event.target.closest('.wms-relocation-workflow, [data-goods-receipt-form]');
        if (form) form.querySelectorAll(selector + '[open]').forEach(invalidateResults);
    });
}

document.addEventListener('change', (event) => {
    if (!event.target.matches('[data-line-location], [data-line-quantity], [data-line-units], [data-line-physical-pallet-count], [data-allocation-location], [data-allocation-pallets], [data-whole-destination]')) return;
    const row = event.target.closest('[data-line-row], [data-relocation-allocation-row], [data-relocation-panel]');
    row?.querySelectorAll(selector).forEach(warnAtDestination);
});
