import '../css/global-search.css';

const errors = {
    401: 'Tu sesión ha caducado. Vuelve a iniciar sesión.',
    403: 'Tu cuenta no tiene acceso a la búsqueda.',
    419: 'Tu sesión ha caducado. Recarga la página y vuelve a intentarlo.',
    422: 'Revisa la búsqueda. Usa un máximo de 100 caracteres.',
    429: 'Has hecho demasiadas búsquedas. Espera un momento y vuelve a intentarlo.',
};

function initGlobalSearch() {
    const trigger = document.querySelector('[data-global-search-open]');
    const dialog = document.querySelector('[data-global-search]');
    if (!trigger || !dialog) return;

    const input = dialog.querySelector('input');
    const status = dialog.querySelector('[role="status"]');
    const results = dialog.querySelector('[data-search-results]');
    const hint = 'Escribe al menos dos caracteres para buscar.';
    let timer;
    let pending;
    let version = 0;
    let opener;

    if (/Mac|iPhone|iPad/.test(navigator.platform)) {
        trigger.querySelector('[data-global-search-shortcut]').textContent = '⌘K';
    }

    function cancelSearch() {
        clearTimeout(timer);
        pending?.abort();
        pending = undefined;
        version++;
        results.replaceChildren();
        results.removeAttribute('aria-busy');
    }

    function openSearch() {
        if (dialog.open) {
            input.focus();
            return;
        }

        opener = document.activeElement;
        if (document.body.classList.contains('drawer-open')) {
            document.querySelector('[data-app-drawer] [data-drawer-close]')?.click();
            opener = trigger;
        }
        status.textContent = hint;
        dialog.showModal();
        input.focus();
    }

    function closeSearch() {
        cancelSearch();
        input.value = '';
        dialog.close();
        if (opener instanceof HTMLElement && opener.isConnected && opener !== document.body) {
            opener.focus();
            if (document.activeElement === opener) return;
        }
        trigger.focus();
    }

    function render(groups) {
        const fragment = document.createDocumentFragment();
        let count = 0;

        for (const group of groups) {
            if (typeof group?.label !== 'string' || !Array.isArray(group.results)) continue;

            const section = document.createElement('section');
            const title = document.createElement('h3');
            title.textContent = group.label;
            const list = document.createElement('ul');

            for (const result of group.results) {
                if (typeof result?.label !== 'string' || typeof result.url !== 'string' || !result.url.startsWith('/')) continue;
                let href;
                try {
                    href = new URL(result.url, window.location.origin);
                } catch {
                    continue;
                }
                if (href.origin !== window.location.origin || !['https:', 'http:'].includes(href.protocol)) continue;

                const row = document.createElement('li');
                const link = document.createElement('a');
                link.href = href.href;
                const label = document.createElement('strong');
                label.textContent = result.label;
                link.append(label);
                if (typeof result.subtitle === 'string' && result.subtitle !== '') {
                    const subtitle = document.createElement('span');
                    subtitle.textContent = result.subtitle;
                    link.append(subtitle);
                }
                row.append(link);
                list.append(row);
                count++;
            }

            if (list.childElementCount > 0) {
                section.append(title, list);
                fragment.append(section);
            }
        }

        results.replaceChildren(fragment);
        return count;
    }

    async function search(term, requestVersion) {
        const controller = new AbortController();
        pending = controller;
        const isCurrent = () => dialog.open && requestVersion === version;
        const url = new URL(dialog.dataset.endpoint, window.location.origin);
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify({ q: term }),
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!isCurrent()) return;
            if (!response.ok) {
                status.textContent = errors[response.status] ?? 'No se pudo completar la búsqueda. Inténtalo de nuevo.';
                return;
            }
            const data = await response.json();
            if (!isCurrent()) return;
            if (!Array.isArray(data.groups)) throw new Error('Respuesta inválida');
            const count = render(data.groups);
            status.textContent = count === 0 ? 'Sin resultados.' : count === 1 ? '1 resultado.' : `${count} resultados.`;
        } catch (error) {
            if (!isCurrent() || error.name === 'AbortError') return;
            status.textContent = 'No se pudo completar la búsqueda. Comprueba la conexión e inténtalo de nuevo.';
        } finally {
            if (isCurrent()) {
                results.removeAttribute('aria-busy');
                pending = undefined;
            }
        }
    }

    function scheduleSearch(event) {
        cancelSearch();
        const term = input.value.trim();
        if (event.isComposing || [...term].length < 2) {
            status.textContent = hint;
            return;
        }
        results.setAttribute('aria-busy', 'true');
        status.textContent = 'Buscando…';
        const requestVersion = version;
        timer = setTimeout(() => search(term, requestVersion), 300);
    }

    trigger.addEventListener('click', openSearch);
    dialog.querySelector('[data-search-close]').addEventListener('click', closeSearch);
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        closeSearch();
    });
    input.addEventListener('input', scheduleSearch);
    input.addEventListener('compositionend', scheduleSearch);

    document.addEventListener('keydown', (event) => {
        if (!event.isComposing && (event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            openSearch();
        }
    });

    dialog.addEventListener('keydown', (event) => {
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeSearch();
            return;
        }
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;

        const links = Array.from(results.querySelectorAll('a'));
        const current = links.indexOf(document.activeElement);
        if (event.key === 'Enter') {
            if (event.target === input && links.length) {
                event.preventDefault();
                links[0].click();
            }
            return;
        }

        if (!links.length || (current === -1 && event.target !== input)) return;
        event.preventDefault();
        const next = event.key === 'ArrowDown' ? current + 1 : current === -1 ? links.length - 1 : current - 1;
        (links[next] ?? input).focus();
    });
}

initGlobalSearch();
