<div class="item-form-grid form-grid">
    <label class="auth-field">
        <span>{{ $label }}</span>
        <input class="auth-input" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required>
        <small class="helper-text">Al menos 12 caracteres.</small>
    </label>
    <label class="auth-field">
        <span>Confirmar contraseña</span>
        <input class="auth-input" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="72" required>
    </label>
</div>
<input type="hidden" name="must_change_password" value="0">
<label class="wms-check">
    <input type="checkbox" name="must_change_password" value="1" @checked(old('must_change_password', true))>
    Pedir cambio de contraseña en el próximo acceso
</label>
