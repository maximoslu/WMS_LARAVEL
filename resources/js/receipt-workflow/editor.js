import '../../css/goods-receipt-workflow.css';
import { attestReceiptCount, partitionReceiptLine, receiptCountCompatible, receiptQuantityChanges, sumReceiptBreakdown, wholeNumber } from './quantities';

const format = new Intl.NumberFormat('es-ES');
const find = (root, selector) => root.querySelector(selector);
const field = (row, key) => find(row, `[data-line-${key}]`);
const value = (row, key) => field(row, key)?.value?.trim() || '';
const number = (row, key) => wholeNumber(value(row, key));
const peakFields = row => [...row.querySelectorAll('[data-line-peak]')];
const serialField = row => find(row, '[name$="[serial_numbers]"]');
const parseSerials = text => String(text ?? '').split(/\r\n|[\n\r\v\f\x85\u2028\u2029]/u).map(entry => entry.trim()).filter(Boolean);

function assign(input, content) {
    if (input) input.value = content ?? '';
}

function readLine(row) {
    return {
        total: number(row, 'quantity'),
        full: number(row, 'pallet-count'),
        unitsPerPallet: number(row, 'units'),
        peaks: peakFields(row).map(input => wholeNumber(input.value)).filter(Boolean),
        accredited: number(row, 'physical-pallet-count'),
        observed: number(row, 'observed-pallet-count'),
        serials: parseSerials(serialField(row)?.value),
    };
}

function setPeaks(row, peaks) {
    const list = field(row, 'peak-list');
    list.replaceChildren();
    peaks.slice(0, 10).forEach((amount, index) => addReceiptPeak(row, index + 1, amount));
}

export function addReceiptPeak(row, number, value = '') {
    const id = `line-${row.dataset.lineIndex}-peak-${number}`;
    const entry = document.createElement('div');
    entry.className = 'goods-receipt-peak-entry';
    entry.dataset.linePeakEntry = '';
    entry.dataset.peakNumber = number;
    const label = document.createElement('label');
    label.htmlFor = id;
    label.textContent = `Pico ${number}`;
    const input = document.createElement('input');
    input.id = id;
    input.name = `lines[${row.dataset.lineIndex}][peak_${number}]`;
    input.className = 'auth-input';
    input.type = 'number';
    input.min = '1';
    input.step = '1';
    input.inputMode = 'numeric';
    input.value = value;
    input.dataset.linePeak = '';
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'button-secondary compact-button btn-table';
    remove.dataset.removePeak = '';
    remove.textContent = 'Quitar';
    remove.setAttribute('aria-label', `Quitar pico ${number}`);
    entry.append(label, input, remove);
    field(row, 'peak-list').append(entry);
    return input;
}

export function updateReceiptQuantities(row, reason) {
    const mode = find(row, '[data-quantity-mode]');
    if (!mode) return;
    const usesTotal = mode.value === 'total';
    const values = readLine(row);
    const manualBreakdown = reason === 'breakdown' || (row.dataset.receiptManualBreakdown === undefined
        ? Boolean(values.full || values.peaks.length) : row.dataset.receiptManualBreakdown === 'true');
    row.dataset.receiptManualBreakdown = String(manualBreakdown);
    const changes = receiptQuantityChanges(values, mode.value, reason, manualBreakdown);
    if (changes.peaks) {
        assign(field(row, 'pallet-count'), values.unitsPerPallet && values.total ? changes.full : '');
        setPeaks(row, changes.peaks);
    }
    if (changes.total !== undefined) {
        assign(field(row, 'quantity'), changes.total || '');
    }

    field(row, 'quantity').readOnly = !usesTotal;
    const peaks = peakFields(row);
    find(row, '[data-add-peak]').disabled = peaks.length >= 10;
    field(row, 'quantity-help').textContent = usesTotal
        ? 'Indica el total y ajusta la propuesta de palés y picos a la carga real.'
        : 'Indica los palés y picos. El total se calcula.';
    const recalculated = readLine(row);
    assign(field(row, 'pico-total'), recalculated.peaks.reduce((sum, amount) => sum + amount, 0) || '');
    updatePhysicalEvidence(row, recalculated, reason);
}

