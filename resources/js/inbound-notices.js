const form = document.querySelector('[data-inbound-lines]');

if (form) {
    const rows = form.querySelector('[data-inbound-rows]');
    const template = form.querySelector('[data-inbound-template]');
    const add = form.querySelector('[data-inbound-add]');
    let nextIndex = rows.children.length;

    add.addEventListener('click', () => {
        if (rows.children.length >= 100) return;

        const row = template.content.cloneNode(true);
        for (const field of row.querySelectorAll('[name]')) {
            field.name = field.name.replace('__INDEX__', String(nextIndex));
        }
        nextIndex++;
        rows.append(row);
        rows.lastElementChild.querySelector('select').focus();
        add.disabled = rows.children.length >= 100;
    });

    rows.addEventListener('click', event => {
        const remove = event.target.closest('[data-inbound-remove]');
        if (!remove) return;

        const row = remove.closest('[data-inbound-row]');
        if (rows.children.length > 1) {
            (row.nextElementSibling ?? row.previousElementSibling).querySelector('select').focus();
            row.remove();
        } else {
            for (const field of row.querySelectorAll('[name]')) field.value = '';
            row.querySelector('select').focus();
        }
        add.disabled = false;
    });
}
