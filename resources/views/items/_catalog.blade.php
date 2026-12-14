@php
    $catalog = $item->catalog ?? [];
    $codeFields = [
        'kind' => 'Tipo',
        'value' => 'Referencia o código',
        'variant' => 'Variante de catálogo (opcional)',
        'packaging' => 'Nombre del embalaje (opcional)',
    ];
    $packageFields = [
        'name' => 'Nombre de embalaje',
        'units_per_box' => 'Unidades por caja',
        'boxes_per_pallet' => 'Cajas por palé',
        'units_per_pallet' => 'Unidades por palé',
    ];
@endphp

@foreach ([
    ['Referencias y códigos', 'codes', old('codes', $item->exists ? $item->codes->toArray() : []), $codeFields, 'Añadir código', 100],
    ['Embalajes y conversiones', 'catalog.packages', old('catalog.packages', $catalog['packages'] ?? []), $packageFields, 'Añadir embalaje', 30],
] as [$legend, $path, $rows, $fields, $addLabel, $limit])
    <fieldset class="item-catalog-section" data-item-catalog-list data-limit="{{ $limit }}">
        <legend>{{ $legend }}</legend>
        @if ($path === 'codes')
            <small class="helper-text">Para un código de artículo, deja vacíos la variante y el embalaje. Si corresponde a un embalaje, indica el nombre usado en esta ficha.</small>
        @else
            <small class="helper-text">Si indicas unidades por caja y cajas por palé, se calcula el total. Estas conversiones de catálogo son opcionales.</small>
        @endif
        @error($path)
            <small class="form-error">{{ $message }}</small>
        @enderror
        <div class="item-catalog-rows" data-item-catalog-rows>
            @foreach (is_array($rows) ? $rows : [] as $index => $row)
                @if (is_array($row))
                    @include('items._catalog_row')
                @endif
            @endforeach
        </div>
        <template data-item-catalog-template>
            @include('items._catalog_row', ['index' => '__row__', 'row' => []])
        </template>
        <div>
            <button type="button" class="button-secondary compact-button" data-item-catalog-add>{{ $addLabel }}</button>
        </div>
    </fieldset>
@endforeach

<fieldset class="item-catalog-section">
    <legend>Vida útil y números de serie</legend>
    <small class="helper-text">La declaración obligatoria admite fecha desconocida. Un mínimo de días exige una fecha conocida.</small>
    <div class="item-form-grid">
        @foreach (\App\Support\Stock\ShelfLife::DATES as $field => $label)
            <label class="auth-field">
                <span>{{ $label }}</span>
                <select class="auth-input" name="catalog[shelf_life][{{ $field }}]">
                    @foreach (\App\Support\Stock\ShelfLife::MODES as $mode => $caption)
                        <option value="{{ $mode }}" @selected(old('catalog.shelf_life.'.$field, $catalog['shelf_life'][$field] ?? 'off') === $mode)>{{ $caption }}</option>
                    @endforeach
                </select>
                @error('catalog.shelf_life.'.$field)<small class="form-error">{{ $message }}</small>@enderror
            </label>
            <label class="auth-field">
                <span>{{ $label }} · mínimo de días al recibir</span>
                <input type="number" min="0" max="36500" class="auth-input" name="catalog[shelf_life][{{ $field }}_min_days]"
                    value="{{ old('catalog.shelf_life.'.$field.'_min_days', $catalog['shelf_life'][$field.'_min_days'] ?? '') }}">
                @error('catalog.shelf_life.'.$field.'_min_days')<small class="form-error">{{ $message }}</small>@enderror
            </label>
        @endforeach
        <label class="auth-field">
            <span>Números de serie</span>
            <select class="auth-input" name="catalog[shelf_life][serial]">
                @foreach (['off' => 'Sin control', 'optional' => 'Opcional', 'required' => 'Un número por unidad'] as $mode => $caption)
                    <option value="{{ $mode }}" @selected(old('catalog.shelf_life.serial', $catalog['shelf_life']['serial'] ?? 'off') === $mode)>{{ $caption }}</option>
                @endforeach
            </select>
            @error('catalog.shelf_life.serial')<small class="form-error">{{ $message }}</small>@enderror
        </label>
    </div>
</fieldset>

<fieldset class="item-catalog-section">
    <legend>Pesos y dimensiones</legend>
    <small class="helper-text">Valores por unidad de artículo. Usa kg para el peso y mm para las dimensiones.</small>
    <div class="item-form-grid">
        @foreach ([
            'net_weight_kg' => 'Peso neto (kg)',
            'gross_weight_kg' => 'Peso bruto (kg)',
            'length_mm' => 'Largo (mm)',
            'width_mm' => 'Ancho (mm)',
            'height_mm' => 'Alto (mm)',
        ] as $field => $label)
            <label class="auth-field">
                <span>{{ $label }}</span>
                <input type="number" step="0.001" min="0.001" max="999999" name="catalog[{{ $field }}]"
                    class="auth-input" value="{{ old('catalog.'.$field, $catalog[$field] ?? '') }}">
                @error('catalog.'.$field)
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>
        @endforeach
    </div>
</fieldset>

<fieldset class="item-catalog-section">
    <legend>Familia y requisitos</legend>
    <div class="item-form-grid">
        <label class="auth-field item-form-field--full">
            <span>Familia de producto</span>
            <input type="text" name="catalog[family]" maxlength="120" class="auth-input"
                value="{{ old('catalog.family', $catalog['family'] ?? '') }}">
            @error('catalog.family')
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>
        <label class="auth-field item-form-field--full">
            <span>Requisitos operativos</span>
            <textarea name="catalog[requirements]" rows="3" maxlength="2000" class="auth-input">{{ old('catalog.requirements', $catalog['requirements'] ?? '') }}</textarea>
            @error('catalog.requirements')
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>
    </div>
</fieldset>
