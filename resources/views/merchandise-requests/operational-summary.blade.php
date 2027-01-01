@php($progress = $detail['progress'])
<section class="surface-card compact-card order-operation-card" aria-labelledby="order-summary-title">
    <h3 id="order-summary-title">Resumen operativo</h3>
    <dl class="order-operation-grid">
        <div>
            <dt>Solicitadas</dt>
            <dd>{{ number_format($progress['requested_units'], 0, ',', '.') }} uds.</dd>
            <small>{{ $merchandiseRequest->requestedPalletsCount() }} palés · {{ $merchandiseRequest->requestedPeaksCount() }} picos</small>
            @if ($progress['target_units'] !== $progress['requested_units'])
                <small>Objetivo de servicio: {{ number_format($progress['target_units'], 0, ',', '.') }} uds.</small>
            @endif
        </div>
        <div class="order-operation-reserved">
            <dt>Reservadas vigentes</dt>
            <dd>{{ number_format($progress['reserved_units'], 0, ',', '.') }} uds.</dd>
        </div>
        <div class="order-operation-prepared">
            <dt>Preparadas en salidas abiertas</dt>
            <dd>{{ $progress['prepared_units'] === null ? 'Sin registro' : number_format($progress['prepared_units'], 0, ',', '.').' uds.' }}</dd>
        </div>
        <div class="order-operation-shipped">
            <dt>Expedidas</dt>
            <dd>{{ number_format($progress['served_units'], 0, ',', '.') }} uds.</dd>
            @if ($progress['sent_shipments'] > 0)
                <small>{{ $progress['sent_shipments'] }} {{ $progress['sent_shipments'] === 1 ? 'viaje expedido' : 'viajes expedidos' }}</small>
            @endif
        </div>
        <div @class(['order-operation-shortfall' => $progress['unserved_units'] > 0])>
            <dt>{{ $progress['unserved_units'] > 0 ? 'Sin servir al cierre' : 'Pendientes de expedir' }}</dt>
            <dd>{{ number_format($progress['unserved_units'] ?: $progress['pending_units'], 0, ',', '.') }} uds.</dd>
            @if ($merchandiseRequest->remainder_closed_at)
                <small>Remanente cerrado</small>
            @elseif ($merchandiseRequest->cancelled_at)
                <small>Pedido cancelado</small>
            @endif
        </div>
        @if ($progress['sent_shipments'] > 0)
            <div>
                <dt>Entregas confirmadas</dt>
                <dd>{{ $progress['delivered_shipments'] }} de {{ $progress['sent_shipments'] }} viajes</dd>
            </div>
        @endif
    </dl>
    <x-shipment-progress :progress="$progress" class="order-detail-progress" />
    @if (! $isClient && filled($merchandiseRequest->remainder_close_reason))
        <p>Motivo del cierre con unidades sin servir · {{ $merchandiseRequest->remainder_close_reason }}</p>
    @endif
    @if ($progress['reserved_units'] > 0 && $progress['prepared_units'] > 0)
        <p>Una unidad preparada puede seguir reservada hasta la expedición.</p>
    @endif
</section>
