@php
    $isEditing = $item->exists;
    $breadcrumbs = [
        ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
        ['label' => 'Stock'],
        ['label' => 'Artículos', 'href' => route('items.index')],
        ['label' => $isEditing ? 'Editar' : 'Crear'],
    ];
@endphp
<x-breadcrumbs :items="$breadcrumbs" />

<div class="surface-card item-form-card entity-form compact-card">
    <div class="item-form-header">
        <div class="app-copy">
            <h2 class="ops-page-title page-title-compact">{{ $isEditing ? 'Editar artículo' : 'Nuevo artículo' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $isEditing ? route('items.update', $item) : route('items.store') }}" class="item-form" data-item-form>
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <input type="hidden" name="item_catalog_form" value="1">

        <fieldset class="item-catalog-section">
            <legend>Identificación</legend>
            <div class="item-form-grid">
            <label class="auth-field">
                <span>Cliente propietario</span>
                <select name="client_id" class="auth-input" data-item-client required>
                    <option value="">Selecciona un cliente</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected((string) old('client_id', $item->client_id) === (string) $client->id)>
                            {{ $client->name }}{{ $client->active ? '' : ' (inactivo)' }}
                        </option>
                    @endforeach
                </select>
                @error('client_id')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field">
                <span>Referencia principal (SKU)</span>
                <input
                    type="text"
                    name="sku"
                    value="{{ old('sku', $item->sku) }}"
                    class="auth-input"
                    maxlength="100"
                    required
                >
                @error('sku')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field item-form-field--full">
                <span>Descripción</span>
                <input
                    type="text"
                    name="description"
                    value="{{ old('description', $item->description) }}"
                    class="auth-input"
                    maxlength="255"
                    required
                >
                @error('description')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field">
                <span>Estado</span>
                <select name="status" class="auth-input" required>
                    @foreach (\App\Models\Item::statusOptions() as $status => $label)
                        <option value="{{ $status }}" @selected(old('status', $item->status ?? \App\Models\Item::STATUS_ACTIVE) === $status)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
                @error('status')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            @if (auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
                <label class="auth-field">
                    <span>Modalidad de gestión de mercancía</span>
                    <select name="merchandise_management_mode" class="auth-input">
                        <option value="">Heredar del cliente</option>
                        @foreach (\App\Enums\MerchandiseManagementMode::cases() as $mode)
                            <option value="{{ $mode->value }}" @selected(old('merchandise_management_mode', $item->merchandise_management_mode?->value) === $mode->value)>{{ $mode->label() }}</option>
                        @endforeach
                    </select>
                    @error('merchandise_management_mode')
                        <small class="form-error">{{ $message }}</small>
                    @enderror
                </label>
            @elseif ($isEditing)
                <p>Modalidad de gestión de mercancía · {{ $item->effectiveMerchandiseManagementMode()->label() }}</p>
            @endif

            <label class="auth-field">
                <span>Unidades por palé</span>
                <input
                    type="number"
                    min="1"
                    step="1"
                    name="units_per_pallet"
                    value="{{ old('units_per_pallet', $item->units_per_pallet ?: null) }}"
                    class="auth-input"
                >
                <small class="helper-text">Obligatorio cuando el artículo se gestiona por palés.</small>
                @error('units_per_pallet')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field item-form-field--full">
                <span>Ubicación por defecto</span>
                <select name="default_location_id" class="auth-input" data-item-location>
                    <option value="">Sin ubicación por defecto</option>
                    @foreach ($locations as $location)
                        <option
                            value="{{ $location->id }}"
                            data-compatible-clients="{{ implode(',', $locationClientOptions[$location->id] ?? []) }}"
                            @selected((string) old('default_location_id', $item->default_location_id) === (string) $location->id)
                        >
                            {{ $location->displayLabel() }}
                        </option>
                    @endforeach
                </select>
                <small class="helper-text">Opcional. Sirve como referencia inicial para entradas y operativa.</small>
                @error('default_location_id')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>
            </div>
        </fieldset>

        @include('items._catalog')

        <div class="item-form-actions action-buttons">
            <a href="{{ route('items.index') }}" class="button-secondary compact-button btn-compact">Cancelar</a>
            <button type="submit" class="button-primary compact-button btn-compact">{{ $isEditing ? 'Guardar cambios' : 'Crear artículo' }}</button>
        </div>
    </form>
</div>
