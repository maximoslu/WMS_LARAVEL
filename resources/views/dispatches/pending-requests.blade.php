@extends('layouts.dashboard')

@section('title', 'Pedidos pendientes | MAXIMO WMS')
@section('topbar_title', 'Pedidos pendientes')

@section('content')
    @if (\App\Services\Stock\GuidedPicking::enabled())
        <p><a class="button-secondary" href="{{ route('picking.index') }}">Preparación guiada</a></p>
    @endif
    @php
        $breadcrumbs = [
            ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
            ['label' => 'Salidas', 'href' => route('dispatches.index')],
            ['label' => 'Pedidos pendientes'],
        ];
    @endphp
    <x-breadcrumbs :items="$breadcrumbs" />

    <section class="surface-card ops-page-header page-header-compact compact-card">
        <div class="ops-page-headline">
            <h2 class="ops-page-title page-title-compact">Pedidos pendientes</h2>
            <span class="ops-page-meta">{{ $requests->total() }} solicitudes</span>
        </div>
        <nav class="inline-actions" aria-label="Filtrar pedidos pendientes">
            <a href="{{ route('dispatches.requests.index') }}" class="{{ $partialOnly ? 'button-secondary' : 'button-primary' }} compact-button" @if (! $partialOnly) aria-current="page" @endif>Todos</a>
            <a href="{{ route('dispatches.requests.index', ['status' => \App\Models\MerchandiseRequest::STATUS_PARTIALLY_FULFILLED]) }}" class="{{ $partialOnly ? 'button-primary' : 'button-secondary' }} compact-button" @if ($partialOnly) aria-current="page" @endif>Parcialmente expedidos</a>
        </nav>
    </section>

    <section class="surface-card stock-table-shell compact-card">
        <div class="data-table-wrap ops-table-scroll" data-pin-first-column="true">
            <table class="data-table table-compact" aria-label="Pedidos pendientes">
                <thead>
                    <tr>
                        <th>Solicitud</th>
                        <th>Cliente</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th class="ops-table-quantity">Progreso en unidades</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $merchandiseRequest)
                        @php
                            $row = $progressByOrder[$merchandiseRequest->id];
                            $openDispatch = $merchandiseRequest->openDispatch;
                            $latestDispatch = $merchandiseRequest->dispatch;
                            $canContinue = $merchandiseRequest->status === \App\Models\MerchandiseRequest::STATUS_PARTIALLY_FULFILLED && $row['pending_units'] > 0;
                        @endphp
                        <tr>
                            <td><strong>{{ $merchandiseRequest->referenceCode() }}</strong></td>
                            <td>{{ $merchandiseRequest->client?->name ?? 'Sin cliente' }}</td>
                            <td>{{ $merchandiseRequest->submittedAt()?->format('d/m/Y H:i') }}</td>
                            <td><span class="status-badge merchandise-request-status merchandise-request-status--{{ $merchandiseRequest->status }}">{{ $merchandiseRequest->statusLabel() }}</span></td>
                            <td class="ops-table-quantity">
                                <strong>{{ number_format($row['served_units'], 0, ',', '.') }} de {{ number_format($row['target_units'], 0, ',', '.') }} expedidas</strong><br>
                                <small>
                                    {{ number_format($row['pending_units'], 0, ',', '.') }} pendientes de expedir
                                    @if ($row['reserved_units'] > 0)
                                        · {{ number_format($row['reserved_units'], 0, ',', '.') }} reservadas
                                    @endif
                                    @if ($row['prepared_units'] !== null)
                                        · {{ number_format($row['prepared_units'], 0, ',', '.') }} preparadas
                                    @endif
                                    @if ($row['delivered_shipments'] > 0)
                                        · {{ $row['delivered_shipments'] }} {{ $row['delivered_shipments'] === 1 ? 'viaje entregado' : 'viajes entregados' }}
                                    @endif
                                </small>
                            </td>
                            <td>
                                <div class="inline-actions action-buttons">
                                    <a href="{{ route('dispatches.requests.show', $merchandiseRequest) }}" class="{{ $canContinue ? 'button-primary' : 'button-secondary' }} compact-button btn-table">{{ $canContinue ? 'Continuar pedido' : 'Ver pedido' }}</a>
                                    @if ($openDispatch && (int) $openDispatch->client_id === (int) $merchandiseRequest->client_id)
                                        <a href="{{ route('dispatches.show', $openDispatch) }}" class="button-secondary compact-button btn-table">Abrir salida {{ $openDispatch->dispatchNumber() }}</a>
                                    @elseif ($latestDispatch && (int) $latestDispatch->client_id === (int) $merchandiseRequest->client_id)
                                        <a href="{{ route('dispatches.show', $latestDispatch) }}" class="button-secondary compact-button btn-table">Ver salida {{ $latestDispatch->dispatchNumber() }}</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">{{ $partialOnly ? 'No hay pedidos parcialmente expedidos.' : 'No hay pedidos pendientes.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($requests->hasPages())
        <div class="pagination-card surface-card compact-card">
            {{ $requests->links() }}
        </div>
    @endif
@endsection
