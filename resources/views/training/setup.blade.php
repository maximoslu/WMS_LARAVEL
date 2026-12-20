@extends('training.layout')

@section('academy-content')
    <header class="academy-header">
        <div>
            <p class="academy-kicker">Formación · Administración</p>
            <h1>Asistente de arranque</h1>
            <p>Configura el cliente, la nave de referencia y el flujo del almacén ficticio.</p>
        </div>
        <a class="academy-button academy-button--quiet" href="{{ route('training.index', $workspace ? ['workspace' => $workspace->id] : []) }}">Volver a formación</a>
    </header>

    <section class="academy-panel">
        <h2>Datos del espacio</h2>
        @if ($options->isEmpty())
            <p>Se necesita un ámbito de cliente y nave autorizado para configurar un espacio.</p>
        @else
            <form method="post" action="{{ route('training.setup.store') }}">
                @csrf
                <div class="academy-fields">
                    @php($current = $workspace ? $workspace->client_id.':'.$workspace->warehouse_id : '')
                    <label for="setup-scope">Cliente y nave de referencia
                        <select id="setup-scope" name="scope" required>
                            <option value="">Selecciona un ámbito</option>
                            @foreach ($options as $option)
                                <option value="{{ $option['key'] }}" @selected(old('scope', $current) === $option['key'])>{{ $option['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label for="setup-name">Nombre del almacén ficticio
                        <input id="setup-name" name="lab_name" value="{{ old('lab_name', $workspace?->lab_name) }}" maxlength="100" placeholder="Nave de práctica" required>
                    </label>
                    <label for="setup-device">Código del dispositivo de práctica
                        <input id="setup-device" name="device_label" value="{{ old('device_label', $workspace?->device_label) }}" maxlength="35" placeholder="LAB-PDA-01" required>
                    </label>
                </div>
                @if ($workspace)
                    <p>Modalidad efectiva del cliente · {{ collect($modes)->map(fn ($mode) => $mode->label())->join(' · ') }}.</p>
                @else
                    <p>La modalidad se lee del cliente y sus artículos al elegir el espacio.</p>
                @endif
                <fieldset class="academy-question">
                    <legend>Actividades de práctica</legend>
                    <div class="academy-checks">
                        @foreach ($modules as $value => $label)
                            <label><input type="checkbox" name="modules[]" value="{{ $value }}" @checked(in_array($value, old('modules', $workspace?->modules ?? []), true))> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <p><label><input type="checkbox" name="recognitions_enabled" value="1" @checked(old('recognitions_enabled', $workspace?->recognitions_enabled))> Habilitar reconocimientos y objetivos opcionales</label></p>
                <button class="academy-button" type="submit">Guardar espacio</button>
            </form>
        @endif
    </section>

    @if ($workspace)
        <section class="academy-panel">
            <h2>Artículos, códigos y existencias del almacén ficticio</h2>
            <p>Usa el prefijo LAB- para referencia, código y hueco. Puedes pegar el CSV o elegir un fichero de texto UTF-8.</p>
            <form method="post" action="{{ route('training.preview', $workspace) }}" enctype="multipart/form-data">
                @csrf
                <div class="academy-fields">
                    <label for="practice-csv">CSV de práctica
                        <textarea id="practice-csv" name="csv" rows="3" maxlength="64000" placeholder="referencia;codigo;ubicacion;unidades&#10;LAB-CAJA;LAB-EAN-01;LAB-A01;24">{{ old('csv') }}</textarea>
                    </label>
                    <label for="practice-file">Seleccionar CSV
                        <input id="practice-file" type="file" name="csv_file" accept=".csv,text/plain,text/csv">
                    </label>
                </div>
                <button class="academy-button" type="submit">Previsualizar importación</button>
            </form>
            @if ($preview)
                <section class="academy-preview" aria-label="Resultado de la previsualización">
                    <h3>Previsualización</h3>
                    <p>{{ count($preview->rows) }} filas válidas · {{ count($preview->errors) }} errores</p>
                    @if (count($preview->errors))
                        <ul class="academy-feedback academy-feedback--warning">
                            @foreach ($preview->errors as $error)
                                <li>Fila {{ $error['line'] }}. {{ $error['message'] }}</li>
                            @endforeach
                        </ul>
                    @elseif (!$preview->applied_at)
                        <form method="post" action="{{ route('training.apply', $workspace) }}">
                            @csrf
                            <input type="hidden" name="preview" value="{{ $preview->public_id }}">
                            <button class="academy-button" type="submit">Aplicar en el almacén ficticio</button>
                        </form>
                    @endif
                    @include('training.rows', ['rows' => $preview->rows])
                </section>
            @endif
            @if ($workspace->scenario_items)
                <section class="academy-preview" aria-label="Catálogo ficticio cargado">
                    <h3>Datos de práctica vigentes</h3>
                    @include('training.rows', ['rows' => $workspace->scenario_items])
                </section>
            @endif
        </section>
    @endif
@endsection
