const number = new Intl.NumberFormat('es-ES');
const limit = 20;
const lotName = (lot) => lot === 'NO LOTE' ? 'Sin lote' : lot;
const matches = (value, filter) => value.toLocaleLowerCase().includes(filter.trim().toLocaleLowerCase());

export function orderStockLineKey(line) {
    return JSON.stringify([
        line.item_id, line.line_type, line.stock_pallet_id ?? null,
        line.stock_peak_index ?? null, line.box_name ?? null, line.box_factor ?? null,
        line.stock_pallet_id ? null : line.stock_lot ?? null,
    ]);
}

export function orderStockOptions(reference, lot, batch) {
    const batches = batch ? [batch] : reference.batches.filter((entry) => !lot || entry.lot === lot);
    const sum = (rows, getAmount) => rows.reduce((total, entry) => total + getAmount(entry), 0);
    const options = [];
    const unitBatches = batches.filter((entry) => entry.allows_units ?? reference.allows_units);
    const palletBatches = batches.filter((entry) => entry.allows_pallets ?? reference.allows_pallets);
    const units = sum(batches, (entry) => entry.units);
    const unitCapacity = sum(unitBatches, (entry) => entry.units);
    const pallets = sum(palletBatches, (entry) => entry.pallets);
    const peaks = sum(palletBatches, (entry) => {
        let available = entry.units;

        return Object.values(entry.peaks).filter((size) => {
            if (size > available) return false;
            available -= size;
            return true;
        }).length;
    });
    const allowsDeficit = !batch && !lot && reference.allows_deficit;

    if (pallets > 0) {
        options.push({ label: 'Palés completos', line_type: 'pallet', quantity_max: pallets });
    }
    if (peaks > 0) {
        options.push({ label: 'Picos (automático)', line_type: 'peak', quantity_max: peaks });
        if (batch) {
            for (const [slot, size] of Object.entries(batch.peaks)) {
                options.push({
                    label: 'Pico ' + slot + ' · ' + number.format(size) + ' uds.',
                    line_type: 'peak', stock_peak_index: Number(slot), units_per_peak: size, quantity_max: 1,
                });
            }
        }
    }
    if (unitCapacity > 0 || allowsDeficit) {
        options.push({ label: 'Unidades', line_type: 'unit', quantity_max: allowsDeficit ? null : unitCapacity });
        for (const box of batch?.boxes ?? reference.boxes) {
            const compatible = unitBatches.filter((entry) => !entry.boxes
                || entry.boxes.some((option) => option.name === box.name && option.units_per_box === box.units_per_box));
            const maximum = sum(compatible, (entry) => Math.floor(entry.units / box.units_per_box));
            if (maximum > 0) {
                options.push({
                    label: box.name + ' · ' + number.format(box.units_per_box) + ' uds./caja',
                    line_type: 'box', box_name: box.name, box_factor: box.units_per_box,
                    units_per_box: box.units_per_box, quantity_max: maximum,
                });
            }
        }
    }

    return options.map((option) => ({
        ...option,
        item_id: batch?.item_id ?? reference.item_id,
        sku: reference.sku,
        description: reference.description,
        stock_lot: lot || null,
        lot: lot || batch?.lot || null,
        stock_pallet_id: batch?.id ?? null,
        units_per_pallet: batch?.units_per_pallet ?? reference.units_per_pallet,
        location_label: batch?.location_label,
        available_units: units,
        available_pallets: pallets,
        available_peaks: peaks,
        order_demand: !batch,
    }));
}

