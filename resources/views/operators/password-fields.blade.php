<div class="item-form-grid form-grid">
    <div class="auth-field">
        <label for="operator-password">{{ $label }}</label>
        <input class="auth-input" id="operator-password" type="password" name="password" autocomplete="new-password"
               aria-describedby="operator-password-help" minlength="12" maxlength="72" required>
        <small id="operator-password-help" class="helper-text">Al menos 12 caracteres.</small>
    </div>
    <label class="auth-field">
        <span>Confirmar contraseña</span>
        <input class="auth-input" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="72" required>
    </label>
</div>
<input type="hidden" name="must_change_password" value="0">
<label class="toggle-field">
    <input type="checkbox" name="must_change_password" value="1" @checked(old('must_change_password', true))>
    Pedir cambio de contraseña en el próximo acceso
</label>
