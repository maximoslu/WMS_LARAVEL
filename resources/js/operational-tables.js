import '../css/operational-tables.css';

for (const controls of document.querySelectorAll('[data-operational-controls]')) {
    const table = document.getElementById(controls.dataset.operationalControls);
    const header = table?.tHead?.rows[0];
    const toggle = controls.querySelector('[data-operational-columns]');
    const options = controls.querySelector('[data-operational-options]');
    if (!header || !toggle || !options) continue;
    const columnCount = header.cells.length;
    const rows = Array.from(table.rows);
    const dataRows = rows.filter(row => row.cells.length === columnCount);
    const spanningCells = rows
        .filter(row => row.cells.length === 1 && row.cells[0].colSpan === columnCount)
        .map(row => row.cells[0]);
    const key = 'maximo:columns:' + table.id;
    let hidden = [];
    try {
        const saved = JSON.parse(localStorage.getItem(key) ?? '[]');
        if (Array.isArray(saved)) hidden = saved;
    } catch { /* Column preferences are optional. */ }

    const checkboxes = [];
    const updateSpan = () => {
        const visibleColumns = columnCount - checkboxes.filter(input => !input.checked).length;
        spanningCells.forEach(cell => { cell.colSpan = visibleColumns; });
    };

    Array.from(header.cells).forEach((headerCell, index) => {
        const text = headerCell.textContent.trim();
        if (!text || index === 0 || headerCell.hasAttribute('data-operational-essential') || /acciones/i.test(text)) return;
        const label = document.createElement('label');
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.checked = !hidden.includes(text);
        checkboxes.push(input);
        const apply = () => {
            for (const row of dataRows) {
                const cell = row.cells[index];
                if (cell.colSpan === 1) {
                    cell.classList.toggle('ops-column-hidden', !input.checked);
                }
            }
        };
        input.addEventListener('change', () => {
            hidden = input.checked ? hidden.filter(column => column !== text) : [...hidden, text];
            apply();
            updateSpan();
            try { localStorage.setItem(key, JSON.stringify(hidden)); } catch { /* Keep current view. */ }
        });
        label.append(input, document.createTextNode(text));
        options.append(label);
        apply();
    });
    updateSpan();

    toggle.hidden = !options.childElementCount;
    toggle.addEventListener('click', () => {
        options.hidden = !options.hidden;
        toggle.setAttribute('aria-expanded', String(!options.hidden));
    });
    options.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            options.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
            toggle.focus();
        }
    });
}

for (const viewport of document.querySelectorAll('.ops-table-scroll')) {
    const table = viewport.querySelector(':scope > table');
    const label = table?.getAttribute('aria-label');
    if (!label) continue;

    const firstHeading = table.tHead?.rows[0]?.cells[0];
    const updateScrollRegion = () => {
        const scrollable = viewport.clientWidth > 0 && (
            viewport.scrollWidth > viewport.clientWidth || viewport.scrollHeight > viewport.clientHeight
        );
        if (scrollable) {
            viewport.tabIndex = 0;
            viewport.setAttribute('role', 'region');
            viewport.setAttribute('aria-label', label);
        } else {
            viewport.removeAttribute('tabindex');
            viewport.removeAttribute('role');
            viewport.removeAttribute('aria-label');
        }

        if (firstHeading) {
            const headingStyle = getComputedStyle(firstHeading);
            const sticky = headingStyle.position === 'sticky';
            const pinned = sticky && headingStyle.insetInlineStart === '0px';
            viewport.style.setProperty('--ops-table-head-height',
                sticky && headingStyle.insetBlockStart === '0px' ? table.tHead.offsetHeight + 'px' : '0px');
            viewport.style.setProperty('--ops-table-pin-width', pinned ? firstHeading.offsetWidth + 'px' : '0px');
        }
    };

    updateScrollRegion();
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(updateScrollRegion);
        observer.observe(viewport);
        observer.observe(table);
        if (firstHeading) observer.observe(firstHeading);
    } else {
        window.addEventListener('resize', updateScrollRegion);
    }
}
