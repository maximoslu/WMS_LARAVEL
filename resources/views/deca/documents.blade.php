@extends('layouts.dashboard')
@section('title', 'Documentos DECA | MAXIMO WMS')
@section('topbar_title', 'Documentos DECA')
@section('content')
<x-breadcrumbs :items="[['label' => 'DECA', 'href' => route('deca.index')], ['label' => 'Documentos']]" />
<div class="deca-home deca-form-page">
    <header><h1>Documentos DECA</h1><p>Documentos emitidos por el equipo para MAXIMO y Transportes Monge.</p></header>
    <a href="{{ route('deca.create') }}" class="button-primary">Crear DECA manual</a>
    <section class="surface-card deca-fields">
        <form method="get" action="{{ route('deca.documents') }}" class="deca-documents-filters">
            <label class="auth-field">Matrícula <input class="auth-input" name="plate" maxlength="20" value="{{ $filters['plate'] ?? '' }}"></label>
            <label class="auth-field">Transportista <input class="auth-input" name="carrier" maxlength="180" value="{{ $filters['carrier'] ?? '' }}"></label>
            <label class="auth-field">Fecha de transporte <input class="auth-input" type="date" name="date" value="{{ $filters['date'] ?? '' }}"></label>
            <label class="auth-field">Referencia de salida o DECA <input class="auth-input" name="reference" maxlength="60" value="{{ $filters['reference'] ?? '' }}"></label>
            <button type="submit" class="button-primary">Filtrar</button>
            <a href="{{ route('deca.documents') }}" class="button-secondary">Limpiar</a>
        </form>
        <div class="deca-documents-scroll" role="region" aria-label="Documentos DECA" tabindex="0">
            <table class="deca-documents-table">
                <thead>
                    <tr><th scope="col">Fecha</th><th scope="col">Matrícula</th><th scope="col">Transportista</th><th scope="col">Origen</th><th scope="col">Destino</th><th scope="col">Salida</th><th scope="col">Referencia DECA</th><th scope="col">Acciones</th></tr>
                </thead>
                <tbody>
                    @forelse ($documents as $document)
                        <tr>
                            <td><time datetime="{{ $document->transport_date->toDateString() }}">{{ $document->transport_date->format('d/m/Y') }}</time></td>
                            <td>{{ $document->snapshot['tractor_plate'] ?? '—' }}</td>
                            <td>{{ data_get($document->snapshot, 'carrier.name') ?? data_get($document->snapshot, 'carrier.label', '—') }}</td>
                            <td>{{ $document->snapshot['origin'] ?? '—' }}</td>
                            <td>{{ $document->snapshot['destination'] ?? '—' }}</td>
                            <td>{{ $document->snapshot['dispatch_number'] ?? '—' }}</td>
                            <td><strong>{{ $document->number }}</strong></td>
                            <td><a href="{{ route('deca.show', $document) }}" class="button-secondary">Documento y QR</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8">{{ collect($filters)->filter()->isNotEmpty() ? 'No hay documentos para estos filtros.' : 'Todavía no hay documentos.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $documents->links() }}
    </section>
</div>
@endsection
