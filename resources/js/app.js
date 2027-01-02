import './client-logistics-form';
import './client-portal';
import './bootstrap';

import './deca';
import './dispatch-deca';
import './global-search';
import './operational-tables';
import './order-selection';
import '../css/order-stock-selector.css';
import { bindOrderPeakPreview, bindOrderStockSelector, orderStockLineKey } from './order-stock-selector';
import './inbound-notices';
import './goods-receipt-documents';
import './location-recommendations';
import './location-selection';
import { revealRecentRecognition } from './client-experience';
import { addReceiptPeak, bindWorkflowLine, setupReceiptWorkflow, syncReceiptDestination, updateReceiptQuantities } from './receipt-workflow/editor';

revealRecentRecognition(document.querySelector('[data-experience-new-achievement]'), window);

const setupAppDrawer = () => {
    const body = document.body;

    if (!body || !body.classList.contains('app-shell-body') || body.dataset.drawerBound === 'true') {
        return;
    }

    const drawer = document.querySelector('[data-app-drawer]');
    const backdrop = document.querySelector('[data-drawer-backdrop]');
    const shell = document.querySelector('[data-app-shell]');
    const skipLink = document.querySelector('[data-skip-link]');
    const toggles = document.querySelectorAll('[data-drawer-toggle]');
    const closers = document.querySelectorAll('[data-drawer-close]');
    const desktopToggle = document.querySelector('[data-drawer-desktop]');

    if (!drawer) {
        return;
    }

    const desktop = window.matchMedia('(min-width: 1024px)');
    const sections = drawer.querySelectorAll('.ops-nav-section');
    const desktopPreference = 'maximo.navigation.desktop-collapsed.v1';
    const sectionPreference = 'maximo.navigation.closed-sections.v1';
    let collapsed = false;
    let closedSections = new Set();
    try {
        collapsed = localStorage.getItem(desktopPreference) === 'true';
        const saved = JSON.parse(localStorage.getItem(sectionPreference) ?? '[]');
        if (Array.isArray(saved)) closedSections = new Set(saved);
    } catch { /* Navigation still works with browser storage disabled. */ }

    let returnFocus = null;
    const syncState = (isOpen) => {
        isOpen = isOpen && !desktop.matches;
        const wasOpen = body.classList.contains('drawer-open');
        if (isOpen && !wasOpen) returnFocus = document.activeElement;
        const visible = desktop.matches ? !collapsed : isOpen;
        if (visible) {
            drawer.inert = false;
            drawer.removeAttribute('aria-hidden');
        }
        if (isOpen) {
            drawer.setAttribute('role', 'dialog');
            drawer.setAttribute('aria-label', 'Menú de MAXIMO WMS');
            drawer.setAttribute('aria-modal', 'true');
        } else {
            drawer.removeAttribute('role');
            drawer.removeAttribute('aria-label');
            drawer.removeAttribute('aria-modal');
            if (shell) shell.inert = false;
            if (skipLink) skipLink.inert = false;
            if (wasOpen && !desktop.matches && returnFocus?.isConnected) returnFocus.focus();
        }
        body.classList.toggle('drawer-open', isOpen);
        drawer.classList.toggle('is-open', isOpen);
        if (backdrop) backdrop.hidden = !isOpen;

        if (isOpen && !wasOpen) {
            drawer.querySelector('[data-drawer-close]')?.focus();
            if (shell) shell.inert = true;
            if (skipLink) skipLink.inert = true;
        }
        if (!visible) {
            drawer.inert = true;
            drawer.setAttribute('aria-hidden', 'true');
        }
        toggles.forEach((toggle) => {
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    };

    const closeDrawer = () => syncState(false);
    const syncDesktop = () => {
        body.classList.toggle('desktop-menu-collapsed', desktop.matches && collapsed);
        const label = collapsed ? 'Mostrar menú lateral' : 'Ocultar menú lateral';
        desktopToggle?.setAttribute('aria-expanded', String(!collapsed));
        desktopToggle?.setAttribute('aria-label', label);
        desktopToggle?.setAttribute('title', label);
    };

    desktopToggle?.addEventListener('click', () => {
        collapsed = !collapsed;
        try { localStorage.setItem(desktopPreference, String(collapsed)); }
        catch { /* Keep the preference for this page. */ }
        syncDesktop();
        closeDrawer();
    });

    sections.forEach((section) => {
        section.querySelector('summary')?.addEventListener('click', () => {
            const key = section.dataset.navigationSection;
            if (!desktop.matches || !key) return;
            if (section.open) closedSections.add(key);
            else closedSections.delete(key);
            try { localStorage.setItem(sectionPreference, JSON.stringify([...closedSections])); }
            catch { /* Keep the preference for this page. */ }
        });
    });

    toggles.forEach((toggle) => {
        toggle.addEventListener('click', () => {
            syncState(!body.classList.contains('drawer-open'));
        });
    });

    closers.forEach((closer) => {
        closer.addEventListener('click', closeDrawer);
    });

    backdrop?.addEventListener('click', closeDrawer);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Tab' && body.classList.contains('drawer-open')) {
            const focusable = Array.from(drawer.querySelectorAll('a[href], button, summary, [tabindex="0"]'))
                .filter((element) => !element.disabled && (element.checkVisibility?.() ?? element.getClientRects().length > 0));
            const first = focusable[0];
            const last = focusable.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
        }
        if (event.key === 'Escape' && body.classList.contains('drawer-open')) {
            event.preventDefault();
            closeDrawer();
        }
    });

    const syncViewport = () => {
        const activeElement = document.activeElement;
        const hadDrawerFocus = drawer.contains(activeElement);
        const switchFocus = desktop.matches ? Array.from(toggles).includes(activeElement) : desktopToggle === activeElement;
        const wasMobileOpen = body.classList.contains('drawer-open');
        sections.forEach((section) => {
            section.open = section.classList.contains('is-active-section')
                || (desktop.matches && !closedSections.has(section.dataset.navigationSection));
        });
        syncDesktop();
        closeDrawer();
        if (switchFocus || (hadDrawerFocus && drawer.inert) || (desktop.matches && wasMobileOpen)) {
            const visibleToggle = desktop.matches ? desktopToggle : toggles[0];
            visibleToggle?.focus();
        }
    };

    desktop.addEventListener('change', syncViewport);

    body.dataset.drawerBound = 'true';
    syncViewport();
};

const parseJsonNode = (selector, scope = document) => {
    const node = scope.querySelector(selector);

    if (!node) {
        return [];
    }

    try {
        return JSON.parse(node.textContent ?? '[]');
    } catch {
        return [];
    }
};

const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const bindActivityHeartbeat = () => {
    const body = document.body;
    const endpoint = body?.dataset.activityHeartbeatUrl;
    const routeName = body?.dataset.currentRouteName;

    if (!endpoint || !routeName || body.dataset.activityHeartbeatBound === 'true') {
        return;
    }

    const sendHeartbeat = async () => {
        if (document.visibilityState !== 'visible') {
            return;
        }

        try {
            await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    route_name: routeName,
                    visible: true,
                }),
            });
        } catch {
            // Activity metrics must never interrupt the operational screen.
        }
    };

    window.setInterval(sendHeartbeat, 60000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            sendHeartbeat();
        }
    });
    body.dataset.activityHeartbeatBound = 'true';
};

document.addEventListener('DOMContentLoaded', bindActivityHeartbeat);

const formatNumber = new Intl.NumberFormat('es-ES');

const parsePositiveInteger = (value, allowZero = false) => {
    const normalized = String(value ?? '').trim();
    const pattern = allowZero ? /^(0|[1-9]\d*)$/ : /^[1-9]\d*$/;

    if (!pattern.test(normalized)) {
        return allowZero && normalized === '' ? 0 : NaN;
    }

    const parsed = Number.parseInt(normalized, 10);

    return Number.isFinite(parsed) ? parsed : NaN;
};

const normalizeVariantKey = (value) => String(value ?? '')
    .trim()
    .replace(/[^a-zA-Z0-9_-]+/g, '_');

const lineTypeLabel = (lineType) => ({ box: 'Caja', peak: 'Pico', unit: 'Unidad' })[lineType] ?? 'Pallet completo';

const quantityLabel = (lineType, quantity = 1) => {
    if (lineType === 'box') {
        return quantity === 1 ? 'caja' : 'cajas';
    }

    if (lineType === 'unit') {
        return quantity === 1 ? 'unidad' : 'unidades';
    }

    if (lineType === 'peak') {
        return quantity === 1 ? 'pico' : 'picos';
    }

    return quantity === 1 ? 'pallet' : 'pallets';
};

const quantityFieldLabel = (lineType, loaded = false) => {
    if (lineType === 'box') {
        return loaded ? 'Cajas cargadas' : 'Cajas';
    }

    if (lineType === 'unit') {
        return loaded ? 'Unidades cargadas' : 'Unidades';
    }

    if (lineType === 'peak') {
        return loaded ? 'Picos cargados' : 'Picos';
    }

    return loaded ? 'Pallets cargados' : 'Pallets';
};

const formatVariantUnits = (item) => {
    if (item.line_type === 'box') {
        return `${item.box_name} · ${formatNumber.format(item.units_per_box)} uds/caja`;
    }

    if (item.line_type === 'unit') {
        return 'Por unidades';
    }

    return item.line_type === 'peak'
        ? `${formatNumber.format(item.units_per_peak ?? 0)} uds`
        : `${formatNumber.format(item.units_per_pallet ?? 0)} uds/pallet`;
};

const formatRequestedQuantity = (item, quantity) => `${formatNumber.format(quantity)} ${quantityLabel(item.line_type, quantity)}`;

const renderVariantPreview = (item, quantity = null) => {
    if (!item) {
        return `
            <strong>Selecciona una referencia para ver el detalle</strong>
            <p>Lote, unidades, disponibilidad y tipo de línea aparecerán aquí antes de añadirla.</p>
        `;
    }

    const quantityMarkup = Number.isFinite(quantity) && quantity > 0
        ? `<span>${escapeHtml(formatRequestedQuantity(item, quantity))}</span>`
        : '';
    const lotMarkup = item.order_demand ? '' : item.lot ? `<span>Lote ${escapeHtml(item.lot)}</span>` : '<span>NO LOTE</span>';
    const locationMarkup = item.location_label ? `<span>${escapeHtml(item.location_label)}</span>` : '';
    const availability = item.line_type === 'peak'
        ? `Pico ${item.stock_peak_index ?? ''} · ${formatVariantUnits(item)}`
        : item.line_type === 'box'
            ? `Disponibles: ${formatRequestedQuantity(item, item.quantity_max)}`
        : item.line_type === 'unit'
            ? (item.available_units == null ? 'Cantidad por unidades' : `Disponibles: ${formatNumber.format(item.available_units)} uds`)
            : item.available_pallets == null
                ? 'Pallet genérico'
                : `Disponibles: ${formatNumber.format(item.available_pallets)} pallets`;
    const extraAvailability = item.available_peaks
        ? `<span>${formatNumber.format(item.available_peaks)} picos disponibles</span>`
        : '';

    return `
        <strong>${escapeHtml(item.sku)}</strong>
        <p>${escapeHtml(item.description ?? '')}</p>
        <div class="wms-line-card-meta">
            <span>${escapeHtml(lineTypeLabel(item.line_type))}</span>
            <span>${escapeHtml(availability)}</span>
            <span>${escapeHtml(formatVariantUnits(item))}</span>
            ${lotMarkup}
            ${locationMarkup}
            ${extraAvailability}
            ${quantityMarkup}
        </div>
    `;
};

const renderVariantAutocompleteOption = (item) => {
    const typeClass = item.line_type === 'peak' ? 'wms-line-type-pill--peak' : 'wms-line-type-pill--pallet';
    const availability = item.line_type === 'peak'
        ? `Pico ${escapeHtml(item.stock_peak_index ?? '')} · ${escapeHtml(formatVariantUnits(item))}`
        : item.line_type === 'box'
            ? `${formatRequestedQuantity(item, item.quantity_max)} disponibles`
        : item.available_pallets
            ? `${formatNumber.format(item.available_pallets)} pallets disponibles`
            : item.line_type === 'unit'
                ? (item.available_units == null ? 'Cantidad por unidades' : `${formatNumber.format(item.available_units)} unidades disponibles`)
                : 'Pallet genérico';
    const secondary = item.order_demand ? '' : [
        item.lot ? `Lote ${item.lot}` : 'NO LOTE',
        formatVariantUnits(item),
        item.available_peaks ? `${formatNumber.format(item.available_peaks)} picos` : null,
        item.location_label,
    ].filter(Boolean).join(' · ');

    return `
        <div class="wms-autocomplete-option">
            <div class="wms-autocomplete-option-head">
                <strong>${escapeHtml(item.sku ?? item.label ?? '')}</strong>
                <span class="wms-line-type-pill ${typeClass}">${escapeHtml(lineTypeLabel(item.line_type))}</span>
            </div>
            <p>${escapeHtml(item.description ?? '')}</p>
            <small>${escapeHtml(availability)}</small>
            ${secondary.length ? `<small>${escapeHtml(secondary)}</small>` : ''}
        </div>
    `;
};

