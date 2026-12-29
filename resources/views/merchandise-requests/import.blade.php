@extends('layouts.dashboard')

@section('title', 'Importar pedidos | MAXIMO WMS')
@section('topbar_title', 'Importar pedidos')

@section('content')
    <x-breadcrumbs :items="[
        ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
        ['label' => 'Pedidos', 'href' => route('merchandise-requests.index')],
        ['label' => 'Importar pedidos'],
    ]" />

    <div class="wms-list-page">
        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <h2 class="ops-page-title page-title-compact">Importar pedidos</h2>
                <p class="wms-list-subtitle">Carga hasta 500 filas de un cliente. Cada referencia se guarda como un borrador de pedido.</p>
                <p class="wms-list-subtitle">Para el tipo CAJA, indica la presentación del catálogo y el lote. Añade el código de ubicación si el lote figura en varias partidas.</p>
            </div>
            <div class="wms-list-actions">
                <a class="button-secondary compact-button" href="{{ route('merchandise-requests.import.template', 'xlsx') }}">Plantilla Excel</a>
                <a class="button-secondary compact-button" href="{{ route('merchandise-requests.import.template', 'csv') }}">Plantilla CSV</a>
            </div>
        </section>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <ul>
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="surface-card compact-card wms-filter-panel">
            <form method="POST" action="{{ route('merchandise-requests.import.preview') }}" enctype="multipart/form-data" class="wms-filter-grid">
                @csrf
                <label class="auth-field">
                    Cliente
                    <select class="auth-input" name="client_id" required>
                        <option value="">Selecciona un cliente</option>
                        @foreach ($clients as $option)
                            <option value="{{ $option->id }}" @selected((string) old('client_id', $client?->id) === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="auth-field">
                    Archivo
                    <input class="auth-input" type="file" name="workbook" accept=".xlsx,.csv" required>
                </label>
                <div>
                    <button class="button-primary compact-button" type="submit">Previsualizar</button>
                </div>
            </form>
            <p class="wms-list-subtitle">Usa UNIDAD o PALÉ. En Excel, incluye una sola hoja. En CSV, usa codificación UTF-8.</p>
        </section>

        @if ($mappingColumns !== [])
            <section class="surface-card compact-card wms-filter-panel">
                <details @if ($preview === null || $errors->has('mapping') || $errors->has('mapping.*')) open @endif>
                    <summary>Asignar columnas · {{ $client->name }}</summary>
                    <p class="wms-list-subtitle">
                        Relaciona cada columna del archivo con un campo del pedido o elige Excluir columna.
                        Para continuar, asigna Pedido, SKU, Tipo y Cantidad.
                    </p>
                    <form method="POST" action="{{ route('merchandise-requests.import.map') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $state['token'] }}">
                        <div class="wms-filter-grid">
                            @foreach ($mappingColumns as $column => $details)
                                @php
                                    $selected = old('mapping.'.$column, $state['mapping'][$column] ?? $details['suggested']);
                                @endphp
                                <label class="auth-field">
                                    <span class="break-words">Columna {{ $column + 1 }} · {{ $details['label'] }}</span>
                                    <select class="auth-input" name="mapping[{{ $column }}]" required>
                                        <option value="">Selecciona un campo</option>
                                        @foreach ($columns as $field => $label)
                                            <option value="{{ $field }}" @selected($selected === $field)>{{ $label }}</option>
                                        @endforeach
                                        <option value="exclude" @selected($selected === 'exclude')>Excluir columna</option>
                                    </select>
                                    <small class="break-words">
                                        {{ $details['count'] }} {{ $details['count'] === 1 ? 'valor' : 'valores' }}
                                        @if ($details['example'] !== null)
                                            · Ejemplo {{ $details['example'] }}
                                        @endif
                                    </small>
                                </label>
                            @endforeach
                        </div>
                        @if ($state['has_corrections'] ?? false)
                            <label class="auth-checkbox">
                                <input name="reset_corrections" type="checkbox" value="1" required @checked(old('reset_corrections'))>
                                Volver a los valores del archivo y descartar las correcciones anteriores.
                            </label>
                        @endif
                        <button class="button-secondary compact-button" type="submit">Aplicar columnas y revisar filas</button>
                    </form>
                </details>
            </section>
        @endif

        @if ($preview !== null)
            @php
                $incorrect = count($preview['errors']);
                $warnings = count($preview['warnings']);
                $correct = count($preview['rows']) - $incorrect - $warnings;
            @endphp
            <section class="surface-card compact-card" aria-labelledby="office-import-preview">
                <div class="wms-list-header">
                    <div class="wms-list-heading">
                        <h3 id="office-import-preview">Previsualización · {{ $client->name }}</h3>
                        <p>{{ $correct }} correctas · {{ $warnings }} con advertencias · {{ $incorrect }} incorrectas</p>
                        @if ($state['ignored'] !== [])
                            <p>Columnas excluidas: {{ implode(', ', $state['ignored']) }}</p>
                        @endif
                    </div>
                    <div class="wms-list-actions">
                        @if ($incorrect || $warnings)
                            <a class="button-secondary compact-button" href="{{ route('merchandise-requests.import.report', $state['token']) }}">Descargar incidencias</a>
                        @endif
                        @if ($incorrect === 0)
                            <form method="POST" action="{{ route('merchandise-requests.import.confirm') }}">
                                @csrf
                                <input type="hidden" name="token" value="{{ $state['token'] }}">
                                @if ($preview['box_review'] !== null)
                                    <input type="hidden" name="box_review" value="{{ $preview['box_review'] }}">
                                @endif
                                <button class="button-primary compact-button" type="submit">Crear {{ count($preview['orders']) }} {{ count($preview['orders']) === 1 ? 'borrador' : 'borradores' }}</button>
                            </form>
                        @endif
                    </div>
                </div>
                @if ($incorrect > 0)
                    <p class="wms-list-subtitle">Corrige las filas con error antes de crear los borradores.</p>
                @endif
                <div class="wms-table-wrap ops-table-scroll" tabindex="0" aria-label="Filas de la importación">
                    <table class="wms-table ops-table">
                        <thead>
                            <tr>
                                <th scope="col">Fila</th>
                                @foreach ($columns as $label)
                                    <th scope="col">{{ $label }}</th>
                                @endforeach
                                <th scope="col">Resultado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['rows'] as $number => $row)
                                @php($messages = $preview['errors'][$number] ?? $preview['warnings'][$number] ?? [])
                                <tr id="fila-{{ $number }}">
                                    <th scope="row">{{ $number }}</th>
                                    @foreach ($columns as $field => $label)
                                        <td>{{ $row[$field] ?? '' }}</td>
                                    @endforeach
                                    <td>
                                        @if ($messages === [])
                                            Correcta
                                        @else
                                            <strong>{{ isset($preview['errors'][$number]) ? 'Error' : 'Advertencia' }}</strong>
                                            <ul>
                                                @foreach ($messages as $message)
                                                    <li>{{ $message }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="{{ count($columns) + 2 }}">
                                        <details>
                                            <summary>Corregir fila {{ $number }}</summary>
                                            <form method="POST" action="{{ route('merchandise-requests.import.correct', $number) }}" class="wms-filter-grid">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="token" value="{{ $state['token'] }}">
                                                @foreach ($columns as $field => $label)
                                                    <label class="auth-field">
                                                        {{ $label }}
                                                        <input class="auth-input" name="values[{{ $field }}]" value="{{ $row[$field] ?? '' }}" maxlength="256" type="text">
                                                    </label>
                                                @endforeach
                                                <button class="button-secondary compact-button" type="submit">Guardar corrección</button>
                                            </form>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($orders->isNotEmpty())
            <section class="surface-card compact-card" aria-labelledby="office-import-result">
                <h3 id="office-import-result">Borradores creados · {{ $client->name }}</h3>
                <p role="status">{{ $orders->count() }} {{ $orders->count() === 1 ? 'pedido en borrador' : 'pedidos en borrador' }}.</p>
                <ul>
                    @foreach ($orders as $order)
                        <li>
                            <a href="{{ route('merchandise-requests.show', $order) }}">
                                {{ $order->referenceCode() }} · {{ $order->delivery_reference }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
