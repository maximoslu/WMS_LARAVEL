@extends('layouts.dashboard')

@section('title', 'Capacidad de ubicación | MAXIMO WMS')
@section('topbar_title', 'Capacidad de ubicación')

@section('content')
    @php
        use App\Services\Locations\Eligibility\LocationAccreditation;

        $states = ['pending' => 'Dato pendiente', 'accredited' => 'Dato acreditado', 'not_applicable' => 'No aplicable acreditado'];
        $facts = $setting?->facts ?? [];
    @endphp

    <div class="wms-list-page wms-stock-admin-page">
        <section class="surface-card compact-card">
            <div class="wms-list-title-row">
                <h2 class="ops-page-title">{{ $locationLabel }}</h2>
                <div>
                    <a class="button-secondary compact-button" href="{{ route('locations.capacity.edit', [$location, 'ficha' => 'almacen']) }}">Ficha imprimible para Almacén</a>
                    <a class="button-secondary compact-button" href="{{ route('locations.index', $catalogContext ?: ['warehouse_id' => $location->warehouse_id, 'search' => $location->code, 'status' => 'all']) }}">Volver a Ubicaciones</a>
                </div>
            </div>
            <p>Código {{ $location->code }} · {{ $location->active && $location->warehouse->active ? 'Activa' : 'Inactiva' }}</p>
            <p><strong>{{ $profileAccredited ? 'Perfil acreditado' : 'Perfil pendiente' }}</strong></p>
            @if (session('status'))
                <p class="alert alert-success" role="status">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

        <form class="surface-card compact-card" action="{{ route('locations.capacity.update', $location) }}" method="POST">
            @csrf
            @method('PUT')
            <input type="hidden" name="version" value="{{ old('version', $setting?->version ?? 0) }}">
            @foreach ($catalogContext as $key => $value)
                <input type="hidden" name="catalog[{{ $key }}]" value="{{ $value }}">
            @endforeach
            <h3 class="ops-page-title">Acreditaciones</h3>

            @foreach (LocationAccreditation::FIELDS as $key => $label)
                @php
                    $fact = $facts[$key] ?? [];
                    $base = "facts.$key";
                    $value = $fact['value'] ?? null;
                    $options = match ($key) {
                        'type' => $types,
                        'use' => LocationAccreditation::USE_OPTIONS,
                        default => [],
                    };
                @endphp
                @if (in_array($key, ['type', 'logistic_units'], true) && ($fact['source'] ?? null) === 'designer')
                    <fieldset class="surface-card compact-card">
                        <legend>{{ $label }}</legend>
                        <input type="hidden" name="facts[{{ $key }}][status]" value="pending">
                        <p>{{ $key === 'logistic_units' ? (isset($value) ? $value.' palés' : 'Capacidad sin definir') : ($types[$value] ?? $value) }}</p>
                        <a class="button-secondary compact-button" href="{{ route('warehouse-designer.show', $location->warehouse_id) }}">Editar en el Diseñador</a>
                    </fieldset>
                    @continue
                @endif
                <fieldset class="surface-card compact-card">
                    <legend>{{ $label }}</legend>
                    <div class="wms-filter-grid">
                        <label class="auth-field">
                            <span>Estado</span>
                            <select class="auth-input" name="facts[{{ $key }}][status]">
                                @foreach ($states as $state => $text)
                                    @if ($state !== 'not_applicable' || LocationAccreditation::allowsNotApplicable($key))
                                        <option value="{{ $state }}" @selected(old($base.'.status', $fact['status'] ?? 'pending') === $state)>{{ $text }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </label>

                        @if ($options !== [])
                            <label class="auth-field">
                                <span>{{ $label }}</span>
                                <select class="auth-input" name="facts[{{ $key }}][value]">
                                    <option value="">Seleccione</option>
                                    @foreach ($options as $option => $text)
                                        <option value="{{ $option }}" @selected(old($base.'.value', $value) === $option)>{{ $text }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @elseif ($key === 'dimensions')
                            @foreach (['length_mm' => 'Largo (mm)', 'width_mm' => 'Ancho (mm)', 'height_mm' => 'Alto (mm)'] as $axis => $text)
                                <label class="auth-field">
                                    <span>{{ $text }}</span>
                                    <input class="auth-input" type="number" min="1" name="facts[dimensions][value][{{ $axis }}]" value="{{ old($base.'.value.'.$axis, $value[$axis] ?? null) }}">
                                </label>
                            @endforeach
                            <label class="auth-field">
                                <span>Orientación</span>
                                <select class="auth-input" name="facts[dimensions][value][orientation]">
                                    <option value="">Seleccione</option>
                                    @foreach (LocationAccreditation::ORIENTATIONS as $orientation => $text)
                                        <option value="{{ $orientation }}" @selected(old($base.'.value.orientation', $value['orientation'] ?? null) === $orientation)>{{ $text }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @elseif (isset(LocationAccreditation::MEASURES[$key]))
                            <label class="auth-field">
                                <span>Límite</span>
                                <input class="auth-input" type="number" min="0" name="facts[{{ $key }}][value]" value="{{ old($base.'.value', $value) }}">
                            </label>
                        @else
                            <label class="auth-field">
                                <span>{{ $key === 'clients' ? 'IDs de cliente separados por comas' : 'Códigos separados por comas. * para todas las familias' }}</span>
                                <input class="auth-input" type="text" maxlength="255" name="facts[{{ $key }}][value]" value="{{ old($base.'.value', is_array($value) ? implode(', ', $value) : '') }}">
                            </label>
                        @endif

                        <label class="auth-field">
                            <span>Fuente</span>
                            <input class="auth-input" type="text" maxlength="255" name="facts[{{ $key }}][source]" value="{{ old($base.'.source', $fact['source'] ?? '') }}">
                        </label>
                        <label class="auth-field">
                            <span>Fecha de acreditación</span>
                            <input class="auth-input" type="date" name="facts[{{ $key }}][date]" value="{{ old($base.'.date', $fact['date'] ?? '') }}">
                        </label>
                    </div>
                    @if (isset($fact['accredited_name']))
                        <p>Responsable: {{ $fact['accredited_name'] }}</p>
                    @endif
                </fieldset>
            @endforeach

            <button type="submit" class="button-primary compact-button">Guardar acreditaciones</button>
        </form>

        <section class="surface-card compact-card">
            <h3 class="ops-page-title">Simular elegibilidad</h3>
            <p>La simulación utiliza la ocupación que indiques y las acreditaciones guardadas.</p>
            @if ($preview !== null)
                @php
                    $resultTitle = match (true) {
                        $preview['status'] === 'eligible' => 'Ubicación elegible',
                        $preview['reason'] === 'insufficient_capacity' => 'Capacidad agotada para la carga',
                        $preview['status'] === 'review' => 'Revisión manual',
                        default => 'Ubicación incompatible',
                    };
                @endphp
                <p role="status"><strong>{{ $resultTitle }}</strong> · {{ $preview['message'] }}</p>
            @endif
            <form method="GET" action="{{ route('locations.capacity.edit', $location) }}">
                <input type="hidden" name="preview" value="1">
                @foreach ($catalogContext as $key => $value)
                    <input type="hidden" name="catalog[{{ $key }}]" value="{{ $value }}">
                @endforeach
                <div class="wms-filter-grid">
                    <label class="auth-field"><span>ID de cliente</span><input class="auth-input" type="number" min="1" required name="client" value="{{ $previewInput['client'] ?? $location->warehouse->client_id }}"></label>
                    <label class="auth-field">
                        <span>Tipo requerido</span>
                        <select class="auth-input" name="type" required>
                            <option value="">Seleccione</option>
                            @foreach ($types as $type => $text)
                                <option value="{{ $type }}" @selected(($previewInput['type'] ?? $facts['type']['value'] ?? null) === $type)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="auth-field"><span>Familia de la carga</span><input class="auth-input" name="family" value="{{ $previewInput['family'] ?? null }}"></label>
                    @foreach (LocationAccreditation::MEASURES as $metric => $label)
                        <label class="auth-field"><span>Carga · {{ $label }}</span><input class="auth-input" type="number" min="0" name="load[{{ $metric }}]" value="{{ $previewInput['load'][$metric] ?? null }}"></label>
                        <label class="auth-field"><span>Ocupación · {{ $label }}</span><input class="auth-input" type="number" min="0" name="occupied[{{ $metric }}]" value="{{ $previewInput['occupied'][$metric] ?? null }}"></label>
                    @endforeach
                    @foreach (['length' => 'Largo', 'width' => 'Ancho', 'height' => 'Alto'] as $axis => $text)
                        <label class="auth-field"><span>{{ $text }} de carga (mm)</span><input class="auth-input" type="number" min="1" name="{{ $axis }}" value="{{ $previewInput[$axis] ?? null }}"></label>
                    @endforeach
                    <label class="auth-field">
                        <span>Orientación de carga</span>
                        <select class="auth-input" name="orientation">
                            <option value="">Seleccione</option>
                            @foreach (LocationAccreditation::ORIENTATIONS as $orientation => $text)
                                <option value="{{ $orientation }}" @selected(($previewInput['orientation'] ?? null) === $orientation)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <button class="button-secondary compact-button" type="submit">Evaluar la carga</button>
            </form>
        </section>
    </div>
@endsection