const createAutocomplete = (root, options = {}) => {
    if (!root || root.dataset.autocompleteBound === 'true') {
        return null;
    }

    const input = root.querySelector('[data-autocomplete-input]');
    const clearButton = root.querySelector('[data-autocomplete-clear]');
    const panel = root.querySelector('[data-autocomplete-panel]');
    const status = root.querySelector('[data-autocomplete-status]');
    const list = root.querySelector('[data-autocomplete-list]');
    const endpoint = root.dataset.endpoint;
    const useFixedPanel = root.dataset.autocompleteFloating === 'fixed';
    const usePortal = root.dataset.autocompleteFloating === 'portal';

    if (!input || !clearButton || !panel || !status || !list || !endpoint) {
        return null;
    }

    if (usePortal) {
        document.body.append(panel);
    }

    const minChars = Number.parseInt(root.dataset.minChars ?? '2', 10);
    const messages = {
        empty: root.dataset.emptyMessage ?? 'Escribe al menos 2 caracteres...',
        searching: root.dataset.searchingMessage ?? 'Buscando...',
        noResults: root.dataset.noResultsMessage ?? 'Sin resultados',
        error: root.dataset.errorMessage ?? 'Error al buscar',
    };

    let timer = null;
    let controller = null;
    let results = [];
    let highlightedIndex = -1;
    let selectedLabel = input.value.trim();

    const clearPanelPosition = () => {
        if (!useFixedPanel) {
            return;
        }

        panel.style.left = '';
        panel.style.top = '';
        panel.style.bottom = '';
        panel.style.width = '';
    };

    const setStatus = (message) => {
        status.textContent = message;
        status.hidden = message === '';
    };

    const positionPanel = () => {
        const rootRect = root.getBoundingClientRect();
        if (usePortal) {
            const viewport = window.visualViewport;
            const left = (viewport?.offsetLeft ?? 0) + 8;
            const top = (viewport?.offsetTop ?? 0) + 8;
            const right = left + (viewport?.width ?? window.innerWidth) - 16;
            const bottom = top + (viewport?.height ?? window.innerHeight) - 16;
            const spaceAbove = rootRect.top - top - 6;
            const spaceBelow = bottom - rootRect.bottom - 6;
            if (rootRect.bottom <= top || rootRect.top >= bottom) {
                dismissPanel();
                return;
            }

            const height = Math.min(320, list.scrollHeight + status.offsetHeight + 28);
            const flip = spaceBelow < height && spaceAbove > spaceBelow;
            const width = Math.min(Math.max(rootRect.width, 320), right - left);
            panel.style.width = `${width}px`;
            panel.style.left = `${Math.min(Math.max(rootRect.left, left), right - width)}px`;
            panel.style.top = `${flip ? rootRect.top - 6 : rootRect.bottom + 6}px`;
            panel.style.maxHeight = `${Math.max(0, Math.min(320, flip ? spaceAbove : spaceBelow))}px`;
            panel.style.transform = flip ? 'translateY(-100%)' : '';
            return;
        }
        const estimatedPanelHeight = Math.min(panel.scrollHeight || 320, 320);
        const spaceBelow = window.innerHeight - rootRect.bottom;
        const spaceAbove = rootRect.top;
        const shouldFlip = spaceBelow < estimatedPanelHeight && spaceAbove > spaceBelow;

        panel.classList.toggle('ajax-autocomplete-panel--flip', shouldFlip);

        if (!useFixedPanel) {
            clearPanelPosition();
            return;
        }

        const panelWidth = Math.min(Math.max(rootRect.width, 320), window.innerWidth - 24);
        const left = Math.min(Math.max(rootRect.left, 12), Math.max(window.innerWidth - panelWidth - 12, 12));

        panel.classList.add('ajax-autocomplete-panel--fixed');
        panel.style.width = `${panelWidth}px`;
        panel.style.left = `${left}px`;
        panel.style.top = shouldFlip
            ? `${Math.max(rootRect.top - estimatedPanelHeight - 6, 12)}px`
            : `${Math.min(rootRect.bottom + 6, window.innerHeight - estimatedPanelHeight - 12)}px`;
        panel.style.bottom = 'auto';
    };

    const openPanel = () => {
        panel.hidden = false;
        root.classList.add('is-open');
        if (usePortal) input.setAttribute('aria-expanded', 'true');
        positionPanel();
    };

    const closePanel = () => {
        panel.hidden = true;
        root.classList.remove('is-open');
        highlightedIndex = -1;
        panel.classList.remove('ajax-autocomplete-panel--fixed');
        if (usePortal) input.setAttribute('aria-expanded', 'false');
        clearPanelPosition();
        renderResults();
    };

    const dismissPanel = () => {
        window.clearTimeout(timer);
        timer = null;
        controller?.abort();
        controller = null;
        results = [];
        setStatus('');
        closePanel();
    };

    const updateClearButton = () => {
        clearButton.hidden = input.value.trim() === '' && !options.hasSelection?.();
    };

    const setSelection = (item) => {
        selectedLabel = item?.label ?? '';
        input.value = item?.label ?? '';
        updateClearButton();

        if (item) {
            options.onSelect?.(item);
        } else {
            options.onClear?.();
        }

        if (usePortal) {
            dismissPanel();
        } else {
            closePanel();
        }
    };

    const renderResults = () => {
        list.innerHTML = results.map((item, index) => `
            <button
                type="button"
                class="ajax-autocomplete-option${index === highlightedIndex ? ' is-active' : ''}"
                data-autocomplete-option
                data-index="${index}"
                ${usePortal ? `id="${list.id}-option-${index}" tabindex="-1"` : ''}
                role="option"
                aria-selected="${index === highlightedIndex ? 'true' : 'false'}"
            >
                ${options.renderOption?.(item, index) ?? `
                    <strong>${escapeHtml(item.label ?? item.value ?? '')}</strong>
                    ${item.meta ? `<small>${escapeHtml(item.meta)}</small>` : ''}
                `}
            </button>
        `).join('');

        if (usePortal) {
            if (highlightedIndex >= 0) {
                input.setAttribute('aria-activedescendant', `${list.id}-option-${highlightedIndex}`);
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        if (!panel.hidden) {
            positionPanel();
        }
    };

    const fetchResults = async () => {
        timer = null;
        const query = input.value.trim();

        if (query.length < minChars || options.canSearch?.() === false) {
            results = [];
            setStatus(messages.empty);
            renderResults();
            closePanel();
            return;
        }

        controller?.abort();
        const request = new AbortController();
        controller = request;
        setStatus(messages.searching);
        results = [];
        renderResults();
        openPanel();

        try {
            const params = new URLSearchParams({
                q: query,
                ...(options.buildParams?.() ?? {}),
            });

            const response = await fetch(`${endpoint}?${params.toString()}`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: request.signal,
            });

            if (!response.ok) {
                throw new Error('autocomplete_failed');
            }

            const payload = await response.json();
            if (request.signal.aborted) return;
            results = Array.isArray(payload.data) ? payload.data : [];
            highlightedIndex = results.length > 0 ? 0 : -1;
            setStatus(results.length > 0 ? '' : messages.noResults);
            renderResults();
            openPanel();

            if (results.length === 0) {
                options.onNoResults?.(query);
            }
        } catch (error) {
            if (request.signal.aborted || error.name === 'AbortError') {
                return;
            }

            results = [];
            highlightedIndex = -1;
            setStatus(messages.error);
            renderResults();
            openPanel();
        } finally {
            if (controller === request) controller = null;
        }
    };

    input.addEventListener('input', () => {
        window.clearTimeout(timer);

        if (options.preventImplicitSubmit || usePortal) {
            controller?.abort();
            controller = null;
            results = [];
            setStatus('');
            closePanel();
        }

        if (input.value.trim() !== selectedLabel) {
            selectedLabel = '';
            options.onInputChange?.(input.value.trim());
        }

        updateClearButton();
        if (!usePortal || input.value.trim().length >= minChars) {
            timer = window.setTimeout(fetchResults, 300);
        } else {
            timer = null;
        }
    });

    input.addEventListener('focus', () => {
        if (options.preventImplicitSubmit && input.value.trim().length < minChars) {
            return;
        }
        if (results.length > 0 || status.textContent !== '') {
            openPanel();
        }
    });

    input.addEventListener('keydown', (event) => {
        if (usePortal && event.key === 'Escape' && (!panel.hidden || timer !== null)) {
            event.preventDefault();
            dismissPanel();
            return;
        }
        if ((options.preventImplicitSubmit || (usePortal && (timer !== null || controller !== null))) && event.key === 'Enter') {
            if (event.isComposing) {
                return;
            }
            event.preventDefault();
        }
        if (panel.hidden || results.length === 0) {
            if (!usePortal && event.key === 'ArrowDown' && input.value.trim().length >= minChars) {
                openPanel();
            }

            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            highlightedIndex = highlightedIndex < results.length - 1 ? highlightedIndex + 1 : 0;
            renderResults();
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            highlightedIndex = highlightedIndex > 0 ? highlightedIndex - 1 : results.length - 1;
            renderResults();
        }

        if (options.scrollSelection && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            const active = list.querySelector('.is-active');
            if (active) {
                const row = active.getBoundingClientRect();
                const viewport = list.getBoundingClientRect();
                if (row.bottom > viewport.bottom) list.scrollTop += row.bottom - viewport.bottom;
                if (row.top < viewport.top) list.scrollTop -= viewport.top - row.top;
            }
        }

        if (event.key === 'Enter' && highlightedIndex >= 0) {
            event.preventDefault();
            setSelection(results[highlightedIndex]);
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            closePanel();
        }
    });

    list.addEventListener('click', (event) => {
        const option = event.target.closest('[data-autocomplete-option]');

        if (!option) {
            return;
        }

        const index = Number.parseInt(option.dataset.index ?? '-1', 10);

        if (results[index]) {
            setSelection(results[index]);
        }
    });

    clearButton.addEventListener('click', () => {
        input.value = '';
        selectedLabel = '';
        results = [];
        setSelection(null);
        if (!usePortal) setStatus(messages.empty);
        updateClearButton();
        input.focus();
    });

    document.addEventListener('click', (event) => {
        if (usePortal) {
            if (!root.contains(event.target) && !panel.contains(event.target)) dismissPanel();
            return;
        }
        if (!root.contains(event.target)) {
            closePanel();
        }
    });

    if (usePortal) {
        document.addEventListener('focusin', (event) => {
            if (!root.contains(event.target) && !panel.contains(event.target)) dismissPanel();
        });
        window.visualViewport?.addEventListener('resize', () => {
            if (!panel.hidden) positionPanel();
        });
        window.visualViewport?.addEventListener('scroll', () => {
            if (!panel.hidden) positionPanel();
        });
    }

    if (useFixedPanel || usePortal) {
        window.addEventListener('resize', () => {
            if (!panel.hidden) {
                positionPanel();
            }
        });

        window.addEventListener('scroll', () => {
            if (!panel.hidden) {
                positionPanel();
            }
        }, true);
    }

    root.dataset.autocompleteBound = 'true';
    setStatus(usePortal ? '' : messages.empty);
    updateClearButton();

    return {
        root,
        input,
        invalidate: dismissPanel,
        clear: () => {
            input.value = '';
            selectedLabel = '';
            results = [];
            options.onClear?.();
            updateClearButton();
            closePanel();
        },
        setItem: (item) => setSelection(item),
    };
};

const setupStockFilters = () => {
    const form = document.querySelector('.stock-filters');

    if (!form || form.dataset.stockFiltersBound === 'true') {
        return;
    }

    const clientSelect = form.querySelector('select[name="client_id"]');
    const itemIdInput = form.querySelector('[data-stock-item-id]');
    const searchValueInput = form.querySelector('[data-stock-search-value]');
    const lotValueInput = form.querySelector('[data-stock-lot-value]');
    const locationIdInput = form.querySelector('[data-stock-location-id]');
    const locationValueInput = form.querySelector('[data-stock-location-value]');
    const batchStatusSelect = form.querySelector('select[name="batch_status"]');

    const itemFilter = createAutocomplete(form.querySelector('[data-stock-item-filter]'), {
        scrollSelection: true,
        buildParams: () => ({
            client_id: clientSelect?.value ?? '',
            active_only: '0',
            limit: '10',
        }),
        hasSelection: () => (itemIdInput?.value ?? '') !== '',
        onSelect: (item) => {
            if (itemIdInput) {
                itemIdInput.value = String(item.id);
            }

            if (searchValueInput) {
                searchValueInput.value = item.value ?? item.label ?? '';
            }
        },
        onInputChange: (value) => {
            if (itemIdInput) {
                itemIdInput.value = '';
            }

            if (searchValueInput) {
                searchValueInput.value = value;
            }
        },
        onClear: () => {
            if (itemIdInput) {
                itemIdInput.value = '';
            }

            if (searchValueInput) {
                searchValueInput.value = '';
            }
        },
    });

    form.addEventListener('change', (event) => {
        if (event.target !== itemFilter?.input) itemFilter?.invalidate();
    });

    createAutocomplete(form.querySelector('[data-stock-lot-filter]'), {
        buildParams: () => ({
            client_id: clientSelect?.value ?? '',
            item_id: itemIdInput?.value ?? '',
            stock_status: batchStatusSelect?.value === 'all' ? '' : (batchStatusSelect?.value ?? ''),
            limit: '10',
        }),
        hasSelection: () => (lotValueInput?.value ?? '') !== '',
        onSelect: (item) => {
            if (lotValueInput) {
                lotValueInput.value = item.value ?? item.label ?? '';
            }
        },
        onInputChange: (value) => {
            if (lotValueInput) {
                lotValueInput.value = value;
            }
        },
        onClear: () => {
            if (lotValueInput) {
                lotValueInput.value = '';
            }
        },
    });

    createAutocomplete(form.querySelector('[data-stock-location-filter]'), {
        buildParams: () => ({
            limit: '10',
        }),
        hasSelection: () => (locationIdInput?.value ?? '') !== '' || (locationValueInput?.value ?? '') !== '',
        onSelect: (item) => {
            if (locationIdInput) {
                locationIdInput.value = String(item.id);
            }

            if (locationValueInput) {
                locationValueInput.value = item.value ?? item.label ?? '';
            }
        },
        onInputChange: (value) => {
            if (locationIdInput) {
                locationIdInput.value = '';
            }

            if (locationValueInput) {
                locationValueInput.value = value;
            }
        },
        onClear: () => {
            if (locationIdInput) {
                locationIdInput.value = '';
            }

            if (locationValueInput) {
                locationValueInput.value = '';
            }
        },
    });

    form.dataset.stockFiltersBound = 'true';
};

const setupStockExportModal = () => {
    const trigger = document.querySelector('[data-stock-export-trigger]');
    const dialog = document.querySelector('[data-stock-export-dialog]');

    if (!trigger || !dialog || trigger.dataset.exportBound === 'true') {
        return;
    }

    trigger.addEventListener('click', () => {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        }
    });

    dialog.addEventListener('click', (event) => {
        const rect = dialog.getBoundingClientRect();
        const clickedOutside = event.clientX < rect.left
            || event.clientX > rect.right
            || event.clientY < rect.top
            || event.clientY > rect.bottom;

        if (clickedOutside) {
            dialog.close();
        }
    });

    trigger.dataset.exportBound = 'true';
};

