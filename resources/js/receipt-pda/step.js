import { bindScanInput } from '../scan/scanner.js';
import { createPdaScanAdapter } from '../scan/pda-adapter.js';
import { receiptScan, validateReceiptDraft } from './draft.js';

const messages = {
    blocked: 'Acceso pendiente. Identifícate en el dispositivo y la nave originales o consulta a Administración.',
    pending: 'Hay una recepción pendiente de respuesta. Consulta su comprobante.',
    uncertain: 'Respuesta pendiente. Consulta el comprobante antes de continuar.',
    missing: 'Todavía no hay comprobante. Puedes reenviar la misma operación.',
    rejected: 'Revisa los datos señalados antes de continuar.',
};

export function mountReceiptStep(root, { line, context, flow, onReceipt }) {
    const form = root.querySelector('form');
    const fields = form.elements;
    const one = selector => root.querySelector(selector);
    const scan = one('[data-receipt-scan]');
    const status = one('[data-receipt-status]');
    const readButton = one('[data-read]');
    const review = one('[data-review]');
    const confirm = one('[data-confirm]');
    const recover = one('[data-recover]');
    const retry = one('[data-retry]');
    const hints = one('[data-label-dates]');
    const details = one('[data-receipt-details]');
    const receiptStamp = one('[data-receipt-stamp]');
    const scanner = createPdaScanAdapter(root);
    let checked = false;
    let sending = false;
    let mayRetry = false;
    let activeKey = null;

    const draft = () => Object.fromEntries(new FormData(form));
    const pending = () => flow.pendingState(line());

    function showErrors(errors) {
        for (const label of root.querySelectorAll('[data-error]')) {
            const field = label.dataset.error;
            label.textContent = errors[field] ?? '';
            fields[field].toggleAttribute('aria-invalid', Boolean(errors[field]));
        }
        const first = Object.keys(errors)[0];
        if (first) fields[first]?.focus();
    }

    function refresh() {
        const current = line();
        const scope = context();
        const scopePending = pending();
        const visible = Boolean(scope.active && current?.authorized && scopePending !== 'blocked');
        const locked = !visible || !current?.ownsAssignment || scopePending !== 'none' || sending;
        const key = visible ? JSON.stringify([scope.client, scope.warehouse, scope.operator, scope.device, current.id]) : null;
        if (key !== activeKey || (!visible && !form.hidden)) {
            form.reset();
            scanner.reset();
            hints.textContent = '';
            showErrors({});
            checked = false;
            mayRetry = false;
            activeKey = key;
        }
        form.hidden = !visible;
        confirm.hidden = !visible;
        if (details) details.hidden = !visible;
        if (receiptStamp) receiptStamp.hidden = !visible;
        for (const input of form.querySelectorAll('input,textarea')) input.disabled = locked;
        review.disabled = locked;
        readButton.disabled = locked;
        confirm.disabled = locked || !checked || !current.reviewed;
        recover.hidden = !visible || scopePending !== 'visible';
        recover.disabled = sending;
        retry.hidden = !visible || scopePending !== 'visible' || !mayRetry;
        retry.disabled = sending;
        for (const key of ['lot', 'expiry', 'bestBefore', 'serials']) {
            const required = key === 'serials' ? current?.requirements?.serial === 'required' : current?.requirements?.[key];
            fields[key].setAttribute('aria-required', String(Boolean(required)));
            one('[data-required="' + key + '"]').hidden = !required;
        }
    }

    function dirty() {
        checked = false;
        refresh();
    }

    function read(raw) {
        if (pending() !== 'none' || sending || scan.disabled) return;
        const captured = scanner.submit(raw, { source: 'keyboard' });
        if (captured.status === 'invalid') dirty();
        if (captured.status === 'invalid' || captured.status === 'duplicate') {
            status.textContent = captured.status === 'duplicate'
                ? 'Lectura duplicada omitida.'
                : 'Etiqueta inválida. Escanea de nuevo o escribe el código.';
        }
        scan.focus();
    }

    bindScanInput(scan, read);
    readButton.addEventListener('click', () => {
        const raw = scan.value;
        scan.value = '';
        read(raw);
    });

    root.addEventListener('pda:scan', event => {
        if (pending() !== 'none' || sending || scan.disabled) return;
        const capture = receiptScan(event.detail?.raw);
        dirty();
        if (!capture.accepted) {
            status.textContent = capture.error;
            scan.focus();
            return;
        }
        const values = capture.fields;
        if (values.articleCode && !line().articleCodes.includes(values.articleCode)) {
            status.textContent = 'El código leído no corresponde al artículo de esta tarea.';
            scan.focus();
            return;
        }
        if (fields.lot.value && values.lot && fields.lot.value !== values.lot) {
            for (const key of ['expiry', 'bestBefore', 'serials']) fields[key].value = '';
            hints.textContent = '';
        }
        for (const key of ['articleCode', 'lot', 'quantity']) {
            if (values[key] !== undefined) fields[key].value = values[key];
        }
        if (values.serial) {
            const serials = fields.serials.value.split(/\r?\n/).map(value => value.trim()).filter(Boolean);
            if (!serials.includes(values.serial)) fields.serials.value = [...serials, values.serial].join('\n');
        }
        const dates = [
            values.expiryLabel && 'Caducidad ' + values.expiryLabel,
            values.bestBeforeLabel && 'Consumo preferente ' + values.bestBeforeLabel,
        ].filter(Boolean);
        if (dates.length) hints.textContent = 'En la etiqueta (AAMMDD): ' + dates.join(' · ') + '. Comprueba e introduce las fechas.';
        showErrors({});
        status.textContent = 'Lectura capturada. Revisa los datos de recepción.';
    });

    form.addEventListener('input', event => {
        if (event.target !== scan) {
            event.target.removeAttribute('aria-invalid');
            const error = one('[data-error="' + event.target.name + '"]');
            if (error) error.textContent = '';
            dirty();
        }
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (review.disabled) return;
        const validation = validateReceiptDraft(draft(), line());
        showErrors(validation.errors);
        checked = validation.valid && line().reviewed;
        status.textContent = !line().reviewed
            ? 'La propuesta sigue pendiente de revisión en Entradas.'
            : (checked ? 'Datos revisados. Confirma la recepción cuando esté lista.' : messages.rejected);
        refresh();
    });

    async function run(action) {
        const values = draft();
        const target = line();
        sending = true;
        refresh();
        try {
            const result = await flow[action](target, values);
            if (line()?.id !== target?.id) return;
            mayRetry = result.state === 'missing';
            if (result.state === 'confirmed') {
                checked = false;
                form.reset();
                scanner.reset();
                hints.textContent = '';
                onReceipt(result.receipt);
                const outcome = action === 'recover' ? 'Comprobante recuperado.' : 'Comprobante recibido.';
                status.textContent = outcome + ' Recepción de ' + result.receipt.quantity + ' unidades registrada.';
            } else {
                if (result.state === 'rejected') checked = false;
                showErrors(result.errors ?? {});
                status.textContent = messages[result.state] ?? 'La operación sigue en curso.';
            }
        } catch {
            status.textContent = 'No se pudo guardar el estado del terminal. Consulta a Administración.';
        } finally {
            sending = false;
            refresh();
            const invalid = form.querySelector('[aria-invalid]');
            if (invalid) invalid.focus();
            else if (!recover.hidden) recover.focus();
            else if (!scan.disabled) scan.focus();
        }
    }

    confirm.addEventListener('click', () => run('confirm'));
    recover.addEventListener('click', () => run('recover'));
    retry.addEventListener('click', () => run('retry'));
    refresh();
    if (pending() === 'visible') status.textContent = messages.pending;

    return refresh;
}
