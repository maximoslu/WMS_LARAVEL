const form = document.querySelector('[data-portal-inbound]');

if (form) {
    const lines = form.querySelector('[data-portal-lines]');
    const template = form.querySelector('[data-portal-line-template]');
    const add = form.querySelector('[data-portal-line-add]');
    let nextRow = Math.max(...[...lines.querySelectorAll('select')].map(select => Number(select.name.match(/\[(\d+)\]/)[1])), 0) + 1;

    const refresh = () => {
        const removeButtons = lines.querySelectorAll('[data-portal-line-remove]');
        removeButtons.forEach(button => { button.disabled = removeButtons.length === 1; });
        add.disabled = removeButtons.length >= 100;
    };

    add.addEventListener('click', () => {
        const row = template.content.cloneNode(true);
        row.querySelectorAll('[name]').forEach(field => { field.name = field.name.replace('__ROW__', String(nextRow)); });
        const select = row.querySelector('select');
        lines.append(row);
        nextRow += 1;
        refresh();
        select.focus();
    });

    lines.addEventListener('click', event => {
        const button = event.target.closest('[data-portal-line-remove]');
        if (button && !button.disabled) {
            button.closest('[data-portal-line]').remove();
            refresh();
            add.focus();
        }
    });
    refresh();
}
