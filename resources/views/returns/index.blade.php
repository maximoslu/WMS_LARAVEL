@extends('layouts.dashboard')

@section('title', ($quality ? 'Inspecciones de calidad' : 'Devoluciones').' | MAXIMO WMS')
@section('topbar_title', $quality ? 'INSPECCIONES DE CALIDAD' : 'DEVOLUCIONES')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Inventario', 'href' => route('stock.inventory.index')], ['label' => $quality ? 'Inspecciones de calidad' : 'Devoluciones']]" />
    <div class="wms-list-page">
        <section class="surface-card wms-list-header">
            <div class="wms-list-heading">
                <div class="wms-list-title-row"><h2>{{ $quality ? 'Inspecciones de calidad' : 'Devoluciones' }}</h2></div>
                <p class="wms-list-subtitle">{{ $quality ? 'Mercancía pendiente de inspección, decisión o liberación.' : 'Solicitudes, llegadas, decisiones y seguimiento por expedición.' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a class="button-secondary" href="{{ route($quality ? 'returns.index' : 'returns.quality') }}">{{ $quality ? 'Ver devoluciones' : 'Ver inspecciones' }}</a>
                <a class="button-primary" href="{{ route('returns.create') }}">Nueva devolución</a>
            </div>
        </section>

        <section class="surface-card p-4">
            <h3 class="text-lg font-semibold">{{ $quality ? 'Inspección de devoluciones' : 'Expedientes' }}</h3>
            @unless ($quality)
                <form class="flex flex-wrap items-end gap-3 mt-2 mb-4">
                    <label class="auth-field"><span>Estado</span><select name="state" class="auth-input">
                        <option value="">Todos los estados</option>
                        @foreach (\App\Models\ReturnCase::STATES as $key => $label)
                            <option value="{{ $key }}" @selected(request('state') === $key)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    <button class="button-secondary">Filtrar</button>
                </form>
            @endunless
            <div class="data-table-wrap">
                <table class="data-table table-compact">
                    <thead><tr><th>Referencia</th><th>Cliente y nave</th><th>Expedición</th><th>Estado</th><th>Pendientes</th></tr></thead>
                    <tbody>
                        @forelse ($cases as $case)
                            <tr>
                                <td><a class="underline" href="{{ route('returns.show', $case) }}">DEV-{{ $case->id }}</a>
                                    @if ($case->external_reference) <small class="block">{{ $case->external_reference }}</small> @endif</td>
                                <td>{{ $case->client?->name ?? 'Propietario por identificar' }}<small class="block">{{ $case->warehouse->name }}</small></td>
                                <td>{{ $case->dispatch?->dispatchNumber() ?? 'Sin vincular' }}</td>
                                <td>{{ \App\Models\ReturnCase::STATES[$case->state] }}
                                    @if ($quality && $case->state === 'closed') <small class="block">Retención abierta</small> @endif
                                </td>
                                <td>{{ $case->awaiting_count }} de {{ $case->lines_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">No hay expedientes en esta vista.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $cases->links() }}
        </section>

        @if ($quarantine)
            <section class="surface-card p-4">
                <h3 class="text-lg font-semibold">Cuarentenas de entradas</h3>
                <div class="data-table-wrap">
                    <table class="data-table table-compact">
                        <thead><tr><th>Albarán</th><th>Cliente y artículo</th><th>Unidades</th><th>Motivo</th><th>Estado</th></tr></thead>
                        <tbody>
                            @forelse ($quarantine as $hold)
                                <tr>
                                    <td><a class="underline" href="{{ route('goods-receipts.show', $hold->receipt) }}">{{ $hold->receipt->receipt_number ?? 'Entrada #'.$hold->goods_receipt_id }}</a></td>
                                    <td>{{ $hold->receipt->client->name }} · {{ $hold->receiptLine->sku }}</td><td>{{ $hold->quantity_units }}</td>
                                    <td>{{ $hold->reason }}</td><td>{{ $hold->status === 'pending' ? 'Pendiente de admisión' : 'Retenida' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5">No hay cuarentenas abiertas en tu ámbito.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $quarantine->links() }}
            </section>
        @endif
    </div>
@endsection
