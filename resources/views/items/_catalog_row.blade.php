@php
    $prefix = $path === 'codes' ? 'codes' : 'catalog[packages]';
@endphp

<div class="item-catalog-row" data-item-catalog-row>
    <div class="item-form-grid">
        @foreach ($fields as $field => $label)
            @php($name = $prefix.'['.$index.']['.$field.']')
            <label class="auth-field">
                <span>{{ $label }}</span>
                @if ($field === 'kind')
                    <select class="auth-input" name="{{ $name }}" required>
                        @foreach (\App\Models\ItemCode::KINDS as $value => $kindLabel)
                            <option value="{{ $value }}" @selected(($row[$field] ?? null) === $value)>{{ $kindLabel }}</option>
                        @endforeach
                    </select>
                @elseif (in_array($field, ['units_per_box', 'boxes_per_pallet', 'units_per_pallet'], true))
                    <input type="number" class="auth-input" name="{{ $name }}" value="{{ $row[$field] ?? '' }}"
                        min="1" max="2147483647" step="1">
                @else
                    <input type="text" class="auth-input" name="{{ $name }}" value="{{ $row[$field] ?? '' }}"
                        maxlength="{{ $field === 'value' ? 100 : 80 }}" @required(in_array($field, ['name', 'value'], true))>
                @endif
                @error($path.'.'.$index.'.'.$field)
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>
        @endforeach
    </div>
    <button type="button" class="button-secondary compact-button" data-item-catalog-remove>
        {{ $path === 'codes' ? 'Quitar código' : 'Quitar embalaje' }}
    </button>
</div>