const setupStockDetailToggles = () => {
    const toggles = document.querySelectorAll('[data-stock-detail-toggle]');

    if (toggles.length === 0) {
        return;
    }

    toggles.forEach((toggle) => {
        if (toggle.dataset.stockDetailBound === 'true') {
            return;
        }

        toggle.addEventListener('click', () => {
            const targetId = toggle.dataset.target;
            const detailRow = targetId ? document.getElementById(targetId) : null;

            if (!detailRow) {
                return;
            }

            const isExpanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', isExpanded ? 'false' : 'true');
            detailRow.hidden = isExpanded;
        });

        toggle.dataset.stockDetailBound = 'true';
    });
};

const setupGoodsReceiptIncidentFields = () => {
    document.querySelectorAll('[data-goods-receipt-incident]').forEach((field) => {
        if (field.dataset.incidentBound === 'true') {
            return;
        }

        const toggle = field.querySelector('[data-goods-receipt-incident-toggle]');
        const notes = field.querySelector('[data-goods-receipt-incident-notes]');
        const input = field.querySelector('[data-goods-receipt-incident-notes-input]');

        if (!toggle || !notes || !input) {
            return;
        }

        const sync = () => {
            notes.hidden = !toggle.checked;
            input.required = toggle.checked;
            toggle.setAttribute('aria-expanded', toggle.checked ? 'true' : 'false');
        };

        toggle.addEventListener('change', sync);
        field.dataset.incidentBound = 'true';
        sync();
    });
};

const setupMerchandiseRequestBuilder = () => {
    const form = document.querySelector('[data-merchandise-request-form]');

    if (!form || form.dataset.requestBuilderBound === 'true') {
        return;
    }

    const summaryRows = form.querySelector('[data-request-summary-rows]');
    const summaryEmpty = form.querySelector('[data-request-summary-empty]');
    const summaryLines = form.querySelector('[data-request-summary-lines]');
    const summaryPallets = form.querySelector('[data-request-summary-pallets]');
    const summaryPeaks = form.querySelector('[data-request-summary-peaks]');
    const summaryUnits = form.querySelector('[data-request-summary-units]');
    const lineHead = form.querySelector('[data-request-line-head]');
    const hiddenInputs = form.querySelector('[data-request-hidden-inputs]');
    const feedback = form.querySelector('[data-request-search-feedback]');
    const quantityInput = form.querySelector('[data-request-picker-quantity]');
    const quantityLabelNode = form.querySelector('[data-request-picker-label]');
    const addButton = form.querySelector('[data-request-add-selected]');
    const submitButton = form.querySelector('[data-request-submit]');
    const allowRequiredUnits = form.dataset.allowRequiredUnits === '1';
    const initialItems = parseJsonNode('[data-request-selected-items]', form);
    const lines = new Map(initialItems
        .filter((item) => Number.isFinite(Number(item.selected_quantity)) && Number(item.selected_quantity) > 0)
        .map((item) => [orderStockLineKey(item), {
            ...item,
            selected_quantity: Number(item.selected_quantity),
        }]));
    let selectedItem = null;

    const setFeedback = (message, type = 'default') => {
        feedback.textContent = message;
        feedback.classList.toggle('helper-text--error', type === 'error');
        feedback.classList.toggle('helper-text--success', type === 'success');
    };

    const syncHiddenInputs = () => {
        hiddenInputs.innerHTML = Array.from(lines.values()).map((item, index) => {
            const key = index;

            return [
                `<input type="hidden" name="lines[${key}][item_id]" value="${escapeHtml(item.item_id)}">`,
                `<input type="hidden" name="lines[${key}][line_type]" value="${escapeHtml(item.line_type)}">`,
                `<input type="hidden" name="lines[${key}][stock_pallet_id]" value="${escapeHtml(item.stock_pallet_id ?? '')}">`,
                `<input type="hidden" name="lines[${key}][stock_peak_index]" value="${escapeHtml(item.stock_peak_index ?? '')}">`,
                `<input type="hidden" name="lines[${key}][stock_lot]" value="${escapeHtml(item.stock_lot ?? '')}">`,
                `<input type="hidden" name="lines[${key}][quantity]" value="${escapeHtml(item.selected_quantity)}">`,
                item.line_type === 'box' ? `<input type="hidden" name="lines[${key}][box_name]" value="${escapeHtml(item.box_name)}">
                    <input type="hidden" name="lines[${key}][box_factor]" value="${escapeHtml(item.box_factor)}">` : '',
                `<input type="hidden" name="lines[${key}][destination_location]" value="${escapeHtml(item.destination_location ?? '')}">`,
                `<input type="hidden" name="lines[${key}][fill_truck]" value="${item.fill_truck ? '1' : '0'}">`,
                allowRequiredUnits ? `<input type="hidden" name="lines[${key}][required_units]" value="${escapeHtml(item.required_units ?? '')}">` : '',
            ].join('');
        }).join('');
    };

    const maxOrderUnits = 4294967295;
    const parseOrderUnitQuantity = (value) => parsePositiveInteger(
        value.trim().replace(/^(\d{1,3}(?:\.\d{3})+)$/, (_, grouped) => grouped.replaceAll('.', '')),
    );

    const updatePickerForItem = (item) => {
        quantityLabelNode.textContent = item?.line_type === 'unit'
            ? 'Unidades'
            : item ? quantityFieldLabel(item.line_type) : 'Cantidad';
        quantityInput.disabled = !item;
        addButton.disabled = !item;
        quantityInput.type = item?.line_type === 'unit' ? 'text' : 'number';
        quantityInput.inputMode = 'numeric';

        if (!item) {
            quantityInput.value = '1';
            quantityInput.max = '';
            quantityInput.min = '1';

            return;
        }

        quantityInput.value = '1';
        quantityInput.min = '1';
        quantityInput.max = item.quantity_max ? String(item.quantity_max) : '';

    };

    const selectedItems = () => Array.from(lines.values());
    const updatePeakPreview = bindOrderPeakPreview(form, escapeHtml);

    const renderSummary = () => {
        const selected = selectedItems();
        const totalPallets = selected.reduce((total, line) => total + (line.line_type === 'pallet' ? line.selected_quantity : 0), 0);
        const totalPeaks = selected.reduce((total, line) => total + (line.line_type === 'peak' ? line.selected_quantity : 0), 0);

        summaryLines.textContent = formatNumber.format(selected.length);
        summaryPallets.textContent = formatNumber.format(totalPallets);
        summaryPeaks.textContent = formatNumber.format(totalPeaks);
        const unitLines = selected.filter((line) => ['unit', 'box'].includes(line.line_type));
        const unitsOnly = selected.length > 0 && unitLines.length === selected.length;
        summaryPallets.parentElement.hidden = unitsOnly;
        summaryPeaks.parentElement.hidden = unitsOnly;
        if (summaryUnits) {
            summaryUnits.textContent = formatNumber.format(unitLines.reduce((total, line) => total + line.selected_quantity * (line.box_factor ?? 1), 0));
            summaryUnits.parentElement.hidden = unitLines.length === 0;
        }
        if (lineHead) {
            lineHead.classList.toggle('has-unit-lines', unitLines.length > 0);
        }
        summaryEmpty.hidden = selected.length > 0;
        submitButton.disabled = selected.length === 0;
        syncHiddenInputs();
        updatePeakPreview(selected);

        summaryRows.innerHTML = selected.map((line, index) => {
            const key = escapeHtml(orderStockLineKey(line));
            const maxAttribute = line.quantity_max ? `max="${escapeHtml(line.quantity_max)}"` : '';
            const usesUnits = line.line_type === 'unit' || line.line_type === 'box';
            const palletValue = line.line_type === 'pallet' || usesUnits ? line.selected_quantity : 0;
            const editableMainQuantity = line.line_type === 'pallet' || usesUnits;
            const peakValue = line.line_type === 'peak' ? line.selected_quantity : 0;
            const location = line.location_label ? ` · ${line.location_label}` : '';
            const presentation = line.line_type === 'peak'
                ? (line.stock_peak_index ? `Pico ${line.stock_peak_index} · ${formatVariantUnits(line)}` : 'Picos por orden de entrada')
                : formatVariantUnits(line);
            const destinationLocation = line.destination_location ?? '';
            const requiredUnits = line.required_units ?? '';
            const requiredUnitsMarkup = allowRequiredUnits && line.line_type !== 'box' ? `
                <label class="auth-field merchandise-request-line-quantity">
                    <span>Necesidad</span>
                    <div class="wms-unit-input">
                        <input type="number" min="1" step="1" value="${escapeHtml(requiredUnits)}" class="auth-input merchandise-request-summary-input" placeholder="Ej.: 10000" data-request-summary-required-units data-line-key="${key}">
                        <small>uds.</small>
                    </div>
                </label>
            ` : '';

            return `
            <article class="merchandise-request-line-row${allowRequiredUnits ? ' merchandise-request-line-row--required' : ''}${usesUnits ? ' merchandise-request-line-row--units' : ''}">
                <span class="merchandise-request-line-number">Línea ${index + 1}</span>
                <div class="merchandise-request-line-ref">
                    <strong>${escapeHtml(line.sku)}</strong>
                    <span>${escapeHtml(line.description)}</span>
                    <small>${escapeHtml(presentation)} · ${escapeHtml(line.lot === 'NO LOTE' ? 'Sin lote' : line.lot ? 'Lote ' + line.lot : 'Cualquier lote')}${escapeHtml(location)}${line.stock_pallet_id ? ' · Partida #' + escapeHtml(line.stock_pallet_id) : ' · Partida automática'}</small>
                    ${line.quantity_max != null ? `<small>Disponibles para añadir: ${escapeHtml(formatRequestedQuantity(line, Math.max(0, line.quantity_max - line.selected_quantity)))}</small>` : ''}
                </div>
                <label class="auth-field merchandise-request-line-quantity">
                    <span>${quantityFieldLabel(line.line_type === 'peak' ? 'pallet' : line.line_type)}</span>
                    <input ${line.line_type === 'unit' ? 'type="text" inputmode="numeric"' : 'type="number" min="1" step="1"'} ${editableMainQuantity ? maxAttribute : 'disabled'} value="${escapeHtml(palletValue)}" class="auth-input merchandise-request-summary-input" ${editableMainQuantity ? `data-request-summary-quantity data-line-key="${key}"` : ''}>
                </label>
                <label class="auth-field merchandise-request-line-quantity" ${usesUnits ? 'hidden' : ''}>
                    <span>Picos</span>
                    <input type="number" min="1" step="1" ${line.line_type === 'peak' ? maxAttribute : 'disabled'} value="${escapeHtml(peakValue)}" class="auth-input merchandise-request-summary-input" ${line.line_type === 'peak' ? `data-request-summary-quantity data-line-key="${key}"` : ''}>
                </label>
                ${requiredUnitsMarkup}
                <label class="auth-field merchandise-request-line-fill-truck" ${line.line_type === 'box' ? 'hidden' : ''}>
                    <span>Rellenar camión</span>
                    <label class="wms-checkbox-inline">
                        <input type="checkbox" ${line.fill_truck ? 'checked' : ''} data-request-summary-fill-truck data-line-key="${key}">
                        <span>PARA RELLENAR CAMIÓN</span>
                    </label>
                </label>
                <label class="auth-field merchandise-request-line-destination">
                    <span>Ubicación destino</span>
                    <input type="text" maxlength="255" value="${escapeHtml(destinationLocation)}" class="auth-input" placeholder="Opcional" data-request-summary-destination data-line-key="${key}">
                </label>
                <button type="button" class="button-secondary compact-button btn-compact" data-request-summary-remove data-line-key="${key}">
                    Quitar
                </button>
            </article>
        `;
        }).join('');
    };

    const selector = bindOrderStockSelector(form, (item) => {
        selectedItem = item;
        updatePickerForItem(item);
    }, setFeedback);
    let referenceSelected = false;
    const resetReference = () => {
        referenceSelected = false;
        selector.reset();
        setFeedback('Busca una referencia.');
    };
    const autocomplete = createAutocomplete(form.querySelector('[data-request-item-picker]'), {
        preventImplicitSubmit: true,
        buildParams: () => ({ client_id: form.dataset.clientId ?? '', catalog: '1' }),
        renderOption: (item) => '<div class="wms-autocomplete-option"><strong>'
            + escapeHtml(item.sku) + '</strong><p>' + escapeHtml(item.description) + '</p></div>',
        hasSelection: () => referenceSelected,
        onSelect: (item) => {
            referenceSelected = true;
            void selector.select(item);
        },
        onInputChange: resetReference,
        onClear: resetReference,
    });

    addButton.addEventListener('click', () => {
        const item = selectedItem;
        const quantity = quantityInput.type === 'text'
            ? parseOrderUnitQuantity(quantityInput.value)
            : parsePositiveInteger(quantityInput.value);

        if (!item || !Number.isFinite(quantity) || quantity <= 0) {
            setFeedback('Selecciona una referencia y una cantidad mayor que cero.', 'error');
            return;
        }

        if (item.quantity_max && quantity > Number(item.quantity_max)) {
            setFeedback(`La cantidad supera lo visible para esta línea (${formatNumber.format(item.quantity_max)}).`, 'error');
            return;
        }

        const key = orderStockLineKey(item);
        const currentQuantity = lines.get(key)?.selected_quantity ?? 0;
        const nextQuantity = item.stock_peak_index ? 1 : currentQuantity + quantity;
        const max = item.quantity_max ?? (item.line_type === 'unit' ? maxOrderUnits : Infinity);

        if (nextQuantity > max) {
            setFeedback(`El máximo para esta línea es ${formatRequestedQuantity(item, Number(max))}. Ajusta la cantidad.`, 'error');
            return;
        }

        lines.set(key, {
            ...item,
            selected_quantity: nextQuantity,
        });
        renderSummary();
        autocomplete?.clear();
        setFeedback(`${item.sku} añadida.`, 'success');
        autocomplete?.input.focus();
    });

    quantityInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            if (!event.repeat) {
                addButton.click();
            }
        }
    });

    summaryRows.addEventListener('input', (event) => {
        const destinationInput = event.target.closest('[data-request-summary-destination]');

        if (destinationInput) {
            const lineKey = String(destinationInput.dataset.lineKey ?? '');
            const item = lines.get(lineKey);

            if (item) {
                lines.set(lineKey, {
                    ...item,
                    destination_location: destinationInput.value.trim(),
                });
                syncHiddenInputs();
            }

            return;
        }

        const requiredUnitsInput = event.target.closest('[data-request-summary-required-units]');

        if (requiredUnitsInput) {
            const lineKey = String(requiredUnitsInput.dataset.lineKey ?? '');
            const item = lines.get(lineKey);
            const requiredUnits = parsePositiveInteger(requiredUnitsInput.value);

            if (item) {
                lines.set(lineKey, {
                    ...item,
                    required_units: Number.isFinite(requiredUnits) && requiredUnits > 0 ? requiredUnits : '',
                });
                syncHiddenInputs();
                updatePeakPreview(selectedItems());
            }

            return;
        }

        const fillTruckInput = event.target.closest('[data-request-summary-fill-truck]');

        if (fillTruckInput) {
            const lineKey = String(fillTruckInput.dataset.lineKey ?? '');
            const item = lines.get(lineKey);

            if (item) {
                lines.set(lineKey, {
                    ...item,
                    fill_truck: fillTruckInput.checked,
                });
                syncHiddenInputs();
            }

            return;
        }

        const input = event.target.closest('[data-request-summary-quantity]');

        if (!input) {
            return;
        }

        const lineKey = String(input.dataset.lineKey ?? '');
        const item = lines.get(lineKey);

        if (!item) {
            return;
        }

        if (item.line_type === 'unit') {
            const quantity = parseOrderUnitQuantity(input.value);
            const max = item.quantity_max ?? maxOrderUnits;
            const valid = Number.isFinite(quantity) && quantity <= max;
            input.setCustomValidity(valid ? '' : `Introduce una cantidad entera entre 1 y ${formatNumber.format(max)}.`);
            if (valid) {
                lines.set(lineKey, { ...item, selected_quantity: quantity });
                syncHiddenInputs();
                updatePeakPreview(selectedItems());
                if (summaryUnits) {
                    const total = selectedItems().reduce((sum, line) => line.line_type === 'unit' ? sum + line.selected_quantity : sum, 0);
                    summaryUnits.textContent = formatNumber.format(total);
                }
            }
            return;
        }

        const quantity = parsePositiveInteger(input.value);

        if (!Number.isFinite(quantity) || quantity <= 0) {
            lines.delete(lineKey);
        } else {
            const safeQuantity = item.quantity_max ? Math.min(quantity, Number(item.quantity_max)) : quantity;
            lines.set(lineKey, { ...item, selected_quantity: safeQuantity });
        }

        renderSummary();
    });

    summaryRows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-request-summary-remove]');

        if (!button) {
            return;
        }

        lines.delete(String(button.dataset.lineKey ?? ''));
        renderSummary();
        setFeedback('Línea eliminada del pedido.');
    });

    updatePickerForItem(null);
    renderSummary();
    form.dataset.requestBuilderBound = 'true';
};

