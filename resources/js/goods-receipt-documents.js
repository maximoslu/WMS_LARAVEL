import '../css/goods-receipt-documents.css';

const MAX_FILES = 8;
const MAX_BYTES = 50 * 1024 * 1024;
const isPdf = (file) => file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

async function request(url, method = 'GET', body, token) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken };
    if (token) headers['X-Receipt-Capture'] = token;
    if (body && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
    }
    const response = await fetch(url, { method, headers, body, credentials: 'same-origin', cache: 'no-store' });
    const result = await response.json().catch(() => null);
    if (!response.ok || result === null) {
        const detail = Object.values(result?.errors ?? {}).flat().find(Boolean);
        const fallback = response.status === 401 || response.status === 419
            ? 'La sesión de MAXIMO WMS ha caducado. Inicia sesión de nuevo.'
            : 'No se pudo completar la operación. Vuelve a intentarlo.';
        throw new Error(detail || result?.message || fallback);
    }

    return result;
}

function uploadData(files) {
    if (files.length === 0 || files.length > MAX_FILES) throw new Error('Selecciona de una a ocho fotografías, o un PDF.');
    if (files.length > 1 && files.some(isPdf)) throw new Error('Adjunta un solo PDF, o varias fotografías JPG o PNG.');
    if (files.reduce((size, file) => size + file.size, 0) > MAX_BYTES) throw new Error('El conjunto no puede superar los 50 MB.');
    const form = new FormData();
    for (const file of files) form.append('documents[]', file);
    return form;
}

function bindDesktop(root) {
    const find = (name) => root.querySelector(`[data-receipt-${name}]`);
    const file = find('document-file');
    const camera = find('document-camera');
    const pick = find('document-pick');
    const drop = find('drop');
    const preview = find('document-preview');
    const remove = find('document-remove');
    const feedback = find('document-feedback');
    const dialog = find('capture-dialog');
    const start = find('capture-start');
    const qr = find('capture-qr');
    const link = find('capture-link');
    const revoke = find('capture-revoke');
    const captureMessage = find('capture-message');
    let revision = root.dataset.revision;
    let objectUrl = null;
    let busy = false;
    let session = null;
    let polling = null;

    const announce = (message, error = false) => {
        feedback.textContent = message;
        feedback.dataset.error = String(error);
        feedback.hidden = !message;
    };

    const showDocument = (attachment) => {
        find('document-name').textContent = attachment?.name || 'Pendiente de adjuntar';
        pick.textContent = attachment ? 'Sustituir archivo' : 'Subir archivo';
        preview.hidden = attachment === null;
        preview.textContent = 'Previsualizar';
        if (attachment?.url) preview.href = attachment.url;
        else preview.removeAttribute('href');
        remove.hidden = attachment === null;
        document.dispatchEvent(new CustomEvent('receipt-document-changed', { detail: { document: attachment } }));
    };

    const apply = (result) => {
        revision = result.revision;
        root.dataset.revision = revision;
        showDocument(result.document);
    };

    const setBusy = (value) => {
        busy = value;
        pick.disabled = value;
        remove.disabled = value;
        find('document-take').disabled = value;
        if (start) start.disabled = value;
    };

    const stopPolling = () => {
        if (polling !== null) clearTimeout(polling);
        polling = null;
    };

    const finishCapture = (message) => {
        stopPolling();
        session = null;
        qr.hidden = true;
        qr.removeAttribute('src');
        link.hidden = true;
        link.removeAttribute('href');
        revoke.hidden = true;
        captureMessage.textContent = message;
    };

    async function poll(capture) {
        if (session !== capture) return;
        try {
            const result = await request(capture.status_url);
            if (session !== capture) return;
            if (result.status === 'received') {
                apply(result);
                finishCapture('Albarán recibido en este borrador.');
                announce('Albarán recibido desde el móvil.');
            } else if (result.status === 'expired' || result.status === 'revoked') {
                apply(result);
                finishCapture('La captura ha caducado o se ha cancelado. Puedes generar otro QR.');
                announce('La sesión de captura ya no está disponible.');
            }
        } catch (error) {
            if (session === capture) finishCapture(error.message);
        }
        if (session === capture) polling = setTimeout(() => { void poll(capture); }, 2000);
    }

    async function startCapture() {
        if (busy) return;
        if (session) {
            if (!dialog.open) dialog.showModal();
            return;
        }
        setBusy(true);
        announce('Preparando la captura…');
        try {
            const capture = await request(root.dataset.startUrl, 'POST', { revision });
            session = capture;
            qr.src = capture.qr;
            link.href = capture.url;
            qr.hidden = link.hidden = revoke.hidden = false;
            const expiry = new Intl.DateTimeFormat('es-ES', { hour: '2-digit', minute: '2-digit' }).format(new Date(capture.expires_at));
            captureMessage.textContent = `Escanea el QR con la cámara. Usa la misma cuenta en el móvil. Caduca a las ${expiry}.`;
            if (!dialog.open) dialog.showModal();
            announce('Esperando el albarán del móvil.');
            void poll(capture);
        } catch (error) {
            announce(error.message, true);
        } finally {
            setBusy(false);
        }
    }

    async function save(files) {
        if (busy || files.length === 0) return;
        if (!root.dataset.attachUrl) {
            if (files.length !== 1) {
                announce('Adjunta un archivo al crear el borrador. Puedes reunir varias fotos después.', true);
                return;
            }
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = URL.createObjectURL(files[0]);
            showDocument({ name: files[0].name, url: objectUrl });
            announce('El archivo se guardará al crear el borrador.');
            return;
        }
        setBusy(true);
        announce('Guardando albarán…');
        try {
            const body = uploadData(files);
            body.append('revision', revision);
            apply(await request(root.dataset.attachUrl, 'POST', body));
            if (session) finishCapture('Captura cancelada al sustituir el albarán.');
            announce('Albarán guardado en el borrador.');
        } catch (error) {
            announce(error.message, true);
        } finally {
            file.value = '';
            camera.value = '';
            setBusy(false);
        }
    }

    pick.addEventListener('click', () => file.click());
    find('document-take').addEventListener('click', () => camera.click());
    file.addEventListener('change', () => { void save([...file.files]); });
    camera.addEventListener('change', () => {
        if (!root.dataset.attachUrl && camera.files.length) file.files = camera.files;
        void save([...camera.files]);
    });
    for (const event of ['dragenter', 'dragover']) {
        drop.addEventListener(event, (drag) => {
            if (!drag.dataTransfer?.types.includes('Files')) return;
            drag.preventDefault();
            drop.dataset.dragging = 'true';
        });
    }
    drop.addEventListener('dragleave', (drag) => {
        if (!drop.contains(drag.relatedTarget)) delete drop.dataset.dragging;
    });
    drop.addEventListener('drop', (drag) => {
        drag.preventDefault();
        delete drop.dataset.dragging;
        const files = [...(drag.dataTransfer?.files ?? [])];
        if (!root.dataset.attachUrl && files.length === 1) file.files = drag.dataTransfer.files;
        void save(files);
    });

    remove.addEventListener('click', async () => {
        if (busy) return;
        if (!root.dataset.removeUrl) {
            file.value = camera.value = '';
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            showDocument(null);
            announce('Archivo retirado.');
            return;
        }
        setBusy(true);
        try {
            apply(await request(root.dataset.removeUrl, 'DELETE', { revision }));
            if (session) finishCapture('Captura cancelada al retirar el albarán.');
            announce('Albarán retirado del borrador.');
        } catch (error) {
            announce(error.message, true);
        } finally {
            setBusy(false);
        }
    });

    if (start) {
        start.addEventListener('click', () => { void startCapture(); });
        find('capture-close').addEventListener('click', () => dialog.close());
        revoke.addEventListener('click', async () => {
            const capture = session;
            if (!capture) return;
            try {
                await request(capture.revoke_url, 'DELETE');
                if (session === capture) finishCapture('Captura cancelada.');
                announce('Captura cancelada.');
            } catch (error) {
                captureMessage.textContent = error.message;
            }
        });
        const url = new URL(location.href);
        if (url.searchParams.get('capture') === '1') {
            url.searchParams.delete('capture');
            history.replaceState(history.state, '', url.href);
            void startCapture();
        }
    }
}

