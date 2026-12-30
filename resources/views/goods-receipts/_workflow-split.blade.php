<dialog class="receipt-split-dialog" data-receipt-split-dialog aria-labelledby="receipt-split-title">
    <form method="dialog" class="receipt-split-controls">
        <h3 id="receipt-split-title">Repartir en otra ubicación</h3>
        <p data-split-origin></p>
        <label class="auth-field" data-split-quantity-group>
            <span data-split-quantity-label>Palés completos que se trasladan</span>
            <input type="number" min="0" step="1" class="auth-input" data-split-quantity value="0">
        </label>
        <fieldset data-split-peaks hidden>
            <legend>Picos que se trasladan</legend>
            <div data-split-peaks-list></div>
        </fieldset>
        <label class="auth-field" data-split-serial-group hidden>
            <span>Series que se trasladan</span>
            <textarea rows="3" class="auth-input" data-split-serials placeholder="Una serie por línea"></textarea>
        </label>
        <p class="helper-text" data-split-summary></p>
        <p class="form-error" data-split-error role="alert" hidden></p>
        <footer class="receipt-step-actions">
            <button type="submit" class="button-secondary compact-button" value="cancel" formnovalidate>Cancelar</button>
            <button type="submit" class="button-primary compact-button" value="apply">Repartir</button>
        </footer>
    </form>
</dialog>
