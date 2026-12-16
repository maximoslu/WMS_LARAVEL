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
        incident: 'Con incidencia', closed: 'Cerrada',
    };
    const sources = {dispatch: 'Expedición', receipt: 'Recepción', inventory: 'Inventario'};
    const priorities = {1: 'Urgente', 2: 'Alta', 3: 'Normal', 4: 'Baja'};
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const pendingKey = 'maximo-pda-pending';
    const api = root.dataset.api;
    let activeTask;
    let session;
    let currentPage = 1;
    let heartbeat;
    let primaryAction;
    let working = false;
    let pending;
    try {
        pending = JSON.parse(sessionStorage.getItem(pendingKey));
    } catch {
        pending = null;
    }

    async function request(url, method = 'GET', body = null) {
        const headers = {Accept: 'application/json', 'X-CSRF-TOKEN': csrf};
        const options = {method, headers, credentials: 'same-origin'};
        if (body !== null) {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }
        const response = await fetch(url, options);
        const type = response.headers.get('content-type') ?? '';
        const data = type.includes('application/json') ? await response.json() : {};
        if (!response.ok || !type.includes('application/json')) {
            const error = new Error(Object.values(data.errors ?? {}).flat()[0] ?? data.message ?? 'El terminal no pudo completar la petición.');
            error.status = response.status;
            throw error;
        }
        return data;
    }

    function notice(message, retry = false) {
        text('message', message);
        show('notice', Boolean(message));
        show('retry', retry);
        show('recover', retry);
    }

    function connection() {
        const online = navigator.onLine;
        text('connection', online ? 'En línea' : 'Sin conexión');
        node('connection').toggleAttribute('data-offline', !online);
    }

    function remember(value) {
        pending = value;
        try {
            if (value) sessionStorage.setItem(pendingKey, JSON.stringify(value));
            else sessionStorage.removeItem(pendingKey);
        } catch {
            // The current page can still retry while browser storage is unavailable.
        }
    }

    function signedOut(message = '') {
        session = null;
        clearTimeout(heartbeat);
        show('login-panel', true);
        show('work-panel', false);
        notice(message);
        node('login-form').elements.email.focus();
    }

    function errorMessage(error) {
        if (error.status === 401 || error.status === 403 || error.status === 419) {
            remember(null);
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
        if (pending && pending.scope === scopeKey()) {
            notice('Hay una acción pendiente de respuesta. Reintenta el mismo envío o actualiza el estado desde el servidor.', true);
            return;
        }
        remember(null);
        await loadQueue();
    }

    function scopeKey() {
        return JSON.stringify([session?.operator_id, session?.device_id, session?.client_id, session?.warehouse_id]);
    }

    async function loadQueue(page = currentPage, focus = false) {
        clearTimeout(heartbeat);
        activeTask = null;
        show('detail', false);
        show('queue', true);
        const queue = await request(api + '/tareas?page=' + page);
        currentPage = queue.current_page;
        const list = node('tasks');
        list.replaceChildren();
        for (const task of queue.data) {
            const button = document.createElement('button');
            button.className = 'pda-task-row';
            button.type = 'button';
            button.dataset.task = task.id;
            button.dataset.version = task.version;
            button.dataset.available = String(task.assignee_id === null);
            const summary = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = (sources[task.source_type] ?? 'Tarea') + ' #' + task.source_id;
            const subtitle = document.createElement('span');
            subtitle.textContent = 'Tarea ' + task.id + ' · ' + (priorities[task.priority] ?? 'Normal');
            const label = document.createElement('span');
            label.className = 'pda-tag';
            label.textContent = statusLabels[task.status] ?? task.status;
            summary.append(title, subtitle);
            button.append(summary, label);
            list.append(button);
        }
        if (!queue.data.length) {
            const empty = document.createElement('p');
            empty.className = 'pda-empty';
            empty.textContent = 'No hay tareas disponibles en esta nave.';
            list.append(empty);
        }
        show('pager', queue.last_page > 1);
        text('page-label', currentPage + ' / ' + queue.last_page);
        node('prev').disabled = page <= 1;
        node('next').disabled = page >= queue.last_page;
        if (focus) node('queue-heading').focus();
    }

    async function loadTask(id, focus = false) {
        const snapshot = await request(api + '/tareas/' + id);
        activeTask = snapshot;
        renderTask(focus);
        scheduleHeartbeat();
    }

    function renderTask(focus) {
        const {task, step, assignment, confirmed, total, physical_uncertain: uncertain} = activeTask;
        show('queue', false);
        show('detail', true);
        text('reference', (sources[task.source_type] ?? 'Tarea') + ' #' + task.source_id + ' · Tarea ' + task.id);
        text('task-state', statusLabels[task.status] ?? task.status);
        text('task-heading', step ? 'Siguiente instrucción' : task.status === 'closed' ? 'Tarea completada' : 'Instrucciones completadas');
        text('progress', confirmed + ' de ' + total + ' pasos confirmados');
        text('instruction', step?.instruction ?? '');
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
        if (uncertain) assignmentCopy = 'Hay un paso físico iniciado. Comprueba el resultado en el origen antes de continuar.';
        if (task.status === 'incident') assignmentCopy = 'La incidencia quedó registrada. Administración debe resolverla.';
        text('assignment', assignmentCopy);
        primaryAction = null;
        if (!current && ['unclaimed', 'expired'].includes(assignment.status) && task.status !== 'incident') {
            primaryAction = ['acquire', 'Tomar tarea'];
        } else if (current && task.status === 'pending') {
            primaryAction = ['start', 'Empezar tarea'];
        } else if (current && task.status === 'paused') {
            primaryAction = ['resume', 'Reanudar'];
        } else if (current && running && !step) {
            primaryAction = ['close', 'Cerrar tarea'];
        } else if (current && running && step.kind === 'physical' && step.status === 'pending') {
            primaryAction = ['start_step', 'Iniciar paso'];
        }
        show('primary', Boolean(primaryAction));
        text('primary', primaryAction?.[1]);
        show('step-form', Boolean(ready));
        show('incident', current && ['in_progress', 'paused'].includes(task.status));
        node('incident').open = false;
        const proof = node('step-form').elements.evidence;
        proof.replaceChildren(new Option('Selecciona el comprobante', ''));
        for (const evidence of step?.evidence ?? []) proof.add(new Option(evidence.label, evidence.id));
        if (proof.options.length === 2) proof.selectedIndex = 1;
        const needsProof = Boolean(ready && step.kind !== 'check');
        show('evidence-panel', needsProof);
        show('evidence-help', needsProof && proof.options.length === 1);
        text('evidence-help', 'Cuando exista un comprobante en el origen, actualiza el paso para continuar.');
        const needsCode = Boolean(ready && step.codes.length);
        const scan = node('scan');
        scan.value = '';
        scan.hidden = !needsCode;
        scan.labels[0].hidden = !needsCode;
        show('scan-status', needsCode);
        text('scan-status', 'Escanea o escribe el código del paso.');
        node('confirm').disabled = !ready || (needsProof && proof.options.length === 1);
        proof.required = needsProof && proof.options.length > 1;
        if (focus) {
            if (needsCode && !matchMedia('(pointer: coarse)').matches) scan.focus();
            else node('task-heading').focus();
        }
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
        root.setAttribute('aria-busy', 'true');
        notice('Enviando la acción…');
        remember(record);
        try {
            await request(record.url, 'POST', record.body);
            remember(null);
            notice('');
            if (record.body.action === 'release') await loadQueue(1, true);
            else await loadTask(record.task, true);
        } catch (error) {
            if (!error.status || error.status >= 500) {
                if (pending) notice('No se pudo confirmar la respuesta. Reintenta el mismo envío antes de continuar.', true);
                else notice('El cambio se guardó. Actualiza la tarea para ver el estado.');
            } else {
                remember(null);
                if (error.status === 409 || error.status === 404) {
                    await refreshAfterConflict(record.task, error.message).catch(errorMessage);
                } else {
                    errorMessage(error);
                    if (error.status === 422) node('scan').focus();
                }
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

    async function updateFromServer() {
        if (working) return;
        const taskId = pending?.task ?? activeTask?.task.id;
        try {
            if (taskId) await refreshAfterConflict(taskId, '');
            else await loadQueue();
            remember(null);
            notice('');
        } catch (error) {
            errorMessage(error);
        }
    }

    node('login-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        if (working) return;
        working = true;
        const form = event.currentTarget;
        try {
            await request(root.dataset.login, 'POST', Object.fromEntries(new FormData(form)));
            location.reload();
        } catch (error) {
            form.elements.pin.value = '';
            notice(error.message);
            form.elements.pin.focus();
        } finally {
            working = false;
        }
    });
    node('signout').addEventListener('click', async () => {
        if (working) return;
        try {
            await request(root.dataset.logout, 'POST');
            remember(null);
            location.reload();
        } catch (error) {
            errorMessage(error);
        }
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
    node('step-form').addEventListener('submit', (event) => {
        event.preventDefault();
        const code = node('scan').value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
        const evidence = event.currentTarget.elements.evidence.value;
        command('confirm_step', {step_id: activeTask.step.id, code: code || null, evidence_id: evidence ? Number(evidence) : null});
    });
    node('incident-form').addEventListener('submit', (event) => {
        event.preventDefault();
        command('incident', {reason: event.currentTarget.elements.reason.value.trim()});
    });
    node('scan').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            text('scan-status', node('scan').value ? 'Código capturado. Confirma el paso cuando esté listo.' : 'Introduce un código.');
            if (!node('confirm').disabled) node('confirm').focus();
        }
    });
    root.addEventListener('pda:scan', (event) => {
        const code = event.detail?.raw;
        if (typeof code !== 'string' || code.length > 120 || node('step-form').hidden || node('scan').hidden) return;
        node('scan').value = code;
        text('scan-status', 'Código capturado. Confirma el paso cuando esté listo.');
        if (!node('confirm').disabled) node('confirm').focus();
    });
    node('back').addEventListener('click', () => { if (!working) loadQueue(1, true).catch(errorMessage); });
    node('refresh').addEventListener('click', updateFromServer);
    node('refresh-task').addEventListener('click', updateFromServer);
    node('prev').addEventListener('click', () => loadQueue(currentPage - 1).catch(errorMessage));
    node('next').addEventListener('click', () => loadQueue(currentPage + 1).catch(errorMessage));
    node('retry').addEventListener('click', () => { if (pending) mutate(pending); });
    node('recover').addEventListener('click', updateFromServer);
    window.addEventListener('offline', () => { connection(); notice('Sin conexión. El servidor conserva los pasos registrados.', Boolean(pending)); });
    window.addEventListener('online', () => {
        connection();
        if (pending) notice('Conexión recuperada. Reintenta el envío pendiente o consulta la tarea.', true);
        else if (session) updateFromServer();
        else establish().catch(errorMessage);
    });

    establish().catch(errorMessage);
}
