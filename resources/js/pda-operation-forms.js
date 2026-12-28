for (const form of document.querySelectorAll('form[data-pda-operation]')) {
    const button = form.querySelector('button:not([type]), button[type="submit"]');
    const inputs = [...form.querySelectorAll('input:not([type="hidden"])')];
    const message = document.createElement('p');
    message.setAttribute('role', 'status');
    message.hidden = true;
    form.append(message);
    let sending = false;

    for (const [index, input] of inputs.entries()) {
        input.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.isComposing || event.defaultPrevented) return;
            event.preventDefault();
            if (event.repeat || sending || !input.reportValidity()) return;
            if (input.hasAttribute('data-pda-submit-scan')) {
                form.requestSubmit(button);
                return;
            }
            (inputs[index + 1] ?? button).focus();
        });
    }

    const disclosure = form.closest('details');
    disclosure?.addEventListener('toggle', () => {
        if (disclosure.open && document.activeElement === disclosure.querySelector('summary')) {
            form.querySelector('[data-pda-operation-code]')?.focus();
        }
    });

    form.addEventListener('submit', event => {
        if (sending || !navigator.onLine) {
            event.preventDefault();
            if (!sending) {
                message.textContent = 'Sin conexión. Conserva los datos y vuelve a intentar al recuperar la red.';
                message.hidden = false;
            }
            return;
        }

        sending = true;
        button.disabled = true;
        message.textContent = 'Enviando…';
        message.hidden = false;
    });

    addEventListener('pageshow', event => {
        if (!event.persisted) return;
        sending = false;
        button.disabled = false;
        message.textContent = 'Comprueba el estado antes de repetir una operación que ya enviaste.';
        message.hidden = false;
    });
}
