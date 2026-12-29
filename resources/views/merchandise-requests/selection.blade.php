@extends('layouts.dashboard')

@section('title', 'Revisar pedidos seleccionados | MAXIMO WMS')
@section('topbar_title', 'Revisar pedidos seleccionados')
@section('content')
    <x-breadcrumbs :items="[
        ['label' => 'Pedidos', 'href' => route('merchandise-requests.index', ['client_id' => $client->id])],
        ['label' => 'Revisar selección'],
    ]" />

    <div class="wms-list-page">
        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <h2 class="ops-page-title page-title-compact">Revisar pedidos seleccionados</h2>
                <p class="wms-list-subtitle">
                    {{ $client->name }} · {{ count($selection['rows']) }} {{ count($selection['rows']) === 1 ? 'pedido' : 'pedidos' }}
                </p>
            </div>
            <div class="wms-list-actions">
                <a class="button-secondary compact-button" href="{{ route('merchandise-requests.index', ['client_id' => $client->id]) }}">Volver a la lista</a>
                <form method="POST" action="{{ route('merchandise-requests.selection.download') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $selection['token'] }}">
                    <button class="button-primary compact-button" type="submit">Descargar CSV</button>
                </form>
            </div>
        </section>

        @if ($errors->any() || $updated)
            <div class="alert alert-error" role="alert">{{ $errors->first() ?: 'Han cambiado datos de la selección. Revisa los pedidos actualizados.' }}</div>
        @endif

        <section class="surface-card compact-card wms-table-panel">
            <div class="wms-table-wrap ops-table-scroll" tabindex="0" aria-label="Contenido del CSV">
                <table class="wms-data-table order-selection-review-table">
                    <thead>
                        <tr>
                            @foreach ($headers as $header)
                                <th scope="col">{{ $header }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($selection['rows'] as $row)
                            <tr>
                                @foreach ($row as $value)
                                    <td>{{ $value }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