const setupGoodsDispatchBuilder = () => {
    const form = document.querySelector('[data-goods-dispatch-form]');

    if (!form || form.dataset.dispatchBuilderBound === 'true') {
        return;
    }

    const clientSelect = form.querySelector('[data-dispatch-client]');
    const quantityInput = form.querySelector('[data-dispatch-picker-quantity]');
    const feedback = form.querySelector('[data-dispatch-picker-feedback]');
    const addButton = form.querySelector('[data-dispatch-add-selected]');
    const hiddenInputs = form.querySelector('[data-dispatch-hidden-inputs]');
    const summaryRows = form.querySelector('[data-dispatch-summary-rows]');
    const summaryEmpty = form.querySelector('[data-dispatch-summary-empty]');
    const summaryLines = form.querySelector('[data-dispatch-summary-lines]');
    const summaryPallets = form.querySelector('[data-dispatch-summary-pallets]');
    const summaryPeaks = form.querySelector('[data-dispatch-summary-peaks]');
    const submitButton = form.querySelector('[data-dispatch-submit]');
    const quantityLabelNode = form.querySelector('[data-dispatch-picker-label]');
    const preview = form.querySelector('[data-dispatch-selection-preview]');
    const initialItems = parseJsonNode('[data-dispatch-items]', form);
    const cache = new Map(initialItems.map((item) => [String(item.variant_key ?? item.id), item]));
    const lines = new Map(initialItems
        .filter((item) => Number.isFinite(Number(item.selected_quantity)) && Number(item.selected_quantity) > 0)
        .map((item) => [String(item.variant_key ?? item.id), {
            ...item,
            selected_quantity: Number(item.selected_quantity),
        }]));
    let selectedItemKey = '';

    const setFeedback = (message, type = 'default') => {
        feedback.textContent = message;
        feedback.classList.toggle('helper-text--error', type === 'error');
        feedback.classList.toggle('helper-text--success', type === 'success');
    };

    const syncHiddenInputs = () => {
        hiddenInputs.innerHTML = Array.from(lines.values()).map((item) => {
            const key = normalizeVariantKey(item.variant_key ?? item.id);

            return [
                `<input type="hidden" name="lines[${key}][item_id]" value="${escapeHtml(item.item_id)}">`,
                `<input type="hidden" name="lines[${key}][line_type]" value="${escapeHtml(item.line_type)}">`,
                `<input type="hidden" name="lines[${key}][stock_pallet_id]" value="${escapeHtml(item.stock_pallet_id ?? '')}">`,
                `<input type="hidden" name="lines[${key}][stock_peak_index]" value="${escapeHtml(item.stock_peak_index ?? '')}">`,
                `<input type="hidden" name="lines[${key}][quantity]" value="${escapeHtml(item.selected_quantity)}">`,
                item.line_type === 'box' ? `<input type="hidden" name="lines[${key}][box_name]" value="${escapeHtml(item.box_name)}">` : '',
            ].join('');
        }).join('');
    };

    const updatePickerForItem = (item) => {
        quantityLabelNode.textContent = quantityFieldLabel(item?.line_type ?? 'pallet');

        if (!item) {
            quantityInput.value = '1';
            quantityInput.max = '';
            quantityInput.min = '1';
            preview.innerHTML = `
                <strong>Selecciona el cliente y después una referencia</strong>
                <p>Cuando elijas una coincidencia verás aquí si estás añadiendo un pallet completo o un pico concreto.</p>
            `;
            return;
        }

        quantityInput.value = '1';
        quantityInput.min = '1';
        quantityInput.max = item.quantity_max ? String(item.quantity_max) : '';
        preview.innerHTML = renderVariantPreview(item, 1);
    };

    const selectedItems = () => Array.from(lines.values());

    const renderSummary = () => {
        const selected = selectedItems();
        const totalPallets = selected.reduce((total, line) => total + (line.line_type === 'pallet' ? line.selected_quantity : 0), 0);
        const totalPeaks = selected.reduce((total, line) => total + (line.line_type === 'peak' ? line.selected_quantity : 0), 0);

        summaryLines.textContent = formatNumber.format(selected.length);
        summaryPallets.textContent = formatNumber.format(totalPallets);
        summaryPeaks.textContent = formatNumber.format(totalPeaks);
        summaryEmpty.hidden = selected.length > 0;
        submitButton.disabled = selected.length === 0;
        syncHiddenInputs();

        summaryRows.innerHTML = selected.map((line) => `
            <article class="wms-line-editor-card">
                <div class="wms-line-card-head">
                    <div class="stock-cell-main">
                        <strong>${escapeHtml(line.sku)}</strong>
                        <span class="users-table-email">${escapeHtml(line.description)}</span>
                    </div>
                    <span class="wms-line-type-pill wms-line-type-pill--${escapeHtml(line.line_type)}">${escapeHtml(lineTypeLabel(line.line_type))}</span>
                </div>
                <div class="wms-line-card-meta">
                    <span>${escapeHtml(formatVariantUnits(line))}</span>
                    <span>${escapeHtml(line.lot ? `Lote ${line.lot}` : 'NO LOTE')}</span>
                    ${line.location_label ? `<span>${escapeHtml(line.location_label)}</span>` : ''}
                </div>
                <div class="wms-line-editor-actions">
                    <label class="auth-field">
                        <span>${escapeHtml(quantityFieldLabel(line.line_type))}</span>
                        <input type="number" min="1" step="1" ${line.quantity_max ? `max="${escapeHtml(line.quantity_max)}"` : ''} value="${escapeHtml(line.selected_quantity)}" class="auth-input merchandise-request-summary-input" data-dispatch-summary-quantity data-line-key="${escapeHtml(line.variant_key ?? line.id)}">
                    </label>
                    <button type="button" class="button-secondary compact-button btn-compact" data-dispatch-summary-remove data-line-key="${escapeHtml(line.variant_key ?? line.id)}">
                        Eliminar
                    </button>
                </div>
            </article>
        `).join('');
    };

    const autocomplete = createAutocomplete(form.querySelector('[data-dispatch-item-picker]'), {
        buildParams: () => ({
            client_id: clientSelect?.value ?? '',
            active_only: '1',
            include_boxes: '1',
            limit: '10',
        }),
        renderOption: (item) => renderVariantAutocompleteOption(item),
        hasSelection: () => selectedItemKey !== '',
        onSelect: (item) => {
            selectedItemKey = String(item.variant_key ?? item.id);
            cache.set(selectedItemKey, item);
            updatePickerForItem(item);
            setFeedback(`${item.sku} lista para añadir a la salida como ${lineTypeLabel(item.line_type).toLowerCase()}.`, 'success');
        },
        onInputChange: () => {
            selectedItemKey = '';
            updatePickerForItem(null);
        },
        onClear: () => {
            selectedItemKey = '';
            updatePickerForItem(null);
        },
    });

    clientSelect?.addEventListener('change', () => {
        selectedItemKey = '';
        lines.clear();
        autocomplete?.clear();
        renderSummary();
        updatePickerForItem(null);
        setFeedback('Selecciona o cambia el cliente y busca después la referencia correcta.');
    });

    addButton.addEventListener('click', () => {
        if (!clientSelect?.value) {
            setFeedback('Selecciona un cliente antes de buscar referencias.', 'error');
            return;
        }

        const quantity = parsePositiveInteger(quantityInput.value);
        const item = cache.get(selectedItemKey);

        if (!item || !Number.isFinite(quantity) || quantity <= 0) {
            setFeedback('Selecciona una referencia y una cantidad entera mayor que cero.', 'error');
            return;
        }

        if (item.quantity_max && quantity > Number(item.quantity_max)) {
            setFeedback(`La cantidad supera lo visible para esta línea (${formatNumber.format(item.quantity_max)}).`, 'error');
            return;
        }

        const currentQuantity = lines.get(selectedItemKey)?.selected_quantity ?? 0;
        const nextQuantity = item.line_type === 'peak' ? 1 : currentQuantity + quantity;

        if (item.quantity_max && nextQuantity > Number(item.quantity_max)) {
            setFeedback(`Esta partida solo muestra ${formatNumber.format(item.quantity_max)} pallets visibles. Ajusta la cantidad o añade otra partida.`, 'error');
            return;
        }

        lines.set(selectedItemKey, {
            ...item,
            selected_quantity: nextQuantity,
        });
        renderSummary();
        setFeedback(`${item.sku} se ha añadido a la salida como ${formatRequestedQuantity(item, nextQuantity)}.`, 'success');
        quantityInput.value = '1';
        autocomplete?.clear();
    });

    summaryRows.addEventListener('input', (event) => {
        const input = event.target.closest('[data-dispatch-summary-quantity]');

        if (!input) {
            return;
        }

        const lineKey = String(input.dataset.lineKey ?? '');
        const item = lines.get(lineKey);

        if (!item) {
            return;
        }

        const quantity = parsePositiveInteger(input.value);

        if (!Number.isFinite(quantity) || quantity <= 0) {
            lines.delete(lineKey);
        } else {
            const safeQuantity = item.quantity_max ? Math.min(quantity, Number(item.quantity_max)) : quantity;
            lines.set(lineKey, { ...item, selected_quantity: safeQuantity });
        }

        renderSummary();
    });

    summaryRows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-dispatch-summary-remove]');

        if (!button) {
            return;
        }

        lines.delete(String(button.dataset.lineKey ?? ''));
        renderSummary();
    });

    updatePickerForItem(null);
    renderSummary();
    form.dataset.dispatchBuilderBound = 'true';
};

