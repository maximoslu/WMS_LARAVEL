export function editorDialog(dialog) {
    const form = dialog.querySelector('form');
    const body = dialog.querySelector('#wd-dialog-body');
    const submit = dialog.querySelector('#wd-dialog-submit');
    const error = document.createElement('p');
    error.setAttribute('role', 'alert');
    error.className = 'wd-status';
    error.dataset.error = 'true';
    let action;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!action || submit.disabled) return;
        submit.disabled = true;
        error.textContent = '';
        try {
            await action(new FormData(form));
            dialog.close();
        } catch (e) {
            error.textContent = e.message;
        } finally {
            submit.disabled = false;
        }
    });
    dialog.querySelector('#wd-dialog-close').addEventListener('click', () => dialog.close());

    return (title, label, handler, fields) => {
        dialog.querySelector('#wd-dialog-title').textContent = title;
        dialog.querySelector('#wd-dialog-close').textContent = 'Cerrar';
        body.replaceChildren();
        if (typeof fields === 'string') body.innerHTML = fields;
        else fields(body);
        body.append(error);
        error.textContent = '';
        action = handler;
        submit.hidden = !handler;
        submit.textContent = label;
        submit.disabled = false;
        if (!dialog.open) dialog.showModal();
        return form;
    };
}

export function assignValues(form, object) {
    for (const [key, value] of Object.entries(object || {})) {
        const input = form.elements.namedItem(key);
        if (!input) continue;
        if (input.type === 'checkbox') input.checked = Boolean(value);
        else input.value = value ?? '';
    }
}

export function options(select, choices, first) {
    select.replaceChildren();
    if (first) select.append(new Option(first, ''));
    choices.forEach(([key, label]) => select.append(new Option(label, key)));
}

export const modelFields = `
<div class="wd-fields">
    <label>Nombre del modelo<input name="name" maxlength="55" required></label>
    <label>Anchura física (m)<input name="width" type="number" step="0.001" min="0.001" required></label>
    <label>Profundidad (m)<input name="depth" type="number" step="0.001" min="0.001" required></label>
    <label>Altura física (m)<input name="height" type="number" step="0.001" min="0.001" required></label>
    <label>Huecos horizontales<input name="bays" type="number" min="1" max="40" required></label>
    <label>Posiciones en profundidad<input name="positions" type="number" min="1" max="10" required></label>
    <label>Capacidad por posición<input name="capacity" type="number" min="0" max="10000000"></label>
    <label>Carga máxima declarada (kg)<input name="max_kg" type="number" step="0.01" min="0"></label>
    <label>Almacenamiento<select name="storage"><option value="pallet">Palés</option><option value="units">Unidades</option><option value="mixed">Mixto</option></select></label>
    <label>Cara de acceso<select name="face"><option value="front">Frontal</option><option value="back">Posterior</option><option value="both">Ambas</option></select></label>
</div>
<label>Altura de cada nivel (m, de abajo arriba)<input name="levels" required placeholder="0.8; 0.8; 0.8"></label>
<label>Capacidades distintas por posición (opcional)
    <textarea name="capacities" rows="2" placeholder="Hueco; nivel; profundidad; capacidad"></textarea>
</label>
<small>Una posición por línea. Ejemplo: 1; 2; 1; 2.</small>
<p>Separa los niveles con punto y coma. Sólo se registran capacidades declaradas en el plano.</p>
`;

export const aisleFields = `
    <label>Tipo de calle o pasillo<select name="type">
        <option value="rack-aisle">Calle de estanterías</option><option value="floor-aisle">Calle de suelo</option><option value="traffic">Pasillo de circulación</option>
    </select></label>
<div class="wd-fields">
    <label>Número de calles<input name="count" type="number" min="1" max="100" required></label>
    <label>Primera numeración<input name="first" type="number" min="1" max="9999" required></label>
    <label>Anchura (m)<input name="width" type="number" min="0.001" step="0.001" required></label>
    <label>Longitud (m)<input name="length" type="number" min="0.001" step="0.001" required></label>
    <label hidden>Altura útil (m)<input name="height" type="number" min="0" max="100" step="0.001" disabled>
        <small>0 si aún no está medida.</small></label>
    <label>Separación (m)<input name="gap" type="number" min="0" step="0.001" required></label>
    <label>Orientación<select name="orientation"><option value="longitudinal">Longitudinal</option><option value="transversal">Transversal</option></select></label>
    <label>Inicio X (m)<input name="x" type="number" min="0" step="0.001" required></label>
    <label>Inicio Y (m)<input name="y" type="number" min="0" step="0.001" required></label>
    <label>Sentido<select name="direction"><option value="both">Ambos</option><option value="forward">Ascendente</option><option value="backward">Descendente</option></select></label>
    <label>Racks a<select name="sides"><option value="none">Ningún lado</option><option value="left">Izquierda</option><option value="right">Derecha</option><option value="both">Ambos lados</option></select></label>
    <label>Modelo<select name="model"></select></label>
    <label>Racks por lado<input name="racks" type="number" min="1" max="80" required></label>
</div>
`;
