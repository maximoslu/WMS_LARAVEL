<button type="button" class="button-secondary global-search-trigger" data-global-search-open
    aria-haspopup="dialog" aria-controls="global-search-dialog" aria-keyshortcuts="Control+K Meta+K">
    <span class="global-search-icon" aria-hidden="true"></span>
    <span>Buscar</span>
    <kbd aria-hidden="true" data-global-search-shortcut>Ctrl+K</kbd>
</button>

<dialog id="global-search-dialog" class="global-search-dialog" data-global-search
    data-endpoint="{{ route('global-search.index', absolute: false) }}"
    aria-labelledby="global-search-title">
    <div class="global-search-panel">
        <header class="global-search-header">
            <h2 id="global-search-title">Buscar en MAXIMO</h2>
            <button type="button" class="button-secondary global-search-close" data-search-close aria-label="Cerrar búsqueda">
                <span aria-hidden="true">×</span>
            </button>
        </header>
        <label for="global-search-query">Referencia o nombre</label>
        <input id="global-search-query" type="search" maxlength="100" autocomplete="off" spellcheck="false"
            placeholder="Ej. referencia, lote o pedido" aria-describedby="global-search-status" autofocus>
        <p id="global-search-status" role="status" aria-live="polite" aria-atomic="true"></p>
        <div class="global-search-results" data-search-results aria-label="Resultados"></div>
    </div>
</dialog>