function bindMobile(root) {
    const find = (name) => root.querySelector(`[data-mobile-${name}]`);
    find('refresh')?.addEventListener('click', () => location.reload());
    if (!root.dataset.inspectUrl) return;

    const token = location.hash.slice(1);
    const feedback = find('feedback');
    const controls = find('controls');
    const send = find('send');
    const cameraButton = find('camera-button');
    const pickButton = find('pick-button');
    const camera = find('camera');
    const picker = find('picker');
    const selection = [];

    const announce = (message, error = false) => {
        feedback.textContent = message;
        feedback.dataset.error = String(error);
    };

    const received = () => {
        controls.hidden = true;
        feedback.hidden = true;
        find('done').hidden = false;
        history.replaceState(history.state, '', location.pathname);
    };

    function renderFiles() {
        const list = find('files');
        list.replaceChildren();
        selection.forEach((file, index) => {
            const row = document.createElement('li');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'button-secondary compact-button';
            remove.textContent = 'Quitar';
            remove.setAttribute('aria-label', `Quitar ${file.name}`);
            remove.addEventListener('click', () => { selection.splice(index, 1); renderFiles(); });
            row.append(file.name, remove);
            list.append(row);
        });
        send.disabled = selection.length === 0;
    }

    function add(input) {
        const additions = [...input.files];
        input.value = '';
        const updated = [...selection, ...additions];
        try {
            uploadData(updated);
            selection.push(...additions);
            renderFiles();
            announce(selection.length === 1 ? 'Un archivo seleccionado.' : `${selection.length} fotografías seleccionadas.`);
        } catch (error) {
            announce(error.message, true);
        }
    }

    cameraButton.addEventListener('click', () => camera.click());
    pickButton.addEventListener('click', () => picker.click());
    camera.addEventListener('change', () => add(camera));
    picker.addEventListener('change', () => add(picker));
    send.addEventListener('click', async () => {
        send.disabled = cameraButton.disabled = pickButton.disabled = true;
        find('files').inert = true;
        announce('Enviando el albarán…');
        try {
            await request(root.dataset.sendUrl, 'POST', uploadData(selection), token);
            received();
        } catch (error) {
            announce(error.message, true);
        } finally {
            send.disabled = cameraButton.disabled = pickButton.disabled = false;
            find('files').inert = false;
        }
    });

    if (!/^[a-f0-9]{64}$/.test(token)) {
        announce('Abre el QR de la entrada para vincular la captura al borrador.', true);
        return;
    }
    request(root.dataset.inspectUrl, 'POST', undefined, token)
        .then((result) => {
            if (result.status === 'received') received();
            else {
                controls.hidden = false;
                announce(result.replacing ? 'El envío sustituirá el albarán actual del borrador.' : 'La sesión está lista.');
            }
        })
        .catch((error) => announce(error.message, true));
}

document.querySelectorAll('[data-receipt-documents]').forEach(bindDesktop);
document.querySelectorAll('[data-receipt-mobile]').forEach(bindMobile);