function updatePhysicalEvidence(row, line, reason) {
    const count = number(row, 'observed-count');
    const distributionChanged = ['quantity', 'units', 'breakdown', 'catalog'].includes(reason);
    const evidence = attestReceiptCount(line, count, reason === 'physical-confirmed' || (!distributionChanged && line.accredited === count));
    assign(field(row, 'physical-pallet-count'), evidence.accredited || '');
    assign(field(row, 'observed-pallet-count'), evidence.observed || '');
    const offer = find(row, '[data-use-proposed-count]');
    const candidate = count || (line.peaks.length ? 0 : line.full);
    const compatible = receiptCountCompatible(line, candidate);
    offer.hidden = !compatible || evidence.accredited > 0;
    const physicalPallets = candidate === 1 ? 'palé físico' : 'palés físicos';
    offer.setAttribute('aria-label', compatible ? `Confirmar ${format.format(candidate)} ${physicalPallets}` : 'Confirmar recuento físico');
    const discrepancy = count > 0 && !compatible;
    field(row, 'observed-count').setAttribute('aria-invalid', String(discrepancy));
    field(row, 'physical-help').textContent = evidence.accredited ? 'Recuento físico acreditado.'
        : discrepancy ? 'El recuento no concilia. Revisa el total, los palés completos y los soportes de los picos.'
            : !offer.hidden ? 'Confirma si coincide con los soportes que has contado.'
                : line.peaks.length ? 'Cuenta los soportes reales, aunque varios picos compartan uno.' : '';
    if (line.accredited !== evidence.accredited) {
        field(row, 'physical-pallet-count').dispatchEvent(new Event('change', { bubbles: true }));
    }
}

export function syncReceiptDestination(row, clientId, source = '') {
    const warehouse = field(row, 'warehouse');
    const location = field(row, 'location');
    if (!warehouse || !location) return;
    const selectedLocation = location.selectedOptions[0];
    const toggle = field(row, 'unlocated-toggle');
    if (selectedLocation?.value && (!warehouse.value || source === 'location')) {
        warehouse.value = selectedLocation.dataset.warehouseId;
        toggle.checked = false;
    }
    for (const option of warehouse.options) {
        option.hidden = Boolean(option.value && (!clientId || (option.dataset.warehouseClient && option.dataset.warehouseClient !== clientId)));
    }
    if (warehouse.selectedOptions[0]?.hidden) warehouse.value = '';
    for (const option of location.options) {
        if (!option.value) continue;
        const compatible = (option.dataset.compatibleClients ?? '').split(',').includes(clientId);
        option.hidden = !compatible || (warehouse.value && option.dataset.warehouseId !== warehouse.value);
    }
    if (location.selectedOptions[0]?.hidden || toggle.checked) location.value = '';
    location.disabled = toggle.checked;
    toggle.disabled = !warehouse.value;
    if (!warehouse.value) toggle.checked = false;
    assign(field(row, 'unlocated'), toggle.checked ? warehouse.value : '');
}

const setText = (root, selector, text) => { const element = find(root, selector); if (element) element.textContent = text; };

function definitionList(root, entries) {
    root.replaceChildren(...entries.map(([label, amount]) => {
        const entry = document.createElement('div');
        const term = document.createElement('dt');
        const value = document.createElement('dd');
        term.textContent = label;
        value.textContent = amount;
        entry.append(term, value);
        return entry;
    }));
}

function lineDestination(row) {
    if (value(row, 'unlocated')) return `SIN UBICAR · ${field(row, 'warehouse').selectedOptions[0]?.textContent.trim() ?? ''}`;
    return value(row, 'location') ? field(row, 'location').selectedOptions[0]?.textContent.trim() : 'Destino pendiente';
}