const setupGoodsReceiptLines = () => {
    const form = document.querySelector('[data-goods-receipt-form]');
    const container = document.querySelector('[data-receipt-lines]');
    const addButtons = Array.from(document.querySelectorAll('[data-add-line]'));
    const template = document.querySelector('[data-line-template]');
    const clientSelect = document.querySelector('[data-receipt-client]');
    const documentInput = document.querySelector('[data-receipt-document-input]');
    const aiSubmitButton = document.querySelector('[data-ai-create-submit]');
    const aiSubmitHelp = document.querySelector('[data-ai-submit-help]');
    const workflow = Boolean(form?.closest('[data-receipt-workflow]'));

    if (!form || !container || addButtons.length === 0 || !template || !clientSelect || container.dataset.linesBound === 'true') {
        if (workflow && !container) setupReceiptWorkflow(form);
        return;
    }

    const rows = () => Array.from(container.querySelectorAll('[data-line-row]'));
    const rowCount = () => rows().length;

    const markAutofilled = (field, isAutofilled) => {
        if (!field) {
            return;
        }

        field.classList.toggle('is-autofilled', isAutofilled);
        field.dataset.autofilled = isAutofilled ? 'true' : 'false';
    };

    const resetShelfLife = (row, policy = {}) => {
        row.querySelectorAll('[data-shelf-life]').forEach((group) => {
            const mode = policy[group.dataset.shelfLife] ?? 'off';
            group.hidden = mode === 'off';
            group.disabled = group.hidden;
            group.querySelectorAll('input, textarea').forEach((input) => {
                if (input.type === 'checkbox') {
                    input.checked = false;
                } else {
                    input.value = '';
                }
            });
        });
    };

    const peakFields = (row) => Array.from(row.querySelectorAll('[data-line-peak]'));

    const recalculateTotalFromBreakdown = (row) => {
        const quantityField = row.querySelector('[data-line-quantity]');
        const unitsField = row.querySelector('[data-line-units]');
        const palletCountField = row.querySelector('[data-line-pallet-count]');
        const picoTotalField = row.querySelector('[data-line-pico-total]');

        if (!quantityField || !unitsField || !palletCountField || !picoTotalField) {
            return;
        }

        const unitsPerPallet = Number.parseInt(unitsField.value, 10);
        const palletCount = Number.parseInt(palletCountField.value, 10);
        const peaksTotal = peakFields(row).reduce((total, field) => {
            const value = Number.parseInt(field.value, 10);

            return total + (Number.isFinite(value) ? value : 0);
        }, 0);

        picoTotalField.value = peaksTotal > 0 ? String(peaksTotal) : '';

        if (!Number.isFinite(unitsPerPallet) || unitsPerPallet <= 0) {
            quantityField.value = peaksTotal > 0 ? String(peaksTotal) : '';
            return;
        }

        const fullPallets = Number.isFinite(palletCount) && palletCount > 0 ? palletCount : 0;
        const total = (fullPallets * unitsPerPallet) + peaksTotal;
        quantityField.value = total > 0 ? String(total) : '';
    };

    const recalculateBreakdownFromTotal = (row) => {
        const quantityField = row.querySelector('[data-line-quantity]');
        const unitsField = row.querySelector('[data-line-units]');
        const palletCountField = row.querySelector('[data-line-pallet-count]');

        if (!quantityField || !unitsField || !palletCountField) {
            return;
        }

        const quantity = Number.parseInt(quantityField.value, 10);
        const unitsPerPallet = Number.parseInt(unitsField.value, 10);

        if (!Number.isFinite(quantity) || quantity <= 0 || !Number.isFinite(unitsPerPallet) || unitsPerPallet <= 0) {
            return;
        }

        palletCountField.value = String(Math.floor(quantity / unitsPerPallet));
        const remainder = quantity % unitsPerPallet;
        const fields = peakFields(row);

        fields.forEach((field, index) => {
            field.value = index === 0 && remainder > 0 ? String(remainder) : '';
        });
        recalculateTotalFromBreakdown(row);
    };

    const syncRowTotals = (row, reason) => {
        if (workflow) {
            updateReceiptQuantities(row, reason);
            return;
        }
        const hasManualBreakdown = (row.querySelector('[data-line-pallet-count]')?.value ?? '') !== ''
            || peakFields(row).some((field) => field.value !== '');

        if (hasManualBreakdown) {
            recalculateTotalFromBreakdown(row);
            return;
        }

        recalculateBreakdownFromTotal(row);
    };

    const clearAutofilledFields = (row) => {
        ['[data-line-sku]', '[data-line-description]', '[data-line-units]'].forEach((selector) => {
            const field = row.querySelector(selector);

            if (field?.dataset.autofilled === 'true') {
                field.value = '';
                markAutofilled(field, false);
            }
        });

        syncRowTotals(row);
    };

    const optionMatchesClient = (option, clientId) => {
        if (option.value === '') {
            return true;
        }

        if (!clientId) {
            return false;
        }

        const compatibleClients = (option.dataset.compatibleClients ?? '')
            .split(',')
            .map((value) => value.trim())
            .filter(Boolean);

        return compatibleClients.includes(String(clientId));
    };

    const filterLocationField = (field, clearInvalid = false) => {
        if (!(field instanceof HTMLSelectElement)) {
            return;
        }

        const clientId = clientSelect.value ?? '';
        if (workflow) {
            syncReceiptDestination(field.closest('[data-line-row]'), clientId);
            return;
        }

        Array.from(field.options).forEach((option) => {
            option.hidden = !optionMatchesClient(option, clientId);
        });

        const selectedOption = field.selectedOptions.item(0);

        if (clearInvalid && selectedOption && !optionMatchesClient(selectedOption, clientId)) {
            field.value = '';
        }
    };

    const updateNewItemWarning = (row) => {
        const warning = row.querySelector('[data-line-new-item-warning]');
        const itemIdField = row.querySelector('[data-line-item-id]');
        const skuField = row.querySelector('[data-line-sku]');
        const descriptionField = row.querySelector('[data-line-description]');
        const unitsField = row.querySelector('[data-line-units]');

        if (!warning || !itemIdField || !skuField || !descriptionField || !unitsField) {
            return;
        }

        const itemId = itemIdField.value.trim();
        const sku = skuField.value.trim();
        const description = descriptionField.value.trim();
        const unitsPerPallet = Number.parseInt(unitsField.value, 10);

        if (itemId !== '' || sku === '') {
            warning.hidden = true;
            warning.textContent = '';
            warning.classList.remove('is-pending');
            return;
        }

        if (workflow) {
            warning.hidden = false;
            warning.textContent = description === ''
                ? `La referencia ${sku} está pendiente de identificar. Busca el artículo o describe la mercancía.`
                : `La referencia ${sku} es nueva. Podrás crear el artículo desde esta línea o al confirmar la entrada.`;
            warning.classList.add('is-pending');
            return;
        }

        if (description === '' || !Number.isFinite(unitsPerPallet) || unitsPerPallet <= 0) {
            warning.hidden = false;
            warning.textContent = `El SKU ${sku} no existe todavia. Completa descripcion y uds/palet para crearlo al guardar la entrada.`;
            warning.classList.add('is-pending');
            return;
        }

        warning.hidden = false;
        warning.textContent = `El articulo con SKU ${sku} no existe. Al guardar la entrada se creara automaticamente con la descripcion "${description}" y ${unitsPerPallet} uds/palet.`;
        warning.classList.remove('is-pending');
    };

    const renumberRows = () => {
        rows().forEach((row, index) => {
            const lineNumber = row.querySelector('[data-line-number]');

            if (lineNumber) {
                lineNumber.textContent = `Linea ${index + 1}`;
            }
        });
    };

    const updateAiSubmitState = () => {
        if (!aiSubmitButton) {
            return;
        }

        const hasDocument = documentInput?.files?.length > 0;

        aiSubmitButton.disabled = !hasDocument;

        if (aiSubmitHelp) {
            aiSubmitHelp.hidden = hasDocument;
        }
    };

    const receiptItemPickers = new WeakMap();

    const bindRow = (row) => {
        if (!row || row.dataset.rowBound === 'true') {
            return;
        }

        const itemIdField = row.querySelector('[data-line-item-id]');
        const skuField = row.querySelector('[data-line-sku]');
        const descriptionField = row.querySelector('[data-line-description]');
        const unitsField = row.querySelector('[data-line-units]');
        const locationField = row.querySelector('[data-line-location]');
        const quantityField = row.querySelector('[data-line-quantity]');
        const pickerRoot = row.querySelector('[data-receipt-item-picker]');
        const createWrapper = row.querySelector('[data-line-create-item]');
        const createTrigger = row.querySelector('[data-line-create-item-trigger]');
        const createFeedback = row.querySelector('[data-line-create-item-feedback]');
        const createEndpoint = pickerRoot?.dataset.createItemEndpoint;
        let lastSearchQuery = '';

        const setCreateFeedback = (message, type = 'default') => {
            if (!createFeedback) {
                return;
            }

            createFeedback.textContent = message;
            createFeedback.classList.toggle('helper-text--error', type === 'error');
            createFeedback.classList.toggle('helper-text--success', type === 'success');
        };

        const hideCreateItem = () => {
            if (createWrapper) {
                createWrapper.hidden = true;
            }

            setCreateFeedback('');
        };

        const showCreateItem = (query) => {
            if (!createWrapper || (itemIdField?.value ?? '') !== '') {
                return;
            }

            lastSearchQuery = query;
            createWrapper.hidden = false;
            setCreateFeedback('');
        };

        const autocomplete = createAutocomplete(pickerRoot, {
            preventImplicitSubmit: true,
            scrollSelection: true,
            canSearch: () => Boolean(clientSelect.value),
            renderOption: (item) => escapeHtml(item.sku ?? ''),
            buildParams: () => ({
                client_id: clientSelect.value ?? '',
                active_only: '1',
                limit: '10',
            }),
            hasSelection: () => (itemIdField?.value ?? '') !== '',
            onSelect: (item) => {
                if (String(item.id) !== itemIdField?.value) {
                    resetShelfLife(row, item.shelf_life_policy);
                }

                if (itemIdField) {
                    itemIdField.value = String(item.id);
                }

                if (skuField) {
                    skuField.value = item.sku ?? '';
                    markAutofilled(skuField, true);
                }

                if (descriptionField) {
                    descriptionField.value = item.description ?? '';
                    markAutofilled(descriptionField, true);
                }

                if (unitsField) {
                    unitsField.value = item.merchandise_management_mode !== 'units' && item.units_per_pallet
                        ? String(item.units_per_pallet)
                        : '';
                    markAutofilled(unitsField, true);
                }

                if (locationField && !locationField.value && item.default_location_id) {
                    const defaultLocationOption = Array.from(locationField.options)
                        .find((option) => option.value === String(item.default_location_id));

                    if (defaultLocationOption && optionMatchesClient(defaultLocationOption, clientSelect.value ?? '')) {
                        locationField.value = String(item.default_location_id);
                        filterLocationField(locationField, true);
                    }
                }

                syncRowTotals(row, 'catalog');
                updateNewItemWarning(row);
                hideCreateItem();
                if (workflow) form.dispatchEvent(new Event('receipt-lines-updated'));
            },
            onInputChange: () => {
                resetShelfLife(row);
                if (itemIdField) {
                    itemIdField.value = '';
                }

                clearAutofilledFields(row);
                updateNewItemWarning(row);
                hideCreateItem();
            },
            onClear: () => {
                resetShelfLife(row);
                if (itemIdField) {
                    itemIdField.value = '';
                }

                clearAutofilledFields(row);
                updateNewItemWarning(row);
                hideCreateItem();
            },
            onNoResults: (query) => showCreateItem(query),
        });
        receiptItemPickers.set(row, autocomplete);

        createTrigger?.addEventListener('click', async () => {
            if (!window.confirm('No existe un artículo con esta referencia. ¿Quieres crearlo para este cliente?')) {
                return;
            }

            if (skuField && skuField.value.trim() === '') {
                skuField.value = lastSearchQuery;
            }

            const clientId = clientSelect.value ?? '';
            const sku = skuField?.value.trim() ?? '';
            const description = descriptionField?.value.trim() ?? '';
            const unitsPerPallet = Number.parseInt(unitsField?.value ?? '', 10);

            if (!clientId) {
                setCreateFeedback('Selecciona primero el cliente de la entrada.', 'error');
                return;
            }

            if (sku === '' || description === '' || !Number.isFinite(unitsPerPallet) || unitsPerPallet <= 0) {
                setCreateFeedback('Completa SKU, descripcion y uds/pallet para crear el articulo.', 'error');
                descriptionField?.focus();
                return;
            }

            if (!createEndpoint) {
                return;
            }

            createTrigger.disabled = true;
            setCreateFeedback('Creando articulo...');

            try {
                const response = await fetch(createEndpoint, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify({
                        client_id: clientId,
                        sku,
                        description,
                        units_per_pallet: unitsPerPallet,
                    }),
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok || !payload.item) {
                    setCreateFeedback(payload.message ?? 'No se pudo crear el articulo.', 'error');
                    return;
                }

                const item = payload.item;

                // Reuses the same selection path as picking a search result, so the
                // newly created (or reused) article ends up populated and marked as
                // selected in the line exactly like any other autocomplete match.
                autocomplete?.setItem({
                    ...item,
                    label: item.label ?? `${item.sku} - ${item.description}`,
                });
            } catch (error) {
                setCreateFeedback('Error al crear el articulo. Intentalo de nuevo.', 'error');
            } finally {
                createTrigger.disabled = false;
            }
        });

        if (!workflow) {
            quantityField?.addEventListener('input', () => {
                recalculateBreakdownFromTotal(row);
                updateNewItemWarning(row);
            });

            row.querySelector('[data-line-pallet-count]')?.addEventListener('input', () => recalculateTotalFromBreakdown(row));
            peakFields(row).forEach((field) => {
                field.addEventListener('input', () => recalculateTotalFromBreakdown(row));
            });
        }

        unitsField?.addEventListener('input', () => {
            markAutofilled(unitsField, false);
            if (!workflow) syncRowTotals(row);
            updateNewItemWarning(row);
        });

        [skuField, descriptionField].forEach((field) => {
            field?.addEventListener('input', () => {
                markAutofilled(field, false);
                updateNewItemWarning(row);
            });
        });

        row.dataset.rowBound = 'true';
        filterLocationField(locationField, true);
        syncRowTotals(row);
        updateNewItemWarning(row);
        if (workflow) bindWorkflowLine(row);
    };

    const resetRow = (row) => {
        row.querySelectorAll('input, select, textarea').forEach((field) => {
            if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
                field.value = '';
                markAutofilled(field, false);
            }

            if (field instanceof HTMLSelectElement) {
                field.selectedIndex = 0;
            }
        });

        syncRowTotals(row);
    };

    let nextLineIndex = rows().reduce((highest, row) => {
        const index = Number.parseInt(row.dataset.lineIndex ?? '', 10);

        return Number.isFinite(index) ? Math.max(highest, index + 1) : highest;
    }, rowCount());

    const addRow = (focus = true) => {
        const markup = template.innerHTML.replaceAll('__INDEX__', String(nextLineIndex));
        nextLineIndex += 1;
        if (workflow) container.insertAdjacentHTML('beforeend', markup);
        else container.insertAdjacentHTML('afterbegin', markup);
        const row = workflow ? container.lastElementChild : container.querySelector('[data-line-row]');
        bindRow(row);
        renumberRows();
        if (focus) {
            if (workflow) {
                container.querySelectorAll('[data-receipt-line-details][open]').forEach(details => {
                    if (!row.contains(details)) details.open = false;
                });
            }
            row?.querySelector('[data-autocomplete-input]')?.focus({ preventScroll: true });
            row?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        return row;
    };

    addButtons.forEach((button) => {
        button.addEventListener('click', () => addRow());
    });

    container.addEventListener('click', (event) => {
        const addPeakTrigger = event.target.closest('[data-add-peak]');

        if (addPeakTrigger) {
            const row = addPeakTrigger.closest('[data-line-row]');
            const list = row?.querySelector('[data-line-peak-list]');
            const currentPeaks = row ? peakFields(row) : [];

            if (!row || !list) {
                return;
            }

            const usedPeakNumbers = new Set(currentPeaks.map((field) => Number.parseInt(
                field.closest('[data-line-peak-entry]')?.dataset.peakNumber ?? '',
                10,
            )));
            let peakNumber = 1;
            while (usedPeakNumbers.has(peakNumber)) peakNumber++;
            const field = addReceiptPeak(row, peakNumber);
            if (!workflow) field.addEventListener('input', () => recalculateTotalFromBreakdown(row));
            field.focus();

            return;
        }

        const removePeakTrigger = event.target.closest('[data-remove-peak]');

        if (removePeakTrigger) {
            const row = removePeakTrigger.closest('[data-line-row]');
            const entry = removePeakTrigger.closest('[data-line-peak-entry]');

            if (!row || !entry) {
                return;
            }

            if (peakFields(row).length === 1) {
                const field = entry.querySelector('[data-line-peak]');
                field.value = '';
            } else {
                entry.remove();
            }

            row.querySelector('[data-add-peak]')?.removeAttribute('disabled');
            if (workflow) updateReceiptQuantities(row, 'breakdown');
            else recalculateTotalFromBreakdown(row);
            return;
        }

        const trigger = event.target.closest('[data-remove-line]');

        if (!trigger) {
            return;
        }

        const row = trigger.closest('[data-line-row]');

        if (!row) {
            return;
        }

        if (!workflow && rowCount() === 1) {
            resetRow(row);
            updateNewItemWarning(row);
            return;
        }

        row.remove();
        renumberRows();
    });

    container.querySelectorAll('[data-line-row]').forEach(bindRow);
    renumberRows();

    clientSelect.addEventListener('change', () => {
        container.querySelectorAll('[data-line-row]').forEach((row) => {
            const itemIdField = row.querySelector('[data-line-item-id]');
            const picker = receiptItemPickers.get(row);
            picker?.invalidate();

            if (itemIdField?.value) {
                picker?.clear();
                itemIdField.value = '';
            }

            const locationField = row.querySelector('[data-line-location]');
            if (locationField) {
                locationField.value = '';
                filterLocationField(locationField, true);
            }

            updateNewItemWarning(row);
        });
    });

    documentInput?.addEventListener('change', updateAiSubmitState);

    container.dataset.linesBound = 'true';
    updateAiSubmitState();
    if (workflow) setupReceiptWorkflow(form, addRow);
};

