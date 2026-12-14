import '../css/operational-tables.css';

for (const controls of document.querySelectorAll('[data-operational-controls]')) {
    const table = document.getElementById(controls.dataset.operationalControls);
    const header = table?.tHead?.rows[0];
    const toggle = controls.querySelector('[data-operational-columns]');
    const options = controls.querySelector('[data-operational-options]');
    if (!header || !toggle || !options) continue;
    const labels = Array.from(header.cells, cell => cell.textContent.trim());
    const key = 'maximo:columns:' + table.id;
    let hidden = [];
    try {
        const saved = JSON.parse(localStorage.getItem(key) ?? '[]');
        if (Array.isArray(saved)) hidden = saved;
    } catch { /* Column preferences are optional. */ }

    labels.forEach((text, index) => {
        if (!text || index === 0 || /acciones/i.test(text)) return;
        const label = document.createElement('label');
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.checked = !hidden.includes(text);
        const apply = () => {
            for (const row of table.rows) {
                const cell = row.cells[index];
                if (row.cells.length === labels.length && cell?.colSpan === 1) {
                    cell.classList.toggle('ops-column-hidden', !input.checked);
                }
            }
        };
        input.addEventListener('change', () => {
            hidden = input.checked ? hidden.filter(column => column !== text) : [...hidden, text];
            apply();
            try { localStorage.setItem(key, JSON.stringify(hidden)); } catch { /* Keep current view. */ }
        });
        label.append(input, document.createTextNode(text));
        options.append(label);
        apply();
    });
    toggle.hidden = !options.childElementCount;
    toggle.addEventListener('click', () => {
        options.hidden = !options.hidden;
        toggle.setAttribute('aria-expanded', String(!options.hidden));
    });
}
