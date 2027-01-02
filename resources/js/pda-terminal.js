import {confirmationInput, matchesStepReceipt, mayHaveCommitted, readPdaResponse} from './pda-confirmation.js';
import {attachPdaReading} from './scan/pda-reading.js';
import {decodeBarcode} from './scan/scanner.js';
import {attachGuidedReceipt} from './receipt-pda/terminal.js';
import './pda-operation-forms.js';

for (const scope of document.querySelectorAll('select[data-pda-scope]')) {
    const sync = () => {
        const option = scope.selectedOptions[0];
        scope.form.elements.client_id.value = option?.dataset.client ?? '';
        scope.form.elements.warehouse_id.value = option?.dataset.warehouse ?? '';
    };
    scope.addEventListener('change', sync);
    sync();
}

const shell = document.querySelector('[data-pda-terminal]');
if (shell) setupTerminal(shell);

function setupTerminal(root) {
    const node = (name) => root.querySelector('[data-pda-' + name + ']');
    const text = (name, value) => { node(name).textContent = value ?? ''; };
    const show = (name, visible) => { node(name).hidden = !visible; };
    const statusLabels = {
        pending: 'Pendiente', in_progress: 'En curso', paused: 'Pausada',
        incident: 'Con incidencia', closed: 'Completada', reserved: 'Asignada',
    };
    const sources = {dispatch: 'Expedición', receipt: 'Recepción', inventory: 'Inventario', putaway: 'Ubicación', picking: 'Preparación'};
    const priorities = {1: 'Urgente', 2: 'Alta', 3: 'Normal', 4: 'Baja'};
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const pendingKey = 'maximo-pda-pending';
    const api = root.dataset.api;
    let activeTask;
    let session;
    let currentPage = 1;
    let queueMode = 'all';
    let viewRequest = 0;
    const shiftModes = ['pending', 'assigned', 'running', 'completed'];
    const queueModes = ['all', 'exceptions', 'picking', ...shiftModes];
    let nextTask, resumeTask;
    let heartbeat;
    let primaryAction;
    let working = false;
    let pending = null;
    const reading = attachPdaReading(root, () => Boolean(session && activeTask && !working && !pending
        && !node('detail').hidden && !node('scanner').hidden));
    const guidedReceipt = attachGuidedReceipt(root, (action, lines) => command(action, {
        step_id: activeTask.step.id, receipt_lines: lines,
    }), registerDamage, () => Boolean(session && activeTask?.step?.receipt && !working && !pending && !node('step-form').hidden), reading.reset,
    (line_id, quantity, pallets) => request(api + '/tareas/' + activeTask.task.id + '/destinos-recepcion?' + new URLSearchParams({
        line_id, quantity, ...(pallets ? {physical_pallet_count: pallets} : {}),
    })),
    reading.reject);

    async function request(url, method = 'GET', body = null) {
        const headers = {Accept: 'application/json', 'X-CSRF-TOKEN': csrf};
        const options = {method, headers, credentials: 'same-origin', signal: AbortSignal.timeout(15000)};
        if (body instanceof FormData) {
            options.body = body;
        } else if (body !== null) {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }
        return readPdaResponse(await fetch(url, options));
    }

    function notice(message, retry = false, confirmed = false) {
        text('message', message);
        node('notice').toggleAttribute('data-pda-confirmed', confirmed);
        show('notice', Boolean(message));
        show('retry', retry);
        show('recover', retry);
    }

    function showPendingRefresh(focus = true) {
        show('detail', false);
        show('queue', false);
        notice('Acción guardada. Consulta el estado para actualizar la tarea.', false, true);
        show('recover', true);
        if (focus) node('recover').focus();
    }

    function connection() {
        const online = navigator.onLine;
        text('connection', online ? 'En línea' : 'Sin conexión');
        node('connection').dataset.state = online ? 'online' : 'offline';
    }

    function taskStatus(status, assigned) {
        return status === 'pending' && assigned ? 'reserved' : status;
    }

    function remember(value) {
        const scope = value?.scope ?? pending?.scope;
        pending = value;
        if (!scope) return;
        try {
            const key = pendingKey + ':' + scope;
            if (value) sessionStorage.setItem(key, JSON.stringify(value));
            else sessionStorage.removeItem(key);
        } catch {
            // The current page can still retry while browser storage is unavailable.
        }
    }

    function restorePending() {
        const scope = scopeKey();
        try {
            const saved = JSON.parse(sessionStorage.getItem(pendingKey + ':' + scope));
            if (saved?.scope === scope) return saved;
            const legacy = JSON.parse(sessionStorage.getItem(pendingKey));
            if (legacy?.scope === scope) {
                remember(legacy);
                sessionStorage.removeItem(pendingKey);
                return legacy;
            }
        } catch {
            return null;
        }
        return null;
    }

    function signedOut(message = '') {
        viewRequest++;
        currentPage = 1;
        queueMode = 'all';
        session = null;
        activeTask = null;
        guidedReceipt.set(null);
        reading.reset();
        clearTimeout(heartbeat);
        show('login-panel', true);
        show('work-panel', false);
        notice(message);
        node('login-form').elements.email.focus();
    }

    function errorMessage(error) {
        if (error.status === 401 || error.status === 403 || error.status === 419) {
            if (error.status === 419) {
                location.reload();
                return;
            }
            signedOut(error.message);
            return;
        }
        notice(error.status ? error.message : 'Sin respuesta. Comprueba la conexión e inténtalo de nuevo.');
    }

    async function establish() {
        connection();
        try {
            session = await request(api + '/sesion');
        } catch (error) {
            signedOut(error.status === 401 ? '' : error.message);
            return;
        }
        text('operator', session.operator);
        text('scope', [session.client, session.warehouse, session.device].filter(Boolean).join(' · '));
        show('login-panel', false);
        show('work-panel', true);
        pending = pending?.scope === scopeKey() ? pending : restorePending();
        if (pending) {
            await updateFromServer();
            return;
        }
        await loadQueue();
    }

    function scopeKey() {
        return JSON.stringify([session?.operator_id, session?.device_id, session?.client_id, session?.warehouse_id]);
    }

    async function loadQueue(page = currentPage, focus = false, focusTask = null) {
        const requestNumber = ++viewRequest;
        clearTimeout(heartbeat);
        activeTask = null;
        guidedReceipt.set(null);
        reading.reset();
        show('detail', false);
        show('queue', true);
        const mode = queueMode;
        const list = node('tasks');
        list.replaceChildren();
        show('queue-loading', true);
        show('pager', false);
        show('turn-actions', false);
        show('shift', false);
        for (const name of queueModes) node('queue-' + name).setAttribute('aria-pressed', String(mode === name));
        let queue;
        try {
            queue = await request(api + '/tareas?page=' + page + '&queue=' + mode);
        } catch (error) {
            if (requestNumber !== viewRequest) return;
            throw error;
        } finally {
            if (requestNumber === viewRequest) show('queue-loading', false);
        }
        if (requestNumber !== viewRequest) return;
        if (page > queue.last_page) return loadQueue(queue.last_page, focus, focusTask);
        currentPage = queue.current_page;
        nextTask = queue.next_task;
        resumeTask = queue.resume_task;
        show('turn-actions', Boolean(nextTask || resumeTask));
        show('next-card', Boolean(nextTask));
        show('resume-card', Boolean(resumeTask));
        for (const [name, task] of [['next', nextTask], ['resume', resumeTask]]) {
            text(name + '-summary', task ? [taskReference(task), session.warehouse, task.picking_location].filter(Boolean).join(' · ') : '');
        }
        show('shift', Boolean(queue.shift));
        for (const mode of shiftModes) text('count-' + mode, queue.shift?.[mode] ?? 0);
        const load = queue.picking_workload;
        show('queue-picking', Boolean(load));
        show('queue-workload', Boolean(load) && mode !== 'exceptions');
        if (load) {
            const assigned = load.tasks === 1 ? ' tarea de preparación asignada' : ' tareas de preparación asignadas';
            text('queue-workload', load.tasks + assigned + ' · ' + load.units
                + ' uds. por comprobar' + (load.at_risk ? ' · ' + load.at_risk + ' en riesgo' : ''));
        }
        let returnTo = node('queue-heading');
        let group = '';
        for (const task of queue.data) {
            if (task.source_type === 'picking' && load) {
                const zone = task.picking_zone || (task.picking_location ? 'Sin zona' : 'Sin siguiente ubicación');
                const key = JSON.stringify([task.priority, zone]);
                if (group !== key) {
                    const heading = document.createElement('h2');
                    heading.className = 'pda-help';
                    heading.textContent = [session.warehouse, zone, priorities[task.priority]].filter(Boolean).join(' · ');
                    list.append(heading);
                    group = key;
                }
            } else {
                group = '';
            }
            const button = document.createElement('button');
            button.className = 'pda-task-row';
            button.type = 'button';
            button.dataset.task = task.id;
            button.dataset.version = task.version;
            button.dataset.available = String(task.status === 'pending' && task.assignee_id === null);
            const summary = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = taskReference(task);
            const subtitle = document.createElement('span');
            subtitle.textContent = [session.warehouse, 'Tarea ' + task.id, priorities[task.priority] ?? 'Normal', task.picking_location,
                task.assignment_expired ? 'Asignación vencida' : null,
                task.assignee_id === null ? 'Tomar tarea' : null].filter(Boolean).join(' · ');
            const label = document.createElement('span');
            label.className = 'pda-tag';
            const state = taskStatus(task.status, task.assignee_id !== null && !task.assignment_expired);
            button.dataset.state = state;
            label.textContent = statusLabels[state] ?? state;
            summary.append(title, subtitle);
            button.append(summary, label);
            list.append(button);
            if (task.id === focusTask) returnTo = button;
        }
        if (!queue.data.length) {
            const empty = document.createElement('p');
            empty.className = 'pda-empty';
            empty.textContent = mode === 'exceptions' ? 'No hay tareas con incidencias ni asignaciones vencidas en esta nave.'
                : mode === 'completed' ? 'Todavía no tienes tareas completadas hoy en esta nave.'
                    : 'No hay tareas en este estado para esta nave.';
            list.append(empty);
        }
        show('pager', queue.last_page > 1);
        text('page-label', currentPage + ' / ' + queue.last_page);
        node('prev').disabled = page <= 1;
        node('next').disabled = page >= queue.last_page;
        if (focus) returnTo.focus();
    }

    async function loadTask(id, focus = false) {
        const requestNumber = ++viewRequest;
        let snapshot;
        try {
            snapshot = await request(api + '/tareas/' + id);
        } catch (error) {
            if (requestNumber !== viewRequest) return;
            throw error;
        }
        if (requestNumber !== viewRequest) return;
        activeTask = snapshot;
        renderTask(focus);
        scheduleHeartbeat();
    }

    function taskReference(task) {
        return (task.kind === 'reposicion' ? 'Reposición' : (sources[task.source_type] ?? 'Tarea')) + ' #' + task.source_id;
    }

    function renderPutaway(putaway, replenishment) {
        show('putaway', Boolean(putaway));
        for (const field of ['unit', 'serials', 'location', 'reason']) node('putaway-' + field).value = '';
        if (!putaway) return;
        const {held, proposals = []} = putaway;
        text('putaway-title', replenishment ? 'Reposición guiada' : 'Ubicación guiada');
        text('putaway-origin', putaway.origin ? 'Origen · ' + putaway.origin : '');
        text('putaway-load', held?.unit ? held.unit + ' · ' + held.quantity_units + ' unidades' : '');
        show('putaway-load', Boolean(held?.unit));
        const winner = proposals.find(row => row.status === 'eligible' && row.authorized);
        text('putaway-decision', held ? 'Instrucción vigente · ' + held.label
            : putaway.message || (!winner ? proposals.map(row => row.label + ' · ' + row.message).join(' / ') || 'No hay destinos habilitados.' : winner.message));
        const select = node('putaway-destination');
        select.replaceChildren();
        if (winner) select.add(new Option(winner.label, winner.id));
        show('putaway-destination-panel', !held);
        show('putaway-location-panel', Boolean(held));
        show('putaway-release', !held);
        node('putaway-commit').disabled = !held && !winner;
        text('putaway-commit', held ? 'Confirmar traslado' : 'Obtener instrucción de traslado');
    }

    function renderTask(focus) {
        const {task, step, assignment, confirmed, total, physical_uncertain: uncertain, closure_outcome: outcome} = activeTask;
        show('queue', false);
        show('detail', true);
        text('reference', taskReference(task) + ' · Tarea ' + task.id);
        text('task-warehouse', activeTask.warehouse ?? session.warehouse);
        const state = taskStatus(task.status, assignment.status === 'current');
        node('task-state').dataset.state = state;
        text('task-state', statusLabels[state] ?? state);
        text('progress', ({
            origin: 'Mercancía confirmada en origen. Tarea cerrada sin traslado.',
            not_started: 'Tarea cerrada sin emitir una instrucción.',
        })[outcome] ?? (confirmed + ' de ' + total + ' pasos confirmados'));
        const meter = node('progress-bar');
        meter.max = Math.max(total, 1);
        meter.value = confirmed;
        show('progress-bar', total > 0 && !outcome);
        text('article', step?.sku);
        text('description', step?.description);
        text('quantity', step?.quantity);
        show('article-block', Boolean(step?.sku || step?.description));
        show('quantity-block', Boolean(step?.quantity));
        show('location-block', Boolean(step?.locations.length));
        show('facts', Boolean(step?.sku || step?.description || step?.locations.length || step?.quantity));
        node('locations').replaceChildren(...(step?.locations ?? []).map((location) => {
            const row = document.createElement('span');
            row.textContent = [location.location, location.lot, location.quantity].filter(Boolean).join(' · ');
            return row;
        }));
        const current = assignment.status === 'current';
        const running = task.status === 'in_progress';
        const ready = current && running && step && (step.kind !== 'physical' || step.status !== 'pending');
        let assignmentCopy = {
            busy: 'La tarea está abierta en otra sesión. Actualiza el estado cuando finalice o venza.',
            expired: 'La asignación venció. Recupera la tarea para continuar.',
            unclaimed: 'Toma la tarea para iniciar el trabajo.',
            closed: 'La tarea quedó cerrada.',
        }[assignment.status] ?? '';
        if (uncertain && !step?.receipt) assignmentCopy = 'Hay un paso físico iniciado. Comprueba el resultado en el origen antes de continuar.';
        const requiresReconciliation = task.source_type === 'putaway' && uncertain && !current;
        if (task.status === 'incident') assignmentCopy = 'La incidencia quedó registrada. Administración debe resolverla.';
        if (requiresReconciliation) assignmentCopy = 'La plaza sigue reservada. Administración debe conciliar la situación física.';
        text('assignment', assignmentCopy);
        primaryAction = null;
        if (!current && !requiresReconciliation && ['unclaimed', 'expired'].includes(assignment.status) && task.status !== 'incident') {
            primaryAction = ['acquire', assignment.status === 'expired' ? 'Recuperar tarea' : 'Tomar tarea'];
        } else if (current && task.status === 'pending') {
            primaryAction = ['start', 'Empezar tarea'];
        } else if (current && task.status === 'paused') {
            primaryAction = ['resume', 'Reanudar'];
        } else if (current && running && !step) {
            const label = task.source_type !== 'picking' ? 'Cerrar tarea'
                : activeTask.picking_has_cargo ? 'Entregar a packing' : 'Cerrar con faltantes';
            primaryAction = ['close', label];
        } else if (current && running && step.kind === 'physical' && step.status === 'pending' && !step.putaway) {
            primaryAction = ['start_step', 'Iniciar paso'];
        }
        const wave = activeTask.wave;
        const needsWave = current && running && Boolean(wave?.required);
        const heading = step ? step.instruction || 'Siguiente instrucción'
            : task.status === 'closed' ? 'Tarea completada' : 'Instrucciones completadas';
        text('task-heading', needsWave ? 'Preparación de oleada' : heading);
        if (needsWave) {
            primaryAction = null;
            show('facts', false);
        }
        renderWave(wave, needsWave);
        show('primary', Boolean(primaryAction));
        text('primary', primaryAction?.[1]);
        const putaway = current && running ? step?.putaway : null;
        const picking = ready ? step.picking : null;
        show('step-form', !needsWave && Boolean(ready || putaway));
        show('incident', current && ['in_progress', 'paused'].includes(task.status));
        node('incident').open = false;
        const proof = node('step-form').elements.evidence;
        proof.replaceChildren(new Option('Selecciona el comprobante', ''));
        for (const evidence of step?.evidence ?? []) proof.add(new Option(evidence.label, evidence.id));
        if (proof.options.length === 2) proof.selectedIndex = 1;
        const isReceipt = Boolean(ready && step.receipt);
        const needsProof = Boolean(ready && step.kind !== 'check' && !isReceipt && !putaway && !picking);
        const chooseProof = needsProof && !step.automatic_evidence;
        show('evidence-panel', chooseProof);
        show('evidence-help', needsProof && proof.options.length === 1);
        text('evidence-help', 'Si la acción física ya se ejecutó, actualiza y comprueba su registro antes de continuar.');
        const needsWaveCode = needsWave && wave.required !== 'unavailable';
        const needsStepCode = !needsWave && Boolean(putaway || picking?.booked
            || (ready && !picking && (isReceipt ? !step.receipt.block : step.codes.length)));
        const scan = node('scan');
        reading.reset();
        show('scanner', needsWaveCode || needsStepCode);
        renderPutaway(putaway, task.kind === 'reposicion');
        show('confirm', !isReceipt && !putaway && !picking);
        renderPicking(picking);
        node('confirm').disabled = !ready || isReceipt || Boolean(putaway || picking) || (needsProof && proof.options.length === 1);
        guidedReceipt.set(isReceipt ? step.receipt : null, session);
        scan.required = needsStepCode && !isReceipt && !putaway && !picking && step.kind === 'check';
        show('scan-optional', needsStepCode && !isReceipt && !putaway && !picking && !scan.required);
        proof.required = chooseProof && proof.options.length > 1;
        if (focus) {
            let target = node('task-heading');
            if (needsWaveCode) target = node('wave-form').elements.tote;
            else if (picking) {
                if (!picking.booked) target = node('picking-shortage');
                else if (picking.placement_notice) target = node(picking.fast_label ? 'picking-unit' : 'picking-article');
                else target = node('picking-location');
            }
            else if (needsStepCode) target = scan;
            target.focus({preventScroll: true});
            target.scrollIntoView({block: 'nearest'});
        }
    }

    function renderWave(wave, needsWave) {
        show('wave', Boolean(wave));
        show('wave-form', needsWave && wave.required !== 'unavailable');
        if (!wave) return;
        const form = node('wave-form');
        const consolidation = wave.required === 'consolidation';
        text('wave-heading', 'Oleada ' + wave.id + ' · Carro ' + wave.cart);
        text('wave-tote', 'Cubeta ' + wave.tote + ' · Pedido ' + wave.order);
        const instruction = {
            zone: 'Lleva la cubeta a ' + wave.location_label + ' · ' + wave.zone + '. Lee la cubeta y la ubicación.',
            consolidation: 'Consolida en ' + wave.location_label + '. ' + wave.prepared_units
                + ' preparadas · ' + wave.pending_units + ' faltantes. Lee la cubeta, el puesto y el pedido.',
            unavailable: 'Ubicación u oleada fuera de servicio. Mantén la cubeta bajo custodia y avisa a Administración.',
        };
        text('wave-instruction', needsWave ? instruction[wave.required] : '');
        form.reset();
        show('wave-order-row', consolidation);
        form.elements.order_reference.required = consolidation;
    }

    function renderPicking(picking) {
        const panel = node('picking');
        panel.hidden = !picking;
        panel.disabled = !picking;
        if (!picking) return;
        for (const name of ['location', 'article', 'lot', 'unit', 'serials', 'shortage']) node('picking-' + name).value = '';
        show('picking-location-row', picking.booked && !picking.placement_notice);
        text('picking-placement-notice', picking.placement_notice ?? '');
        show('picking-placement-notice', Boolean(picking.placement_notice));
        show('picking-article-row', picking.booked && !picking.fast_label);
        show('picking-lot-row', picking.lot && !picking.fast_label);
        show('picking-quick', picking.fast_label);
        show('picking-unit-row', Boolean(picking.logistic_unit));
        show('picking-serials-row', picking.serials);
        text('picking-matricula', picking.logistic_unit ? 'Matrícula esperada · ' + picking.logistic_unit : '');
        const count = node('picking-count');
        count.max = picking.planned_units;
        count.value = picking.booked ? picking.planned_units : 0;
        count.readOnly = !picking.booked;
        text('picking-message', picking.booked ? '' : 'Sin reserva apta en esta nave. Registra el motivo.');
        pickingButtonText();
    }

    function pickingButtonText() {
        const quantity = node('picking-count').valueAsNumber;
        const fastLabel = activeTask?.step?.picking?.fast_label;
        const label = quantity === 0 ? 'Registrar faltante' : !Number.isInteger(quantity) ? 'Confirmar preparación'
            : (fastLabel ? 'Confirmar matrícula · ' : 'Confirmar ') + quantity + ' uds.';
        text('picking-confirm', label);
    }

    function scheduleHeartbeat() {
        clearTimeout(heartbeat);
        if (activeTask?.assignment.status !== 'current') return;
        heartbeat = setTimeout(async () => {
            if (!activeTask || working || !navigator.onLine || pending) {
                scheduleHeartbeat();
                return;
            }
            const {task, assignment} = activeTask;
            try {
                const renewed = await request(api + '/tareas/' + task.id + '/asignacion', 'PUT', {assignment_id: assignment.id});
                if (activeTask?.task.id === task.id && activeTask.assignment.id === assignment.id) {
                    activeTask.assignment = renewed.assignment;
                    scheduleHeartbeat();
                }
            } catch (error) {
                if (error.status === 409 || error.status === 404) {
                    await refreshAfterConflict(task.id, error.message).catch(errorMessage);
                } else {
                    errorMessage(error);
                    if (!error.status) scheduleHeartbeat();
                }
            }
        }, activeTask.assignment.heartbeat_seconds * 1000);
    }

    async function refreshAfterConflict(id, message) {
        try {
            await loadTask(id);
        } catch (error) {
            if (error.status !== 404) throw error;
            await loadQueue();
        }
        notice(message);
    }

    async function mutate(record) {
        if (working) return;
        working = true;
        reading.stopCamera();
        root.setAttribute('aria-busy', 'true');
        notice('Enviando la acción…');
        remember(record);
        try {
            if (!navigator.onLine) {
                notice('Envío pendiente. Comprueba el estado al recuperar la conexión.', true);
                return;
            }
            const result = await request(record.url, 'POST', record.body);
            if (isAcquisition(record)) {
                if (!matchesAcquisition(result, record) || result.assignment?.id !== record.body.operation_key) {
                    throw new Error('La respuesta no acredita la toma de la tarea.');
                }
                await refreshAcknowledged(record, 'Tarea asignada.');
                return;
            }
            if (hasReceipt(record)) {
                if (!matchesStepReceipt(result, record)) throw new Error('La respuesta no acredita el resultado del paso.');
                await refreshAcknowledged(record, record.body.action === 'review_receipt'
                    ? 'Recepción registrada y pendiente de autorización en Entradas.' : '');
                return;
            }
            remember(null);
            notice('');
            if (record.body.action === 'release') await loadQueue(currentPage, true, record.task);
            else await loadTask(record.task, true);
        } catch (error) {
            if (pending?.acknowledged) {
                recoveryError(error);
            } else if (mayHaveCommitted(error)) {
                if (pending) notice('Respuesta pendiente. Consulta el comprobante o reintenta el mismo envío.', true);
                else notice('El cambio se guardó. Actualiza la tarea para ver el estado.');
            } else if ([401, 403, 419].includes(error.status)) {
                errorMessage(error);
            } else {
                if (error.status === 409 && hasReceipt(record)) {
                    await recover(record).catch(recoveryError);
                    return;
                }
                remember(null);
                if (error.status === 409 || error.status === 404) {
                    await refreshAfterConflict(record.task, error.message).catch(errorMessage);
                } else if (error.status === 422 && record.body.putaway) {
                    notice(error.message);
                    text('putaway-decision', error.message);
                } else if (error.status === 422 && record.body.tote) {
                    notice(error.message);
                    node('wave-form').elements.tote.focus();
                } else if (error.status === 422 && record.body.receipt_lines) {
                    notice(error.message);
                    text('receipt-status', error.message);
                    if (error.fields?.excess_reason) guidedReceipt.requireAuthorization();
                    else node('receipt-review').focus();
                } else if (error.status === 422 && !node('scanner').hidden) {
                    scanError(error.message);
                } else {
                    errorMessage(error);
                }
            }
        } finally {
            working = false;
            root.removeAttribute('aria-busy');
        }
    }

    async function registerDamage(body) {
        const {task, assignment} = activeTask;
        working = true;
        reading.stopCamera();
        root.setAttribute('aria-busy', 'true');
        body.set('assignment_id', assignment.id);
        body.set('version', task.version);
        try {
            await request(api + '/tareas/' + task.id + '/danos', 'POST', body);
            await loadTask(task.id, true);
            notice('Daño registrado. Las unidades se contabilizarán en cuarentena.');
        } catch (error) {
            if (mayHaveCommitted(error)) {
                notice('Respuesta pendiente. Actualiza la tarea para comprobar la evidencia o reenvía el mismo registro.');
            } else if (error.status === 422) {
                text('receipt-status', error.message);
            } else {
                errorMessage(error);
            }
        } finally {
            working = false;
            root.removeAttribute('aria-busy');
        }
    }

    function send(id, path, input) {
        if (pending) {
            notice('Resuelve primero la acción pendiente.', true);
            return;
        }
        const operationKey = crypto.randomUUID();
        return mutate({
            scope: scopeKey(), task: id, url: api + '/tareas/' + id + '/' + path,
            body: {...input, operation_key: operationKey},
        });
    }

    function command(action, fields = {}) {
        if (!activeTask) return;
        const {task, assignment} = activeTask;
        return send(task.id, 'comandos', {version: task.version, assignment_id: assignment.id, action, ...fields});
    }

    function scanError(message) {
        const scan = node('scan');
        notice('');
        reading.reject(message);
        scan.focus({preventScroll: true});
        scan.select();
    }

    function hasReceipt(record) {
        return ['start_step', 'confirm_step', 'review_receipt'].includes(record.body.action);
    }

    function isAcquisition(record) {
        return record.url.endsWith('/asignacion');
    }

    function matchesAcquisition(result, record) {
        return result?.task_id === record.task && result?.version === record.body.version + 1
            && result?.assignee_id === session.operator_id;
    }

    async function refreshAcknowledged(record, message) {
        remember({...record, acknowledged: true});
        await loadTask(record.task, true);
        remember(null);
        scheduleHeartbeat();
        notice(message, false, Boolean(message));
    }

    async function recover(record) {
        const {receipt, action} = await request(api + '/tareas/' + record.task + '/comprobantes/' + record.body.operation_key);
        if (isAcquisition(record)) {
            if (receipt === null) {
                notice('No consta la asignación. Puedes reintentar la misma toma.', true);
                return;
            }
            if (action !== 'acquire' || !matchesAcquisition(receipt, record)) {
                throw new Error('La respuesta no corresponde a la asignación pendiente.');
            }
            await refreshAcknowledged(record, 'Tarea asignada. Comprobante recuperado.');
            return;
        }
        if (receipt !== null && !matchesStepReceipt(receipt, record)) {
            throw new Error('La respuesta no corresponde al comprobante pendiente.');
        }
        if (receipt) {
            await refreshAcknowledged(record, {
                confirm_step: 'Confirmación registrada. Comprobante recuperado.',
                review_receipt: 'Recepción registrada y pendiente de autorización en Entradas.',
                start_step: 'Inicio del paso registrado. Comprueba el resultado en el origen.',
            }[record.body.action]);
            return;
        }

        await loadTask(record.task, true);
        const {task, assignment, physical_uncertain: uncertain} = activeTask;
        if (assignment.id === record.body.assignment_id && task.version === record.body.version) {
            notice('Sin comprobante. Puedes reintentar el mismo envío.', true);
            return;
        }
        remember(null);
        scheduleHeartbeat();
        notice(uncertain ? 'Hay una acción física pendiente de comprobación. Revisa su resultado en el origen.'
            : 'No consta un comprobante de este envío. Revisa la versión actual del paso para continuar.');
    }

    async function updateFromServer() {
        if (working) return;
        working = true;
        try {
            if (pending?.acknowledged) {
                await refreshAcknowledged(pending, 'Tarea actualizada. La acción ya estaba registrada.');
                return;
            }
            if (pending && (hasReceipt(pending) || isAcquisition(pending))) {
                await recover(pending);
                return;
            }
            const taskId = pending?.task ?? activeTask?.task.id;
            if (taskId) await refreshAfterConflict(taskId, '');
            else await loadQueue();
            remember(null);
            notice('');
        } catch (error) {
            recoveryError(error);
        } finally {
            working = false;
        }
    }

    function recoveryError(error) {
        if (pending && error.status === 404) {
            const message = pending.acknowledged
                ? 'La acción quedó registrada. La tarea ya no está accesible en esta sesión.'
                : 'La tarea dejó de estar accesible. Solicita a Administración que compruebe el resultado.';
            remember(null);
            loadQueue(currentPage, true).then(() => notice(message)).catch(errorMessage);
        } else if (pending?.acknowledged && ![401, 403, 419].includes(error.status)) {
            showPendingRefresh();
        } else if (pending && mayHaveCommitted(error)) {
            notice('No se pudo consultar el comprobante. La acción sigue pendiente.', true);
        } else {
            errorMessage(error);
        }
    }

    node('login-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        if (working) return;
        working = true;
        const form = event.currentTarget;
        const identifier = form.elements.email.value.trim();
        const credential = form.elements.pin.value;
        try {
            await request(root.dataset.login, 'POST', identifier.includes('@')
                ? { email: identifier, pin: credential }
                : { username: identifier, password: credential });
            location.reload();
        } catch (error) {
            form.elements.pin.value = '';
            if (error.status === 419) {
                errorMessage(error);
                return;
            }
            notice(error.message);
            form.elements.pin.focus();
        } finally {
            working = false;
        }
    });
    node('signout').addEventListener('click', async () => {
        if (working) return;
        reading.stopCamera();
        try {
            await request(root.dataset.logout, 'POST');
            location.reload();
        } catch (error) {
            errorMessage(error);
        }
    });
    for (const mode of queueModes) {
        node('queue-' + mode).addEventListener('click', () => {
            if (working || queueMode === mode) return;
            queueMode = mode;
            loadQueue(1).catch(errorMessage);
        });
    }
    node('turn-next').addEventListener('click', () => {
        if (nextTask && !working) send(nextTask.id, 'asignacion', {version: nextTask.version});
    });
    node('turn-resume').addEventListener('click', () => {
        if (resumeTask && !working && !pending) loadTask(resumeTask.id, true).catch(errorMessage);
    });
    node('tasks').addEventListener('click', (event) => {
        const button = event.target.closest('[data-task]');
        if (!button || working) return;
        const id = Number(button.dataset.task);
        if (button.dataset.available === 'true') send(id, 'asignacion', {version: Number(button.dataset.version)});
        else loadTask(id, true).catch(errorMessage);
    });
    node('primary').addEventListener('click', () => {
        if (!primaryAction || working) return;
        const [action] = primaryAction;
        const {task, step} = activeTask;
        if (action === 'acquire') send(task.id, 'asignacion', {version: task.version});
        else command(action, action === 'start_step' ? {step_id: step.id} : {});
    });
    const waveForm = node('wave-form');
    const waveInputs = ['tote', 'location', 'order_reference'].map(name => waveForm.elements[name]);
    const pickingInputs = ['location', 'article', 'lot', 'unit'].map(name => node('picking-' + name));
    const putawayInputs = ['unit', 'location'].map(name => node('putaway-' + name));
    const visibleFields = fields => fields.filter(field => !field.closest('label').hidden);
    for (const field of [...waveInputs, ...pickingInputs, ...putawayInputs]) reading.bindField(field);

    function checkedScan(field, value) {
        if (!value || value.length > field.maxLength) {
            throw new Error('El código no corresponde a este campo. Revisa la etiqueta.');
        }
        return value;
    }

    function waveCode(raw, field) {
        const scan = confirmationInput(raw, decodeBarcode);
        return checkedScan(field, (field.name === 'location' ? scan.observations?.location : null) ?? scan.code);
    }
    waveForm.addEventListener('submit', event => {
        event.preventDefault();
        if (!activeTask || working || pending || waveForm.hidden) return;
        const {task, assignment} = activeTask;
        try {
            const readings = Object.fromEntries(visibleFields(waveInputs)
                .map(input => [input.name, waveCode(input.value.trim(), input)]));
            send(task.id, 'oleada', {version: task.version, assignment_id: assignment.id, ...readings});
        } catch (error) {
            notice(error.message);
        }
    });
    root.addEventListener('pda:scan', event => {
        if (!activeTask || working || pending) return;
        const { raw, field } = event.detail;
        try {
            if (!waveForm.hidden) {
                const fields = visibleFields(waveInputs);
                const decoded = confirmationInput(raw, decodeBarcode);
                const eligible = decoded.observations?.location ? fields.filter(input => input.name === 'location') : fields;
                const input = selectScanField(eligible, fields, field);
                input.value = waveCode(raw, input);
                if (field === input) fields.slice(fields.indexOf(input) + 1).find(candidate => !candidate.value)?.focus();
                return;
            }
            if (!node('picking').hidden && activeTask.step.picking.booked) {
                const fields = visibleFields(pickingInputs);
                const { observations, code } = confirmationInput(raw, decodeBarcode);
                const eligible = code ? fields : fields.filter(input => observations?.[input.dataset.pickingCode]);
                const input = selectScanField(eligible, fields, field);
                input.value = raw;
                if (field === input) {
                    fields.slice(fields.indexOf(input) + 1)
                        .find(candidate => !candidate.value && observations?.[candidate.dataset.pickingCode] == null)?.focus();
                }
                return;
            }
            if (!node('putaway').hidden) {
                const [unit, location] = putawayInputs;
                const fields = visibleFields(putawayInputs);
                const { observations, code } = confirmationInput(raw, decodeBarcode);
                const input = putawayInputs.includes(field) ? field
                    : observations?.logistic_unit || fields.length === 1 ? unit : location;
                const value = input === unit ? observations?.logistic_unit : observations?.location;
                input.value = checkedScan(input, value ?? code);
                if (field === unit && fields.includes(location) && !location.value) location.focus();
            }
        } catch (error) {
            if (field && field !== node('scan')) field.value = '';
            reading.reject(error.message);
        }
    });
    function selectScanField(eligible, editable, field) {
        const input = editable.includes(field)
            ? eligible.find(candidate => candidate === field)
            : eligible.find(candidate => !candidate.value);
        if (!input) throw new Error('Comprueba el código y selecciona su campo para volver a leerlo.');
        return input;
    }
    node('putaway-commit').addEventListener('click', () => {
        if (working || pending || node('putaway').hidden) return;
        const held = activeTask.step.putaway.held;
        const unit = node('putaway-unit').value.trim();
        const location = node('putaway-location').value.trim();
        if (!unit || (held && !location)) {
            text('putaway-decision', 'Lee la matrícula y, al confirmar, la ubicación física.');
            return;
        }
        const putaway = {
            unit, destination_id: held?.id ?? Number(node('putaway-destination').value),
            serials: node('putaway-serials').value.split(/\r?\n/).map(value => value.trim()).filter(Boolean),
            ...(held ? {location} : {}),
        };
        command(held ? 'confirm_step' : 'start_step', {step_id: activeTask.step.id, putaway});
    });
    for (const action of ['pause', 'release']) {
        node('putaway-' + action).addEventListener('click', () => {
            const reason = node('putaway-reason').value.trim();
            if (reason) command(action, {reason});
            else node('putaway-reason').focus();
        });
    }
    node('picking-count').addEventListener('input', pickingButtonText);
    node('picking-count').addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) event.preventDefault();
    });
    node('picking-pause').addEventListener('click', () => command('pause', {reason: 'Pausa de preparación'}));
    node('picking-confirm').addEventListener('click', () => {
        if (working || pending || node('picking').hidden) return;
        const count = node('picking-count');
        const quantity = count.valueAsNumber;
        const shortage = node('picking-shortage').value.trim();
        if (!Number.isInteger(quantity) || !count.checkValidity()
            || (quantity < activeTask.step.picking.planned_units && !shortage)) {
            text('picking-message', 'Indica la cantidad y el motivo de cualquier faltante.');
            return;
        }
        try {
            const observations = {};
            if (activeTask.step.picking.booked) {
                for (const input of quantity === 0 ? pickingInputs.slice(0, 1) : pickingInputs) {
                    if (input.closest('label').hidden || !input.value.trim()) continue;
                    const scan = confirmationInput(input.value.trim(), decodeBarcode);
                    Object.assign(observations, scan.observations);
                    const field = input.dataset.pickingCode;
                    if (scan.code) observations[field] = scan.code;
                }
                const serials = node('picking-serials').value.split(/\r?\n/).map(value => value.trim()).filter(Boolean);
                if (serials.length) observations.serials = serials;
            }
            if (activeTask.step.picking.booked && !activeTask.step.picking.placement_notice && !observations.location) {
                text('picking-message', 'Lee el código de ubicación.');
                node('picking-location').focus();
                return;
            }
            if (shortage) observations.shortage = shortage;
            command('confirm_step', {step_id: activeTask.step.id, observations: {...observations, quantity_units: quantity}});
        } catch (error) {
            text('picking-message', error.message);
        }
    });
    node('step-form').addEventListener('submit', (event) => {
        event.preventDefault();
        if (working || pending || !activeTask?.step || node('step-form').hidden || node('confirm').disabled) return;
        const scan = node('scan');
        const code = scan.value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
        let input;
        try {
            input = confirmationInput(code, decodeBarcode);
        } catch (error) {
            scanError(error.message);
            return;
        }
        const evidence = event.currentTarget.elements.evidence.value;
        command('confirm_step', {
            step_id: activeTask.step.id, ...input,
            evidence_id: !activeTask.step.automatic_evidence && evidence ? Number(evidence) : null,
        });
    });
    node('incident-form').addEventListener('submit', (event) => {
        event.preventDefault();
        command('incident', {reason: event.currentTarget.elements.reason.value.trim()});
    });
    node('back').addEventListener('click', () => { if (!working) loadQueue(currentPage, true, activeTask?.task.id).catch(errorMessage); });
    node('refresh').addEventListener('click', updateFromServer);
    node('refresh-task').addEventListener('click', updateFromServer);
    node('prev').addEventListener('click', () => loadQueue(currentPage - 1).catch(errorMessage));
    node('next').addEventListener('click', () => loadQueue(currentPage + 1).catch(errorMessage));
    node('retry').addEventListener('click', () => { if (pending && !pending.acknowledged) mutate(pending); });
    node('recover').addEventListener('click', updateFromServer);
    window.addEventListener('offline', () => {
        connection();
        if (pending?.acknowledged) showPendingRefresh(false);
        else notice('Sin conexión. El servidor conserva los pasos registrados.', Boolean(pending));
    });
    window.addEventListener('online', () => {
        connection();
        if (pending?.acknowledged) showPendingRefresh(false);
        else if (pending) notice('Conexión recuperada. Consulta el comprobante del envío pendiente.', true);
        else if (session) updateFromServer();
        else establish().catch(errorMessage);
    });

    establish().catch(errorMessage);
}