export function bindOrderPeakPreview(form, escapeHtml) {
    const root = form.querySelector('[data-request-peak-preview]');
    const endpoint = form.dataset.peakPreviewEndpoint;
    if (!root || !endpoint) return () => {};

    const confirmation = document.createElement('input');
    confirmation.type = 'hidden';
    confirmation.name = 'peak_confirmation';
    form.append(confirmation);
    let controller;
    let timer;
    let requestBody;
    let ready = true;
    let expanded = false;

    function update(lines) {
        const hasPeaks = lines.some((line) => line.line_type === 'peak');
        const body = hasPeaks ? JSON.stringify({
            client_id: form.dataset.clientId,
            submit_action: 'draft',
            lines: lines.map((line) => ({
                item_id: line.item_id,
                line_type: line.line_type,
                box_name: line.box_name,
                box_factor: line.box_factor,
                stock_pallet_id: line.stock_pallet_id,
                stock_peak_index: line.stock_peak_index,
                stock_lot: line.stock_lot,
                quantity: line.selected_quantity,
                required_units: line.required_units || null,
            })),
        }) : '';
        if (body === requestBody) return;

        controller?.abort();
        clearTimeout(timer);
        requestBody = body;
        ready = !hasPeaks;
        confirmation.value = '';
        root.hidden = !hasPeaks;
        root.textContent = hasPeaks ? 'Consultando el desglose de picos…' : '';
        if (!hasPeaks) return;

        const request = new AbortController();
        controller = request;
        timer = setTimeout(async () => {
            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': form.querySelector('[name="_token"]')?.value ?? '',
                    },
                    body,
                    signal: request.signal,
                });
                const payload = await response.json();
                if (request.signal.aborted) return;

                if (!response.ok || !Array.isArray(payload.data) || !payload.data.length || typeof payload.peak_confirmation !== 'string') {
                    throw new Error(Object.values(payload.errors ?? {}).flat()[0] ?? 'No se pudo consultar la disponibilidad de los picos.');
                }

                const title = 'Desglose de picos solicitados';
                const peaks = payload.data.map((peak) => '<li><strong>' + escapeHtml(peak.sku) + '</strong> · '
                    + escapeHtml(peak.description) + '<br>' + escapeHtml(peak.detail) + '</li>').join('');
                const list = '<ul class="order-peak-breakdown-list">' + peaks + '</ul>';
                if (payload.data.length > 3) {
                    const count = payload.data.reduce((total, peak) => total + peak.count, 0);
                    root.innerHTML = '<details' + (expanded ? ' open' : '') + '><summary>' + title + ' (' + number.format(count)
                        + ')</summary>' + list + '</details>';
                    root.querySelector('details').addEventListener('toggle', (event) => {
                        expanded = event.currentTarget.open;
                    });
                } else {
                    root.innerHTML = '<strong>' + title + '</strong>' + list;
                }
                confirmation.value = payload.peak_confirmation;
                ready = true;
            } catch (error) {
                if (request.signal.aborted) return;

                root.textContent = error instanceof SyntaxError ? 'No se pudo consultar la disponibilidad de los picos.' : error.message;
                const retry = document.createElement('button');
                retry.type = 'button';
                retry.className = 'button-secondary compact-button btn-compact';
                retry.textContent = ' Volver a consultar';
                retry.addEventListener('click', () => {
                    requestBody = null;
                    update(lines);
                });
                root.append(' ', retry);
            }
        }, 180);
    }

    form.addEventListener('submit', (event) => {
        if (ready) return;

        event.preventDefault();
        root.setAttribute('tabindex', '-1');
        root.focus();
    });

    return update;
}

