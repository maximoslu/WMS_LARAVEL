<div class="order-stock-selector" data-request-stock-selector hidden>
    <p class="order-stock-reference" data-request-stock-reference aria-live="polite"></p>
    <div class="order-stock-controls">
        <div class="auth-field">
            <label for="request-stock-lot">Lote</label>
            <input type="search" class="auth-input" aria-label="Filtrar lotes" placeholder="Filtrar lotes" data-request-stock-lot-filter hidden>
            <select id="request-stock-lot" class="auth-input" data-request-stock-lot></select>
        </div>
        <div class="auth-field">
            <label for="request-stock-batch">Partida</label>
            <input type="search" class="auth-input" aria-label="Filtrar partidas" placeholder="Filtrar partidas" data-request-stock-batch-filter hidden>
            <select id="request-stock-batch" class="auth-input" data-request-stock-batch></select>
        </div>
        <label class="auth-field">
            <span>Presentación</span>
            <select class="auth-input" data-request-stock-type></select>
        </label>
    </div>
    <p class="order-stock-batch-info" data-request-stock-batch-info aria-live="polite"></p>
</div>
