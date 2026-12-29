<fieldset class="experience-tile">
    <legend>{{ $row['label'] ?? 'Añadir logro' }}</legend>
    @if ($isNew)
        <label>Clave <input name="{{ $prefix }}[key]" maxlength="48" pattern="[a-z][a-z0-9_\-]*" value="{{ $value($keyPrefix.'.key', '') }}"></label>
    @else
        <input type="hidden" name="{{ $prefix }}[key]" value="{{ $row['key'] }}">
    @endif
    <label>Nombre <input name="{{ $prefix }}[label]" maxlength="60" value="{{ $value($keyPrefix.'.label', $row['label'] ?? '') }}"></label>
    <label>Descripción <textarea name="{{ $prefix }}[description]" maxlength="240" rows="2">{{ $value($keyPrefix.'.description', $row['description'] ?? '') }}</textarea></label>
    <label>Criterio visible <input name="{{ $prefix }}[criterion]" maxlength="240" value="{{ $value($keyPrefix.'.criterion', $row['criterion'] ?? '') }}"></label>
    <label>Icono
        <select name="{{ $prefix }}[icon]">
            @php($icon = $row['icon'] ?? 'academy')
            @foreach ([$icon => $icons[$icon] ?? $icon] + $icons as $key => $label)
                <option value="{{ $key }}" @selected($key === $value($keyPrefix.'.icon', $icon))>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>Acción que acredita el logro
        <select name="{{ $prefix }}[action]">
            <option value="">Umbral de puntos</option>
            @foreach ($labels as $key => $label)
                <option value="{{ $key }}" @selected($key === $value($keyPrefix.'.action', $row['action'] ?? null))>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>Fuente de formación (opcional) <input name="{{ $prefix }}[source]" maxlength="80" value="{{ $value($keyPrefix.'.source', $row['source'] ?? '') }}"></label>
    <label>Umbral <input name="{{ $prefix }}[threshold]" type="number" min="1" max="1000000" value="{{ $value($keyPrefix.'.threshold', $row['threshold'] ?? 1) }}"></label>
    <label>Puntos asociados <input name="{{ $prefix }}[points]" type="number" min="0" max="300" value="{{ $value($keyPrefix.'.points', $row['points'] ?? 0) }}"></label>
    <input type="hidden" name="{{ $prefix }}[active]" value="0">
    <label class="portal-choice"><input name="{{ $prefix }}[active]" type="checkbox" value="1" @checked($value($keyPrefix.'.active', $row['active'] ?? true))> Activo</label>
</fieldset>