const setupItemCatalog = () => {
    document.querySelectorAll('[data-item-catalog-list]').forEach((list) => {
        if (list.dataset.catalogBound === 'true') {
            return;
        }

        const rows = list.querySelector('[data-item-catalog-rows]');
        const template = list.querySelector('[data-item-catalog-template]');
        const addButton = list.querySelector('[data-item-catalog-add]');
        const updateLimit = () => {
            addButton.disabled = rows.childElementCount >= Number(list.dataset.limit);
        };
        let nextIndex = 0;
        const assignIndex = (row) => {
            row.querySelectorAll('[name]').forEach((field) => {
                field.name = field.name.replace(/\[(?:__row__|\d+)\](?=\[[^\]]+\]$)/, '[' + nextIndex + ']');
            });
            nextIndex++;
        };

        Array.from(rows.children).forEach(assignIndex);
        addButton.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            assignIndex(row);
            rows.append(row);
            updateLimit();
            row.querySelector('input, select')?.focus();
        });
        rows.addEventListener('click', (event) => {
            const button = event.target.closest('[data-item-catalog-remove]');
            if (button) {
                button.closest('[data-item-catalog-row]').remove();
                updateLimit();
                addButton.focus();
            }
        });
        updateLimit();
        list.dataset.catalogBound = 'true';
    });
};

const setupItemFormLocations = () => {
    const form = document.querySelector('[data-item-form]');

    if (!form || form.dataset.itemLocationsBound === 'true') {
        return;
    }

    const clientSelect = form.querySelector('[data-item-client]');
    const locationSelect = form.querySelector('[data-item-location]');

    if (!(clientSelect instanceof HTMLSelectElement) || !(locationSelect instanceof HTMLSelectElement)) {
        return;
    }

    const optionMatchesClient = (option, clientId) => {
        if (option.value === '') {
            return true;
        }

        if (!clientId) {
            return false;
        }

        const compatibleClients = (option.dataset.compatibleClients ?? '')
            .split(',')
            .map((value) => value.trim())
            .filter(Boolean);

        return compatibleClients.includes(String(clientId));
    };

    const filterLocations = (clearInvalid = false) => {
        const clientId = clientSelect.value ?? '';

        Array.from(locationSelect.options).forEach((option) => {
            option.hidden = !optionMatchesClient(option, clientId);
        });

        const selectedOption = locationSelect.selectedOptions.item(0);

        if (clearInvalid && selectedOption && !optionMatchesClient(selectedOption, clientId)) {
            locationSelect.value = '';
        }
    };

    clientSelect.addEventListener('change', () => filterLocations(true));

    filterLocations(true);
    form.dataset.itemLocationsBound = 'true';
};

const setupSupplierPicker = () => {
    const pickerRoot = document.querySelector('[data-receipt-supplier-picker]');
    const clientField = document.querySelector('[data-receipt-client]');

    if (!pickerRoot || !clientField || pickerRoot.dataset.supplierPickerBound === 'true') {
        return;
    }

    const wrapper = pickerRoot.closest('label');
    const supplierIdField = pickerRoot.querySelector('[data-supplier-id]');
    const createWrapper = wrapper?.querySelector('[data-supplier-create-item]');
    const createTrigger = createWrapper?.querySelector('[data-supplier-create-trigger]');
    const createFeedback = createWrapper?.querySelector('[data-supplier-create-feedback]');
    const createEndpoint = pickerRoot.dataset.createSupplierEndpoint;

    if (!supplierIdField || !createEndpoint) {
        return;
    }

    let lastSearchQuery = '';

    const setCreateFeedback = (message, type = 'default') => {
        if (!createFeedback) {
            return;
        }

        createFeedback.textContent = message;
        createFeedback.classList.toggle('helper-text--error', type === 'error');
        createFeedback.classList.toggle('helper-text--success', type === 'success');
    };

    const hideCreateSupplier = () => {
        if (createWrapper) {
            createWrapper.hidden = true;
        }

        setCreateFeedback('');
    };

    const showCreateSupplier = (query) => {
        if (!createWrapper || (supplierIdField.value ?? '') !== '') {
            return;
        }

        lastSearchQuery = query;
        createWrapper.hidden = false;
        setCreateFeedback('');
    };

    const autocomplete = createAutocomplete(pickerRoot, {
        buildParams: () => ({
            client_id: clientField.value ?? '',
            limit: '10',
        }),
        hasSelection: () => (supplierIdField.value ?? '') !== '',
        onSelect: (supplier) => {
            supplierIdField.value = String(supplier.id);
            hideCreateSupplier();
        },
        onInputChange: () => {
            supplierIdField.value = '';
            hideCreateSupplier();
        },
        onClear: () => {
            supplierIdField.value = '';
            hideCreateSupplier();
        },
        onNoResults: (query) => showCreateSupplier(query),
    });

    createTrigger?.addEventListener('click', async () => {
        if (!window.confirm('No existe un proveedor con este nombre. ¿Quieres crearlo?')) {
            return;
        }

        const clientId = clientField.value ?? '';
        const name = lastSearchQuery.trim();

        if (!clientId) {
            setCreateFeedback('Selecciona primero el cliente de la entrada.', 'error');
            return;
        }

        if (name === '') {
            setCreateFeedback('Escribe el nombre del proveedor antes de crearlo.', 'error');
            return;
        }

        createTrigger.disabled = true;
        setCreateFeedback('Creando proveedor...');

        try {
            const response = await fetch(createEndpoint, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    client_id: clientId,
                    name,
                }),
            });

            const payload = await response.json().catch(() => ({}));

            if (!response.ok || !payload.supplier) {
                setCreateFeedback(payload.message ?? 'No se pudo crear el proveedor.', 'error');
                return;
            }

            // Reuses the same selection path as picking a search result.
            autocomplete?.setItem({
                ...payload.supplier,
                label: payload.supplier.label ?? payload.supplier.name,
            });
        } catch (error) {
            setCreateFeedback('Error al crear el proveedor. Intentalo de nuevo.', 'error');
        } finally {
            createTrigger.disabled = false;
        }
    });

    if (clientField.tagName === 'SELECT') {
        clientField.addEventListener('change', () => {
            supplierIdField.value = '';
            autocomplete?.clear();
            hideCreateSupplier();
        });
    }

    pickerRoot.dataset.supplierPickerBound = 'true';
};