function lineState(row) {
    const line = readLine(row);
    const sku = value(row, 'sku');
    const item = value(row, 'item-id');
    const description = value(row, 'description');
    const entered = Boolean(sku || item || description || line.total);
    const validBalance = line.unitsPerPallet > 0
        ? line.total === sumReceiptBreakdown(line.full, line.unitsPerPallet, line.peaks)
        : !line.full && !line.peaks.length;
    const pending = entered && (!line.total || !(item || (sku && description)) || !validBalance || line.observed > 0
        || (!value(row, 'location') && !value(row, 'unlocated')) || row.dataset.reviewAi === 'true');
    return { ...line, sku, item, description, entered, pending, validBalance };
}

function updateLinePresentation(row) {
    const entry = lineState(row);
    const details = find(row, '[data-receipt-line-details]');
    details.dataset.receiptKnownItem = String(Boolean(entry.item) && !row.querySelector('[data-receipt-catalog-field] .form-error'));
    const status = find(row, '[data-receipt-line-state]');
    status.dataset.tone = entry.pending ? 'warning' : 'normal';
    status.textContent = entry.pending ? 'Revisar' : (entry.entered ? 'Completa' : 'Pendiente');
    setText(row, '[data-receipt-line-title]', [entry.sku, entry.description].filter(Boolean).join(' · ') || 'Nueva referencia');
    setText(row, '[data-receipt-line-meta]', entry.entered ? `${format.format(entry.total)} uds · ${lineDestination(row)}` : '');
    definitionList(field(row, 'tally'), [
        ['Unidades', format.format(entry.total)],
        ['Palés completos', format.format(entry.full)],
        ['Unidades de pico', format.format(entry.peaks.reduce((sum, amount) => sum + amount, 0))],
        ['Palés físicos acreditados', entry.accredited ? format.format(entry.accredited) : 'Pendiente'],
    ]);
    const breakdown = sumReceiptBreakdown(entry.full, entry.unitsPerPallet, entry.peaks);
    const mismatch = entry.unitsPerPallet
        ? `El total indicado es ${format.format(entry.total)} uds y el desglose suma ${format.format(breakdown)} uds. Ajusta el total o la distribución.`
        : 'Indica las unidades por palé para conciliar los palés completos y picos.';
    const balanceHelp = field(row, 'balance-help');
    balanceHelp.textContent = entry.validBalance ? '' : mismatch;
    field(row, 'quantity').setAttribute('aria-invalid', String(!entry.validBalance));
    const output = field(row, 'warning');
    const warning = row.dataset.aiWarning ?? '';
    output.hidden = !warning;
    output.textContent = warning;
    find(row, '[data-line-split]').disabled = !entry.total || entry.total < 2 || !entry.validBalance;
    return entry;
}

function reviewLine(row, data) {
    const entry = document.createElement('li');
    const name = document.createElement('strong');
    const quantities = document.createElement('span');
    const destination = document.createElement('span');
    const physical = document.createElement('span');
    name.textContent = [data.sku, data.description].filter(Boolean).join(' · ') || 'Referencia pendiente';
    quantities.textContent = `${format.format(data.total)} unidades${data.pending ? ' · Revisar' : ''}`;
    destination.textContent = lineDestination(row);
    physical.textContent = data.accredited ? `${format.format(data.accredited)} palés acreditados` : 'Recuento pendiente';
    entry.append(name, quantities, destination, physical);
    return entry;
}

function summarizeHeader(workflow, form) {
    for (const output of workflow.querySelectorAll('[data-review-header]')) {
        const input = output.dataset.reviewHeader === 'client_id' ? find(form, '[data-receipt-client]')
            : form.elements.namedItem(output.dataset.reviewHeader);
        const date = input?.value?.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        const current = input?.selectedOptions?.[0]?.value ? input.selectedOptions[0].textContent.trim()
            : input?.name === 'supplier_id' && input.value ? find(form, '[data-receipt-supplier-picker] [data-autocomplete-input]')?.value
                : date ? `${date[3]}/${date[2]}/${date[1]}` : input?.value;
        output.textContent = current || 'Pendiente';
    }
}

