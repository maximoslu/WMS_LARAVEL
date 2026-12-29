@extends('layouts.dashboard')

@section('title', 'Revisar descarga de albaranes | MAXIMO WMS')
@section('topbar_title', 'Descarga de albaranes')

@section('content')
    @php
        $listingUrl = route('delivery-notes.management.index', ['client_id' => $client->id, 'type' => 'entry']);
        $count = count($selection['documents']);
    @endphp
    <x-breadcrumbs :items="[
        ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
        ['label' => 'Albaranes', 'href' => $listingUrl],
        ['label' => 'Revisar descarga'],
    ]" />

    <div class="wms-list-page">
        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <h2 class="ops-page-title page-title-compact">Revisar descarga</h2>
                <p>{{ $client->name }} · {{ $count }} {{ $count === 1 ? 'archivo' : 'archivos' }} · {{ number_format($bytes, 0, ',', '.') }} B</p>
                <p class="wms-list-subtitle">El ZIP contiene los documentos de entrada originales. Si algún archivo ya no coincide con esta revisión, vuelve a seleccionar el conjunto.</p>
            </div>
            <div class="wms-list-actions">
                <a class="button-secondary compact-button" href="{{ $listingUrl }}">Volver a seleccionar</a>
                @unless ($errors->any())
                    <form method="POST" action="{{ route('delivery-notes.archive.download') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $selection['token'] }}">
                        <button class="button-primary compact-button" type="submit">Descargar ZIP</button>
                    </form>
                @endunless
            </div>
        </section>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                @foreach ($errors->all() as $message)
                    <p>{{ $message }}</p>
                @endforeach
            </div>
        @endif

        <section class="surface-card compact-card wms-table-panel">
            <div class="wms-table-wrap ops-table-scroll" tabindex="0" aria-label="Albaranes seleccionados">
                <table class="wms-data-table">
                    <thead>
                        <tr>
                            <th scope="col">Entrada</th>
                            <th scope="col">Fecha</th>
                            <th scope="col">Archivo en el ZIP</th>
                            <th scope="col">Tamaño</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($selection['documents'] as $document)
                            <tr>
                                <th scope="row">{{ $document['number'] }}</th>
                                <td>{{ $document['date'] ?? '—' }}</td>
                                <td>{{ $document['filename'] }}</td>
                                <td>{{ number_format($document['bytes'], 0, ',', '.') }} B</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
