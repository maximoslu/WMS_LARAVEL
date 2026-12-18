<fieldset class="item-catalog-section">
    <legend>Reglas de preparación</legend>
    <div class="item-form-grid">
        <label class="auth-field">
            <span>Regla comercial</span>
            <select name="logistics_preparation[rule]" class="auth-input" required>
                <option value="legacy" @selected(old('logistics_preparation.rule', $client->logistics_preparation['rule'] ?? 'legacy') === 'legacy')>Operativa actual</option>
                @foreach (\App\Services\Logistics\ClientLogisticsProfile::RULES as $value => $label)
                    <option value="{{ $value }}" @selected(old('logistics_preparation.rule', $client->logistics_preparation['rule'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('logistics_preparation.rule') <small class="form-error">{{ $message }}</small> @enderror
        </label>
        <label class="auth-field">
            <span>Diferencia máxima autorizable en unidades</span>
            <input name="logistics_preparation[max_difference_units]" type="number" min="0" max="2147483647" class="auth-input" value="{{ old('logistics_preparation.max_difference_units', $client->logistics_preparation['max_difference_units'] ?? null) }}">
            @error('logistics_preparation.max_difference_units') <small class="form-error">{{ $message }}</small> @enderror
        </label>
    </div>
    <label class="toggle-field">
        <input type="hidden" name="logistics_preparation[allow_fractioning]" value="0">
        <input type="checkbox" name="logistics_preparation[allow_fractioning]" value="1"
            @checked(old('logistics_preparation.allow_fractioning', $client->logistics_preparation['allow_fractioning'] ?? true))>
        <span>Permitir fraccionamiento</span>
    </label>
    @error('logistics_preparation.allow_fractioning') <small class="form-error">{{ $message }}</small> @enderror
    <small class="helper-text">La autorización de una diferencia se registra en la línea del pedido y requiere confirmar los palés físicos.</small>
</fieldset>

<fieldset class="item-catalog-section">
    <legend>Almacenamiento, trazabilidad y módulos</legend>
    <p class="helper-text">Las unidades por caja o palé, los lotes, las caducidades y las series se administran en el catálogo. Las naves, zonas y huecos conservan sus capacidades físicas en Ubicaciones.</p>
    <p class="helper-text">PDA, ubicación dirigida, picking, packing, calidad, devoluciones, facturación, portal e integraciones conservan sus permisos y controles operativos. Las oleadas, el cross-docking y los flujos personalizados quedan sujetos a su entrega correspondiente.</p>
</fieldset>