function setSerials(row, serials) {
    const group = find(row, '[data-shelf-life="serial"]');
    if (serials.length && group) group.hidden = group.disabled = false;
    assign(serialField(row), serials.join('\n'));
}

function updateSplitRow(row, split, sourcePerPallet) {
    find(row, '[data-quantity-mode]').value = sourcePerPallet || split.peaks.length ? 'breakdown' : 'total';
    row.dataset.receiptManualBreakdown = 'true';
    assign(field(row, 'quantity'), split.total);
    assign(field(row, 'units'), sourcePerPallet || '');
    assign(field(row, 'pallet-count'), split.full);
    assign(field(row, 'observed-count'), split.accredited || '');
    assign(field(row, 'physical-pallet-count'), split.accredited || '');
    setPeaks(row, split.peaks);
    setSerials(row, split.serials);
    updateReceiptQuantities(row);
}

function copyIdentity(source, target) {
    for (const key of ['item-id', 'sku', 'description', 'lot']) assign(field(target, key), value(source, key));
    assign(find(target, '[data-autocomplete-input]'), find(source, '[data-autocomplete-input]').value);
    find(target, '[data-autocomplete-clear]').hidden = !value(source, 'item-id');
    const groups = [...source.querySelectorAll('[data-shelf-life]')].filter(group => group.dataset.shelfLife !== 'serial');
    for (const sourceGroup of groups) {
        const targetGroup = find(target, `[data-shelf-life="${sourceGroup.dataset.shelfLife}"]`);
        targetGroup.hidden = sourceGroup.hidden;
        targetGroup.disabled = sourceGroup.disabled;
        const before = [...sourceGroup.querySelectorAll('input')];
        targetGroup.querySelectorAll('input').forEach((input, index) => {
            if (input.type === 'checkbox') input.checked = before[index].checked;
            else input.value = before[index].value;
        });
    }
}

function setupSplit(dialog, workflow, createRow, refresh) {
    const amount = find(dialog, '[data-split-quantity]');
    const serials = find(dialog, '[data-split-serials]');
    const alert = find(dialog, '[data-split-error]');
    let activeRow;
    let source;

    function selection() {
        return {
            fullOrUnits: Number(amount.value),
            peakIndexes: [...dialog.querySelectorAll('[data-split-peak]:checked')].map(entry => Number(entry.value)),
            serials: parseSerials(serials.value),
        };
    }

    function preview() {
        const picked = selection();
        const peaks = source.peaks.filter((_, index) => picked.peakIndexes.includes(index));
        const moved = source.unitsPerPallet || source.peaks.length
            ? sumReceiptBreakdown(picked.fullOrUnits, source.unitsPerPallet, peaks) : picked.fullOrUnits;
        setText(dialog, '[data-split-summary]', `${format.format(moved)} unidades al nuevo destino · ${format.format(source.total - moved)} quedan en origen`);
    }

    function open(row) {
        source = readLine(row);
        activeRow = row;
        const list = find(dialog, '[data-split-peaks-list]');
        list.replaceChildren(...source.peaks.map((units, index) => {
            const label = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.dataset.splitPeak = '';
            checkbox.value = index;
            label.append(checkbox, ` Pico ${index + 1} · ${format.format(units)} unidades`);
            return label;
        }));
        find(dialog, '[data-split-peaks]').hidden = !source.peaks.length;
        find(dialog, '[data-split-quantity-group]').hidden = !source.unitsPerPallet && source.peaks.length > 0;
        find(dialog, '[data-split-serial-group]').hidden = !source.serials.length;
        setText(dialog, '[data-split-origin]', `${value(row, 'sku') || 'Referencia'} · ${format.format(source.total)} unidades`);
        setText(dialog, '[data-split-quantity-label]', source.unitsPerPallet ? 'Palés completos que se trasladan' : 'Unidades que se trasladan');
        amount.value = '0';
        amount.max = source.unitsPerPallet ? source.full : (source.peaks.length ? 0 : source.total);
        serials.value = '';
        alert.hidden = true;
        preview();
        dialog.showModal();
    }

    dialog.addEventListener('input', preview);
    dialog.addEventListener('submit', event => {
        if (event.submitter?.value !== 'apply') return;
        event.preventDefault();
        try {
            const { remaining, moved } = partitionReceiptLine(source, selection());
            const destination = createRow(false);
            copyIdentity(activeRow, destination);
            const client = find(workflow, '[data-receipt-client]').value;
            field(destination, 'warehouse').value = field(activeRow, 'warehouse').value;
            syncReceiptDestination(destination, client);
            updateSplitRow(activeRow, remaining, source.unitsPerPallet);
            updateSplitRow(destination, moved, source.unitsPerPallet);
            dialog.close();
            refresh();
            field(destination, 'location').focus();
        } catch (error) {
            alert.textContent = error.message;
            alert.hidden = false;
        }
    });
    return open;
}