const bindDispatchExtraAutocomplete = (row, clientId, endpoint) => {
    const itemIdField = row.querySelector('[data-dispatch-extra-item-id]');
    const lineTypeField = row.querySelector('[data-dispatch-extra-line-type]');
    const stockPalletField = row.querySelector('[data-dispatch-extra-stock-pallet-id]');
    const peakIndexField = row.querySelector('[data-dispatch-extra-peak-index]');
    const quantityInput = row.querySelector('input[name*="[loaded_quantity]"]');
    const quantityLabelNode = row.querySelector('[data-dispatch-extra-quantity-label]');
    const typeLabelNode = row.querySelector('[data-dispatch-extra-type-label]');
    const preview = row.querySelector('[data-dispatch-extra-preview]');

    const resetSelection = () => {
        if (itemIdField) {
            itemIdField.value = '';
        }

        if (lineTypeField) {
            lineTypeField.value = 'pallet';
        }

        if (stockPalletField) {
            stockPalletField.value = '';
        }

        if (peakIndexField) {
            peakIndexField.value = '';
        }

        if (quantityLabelNode) {
            quantityLabelNode.textContent = quantityFieldLabel('pallet', true);
        }

        if (typeLabelNode) {
            typeLabelNode.textContent = lineTypeLabel('pallet');
            typeLabelNode.classList.remove('wms-line-type-pill--peak');
            typeLabelNode.classList.add('wms-line-type-pill--pallet');
        }

        if (quantityInput) {
            quantityInput.max = '';
        }

        if (preview) {
            preview.innerHTML = `
                <strong>Selecciona una referencia</strong>
                <p>Verás si estás añadiendo un pallet completo o un pico concreto.</p>
            `;
        }
    };

    const applySelection = (item) => {
        if (!item) {
            resetSelection();
            return;
        }

        const serialGroup = row.querySelector('[data-dispatch-extra-serials]');
        if (serialGroup) {
            serialGroup.hidden = !item.serial_tracked;
            serialGroup.querySelector('textarea').disabled = serialGroup.hidden;
        }

        if (itemIdField) {
            itemIdField.value = String(item.item_id);
        }

        if (lineTypeField) {
            lineTypeField.value = item.line_type ?? 'pallet';
        }

        if (stockPalletField) {
            stockPalletField.value = item.stock_pallet_id ? String(item.stock_pallet_id) : '';
        }

        if (peakIndexField) {
            peakIndexField.value = item.stock_peak_index ? String(item.stock_peak_index) : '';
        }

        if (quantityLabelNode) {
            quantityLabelNode.textContent = quantityFieldLabel(item.line_type ?? 'pallet', true);
        }

        if (typeLabelNode) {
            typeLabelNode.textContent = lineTypeLabel(item.line_type ?? 'pallet');
            typeLabelNode.classList.toggle('wms-line-type-pill--peak', item.line_type === 'peak');
            typeLabelNode.classList.toggle('wms-line-type-pill--pallet', item.line_type !== 'peak');
        }

        if (quantityInput) {
            quantityInput.max = item.quantity_max ? String(item.quantity_max) : '';
            if (item.line_type === 'peak') {
                quantityInput.value = '1';
            }
        }

        if (preview) {
            preview.innerHTML = renderVariantPreview(item, item.line_type === 'peak' ? 1 : null);
        }
    };

    createAutocomplete(row.querySelector('[data-dispatch-extra-picker]'), {
        buildParams: () => ({
            client_id: clientId,
            active_only: '1',
            limit: '10',
        }),
        renderOption: (item) => renderVariantAutocompleteOption(item),
        hasSelection: () => (itemIdField?.value ?? '') !== '',
        onSelect: (item) => {
            applySelection(item);
        },
        onInputChange: () => {
            resetSelection();
        },
        onClear: () => {
            resetSelection();
        },
    });

    if (itemIdField?.value) {
        if (quantityLabelNode) {
            quantityLabelNode.textContent = quantityFieldLabel(lineTypeField?.value ?? 'pallet', true);
        }

        if (typeLabelNode) {
            typeLabelNode.textContent = lineTypeLabel(lineTypeField?.value ?? 'pallet');
            typeLabelNode.classList.toggle('wms-line-type-pill--peak', (lineTypeField?.value ?? 'pallet') === 'peak');
            typeLabelNode.classList.toggle('wms-line-type-pill--pallet', (lineTypeField?.value ?? 'pallet') !== 'peak');
        }

        if (quantityInput) {
            quantityInput.max = (lineTypeField?.value ?? 'pallet') === 'peak' ? '1' : '';
        }

        if (preview) {
            preview.innerHTML = `
                <strong>Referencia ya seleccionada</strong>
                <p>Si necesitas cambiarla, vuelve a buscar y elige otra variante.</p>
            `;
        }
    } else {
        resetSelection();
    }
};

const setupDispatchLoadingEditor = () => {
    const form = document.querySelector('[data-dispatch-loading-editor]');

    if (!form || form.dataset.loadingEditorBound === 'true') {
        return;
    }

    const rowsContainer = form.querySelector('[data-dispatch-loading-rows]');
    const addButton = form.querySelector('[data-dispatch-loading-add]');
    const template = form.querySelector('[data-dispatch-loading-row-template]');
    const endpoint = form.dataset.searchEndpoint ?? '';
    const clientId = form.dataset.clientId ?? '';

    if (!rowsContainer || !addButton || !template || !endpoint) {
        return;
    }

    let counter = rowsContainer.querySelectorAll('[data-dispatch-loading-row]').length;

    rowsContainer.querySelectorAll('[data-dispatch-loading-row]').forEach((row) => {
        if (row.querySelector('[data-dispatch-extra-picker]')) {
            bindDispatchExtraAutocomplete(row, clientId, endpoint);
        }
    });

    addButton.addEventListener('click', () => {
        const key = `new_${counter}`;
        rowsContainer.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__KEY__', key));
        const newRow = rowsContainer.querySelectorAll('[data-dispatch-loading-row]')[rowsContainer.querySelectorAll('[data-dispatch-loading-row]').length - 1];
        bindDispatchExtraAutocomplete(newRow, clientId, endpoint);
        counter += 1;
    });

    rowsContainer.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-dispatch-loading-remove]');

        if (!trigger) {
            return;
        }

        const row = trigger.closest('[data-dispatch-loading-row]');

        if (!row) {
            return;
        }

        const lineIdField = row.querySelector('input[name$="[line_id]"]');
        const removeFlag = row.querySelector('[data-dispatch-remove-flag]');

        if (lineIdField && removeFlag) {
            removeFlag.value = '1';
            row.hidden = true;
            row.setAttribute('aria-hidden', 'true');
            row.dataset.pendingRemoval = 'true';
        } else {
            row.remove();
        }
    });

    form.dataset.loadingEditorBound = 'true';
};