export function bindOrderStockSelector(form, onChange, setFeedback) {
    const root = form.querySelector('[data-request-stock-selector]');
    const summary = root.querySelector('[data-request-stock-reference]');
    const batchInfo = root.querySelector('[data-request-stock-batch-info]');
    const lotSelect = root.querySelector('[data-request-stock-lot]');
    const batchSelect = root.querySelector('[data-request-stock-batch]');
    const lotFilter = root.querySelector('[data-request-stock-lot-filter]');
    const batchFilter = root.querySelector('[data-request-stock-batch-filter]');
    const typeSelect = root.querySelector('[data-request-stock-type]');
    let reference = null;
    let controller = null;
    let presentations = [];

    function setOptions(select, options, value = '') {
        select.replaceChildren(...options.map(([id, label]) => new Option(label, id)));
        if (Array.from(select.options).some((option) => option.value === value)) select.value = value;
    }

    function renderTypes() {
        const batch = reference.batches.find((entry) => String(entry.id) === batchSelect.value);
        presentations = orderStockOptions(reference, lotSelect.value, batch);
        setOptions(typeSelect, presentations.length > 0
            ? presentations.map((option, index) => [String(index), option.label])
            : [['', 'Sin existencias elegibles']]);
        typeSelect.disabled = presentations.length === 0;
        const peakCount = Object.keys(batch?.peaks ?? {}).length;
        batchInfo.textContent = batch ? [
            'Partida #' + batch.id,
            batch.received_on ? 'Entrada ' + batch.received_on : 'Fecha de entrada sin registrar',
            lotName(batch.lot),
            number.format(batch.units) + ' uds.',
            number.format(batch.pallets) + (batch.pallets === 1 ? ' palé completo' : ' palés completos'),
            peakCount > 0 ? number.format(peakCount) + (peakCount === 1 ? ' pico elegible' : ' picos elegibles') : null,
            batch.location_label,
            batch.receipt,
            batch.registered_at ? 'Registro ' + batch.registered_at : null,
        ].filter(Boolean).join(' · ') : [
            'Selección automática ' + reference.rotation,
            reference.batches.some((entry) => !lotSelect.value || entry.lot === lotSelect.value)
                ? 'Puede utilizar varias partidas' : null,
        ].filter(Boolean).join(' · ');
        changeType();
    }

    function changeType() {
        onChange(presentations[Number(typeSelect.value)] ?? null);
    }

    function renderBatches() {
        const current = batchSelect.value;
        const eligible = reference.batches.filter((batch) => !lotSelect.value || batch.lot === lotSelect.value);
        batchFilter.hidden = eligible.length <= limit;
        if (batchFilter.hidden) batchFilter.value = '';
        const options = eligible.map((batch) => [
            String(batch.id),
            ['#' + batch.id, batch.received_on, lotName(batch.lot), number.format(batch.units) + ' uds.', batch.location_label]
                .filter(Boolean).join(' · '),
        ]);
        const filtered = options.filter((option) => matches(option[1], batchFilter.value)).slice(0, limit);
        const selected = options.find((option) => option[0] === current);
        if (selected && !filtered.some((option) => option[0] === current)) filtered.push(selected);
        setOptions(batchSelect, [['', 'Automática (' + reference.rotation + ')'], ...filtered], current);
        batchSelect.disabled = eligible.length === 0;
        renderTypes();
    }

    function renderLots() {
        const current = lotSelect.value;
        const options = reference.lots.map((lot) => [lot.lot, lotName(lot.lot) + ' · ' + number.format(lot.units) + ' uds.']);
        lotFilter.hidden = options.length <= limit;
        const filtered = options.filter((option) => matches(option[1], lotFilter.value)).slice(0, limit);
        const selected = options.find((option) => option[0] === current);
        if (selected && !filtered.some((option) => option[0] === current)) filtered.push(selected);
        setOptions(lotSelect, [['', 'Cualquier lote · ' + number.format(reference.available_units) + ' uds.'], ...filtered], current);
        lotSelect.disabled = options.length === 0;
        renderBatches();
    }

    lotSelect.addEventListener('change', () => {
        batchSelect.value = '';
        batchFilter.value = '';
        renderBatches();
    });
    batchSelect.addEventListener('change', renderTypes);
    typeSelect.addEventListener('change', changeType);
    lotFilter.addEventListener('input', renderLots);
    batchFilter.addEventListener('input', renderBatches);
    for (const filter of [lotFilter, batchFilter]) {
        filter.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') event.preventDefault();
        });
    }

    function reset() {
        controller?.abort();
        reference = null;
        root.hidden = true;
        onChange(null);
    }

    return {
        reset,
        async select(item) {
            reset();
            const request = new AbortController();
            controller = request;
            const url = new URL(form.dataset.searchEndpoint, window.location.origin);
            url.searchParams.set('client_id', form.dataset.clientId ?? '');
            url.searchParams.set('item_id', item.item_id);
            setFeedback('Consultando existencias…');
            try {
                const response = await fetch(url, { signal: request.signal, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Error al consultar el stock');
                const result = await response.json();
                if (request.signal.aborted) return;
                reference = result.data;
                summary.textContent = [reference.description,
                    reference.units_per_pallet > 0 ? number.format(reference.units_per_pallet) + ' uds./palé de catálogo' : null,
                    number.format(reference.available_units) + ' uds. disponibles',
                ].filter(Boolean).join(' · ');
                for (const field of [lotFilter, batchFilter, lotSelect, batchSelect]) field.value = '';
                root.hidden = false;
                renderLots();
                setFeedback(presentations.length > 0 ? '' : 'Sin existencias elegibles para esta referencia.');
            } catch (error) {
                if (error.name !== 'AbortError') setFeedback('No se pudo consultar la disponibilidad. Busca la referencia de nuevo.', 'error');
            }
        },
    };
}