function importAi(workflow, button, createRow, rows, refresh) {
    const response = JSON.parse(button.dataset.aiProposal || '{}');
    const lines = Array.isArray(response) ? response : (response.lines ?? []);
    const available = rows().filter(row => !lineState(row).entered);
    for (const line of lines) {
        const row = available.shift() ?? createRow(false);
        assign(field(row, 'item-id'), line.matched_item_id);
        assign(field(row, 'sku'), line.sku);
        assign(field(row, 'description'), line.description);
        assign(find(row, '[data-autocomplete-input]'), [line.sku, line.description].filter(Boolean).join(' · '));
        find(row, '[data-autocomplete-clear]').hidden = !line.matched_item_id;
        assign(field(row, 'lot'), line.lot);
        assign(field(row, 'quantity'), line.total_units);
        assign(field(row, 'units'), line.units_per_pallet);
        assign(field(row, 'pallet-count'), line.full_pallets);
        setPeaks(row, (line.peaks ?? []).map(wholeNumber).filter(Boolean));
        row.dataset.receiptManualBreakdown = String(Boolean(line.full_pallets || line.peaks?.length));
        setSerials(row, line.serial_numbers ?? []);
        find(row, '[data-quantity-mode]').value = line.full_pallets || line.peaks?.length ? 'breakdown' : 'total';
        row.dataset.reviewAi = 'true';
        const declared = !line.total_units && line.reported_quantity && line.unit_of_measure_label
            ? `Documento: ${format.format(line.reported_quantity)} ${line.unit_of_measure_label}. Indica su equivalencia en unidades de producto.` : '';
        row.dataset.aiWarning = [declared, ...(line.warnings ?? []).slice(0, 2)].filter(Boolean).join(' ')
            || 'Revisa los datos propuestos antes de confirmar.';
        find(row, '[data-receipt-line-details]').open = false;
        updateReceiptQuantities(row);
    }
    button.disabled = true;
    const notice = find(workflow, '[data-receipt-line-notice]');
    notice.hidden = false;
    notice.textContent = 'Propuesta añadida al editor. Revisa sus cantidades y destinos.';
    refresh();
}

function importAiHeader(form, button) {
    const proposed = JSON.parse(button.dataset.aiHeader || '{}');
    for (const key of ['receipt_number', 'document_date']) {
        const input = form.elements.namedItem(key);
        if (input && !input.value && proposed[key]) input.value = proposed[key];
    }
    const supplier = form.elements.namedItem('supplier_id');
    if (supplier && !supplier.value && proposed.supplier_id) {
        supplier.value = proposed.supplier_id;
        const input = find(form, '[data-receipt-supplier-picker] [data-autocomplete-input]');
        if (input) input.value = proposed.supplier_name || input.value || 'Proveedor identificado en el albarán';
    }
    button.disabled = true;
}

