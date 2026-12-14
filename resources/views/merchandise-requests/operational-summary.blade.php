<section class="surface-card compact-card order-operation-card" aria-labelledby="order-summary-title">
    <h3 id="order-summary-title">Resumen operativo</h3>
    <dl class="order-operation-grid">
        <div>
            <dt>Solicitadas</dt>
            <dd>{{ number_format($detail['requested_units'], 0, ',', '.') }} uds.</dd>
            <small>{{ $merchandiseRequest->requestedPalletsCount() }} palés · {{ $merchandiseRequest->requestedPeaksCount() }} picos</small>
        </div>
        @foreach (['prepared' => 'Preparadas en salidas abiertas', 'sent' => 'Expedidas'] as $quantity => $label)
            @php($composition = $detail[$quantity])
            <div>
                <dt>{{ $label }}</dt>
                <dd>{{ $composition['units'] === null ? ($quantity === 'sent' && $detail['shipments']->where('sent', true)->isEmpty() ? '0 uds.' : 'Sin registro') : number_format($composition['units'], 0, ',', '.').' uds.' }}</dd>
                @if ($composition['units'] !== null)
                    <small>{{ $composition['pallets'] }} palés · {{ number_format($composition['peak_units'], 0, ',', '.') }} uds. en picos</small>
                @endif
            </div>
        @endforeach
        <div>
            <dt>{{ $merchandiseRequest->remainder_closed_at ? 'Sin servir al cierre' : 'Pendientes de expedir' }}</dt>
            <dd>{{ number_format($detail['pending_units'], 0, ',', '.') }} uds.</dd>
            @if ($merchandiseRequest->remainder_closed_at)
                <small>Remanente cerrado</small>
            @elseif ($merchandiseRequest->cancelled_at)
                <small>Pedido cancelado</small>
            @endif
        </div>
    </dl>
</section>
