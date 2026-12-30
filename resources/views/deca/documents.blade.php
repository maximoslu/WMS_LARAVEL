@extends('layouts.dashboard')
@section('title', 'Documentos DECA | MAXIMO WMS')
@section('topbar_title', 'Documentos DECA')
@section('content')
<x-breadcrumbs :items="[['label' => 'DECA', 'href' => route('deca.index')], ['label' => 'Documentos']]" />
<div class="deca-documents">
    <header class="deca-documents-header">
        <div>
            <h1>Documentos DECA</h1>
            <p>Documentación de control del transporte.</p>
        </div>
        <a href="{{ route('deca.create') }}" class="button-primary">Crear DECA manual</a>
    </header>

    <section class="surface-card deca-documents-panel" aria-label="Listado de documentos">
        <form method="get" action="{{ route('deca.documents') }}" class="deca-documents-filters" aria-label="Filtros de documentos DECA">
            <label>
                Matrícula
                <input name="plate" maxlength="20" value="{{ $filters['plate'] ?? '' }}">
            </label>
            <label>
                Transportista
                <input name="carrier" maxlength="180" value="{{ $filters['carrier'] ?? '' }}">
            </label>
            <label>
                Referencia DECA o salida
                <input name="reference" maxlength="60" value="{{ $filters['reference'] ?? '' }}">
            </label>
            <label>
                Fecha desde
                <input type="date" name="from" value="{{ $filters['from'] ?? $filters['date'] ?? '' }}">
            </label>
            <label>
                Fecha hasta
                <input type="date" name="to" value="{{ $filters['to'] ?? $filters['date'] ?? '' }}">
            </label>
            <label>
                Cliente
                <select name="client_id">
                    <option value="">Todos los clientes</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected((int) ($filters['client_id'] ?? 0) === $client->id)>{{ $client->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                Nave
                <select name="warehouse_id">
                    <option value="">Todas las naves</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected((int) ($filters['warehouse_id'] ?? 0) === $warehouse->id)>{{ $warehouse->filterLabel() }}</option>
                    @endforeach
                </select>
            </label>
            <div class="deca-documents-filter-actions">
                <button type="submit" class="button-primary">Filtrar</button>
                <a href="{{ route('deca.documents') }}" class="button-secondary">Limpiar</a>
            </div>
        </form>

        @if ($errors->any())
            <ul class="deca-documents-errors" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <table class="deca-documents-table" aria-label="Documentos DECA" role="table">
            <colgroup>
                <col class="deca-col-date">
                <col class="deca-col-reference">
                <col class="deca-col-dispatch">
                <col class="deca-col-plate">
                <col class="deca-col-carrier">
                <col>
                <col>
                <col class="deca-col-actions">
            </colgroup>
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col">Fecha</th>
                    <th scope="col">Referencia DECA</th>
                    <th scope="col">Salida</th>
                    <th scope="col">Matrícula</th>
                    <th scope="col">Transportista</th>
                    <th scope="col">Origen</th>
                    <th scope="col">Destino</th>
                    <th scope="col">Acciones</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse ($documents as $document)
                    <tr role="row">
                        <td data-label="Fecha">
                            <time datetime="{{ $document->transport_date->toDateString() }}">{{ $document->transport_date->format('d/m/Y') }}</time>
                        </td>
                        <td data-label="Referencia DECA" class="deca-document-reference">
                            <a href="{{ route('deca.show', $document) }}">{{ $document->number }}</a>
                        </td>
                        <td data-label="Salida" class="deca-document-dispatch">
                            {{ $document->snapshot['dispatch_number'] ?? $document->dispatch?->dispatchNumber() ?? '—' }}
                        </td>
                        <td data-label="Matrícula">{{ $document->snapshot['tractor_plate'] ?? '—' }}</td>
                        <td data-label="Transportista" class="deca-document-carrier">
                            {{ data_get($document->snapshot, 'carrier.name') ?? data_get($document->snapshot, 'carrier.label', '—') }}
                        </td>
                        @foreach (['origin' => 'Origen', 'destination' => 'Destino'] as $field => $label)
                            @php($summary = $addresses[$document->id][$field])
                            <td data-label="{{ $label }}" class="deca-document-address">
                                @if ($summary['locality'])
                                    <strong>{{ $summary['locality'] }}</strong>
                                @endif
                                <span>{{ $summary['address'] }}</span>
                            </td>
                        @endforeach
                        <td class="deca-document-actions">
                            <details>
                                <summary aria-label="Acciones de {{ $document->number }}">Acciones</summary>
                                <ul>
                                    <li><a href="{{ route('deca.show', $document) }}">Ver documento</a></li>
                                    <li><a href="{{ route('deca.download', $document) }}">Descargar PDF</a></li>
                                    @if ($document->dispatch)
                                        <li><a href="{{ route('dispatches.show', $document->dispatch) }}">Ver salida vinculada</a></li>
                                    @endif
                                </ul>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr role="row" class="deca-documents-empty">
                        <td colspan="8">{{ collect($filters)->filter()->isNotEmpty() ? 'No hay documentos para estos filtros.' : 'Todavía no hay documentos.' }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        {{ $documents->links() }}
    </section>
</div>
@endsection