function setupScanner(row) {
    const scanner = find(row, '[data-receipt-scan]');
    if (!scanner || typeof window.BarcodeDetector !== 'function') return;
    scanner.hidden = false;
    const input = find(scanner, 'input');
    input.addEventListener('change', async () => {
        if (!input.files[0]) return;
        const output = field(row, 'warning');
        const bitmap = await createImageBitmap(input.files[0]).catch(() => null);
        try {
            const [result] = bitmap ? await new window.BarcodeDetector().detect(bitmap) : [];
            if (!result?.rawValue) throw new Error('Código no detectado');
            const search = find(row, '[data-autocomplete-input]');
            search.value = result.rawValue;
            search.dispatchEvent(new Event('input', { bubbles: true }));
            search.focus();
        } catch {
            output.hidden = false;
            output.textContent = 'No se detectó un código. Prueba otra foto o escribe la referencia.';
        } finally {
            bitmap?.close();
            input.value = '';
        }
    });
}

export function bindWorkflowLine(row) {
    if (find(row, '[data-receipt-line-details]')) setupScanner(row);
}

export function setupReceiptWorkflow(form, createRow) {
    const workflow = form.closest('[data-receipt-workflow]');
    if (!workflow) return;
    const rows = () => [...form.querySelectorAll('[data-line-row]')];
    const panels = [...workflow.querySelectorAll('[data-receipt-panel]')];
    const edit = panels.length > 1;
    const stepInput = find(form, '[data-receipt-step-input]');
    const documentName = find(workflow, '[data-review-document]');
    const ai = find(form, '[data-receipt-interpret]');
    const client = find(form, '[data-receipt-client]');
    let stage = Number(workflow.dataset.currentStep);
    let submitting = false;

    function refresh() {
        if (!edit) return;
        const entries = rows().map(row => [row, updateLinePresentation(row)]).filter(([, data]) => data.entered);
        const sum = key => entries.reduce((total, [, data]) => total + data[key], 0);
        const references = new Set(entries.map(([, data], index) => data.item || data.sku || `unidentified-${index}`)).size;
        const pending = entries.filter(([, data]) => data.pending).length;
        const unlocated = entries.filter(([row]) => value(row, 'unlocated')).length;
        definitionList(find(workflow, '[data-receipt-metrics]'), [
            ['Referencias', format.format(references)], ['Unidades de producto', format.format(sum('total'))],
            ['Palés físicos acreditados', format.format(sum('accredited'))], ['Líneas pendientes', format.format(pending)],
            ['Líneas en SIN UBICAR', format.format(unlocated)],
        ]);
        setText(workflow, '[data-receipt-reference-count]', `${format.format(references)} ${references === 1 ? 'referencia' : 'referencias'}`);
        const review = find(workflow, '[data-receipt-review-lines]');
        review.replaceChildren(...entries.map(([row, data]) => reviewLine(row, data)));
        summarizeHeader(workflow, form);
    }

    function showStep(next, focus = true) {
        if (!edit || next < 1 || next > 3) return;
        stage = next;
        stepInput.value = String(next);
        workflow.dataset.currentStep = String(next);
        panels.forEach(panel => { panel.hidden = Number(panel.dataset.receiptPanel) !== next; });
        workflow.querySelectorAll('[data-receipt-step]').forEach(button => {
            if (Number(button.dataset.receiptStep) === next) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        find(workflow, '[data-receipt-previous]').hidden = next === 1;
        find(workflow, '[data-receipt-next]').hidden = next === 3;
        const confirm = find(workflow, '[data-receipt-confirm]');
        if (confirm) confirm.hidden = next !== 3;
        refresh();
        if (focus) find(workflow, `#receipt-step-heading-${next}`).focus();
    }

    const openSplit = edit ? setupSplit(find(workflow, '[data-receipt-split-dialog]'), workflow, createRow, refresh) : null;

    workflow.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.matches('[data-receipt-step]')) showStep(Number(button.dataset.receiptStep));
        if (button.matches('[data-receipt-previous]')) showStep(stage - 1);
        if (button.matches('[data-receipt-next]')) showStep(stage + 1);
        if (button.matches('[data-add-line], [data-remove-line], [data-add-peak], [data-remove-peak]')) refresh();
        if (button.matches('[data-receipt-manual]')) {
            const row = rows().find(row => !lineState(row).entered) || createRow(false);
            find(row, '[data-receipt-line-details]').open = true;
            find(row, '[data-autocomplete-input]').focus();
            refresh();
        }
        if (button.matches('[data-line-split]')) openSplit(button.closest('[data-line-row]'));
        if (button.matches('[data-use-ai-proposal]')) importAi(workflow, button, createRow, rows, refresh);
        if (button.matches('[data-use-ai-header]')) { importAiHeader(form, button); refresh(); }
        if (button.matches('[data-use-proposed-count]')) {
            const row = button.closest('[data-line-row]');
            if (!number(row, 'observed-count')) assign(field(row, 'observed-count'), number(row, 'pallet-count'));
            updateReceiptQuantities(row, 'physical-confirmed');
        }
    });

    const quantityReasons = new Map([
        ['lineQuantity', 'quantity'], ['lineUnits', 'units'], ['linePalletCount', 'breakdown'], ['linePeak', 'breakdown'], ['lineObservedCount', 'physical'],
    ]);
    form.addEventListener('input', event => {
        const row = event.target.closest('[data-line-row]');
        for (const [attribute, reason] of quantityReasons) {
            if (row && Object.hasOwn(event.target.dataset, attribute)) updateReceiptQuantities(row, reason);
        }
        if (row?.dataset.reviewAi === 'true' && event.target.matches('[data-line-quantity], [data-line-units], [data-line-pallet-count], [data-line-peak]')
            && lineState(row).validBalance && number(row, 'quantity')) {
            delete row.dataset.reviewAi;
            delete row.dataset.aiWarning;
        }
        refresh();
    });
    form.addEventListener('change', event => {
        const row = event.target.closest('[data-line-row]');
        if (event.target === client) rows().forEach(entry => syncReceiptDestination(entry, client.value));
        if (row && event.target.matches('[data-line-warehouse], [data-line-location], [data-line-unlocated-toggle]')) {
            syncReceiptDestination(row, client.value, event.target.matches('[data-line-location]') ? 'location' : '');
        }
        if (row && event.target.matches('[data-quantity-mode]')) updateReceiptQuantities(row, 'mode');
        refresh();
    });
    form.addEventListener('receipt-lines-updated', refresh);
    document.addEventListener('receipt-document-changed', event => {
        const attached = event.detail?.document;
        if (documentName) documentName.textContent = attached?.name || 'Sin documento';
        if (!ai) return;
        ai.disabled = ai.dataset.aiEnabled !== '1' || !attached;
        setText(workflow, '[data-receipt-interpret-help]', ai.dataset.aiEnabled !== '1' ? 'IA no disponible'
            : attached ? 'Genera una propuesta para revisar.' : 'Adjunta un albarán en el paso anterior.');
    });
    form.addEventListener('invalid', event => {
        const invalidStep = Number(event.target.closest('[data-receipt-panel]')?.dataset.receiptPanel);
        if (!Number.isNaN(invalidStep) && stage !== invalidStep) showStep(invalidStep, false);
        const detail = event.target.closest('[data-receipt-line-details]');
        if (detail) detail.open = true;
    }, true);
    form.addEventListener('submit', event => {
        if (submitting) return event.preventDefault();
        if (event.submitter?.matches('[name="start_capture"]')) stepInput.value = '1';
        if (event.defaultPrevented) return;
        submitting = true;
        event.submitter?.setAttribute('aria-disabled', 'true');
    });
    window.addEventListener('pageshow', () => {
        submitting = false;
        workflow.querySelectorAll('[type="submit"][aria-disabled="true"]').forEach(button => button.removeAttribute('aria-disabled'));
    });

    if (edit) showStep(stage, false);
}
