@extends('layouts.dashboard')

@section('title', 'Avisos de entrada | MAXIMO WMS')
@section('topbar_title', 'Avisos de entrada')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Entradas', 'href' => route('goods-receipts.index')], ['label' => 'Avisos de entrada']]" />
    <div class="wms-list-page">
        <section class="surface-card compact-card wms-list-header">
            <div class="wms-list-heading">
                <h2 class="ops-page-title page-title-compact">Avisos de entrada</h2>
            </div>
            <div class="wms-list-actions">
                <a class="button-secondary compact-button" href="{{ route('inbound-notices.alerts.index', $clientId ? ['client_id' => $clientId] : []) }}">Alertas de recepción</a>
                <a class="button-primary compact-button" href="{{ route('inbound-notices.create', $clientId ? ['client_id' => $clientId] : []) }}">Nuevo aviso</a>
            </div>
        </section>

        <section class="surface-card compact-card p-4 sm:p-5">
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <label class="auth-field"><span>Cliente</span>
                    <select class="auth-input" name="client_id">
                        <option value="">Todos los autorizados</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected($clientId === $client->id)>{{ $client->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button-secondary compact-button" type="submit">Filtrar</button>
            </form>
            <div class="overflow-x-auto mt-4">
                <table class="data-table w-full">
                    <thead>
                        <tr><th>Aviso</th><th>Cliente</th><th>Nave</th><th>Fecha prevista</th><th>Proveedor</th><th>Booking</th><th>Albaranes</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($notices as $notice)
                            <tr>
                                <td><a class="table-link" href="{{ route('inbound-notices.show', $notice) }}">{{ $notice->referenceCode() }}</a></td>
                                <td>{{ $notice->client->name }}</td>
                                <td>{{ $notice->warehouse->code }}</td>
                                <td>{{ $notice->expected_on?->format('d/m/Y') ?? '—' }}</td>
                                <td>{{ $notice->supplier?->name ?? '—' }}</td>
                                <td>{{ $notice->booking?->referenceCode() ?? '—' }}</td>
                                <td>{{ $notice->receipts_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7">No hay avisos para el ámbito seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $notices->links() }}
        </section>
    </div>
@endsection
