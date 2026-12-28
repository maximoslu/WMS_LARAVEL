<section class="surface-card compact-card order-operation-card" aria-labelledby="order-shipments-title">
    <h3 id="order-shipments-title">Expediciones</h3>
    <ul class="order-operation-list">
        @forelse ($detail['shipments'] as $shipment)
            @php($associated = $shipment['dispatch'])
            <li class="order-operation-record">
                <div>
                    <strong>{{ $associated->dispatchNumber() }}</strong>
                    <small>{{ $associated->shipmentLabel() }}</small>
                </div>
                <span>{{ $shipment['delivered_at'] !== null ? 'Entregado' : $associated->statusLabel() }}</span>
                @if ($shipment['units'] !== null)
                    <span>{{ number_format($shipment['units'], 0, ',', '.') }} uds. {{ $shipment['sent'] ? 'expedidas' : 'preparadas' }}</span>
                @endif
                @if ($associated->sent_at)
                    <time datetime="{{ $associated->sent_at->toAtomString() }}">{{ $associated->sent_at->timezone(config('app.business_timezone', 'Europe/Madrid'))->format('d/m/Y H:i') }}</time>
                @endif
                @if ($shipment['delivered_at'] !== null)
                    <small>Entrega confirmada {{ $shipment['delivered_at']->timezone(config('app.business_timezone', 'Europe/Madrid'))->format('d/m/Y H:i') }}</small>
                @endif
                @unless ($isClient)
                    <a class="button-secondary compact-button" href="{{ route('dispatches.show', $associated) }}">Ver salida {{ $associated->dispatchNumber() }}</a>
                    @if ($shipment['transport_url'])
                        <a href="{{ $shipment['transport_url'] }}">Ver transporte</a>
                    @endif
                @endunless
                @foreach ($shipment['actual'] as $actualLine)
                    @if ($actualLine->is_extra_line || $actualLine->source_request_line_id === null || (! $isClient && filled($actualLine->loading_notes)))
                        <div class="order-operation-record-note">
                            <strong>{{ $actualLine->sku }}</strong>
                            {{ $actualLine->is_extra_line ? ' · Carga adicional' : ($actualLine->source_request_line_id === null ? ' · Carga sin línea de pedido vinculada' : '') }}
                            · {{ number_format($actualLine->loadedUnitsTotal(), 0, ',', '.') }} uds.
                            @unless ($isClient)
                                @if (filled($actualLine->loading_notes))
                                    <small>{{ $actualLine->loading_notes }}</small>
                                @endif
                            @endunless
                        </div>
                    @endif
                @endforeach
            </li>
        @empty
            <li>El pedido aún no tiene salidas asociadas.</li>
        @endforelse
    </ul>
</section>

<section class="surface-card compact-card order-operation-card" aria-labelledby="order-documents-title">
    <h3 id="order-documents-title">Documentación</h3>
    @php($documented = $detail['shipments']->filter(fn ($row) => $row['delivery_note'] || (! $isClient && $row['dispatch']->decaDocument)))
    <ul class="order-operation-list">
        @unless ($isClient || $merchandiseRequest->isDraft())
            <li><a href="{{ route('merchandise-requests.preparation-pdf', $merchandiseRequest) }}" target="_blank" rel="noopener noreferrer">Imprimir preparación</a></li>
        @endunless
        @foreach ($documented as $shipment)
            @php($associated = $shipment['dispatch'])
            <li class="order-operation-record">
                <strong>{{ $associated->dispatchNumber() }}</strong>
                @if ($shipment['delivery_note'])
                    <a href="{{ route($isClient ? 'client-goods-receipts.dispatches.download' : 'dispatches.delivery-note', $associated) }}" target="_blank" rel="noopener noreferrer">Albarán {{ $associated->dispatchNumber() }}</a>
                @endif
                @if (! $isClient && $associated->decaDocument)
                    <a href="{{ route('deca.show', $associated->decaDocument) }}">Ver DECA</a>
                    <a href="{{ route('deca.download', $associated->decaDocument) }}" target="_blank" rel="noopener noreferrer">Descargar DECA</a>
                @endif
            </li>
        @endforeach
        @if ($documented->isEmpty())
            <li>Aún no hay albaranes{{ $isClient ? '' : ' ni DECA' }} disponibles.</li>
        @endif
    </ul>
</section>

<section class="surface-card compact-card order-operation-card" aria-labelledby="order-timeline-title">
    <h3 id="order-timeline-title">Cronología</h3>
    @if (! $isClient && filled($merchandiseRequest->remainder_close_reason))
        <p>Motivo del cierre con unidades sin servir · {{ $merchandiseRequest->remainder_close_reason }}</p>
    @endif
    <ol class="order-operation-list">
        @forelse ($detail['timeline'] as $entry)
            <li class="order-operation-record">
                <strong>{{ $entry['label'] }}</strong>
                @if ($entry['reference']) <span>{{ $entry['reference'] }}</span> @endif
                <time datetime="{{ $entry['date']->toAtomString() }}">{{ $entry['date']->timezone(config('app.business_timezone', 'Europe/Madrid'))->format('d/m/Y H:i') }}</time>
                @if ($entry['actor']) <span>{{ $entry['actor'] }}</span> @endif
            </li>
        @empty
            <li>Sin fechas registradas.</li>
        @endforelse
    </ol>
</section>
