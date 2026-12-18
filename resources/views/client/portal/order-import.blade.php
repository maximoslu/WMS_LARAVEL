@extends('layouts.dashboard')

@section('title', 'Importar pedidos | MAXIMO WMS')
@section('topbar_title', 'Importar pedidos')

@section('content')
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('dashboard') }}">← Portal del cliente</a>
        <section class="portal-panel">
            <h1>Importar pedidos desde Excel</h1>
            <p>Repite el código de pedido en sus distintas líneas. Usa PALÉ o UNIDAD y escribe los códigos como texto para conservar los ceros iniciales.</p>
            <p>La confirmación crea borradores. Revisa cada pedido y envíalo desde el formulario habitual.</p>
            <a class="portal-button" href="{{ route('client-portal.orders.template') }}">Descargar plantilla Excel</a>
        </section>

        <form class="portal-panel portal-form" action="{{ route('client-portal.orders.preview') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <label>
                Fichero XLSX (hasta 500 filas y 2 MB)
                <input class="auth-input" type="file" name="workbook" accept=".xlsx" required>
            </label>
            @error('workbook') <p class="auth-error" role="alert">{{ $message }}</p> @enderror
            <div><button class="button-primary portal-button" type="submit">Previsualizar importación</button></div>
        </form>

        @if (isset($preview))
            <section class="portal-panel" aria-labelledby="preview-title">
                <header class="portal-panel-head">
                    <h2 id="preview-title">Previsualización</h2>
                    <span>{{ count($preview['rows']) }} filas · {{ count($preview['errors']) }} con errores</span>
                </header>
                <div class="portal-table-scroll" tabindex="0" role="region" aria-label="Filas de la importación">
                    <table class="portal-table">
                        <thead><tr><th>Fila</th><th>Pedido</th><th>SKU</th><th>Tipo</th><th>Cantidad</th><th>Validación</th></tr></thead>
                        <tbody>
                            @foreach ($preview['rows'] as $number => $row)
                                <tr>
                                    <th scope="row">{{ $number }}</th><td>{{ $row['reference'] }}</td><td>{{ $row['sku'] }}</td>
                                    <td>{{ $row['type'] }}</td><td>{{ $row['quantity'] }}</td>
                                    <td>{{ isset($preview['errors'][$number]) ? implode(' ', $preview['errors'][$number]) : 'Válida' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (isset($token) && $preview['errors'] === [])
                    <form action="{{ route('client-portal.orders.confirm') }}" method="POST">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <button class="button-primary portal-button" type="submit">Confirmar {{ count($preview['orders']) }} borrador(es)</button>
                    </form>
                @else
                    <p role="status">Corrige las filas indicadas y vuelve a cargar el fichero. Esta previsualización no ha creado pedidos.</p>
                @endif
            </section>
        @endif

        @if (! empty($created))
            <section class="portal-panel" aria-labelledby="created-title">
                <header class="portal-panel-head"><h2 id="created-title">Borradores creados</h2></header>
                <ul class="portal-list">
                    @foreach ($created as $order)
                        <li><span>{{ $order->portal_reference }} · {{ $order->referenceCode() }}</span><a class="portal-row-action" href="{{ route('merchandise-requests.draft.edit', $order) }}">Revisar borrador</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