const setupWarehouseRequestAllocations = () => {
    const form = document.querySelector('[data-warehouse-request-allocations]');

    if (!form || form.dataset.allocationsBound === 'true') {
        return;
    }

    const parsePositiveInteger = (value) => {
        const parsed = Number.parseInt(value, 10);

        return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
    };

    const completionDecision = form.querySelector('[data-completion-decision]');
    const completionMode = form.querySelector('[data-completion-mode]');
    const completionHelp = form.querySelector('[data-completion-help]');
    const remainderReason = form.querySelector('[data-remainder-reason]');
    const remainderReasonInput = remainderReason?.querySelector('textarea');

    const updateCompletionDecision = () => {
        if (!completionDecision || !completionMode) {
            return;
        }

        const pendingUnits = Array.from(form.querySelectorAll('[data-prep-line]'))
            .reduce((total, line) => total + parsePositiveInteger(line.dataset.livePendingUnits ?? '0'), 0);
        const hasPending = pendingUnits > 0;
        const closesRemainder = completionMode.value === 'close_remainder';

        completionDecision.dataset.pendingUnits = String(pendingUnits);
        completionDecision.classList.toggle('has-pending', hasPending);

        if (completionHelp) {
            completionHelp.textContent = hasPending
                ? `Quedan ${formatNumber.format(pendingUnits)} uds. Elige si se prepararán en otro viaje o si se cancela el resto.`
                : 'La carga cubre todo el pedido. No es necesario elegir una opción para el resto.';
        }

        if (remainderReason) {
            remainderReason.hidden = !closesRemainder;
        }

        if (remainderReasonInput) {
            remainderReasonInput.required = false;
        }
    };

    const updateVisiblePeakGroup = (assignment) => {
        const stockSelect = assignment.querySelector('[data-stock-select]');
        const selectedStockId = stockSelect?.value ?? '';
        const serialGroup = assignment.querySelector('[data-allocation-serials]');
        if (serialGroup) {
            const input = serialGroup.querySelector('textarea');
            const tracked = stockSelect?.selectedOptions[0]?.dataset.serialTracked === '1';
            serialGroup.hidden = !tracked && !input.value;
            input.disabled = !tracked || input.readOnly;
        }

        assignment.querySelectorAll('[data-peak-group]').forEach((group) => {
            const shouldShow = selectedStockId !== '' && group.dataset.stockId === selectedStockId;
            group.hidden = !shouldShow;

            if (!shouldShow) {
                group.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
                    checkbox.checked = false;
                });
            }
        });
    };

    const selectedPeakUnitsForAssignment = (assignment) => Array.from(
        assignment.querySelectorAll('[data-peak-group]:not([hidden]) input[type="checkbox"]:checked'),
    ).reduce((total, checkbox) => total + parsePositiveInteger(checkbox.dataset.peakUnits ?? '0'), 0);

    const updateBreakdownFromFinalUnits = (assignment) => {
        const totalUnitsField = assignment.querySelector('[data-loaded-final-units]');
        const stockSelect = assignment.querySelector('[data-stock-select]');
        const selectedOption = stockSelect?.selectedOptions?.[0];
        const unitsPerPallet = parsePositiveInteger(selectedOption?.dataset.unitsPerPallet ?? '0');
        const loadedPalletsField = assignment.querySelector('[data-loaded-pallets]');
        const manualPartialUnitsField = assignment.querySelector('[data-loaded-partial-units]');
        const requestedUnits = Number.parseInt(totalUnitsField?.value ?? '', 10);

        if (!totalUnitsField || !loadedPalletsField || !manualPartialUnitsField
            || !Number.isFinite(requestedUnits) || requestedUnits < 0) {
            return;
        }

        if (assignment.closest('[data-prep-line]')?.dataset.lineType === 'unit') {
            loadedPalletsField.value = '0';
            manualPartialUnitsField.value = String(Math.max(0, requestedUnits - selectedPeakUnitsForAssignment(assignment)));
            return;
        }

        if (unitsPerPallet <= 0) return;

        let selectedPeakUnits = selectedPeakUnitsForAssignment(assignment);

        if (selectedPeakUnits > requestedUnits) {
            assignment.querySelectorAll('[data-peak-group]:not([hidden]) input[type="checkbox"]:checked').forEach((checkbox) => {
                checkbox.checked = false;
            });
            selectedPeakUnits = 0;
        }

        const unitsToSplit = requestedUnits - selectedPeakUnits;
        loadedPalletsField.value = String(Math.floor(unitsToSplit / unitsPerPallet));
        manualPartialUnitsField.value = String(unitsToSplit % unitsPerPallet);
    };

    const updateAssignment = (assignment, line) => {
        updateVisiblePeakGroup(assignment);

        const stockSelect = assignment.querySelector('[data-stock-select]');
        const selectedOption = stockSelect?.selectedOptions?.[0];
        const unitsPerPallet = parsePositiveInteger(selectedOption?.dataset.unitsPerPallet ?? '0');
        const loadedPallets = parsePositiveInteger(assignment.querySelector('[data-loaded-pallets]')?.value ?? '0');
        const manualPartialUnits = parsePositiveInteger(assignment.querySelector('[data-loaded-partial-units]')?.value ?? '0');
        const selectedPeakCheckboxes = Array.from(assignment.querySelectorAll('[data-peak-group]:not([hidden]) input[type="checkbox"]:checked'));
        const selectedPeakUnits = selectedPeakUnitsForAssignment(assignment);
        const partialUnits = manualPartialUnits + selectedPeakUnits;
        const totalUnits = (loadedPallets * unitsPerPallet) + partialUnits;
        const totalNode = assignment.querySelector('[data-assignment-total]');

        if (totalNode) {
            totalNode.textContent = formatNumber.format(totalUnits);
        }

        const totalUnitsField = assignment.querySelector('[data-loaded-final-units]');

        if (totalUnitsField) {
            totalUnitsField.value = String(totalUnits);
        }

        const locationLabel = stockSelect?.value
            ? (selectedOption?.dataset.pickingLocation || 'Sin ubicación registrada')
            : 'Pendiente de asignar ubicación';
        const quantityParts = [];

        if (loadedPallets > 0) {
            quantityParts.push(`${formatNumber.format(loadedPallets)} ${loadedPallets === 1 ? 'pallet' : 'pallets'} × ${formatNumber.format(unitsPerPallet)} uds = ${formatNumber.format(loadedPallets * unitsPerPallet)} uds`);
        }

        if (partialUnits > 0) {
            quantityParts.push(`pico ${formatNumber.format(partialUnits)} uds`);
        }

        const quantityLabel = quantityParts.length > 0 ? quantityParts.join(' + ') : 'Cantidad pendiente';
        const pickingLocationNode = assignment.querySelector('[data-picking-location-label]');
        const pickingQuantityNode = assignment.querySelector('[data-picking-location-quantity]');

        if (pickingLocationNode) {
            pickingLocationNode.textContent = locationLabel;
        }

        if (pickingQuantityNode) {
            pickingQuantityNode.textContent = quantityLabel;
        }

        assignment.dataset.pickingSummary = quantityParts.length > 0
            ? `${locationLabel} · ${quantityLabel}`
            : locationLabel;

        return {
            loadedPallets,
            selectedPeakCount: selectedPeakCheckboxes.length,
            partialUnits,
            totalUnits,
        };
    };

    const updateLine = (line) => {
        if (line.dataset.recordedUnits !== undefined) {
            const units = line.querySelector('[data-automatic-unit-load]')?.value ?? line.dataset.recordedUnits;
            const pending = parsePositiveInteger(line.dataset.requestedUnits)
                - parsePositiveInteger(line.dataset.servedUnits) - parsePositiveInteger(units);
            line.dataset.livePendingUnits = String(Math.max(0, pending));
            return;
        }

        let totalPallets = 0;
        let totalPeaks = 0;
        let totalPartialUnits = 0;
        let totalUnits = 0;

        line.querySelectorAll('[data-assignment]').forEach((assignment) => {
            const totals = updateAssignment(assignment, line);
            totalPallets += totals.loadedPallets;
            totalPeaks += totals.selectedPeakCount;
            totalPartialUnits += totals.partialUnits;
            totalUnits += totals.totalUnits;
        });

        const pickingSummaryNode = line.querySelector('[data-line-picking-locations]');
        let servedPickingSummaries = [];

        try {
            servedPickingSummaries = JSON.parse(line.dataset.servedPickingLocations ?? '[]');
        } catch {
            servedPickingSummaries = [];
        }

        if (pickingSummaryNode) {
            const summaries = Array.from(line.querySelectorAll('[data-assignment]'))
                .map((assignment) => assignment.dataset.pickingSummary)
                .filter(Boolean);
            const visibleSummaries = [...servedPickingSummaries, ...summaries];

            pickingSummaryNode.replaceChildren();

            (visibleSummaries.length > 0 ? visibleSummaries : ['Pendiente de asignar ubicación']).forEach((summary) => {
                const row = document.createElement('span');
                row.textContent = summary;
                pickingSummaryNode.append(row);
            });
        }

        const requestedUnits = parsePositiveInteger(line.dataset.requestedUnits);
        const requiredUnits = parsePositiveInteger(line.dataset.requiredUnits);
        const servedUnits = parsePositiveInteger(line.dataset.servedUnits);
        const requestedPallets = parsePositiveInteger(line.dataset.requestedPallets);
        const servedPallets = parsePositiveInteger(line.dataset.servedPallets);
        const requestedPeaks = parsePositiveInteger(line.dataset.requestedPeaks);
        const servedPeaks = parsePositiveInteger(line.dataset.servedPeaks);
        const coverageTargetUnits = Number.isFinite(requiredUnits) && requiredUnits > 0 ? requiredUnits : requestedUnits;
        const cumulativeUnits = servedUnits + totalUnits;
        const pendingUnits = Math.max(coverageTargetUnits - cumulativeUnits, 0);
        const differenceUnits = cumulativeUnits - coverageTargetUnits;
        const cumulativePallets = servedPallets + totalPallets;
        const pendingPallets = Math.max(requestedPallets - cumulativePallets, 0);
        const cumulativePeaks = servedPeaks + totalPeaks;
        const pendingPeaks = Math.max(requestedPeaks - cumulativePeaks, 0);
        const loadedPalletsField = line.querySelector('[data-line-loaded-pallets]');
        const loadedPartialUnitsField = line.querySelector('[data-line-loaded-partial-units]');
        const loadedUnitsNode = line.querySelector('[data-loaded-units]');
        const differenceUnitsNode = line.querySelector('[data-difference-units]');
        const differenceLabelNode = line.querySelector('[data-difference-label]');
        const requestedLoadSummaryNode = line.querySelector('[data-requested-load-summary]');
        const loadedLoadSummaryNode = line.querySelector('[data-loaded-load-summary]');
        const pendingLoadSummaryNode = line.querySelector('[data-pending-load-summary]');
        const pendingUnitsNode = line.querySelector('[data-pending-units]');
        const excessSummaryNode = line.querySelector('[data-excess-summary]');
        const stateNode = line.querySelector('[data-prep-state]');

        line.dataset.livePendingUnits = String(pendingUnits);

        if (loadedPalletsField) {
            loadedPalletsField.value = String(totalPallets);
        }

        if (loadedPartialUnitsField) {
            loadedPartialUnitsField.value = String(totalPartialUnits);
        }

        if (loadedUnitsNode) {
            loadedUnitsNode.textContent = formatNumber.format(cumulativeUnits);
        }

        const loadSummary = (pallets, peaks) => `${formatNumber.format(pallets)} ${pallets === 1 ? 'pallet' : 'pallets'} · ${formatNumber.format(peaks)} ${peaks === 1 ? 'pico' : 'picos'}`;

        if (requestedLoadSummaryNode) {
            requestedLoadSummaryNode.textContent = loadSummary(requestedPallets, requestedPeaks);
        }

        if (loadedLoadSummaryNode) {
            loadedLoadSummaryNode.textContent = loadSummary(cumulativePallets, cumulativePeaks);
        }

        if (pendingLoadSummaryNode) {
            pendingLoadSummaryNode.textContent = loadSummary(pendingPallets, pendingPeaks);
        }

        if (pendingUnitsNode) {
            pendingUnitsNode.textContent = formatNumber.format(pendingUnits);
        }

        if (differenceUnitsNode) {
            differenceUnitsNode.textContent = formatNumber.format(Math.abs(differenceUnits));
        }

        if (differenceLabelNode) {
            differenceLabelNode.textContent = differenceUnits > 0 ? 'Exceso operativo' : pendingUnits === 0 ? 'Cubierto' : 'Pendiente';
        }

        if (excessSummaryNode) {
            excessSummaryNode.hidden = differenceUnits <= 0;
        }

        if (stateNode) {
            stateNode.classList.remove(
                'warehouse-load-state--pending',
                'warehouse-load-state--partial',
                'warehouse-load-state--difference',
                'warehouse-load-state--superior',
                'warehouse-load-state--ok',
            );

            if (Number.isFinite(requiredUnits) && requiredUnits > 0) {
                if (cumulativeUnits < requiredUnits) {
                    stateNode.textContent = cumulativeUnits === 0 ? 'Pendiente' : 'Pendiente';
                    stateNode.classList.add(cumulativeUnits === 0 ? 'warehouse-load-state--pending' : 'warehouse-load-state--partial');
                } else if (cumulativeUnits === requiredUnits) {
                    stateNode.textContent = 'Cubierta';
                    stateNode.classList.add('warehouse-load-state--ok');
                } else {
                    stateNode.textContent = 'Exceso operativo';
                    stateNode.classList.add('warehouse-load-state--superior');
                }
            } else if (cumulativeUnits === 0) {
                stateNode.textContent = 'Sin preparar';
                stateNode.classList.add('warehouse-load-state--pending');
            } else if (cumulativeUnits === requestedUnits) {
                stateNode.textContent = 'Completo';
                stateNode.classList.add('warehouse-load-state--ok');
            } else if (cumulativeUnits > requestedUnits && requestedUnits > 0) {
                stateNode.textContent = 'Carga superior a lo solicitado';
                stateNode.classList.add('warehouse-load-state--superior');
            } else {
                stateNode.textContent = 'Parcial';
                stateNode.classList.add('warehouse-load-state--partial');
            }
        }
    };

    form.querySelectorAll('[data-prep-line]').forEach((line) => {
        line.addEventListener('input', (event) => {
            const assignment = event.target.closest('[data-assignment]');

            if (assignment && event.target.matches('[data-loaded-final-units]')) {
                updateBreakdownFromFinalUnits(assignment);
            }

            updateLine(line);
            updateCompletionDecision();
        });
        line.addEventListener('change', () => {
            updateLine(line);
            updateCompletionDecision();
        });

        line.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-remove-assignment]');
            const addButton = event.target.closest('[data-add-assignment]');

            if (removeButton) {
                const assignment = removeButton.closest('[data-assignment]');
                const assignmentList = line.querySelector('[data-assignment-list]');

                if (assignment && assignmentList && assignmentList.querySelectorAll('[data-assignment]').length > 1) {
                    assignment.remove();
                    updateLine(line);
                }

                return;
            }

            if (addButton) {
                const template = line.querySelector('[data-assignment-template]');
                const assignmentList = line.querySelector('[data-assignment-list]');

                if (!template || !assignmentList) {
                    return;
                }

                const index = `new_${Date.now()}_${assignmentList.querySelectorAll('[data-assignment]').length}`;
                addButton.insertAdjacentHTML('beforebegin', template.innerHTML.replaceAll('__INDEX__', index));
                updateLine(line);
            }
        });

        updateLine(line);
    });

    completionMode?.addEventListener('change', () => {
        completionMode.setCustomValidity('');
        remainderReasonInput?.setCustomValidity('');
        updateCompletionDecision();
    });
    remainderReasonInput?.addEventListener('input', () => remainderReasonInput.setCustomValidity(''));
    form.addEventListener('submit', (event) => {
        const isFinalConfirmation = event.submitter?.matches('[name="finalize_dispatch"][value="1"]') ?? false;
        const pendingUnits = parsePositiveInteger(completionDecision?.dataset.pendingUnits ?? '0');

        if (!isFinalConfirmation || pendingUnits === 0 || !completionMode) {
            return;
        }

        completionMode.setCustomValidity('');
        remainderReasonInput?.setCustomValidity('');

        if (completionMode.value === '') {
            event.preventDefault();
            completionMode.setCustomValidity('Elige si el resto se preparará en otro viaje o si debe cancelarse.');
            completionMode.reportValidity();

            return;
        }

        if (completionMode.value === 'close_remainder' && remainderReasonInput?.value.trim() === '') {
            event.preventDefault();
            remainderReasonInput.setCustomValidity('Indica el motivo para cancelar el resto del pedido.');
            remainderReasonInput.reportValidity();
        }
    });
    updateCompletionDecision();

    form.dataset.allocationsBound = 'true';
};

const setupDispatchStatusTransport = () => {
    const statusForm = document.querySelector('[data-dispatch-status-form]');
    const loadingForm = document.querySelector('[data-dispatch-loading-editor]');

    if (!statusForm || !loadingForm) {
        return;
    }

    statusForm.addEventListener('submit', () => {
        statusForm.querySelectorAll('[data-dispatch-transport-mirror]').forEach((input) => input.remove());

        if (!['sent', 'completed'].includes(statusForm.elements.status.value)) {
            return;
        }

        for (const [name, value] of new FormData(loadingForm)) {
            if (name !== 'vehicle_type' && name !== 'transport_mode' && !name.startsWith('transport[')) {
                continue;
            }

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            input.dataset.dispatchTransportMirror = 'true';
            statusForm.appendChild(input);
        }
    });
};

const boot = () => {
    setupAppDrawer();
    setupStockFilters();
    setupStockExportModal();
    setupStockDetailToggles();
    setupGoodsReceiptIncidentFields();
    setupGoodsReceiptLines();
    setupItemFormLocations();
    setupItemCatalog();
    setupSupplierPicker();
    setupMerchandiseRequestBuilder();
    setupGoodsDispatchBuilder();
    setupDispatchLoadingEditor();
    setupDispatchStatusTransport();
    setupWarehouseRequestAllocations();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
} else {
    boot();
}
