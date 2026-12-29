const form = document.querySelector('[data-order-selection]');

if (form) {
    const key = 'wms-order-selection:' + form.dataset.orderSelection;
    const limit = Number(form.dataset.selectionLimit);
    const count = form.querySelector('[data-selection-count]');
    const clear = form.querySelector('[data-selection-clear]');
    const submit = form.querySelector('button[type="submit"]');
    const boxes = Array.from(form.elements).filter(input => input.name === 'order_ids[]');

    const read = () => {
        try {
            const values = JSON.parse(sessionStorage.getItem(key) || '[]');
            return Array.isArray(values) ? values.filter(value => /^[1-9]\d*$/.test(value)).slice(0, limit) : [];
        } catch {
            return [];
        }
    };
    let selected = new Set(read());
    const render = (atLimit = false) => {
        boxes.forEach(box => { box.checked = selected.has(box.value); });
        submit.disabled = selected.size === 0;
        clear.hidden = selected.size === 0;
        count.hidden = false;
        count.textContent = atLimit ? 'Máximo de ' + limit + ' pedidos seleccionados' : selected.size + ' de ' + limit + ' seleccionados';
    };
    const persist = () => {
        try {
            sessionStorage.setItem(key, JSON.stringify([...selected]));
        } catch {
            // The current page still supports selection when browser storage is unavailable.
        }
    };

    for (const box of boxes) {
        box.removeAttribute('name');
        box.addEventListener('change', () => {
            if (box.checked && selected.size === limit) {
                render(true);
                return;
            }
            if (box.checked) {
                selected.add(box.value);
            } else {
                selected.delete(box.value);
            }
            persist();
            render();
        });
    }
    clear.addEventListener('click', () => {
        selected.clear();
        persist();
        render();
        boxes[0]?.focus();
    });
    form.addEventListener('submit', event => {
        if (selected.size === 0) {
            event.preventDefault();
            return;
        }
        form.querySelectorAll('input[name="order_ids[]"]').forEach(input => input.remove());
        for (const id of selected) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'order_ids[]';
            input.value = id;
            form.append(input);
        }
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            selected = new Set(read());
            render();
        }
    });
    render();
}
