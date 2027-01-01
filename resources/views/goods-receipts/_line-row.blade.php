@php
    $row = is_array($line ?? null) ? $line : [];
    $workflowLine = $workflowLine ?? false;
    $peakValues = collect($row)
        ->filter(fn (mixed $value, string $key): bool => preg_match('/^peak_[1-9][0-9]*$/D', $key) && $value !== null && $value !== '')
        ->mapWithKeys(fn (mixed $value, string $key): array => [(int) substr($key, 5) => $value])
        ->sortKeys(SORT_NUMERIC);

    if ($peakValues->isEmpty() && (int) ($row['pico_units'] ?? 0) > 0) {
        $peakValues->put(1, $row['pico_units']);
    }

@endphp

<article class="surface-card compact-card goods-receipt-line-card" data-line-row data-line-index="{{ $index }}">
    @if ($workflowLine)
    <details class="receipt-line-details" data-receipt-line-details @if ($index === 0 || $index === '__INDEX__' || $errors->has("lines.$index.*")) open @endif>
        <summary>
            <span class="receipt-line-title" data-receipt-line-title>{{ ($row['sku'] ?? null) ?: 'Nueva referencia' }}</span>
            <span class="receipt-line-meta" data-receipt-line-meta></span>
            <span class="receipt-line-state" data-receipt-line-state>Pendiente</span>
        </summary>
    @else
    <div class="goods-receipt-line-card-head">
        <div class="goods-receipt-line-card-copy">
            <span class="status-chip small-badge badge-compact" data-line-number>Linea</span>
            <span class="goods-receipt-line-card-meta">SKU, lote, cantidades y ubicacion.</span>
        </div>

        <button type="button" class="button-secondary compact-button btn-table" data-remove-line>Quitar linea</button>
    </div>
    @endif

    <div class="goods-receipt-line-grid">
        @if ($workflowLine)
            <div class="receipt-line-section-title"><h5>Identificación</h5></div>
        @endif
        <label class="auth-field goods-receipt-line-field goods-receipt-line-field--wide goods-receipt-line-field--article">
            <span>{{ $workflowLine ? 'Artículo o código de barras' : 'Articulo' }}</span>
            <div
                class="ajax-autocomplete goods-receipt-line-picker"
                data-ajax-autocomplete
                data-endpoint="{{ $searchEndpoint }}"
                data-min-chars="2"
                data-empty-message="Escribe al menos 2 caracteres para buscar artículos."
                data-no-results-message="Sin resultados. Puedes crear un artículo."
                data-searching-message="Buscando..."
                data-error-message="Error al buscar"
                data-autocomplete-floating="fixed"
                data-receipt-item-picker
                data-create-item-endpoint="{{ route('goods-receipts.items.quick-create') }}"
            >
                <div class="ajax-autocomplete-control">
                    <input type="hidden" name="lines[{{ $index }}][item_id]" value="{{ $row['item_id'] ?? '' }}" data-line-item-id>
                    <input
                        type="text"
                        name="lines[{{ $index }}][item_search]"
                        value="{{ old('lines.'.$index.'.item_search', $row['item_search'] ?? '') }}"
                        class="auth-input"
                        autocomplete="off"
                        placeholder="Buscar artículo o escribir SKU"
                        data-autocomplete-input
                    >
                    <button type="button" class="ajax-autocomplete-clear" data-autocomplete-clear {{ blank($row['item_id'] ?? null) ? 'hidden' : '' }}>Limpiar</button>
                </div>
                <div class="ajax-autocomplete-panel" data-autocomplete-panel hidden>
                    <div class="ajax-autocomplete-status" data-autocomplete-status>Escribe al menos 2 caracteres...</div>
                    <div class="ajax-autocomplete-list" data-autocomplete-list role="listbox"></div>
                </div>
            </div>
            @error("lines.$index.item_id")
                <small class="form-error">{{ $message }}</small>
            @enderror
            <div class="goods-receipt-line-create-item" data-line-create-item hidden>
                <button type="button" class="button-secondary compact-button btn-compact" data-line-create-item-trigger>Crear artículo nuevo</button>
                <small class="helper-text" data-line-create-item-feedback></small>
            </div>
        </label>

        @if ($workflowLine)
        <div class="receipt-line-scan" hidden data-receipt-scan>
            <label for="receipt-scan-{{ $index }}" class="button-secondary compact-button">Escanear código</label>
            <input id="receipt-scan-{{ $index }}" type="file" accept="image/*" capture="environment" class="receipt-scan-input" aria-label="Escanear código con cámara">
        </div>
        @endif

        <label class="auth-field goods-receipt-line-field goods-receipt-line-field--sku" @if ($workflowLine) data-receipt-catalog-field @endif>
            <span>SKU</span>
            <input
                type="text"
                name="lines[{{ $index }}][sku]"
                value="{{ $row['sku'] ?? '' }}"
                class="auth-input goods-receipt-derived-field"
                maxlength="100"
                placeholder="SKU"
                data-line-sku
                data-autofill-target="sku"
            >
            @error("lines.$index.sku")
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>

        <label class="auth-field goods-receipt-line-field goods-receipt-line-field--wide goods-receipt-line-field--description" @if ($workflowLine) data-receipt-catalog-field @endif>
            <span>Descripción</span>
            <input
                type="text"
                name="lines[{{ $index }}][description]"
                value="{{ $row['description'] ?? '' }}"
                class="auth-input goods-receipt-derived-field"
                maxlength="255"
                placeholder="Descripcion del articulo"
                data-line-description
                data-autofill-target="description"
            >
            @error("lines.$index.description")
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>

        <label class="auth-field goods-receipt-line-field goods-receipt-line-field--lot">
            <span>Lote</span>
            <input
                type="text"
                name="lines[{{ $index }}][lot]"
                value="{{ $row['lot'] ?? '' }}"
                class="auth-input"
                maxlength="100"
                data-line-lot
            >
            @unless ($workflowLine)<small class="helper-text goods-receipt-inline-help">Trazabilidad de esta entrada. No se guarda como maestro del articulo.</small>@endunless
            @error("lines.$index.lot")
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>

        @foreach (\App\Support\Stock\ShelfLife::DATES as $key => $dateLabel)
            @php
                $mode = $shelfLifePolicies[$row['item_id'] ?? 0][$key] ?? 'off';
                $date = $row[$key.'_date'] ?? '';
                $unknown = (bool) ($row[$key.'_unknown'] ?? false);
                $visible = $mode !== 'off' || $date !== '' || $unknown;
            @endphp
            <fieldset class="auth-field goods-receipt-line-field" data-shelf-life="{{ $key }}" @if (! $visible) hidden disabled @endif>
                <legend>{{ $dateLabel }}</legend>
                <label class="auth-field">
                    <span>Fecha</span>
                    <input type="date" class="auth-input" name="lines[{{ $index }}][{{ $key }}_date]" value="{{ $date }}">
                </label>
                <label><input type="checkbox" name="lines[{{ $index }}][{{ $key }}_unknown]" value="1" @checked($unknown)> Desconocida</label>
                @error("lines.$index.{$key}_date")<small class="form-error">{{ $message }}</small>@enderror
            </fieldset>
        @endforeach

        @php($serialVisible = ($shelfLifePolicies[$row['item_id'] ?? 0]['serial'] ?? 'off') !== 'off' || filled($row['serial_numbers'] ?? null))
        <fieldset class="auth-field goods-receipt-line-field goods-receipt-line-field--wide" data-shelf-life="serial" @if (! $serialVisible) hidden disabled @endif>
            <legend>Números de serie</legend>
            <label class="auth-field">
                <span>Un número por línea</span>
                <textarea class="auth-input" rows="3" name="lines[{{ $index }}][serial_numbers]">{{ $row['serial_numbers'] ?? '' }}</textarea>
            </label>
            @error("lines.$index.serial_numbers")<small class="form-error">{{ $message }}</small>@enderror
        </fieldset>

        @if ($workflowLine)
            <div class="receipt-line-section-title">
                <h5>Cantidades y paletizado</h5>
                <label class="receipt-quantity-mode">
                    <span class="sr-only">Introducir cantidades por</span>
                    <select class="auth-input" data-quantity-mode aria-describedby="receipt-quantity-help-{{ $index }}">
                        <option value="total">Por total de unidades</option>
                        <option value="breakdown" @selected((int) ($row['pallet_count'] ?? 0) > 0 || $peakValues->isNotEmpty())>Por palés y picos</option>
                    </select>
                </label>
            </div>
            <div class="receipt-quantity-fields">
        @endif

        <label class="auth-field goods-receipt-line-field goods-receipt-line-field--quantity">
            <span>{{ $workflowLine ? 'Total de unidades' : 'Total uds' }}</span>
            <input
                type="number"
                min="0"
                name="lines[{{ $index }}][quantity_units]"
                value="{{ $row['quantity_units'] ?? '' }}"
                class="auth-input goods-receipt-total-input"
                data-line-quantity
                @if ($workflowLine) aria-describedby="receipt-quantity-help-{{ $index }} receipt-balance-help-{{ $index }}" @endif
            >
            @error("lines.$index.quantity_units")
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>

        <label class="auth-field goods-receipt-line-field goods-receipt-line-field--units">
            <span>{{ $workflowLine ? 'Unidades por palé' : 'Uds/palet' }}</span>
            <input
                type="number"
                min="1"
                name="lines[{{ $index }}][units_per_pallet]"
                value="{{ $row['units_per_pallet'] ?? '' }}"
                class="auth-input goods-receipt-derived-field"
                data-line-units
                data-autofill-target="units_per_pallet"
            >
            @unless ($workflowLine)<small class="helper-text goods-receipt-inline-help">Puedes ajustar este paletizado solo para la entrada actual.</small>@endunless
            @error("lines.$index.units_per_pallet")
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>

        <label class="auth-field goods-receipt-line-field goods-receipt-line-field--pallets">
            <span>{{ $workflowLine ? 'Palés completos' : 'Pallets completos' }}</span>
            <input
                type="number"
                min="0"
                name="lines[{{ $index }}][pallet_count]"
                value="{{ $row['pallet_count'] ?? '' }}"
                class="auth-input"
                data-line-pallet-count
                @if ($workflowLine) aria-describedby="receipt-quantity-help-{{ $index }}" @endif
            >
            @error("lines.$index.pallet_count")
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>

        @if ($workflowLine)
        <div class="auth-field receipt-physical-field">
            <label for="receipt-counted-{{ $index }}">Palés físicos contados</label>
            <div class="receipt-physical-control">
                <input id="receipt-counted-{{ $index }}" type="number" min="1" max="2147483647" step="1" inputmode="numeric" class="auth-input"
                    value="{{ $row['observed_pallet_count'] ?? $row['physical_pallet_count'] ?? '' }}" data-line-observed-count
                    aria-describedby="receipt-physical-help-{{ $index }}">
                <span class="receipt-physical-action">
                    <button type="button" class="button-secondary compact-button" data-use-proposed-count hidden>Confirmar</button>
                </span>
            </div>
            <input type="hidden" name="lines[{{ $index }}][physical_pallet_count]" value="{{ $row['physical_pallet_count'] ?? '' }}" data-line-physical-pallet-count>
            <input type="hidden" name="lines[{{ $index }}][observed_pallet_count]" value="{{ $row['observed_pallet_count'] ?? '' }}" data-line-observed-pallet-count>
            @error("lines.$index.physical_pallet_count")<small class="form-error">{{ $message }}</small>@enderror
            @error("lines.$index.observed_pallet_count")<small class="form-error">{{ $message }}</small>@enderror
        </div>
        </div>
        <div class="receipt-quantity-guidance">
            <small id="receipt-quantity-help-{{ $index }}" class="helper-text" data-line-quantity-help></small>
            <small id="receipt-physical-help-{{ $index }}" class="helper-text" data-line-physical-help></small>
            <small id="receipt-balance-help-{{ $index }}" class="helper-text receipt-line-notice" data-line-balance-help aria-live="polite"></small>
        </div>
        @else
        <label class="auth-field goods-receipt-line-field">
            <span>Palés completos contados</span>
            <input type="number" min="1" step="1" name="lines[{{ $index }}][physical_pallet_count]"
                value="{{ $row['physical_pallet_count'] ?? '' }}" class="auth-input" data-line-physical-pallet-count>
            <small class="helper-text">Indica el recuento físico para colocar esta línea en una calle con límite de palés.</small>
            @error("lines.$index.physical_pallet_count")<small class="form-error">{{ $message }}</small>@enderror
        </label>
        @endif

        <div class="auth-field goods-receipt-line-field goods-receipt-line-field--wide goods-receipt-line-field--peaks goods-receipt-peaks" data-line-peaks>
            <div class="goods-receipt-peaks-head">
                <span>{{ $workflowLine ? 'Picos de producto' : 'Picos' }}</span>
                <button type="button" class="button-secondary compact-button btn-table" data-add-peak>Añadir pico</button>
            </div>
            <input type="hidden" name="lines[{{ $index }}][pico_units]" value="{{ $row['pico_units'] ?? '' }}" data-line-pico-total>
            <div class="goods-receipt-peak-list" data-line-peak-list>
                @foreach ($peakValues as $peakNumber => $peakValue)
                    <div class="goods-receipt-peak-entry" data-line-peak-entry data-peak-number="{{ $peakNumber }}">
                        <label for="line-{{ $index }}-peak-{{ $peakNumber }}">Pico {{ $peakNumber }}</label>
                        <input
                            id="line-{{ $index }}-peak-{{ $peakNumber }}"
                            type="number"
                            min="1"
                            step="1"
                            name="lines[{{ $index }}][peak_{{ $peakNumber }}]"
                            value="{{ $peakValue }}"
                            class="auth-input"
                            inputmode="numeric"
                            data-line-peak
                        >
                        <button type="button" class="button-secondary compact-button btn-table" data-remove-peak aria-label="Quitar pico {{ $peakNumber }}">Quitar</button>
                        @error("lines.$index.peak_$peakNumber")
                            <small class="form-error">{{ $message }}</small>
                        @enderror
                    </div>
                @endforeach
            </div>
            @unless ($workflowLine)<small class="helper-text">Añade los picos de la línea. El total de la línea se actualiza automáticamente.</small>@endunless
        </div>

        @if ($workflowLine)
            <dl class="receipt-line-tally" data-line-tally></dl>
            <div class="receipt-line-section-title"><h5>Ubicación de destino</h5></div>
            @include('goods-receipts._workflow-warehouse', ['row' => $row])
        @endif
        <label class="auth-field goods-receipt-line-field goods-receipt-line-field--wide goods-receipt-line-field--location">
            <span>{{ $workflowLine ? 'Ubicación' : 'Ubicacion' }}</span>
            <select name="lines[{{ $index }}][location_id]" class="auth-input" data-line-location>
                <option value="">{{ $workflowLine ? 'Elige una ubicación' : 'Sin ubicacion' }}</option>
                @foreach ($locations as $location)
                    <option
                        value="{{ $location->id }}"
                        @if ($workflowLine) data-warehouse-id="{{ $location->warehouse_id }}" @endif
                        data-compatible-clients="{{ implode(',', $locationClientOptions[$location->id] ?? []) }}"
                        @selected((string) ($row['location_id'] ?? null) === (string) $location->id)
                    >
                        {{ $workflowLine ? $location->code . ($location->name && $location->name !== $location->code ? ' · '.$location->name : '') : $location->displayLabel() }}
                    </option>
                @endforeach
            </select>
            @error("lines.$index.location_id")
                <small class="form-error">{{ $message }}</small>
            @enderror
        </label>
        @if ($workflowLine)
            <label class="wms-checkbox-inline receipt-line-unlocated">
                <input type="checkbox" data-line-unlocated-toggle @checked(filled($row['unlocated_warehouse_id'] ?? null))>
                <span>Dejar en SIN UBICAR de la nave</span>
            </label>
            <input type="hidden" name="lines[{{ $index }}][unlocated_warehouse_id]" value="{{ $row['unlocated_warehouse_id'] ?? '' }}" data-line-unlocated>
            @error("lines.$index.unlocated_warehouse_id")<small class="form-error">{{ $message }}</small>@enderror
        @endif
    </div>

    <x-location-recommendations operation="receipt" />

    <p class="goods-receipt-line-warning" data-line-new-item-warning hidden></p>
    @if ($workflowLine)
        <p class="helper-text receipt-line-notice" data-line-warning hidden></p>
        <div class="receipt-line-actions">
            <button type="button" class="button-secondary compact-button" data-line-split>Repartir en otra ubicación</button>
            <button type="button" class="button-secondary compact-button" data-remove-line>Quitar línea</button>
        </div>
    </details>
    @endif
</article>
