@php($hasShipmentNotes = $detail['shipments']->contains(fn ($shipment) => $shipment['actual']->contains(fn ($line) => $line->is_extra_line || $line->source_request_line_id === null || (! $isClient && filled($line->loading_notes)))))
<details class="surface-card compact-card order-detail-disclosure" @if ($hasShipmentNotes) open @endif>
    <summary><strong>Expediciones</strong> <small>{{ $detail['progress']['sent_shipments'] }} expedidas · {{ $detail['shipments']->count() }} en total</small></summary>
    <div class="order-detail-disclosure-body" id="order-shipments-title">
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
    </div>
</details>

@php($documented = $detail['shipments']->filter(fn ($row) => $row['delivery_note'] || (! $isClient && $row['dispatch']->decaDocument)))
<details class="surface-card compact-card order-detail-disclosure">
    <summary><strong>Documentación</strong> <small>{{ $documented->isEmpty() ? 'Sin albaranes'.($isClient ? '' : ' ni DECA') : $documented->count().' salidas con documentos' }}@unless ($isClient || $merchandiseRequest->isDraft()) · Preparación imprimible@endunless</small></summary>
    <div class="order-detail-disclosure-body" id="order-documents-title">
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
    </div>
</details>

<details class="surface-card compact-card order-detail-disclosure">
    <summary><strong>Cronología</strong> <small>{{ count($detail['timeline']) }} movimientos</small></summary>
    <div class="order-detail-disclosure-body" id="order-timeline-title">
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
    </div>
</details>
