<ul class="order-operation-list" aria-labelledby="order-lines-title">
    @forelse ($detail['lines'] as $row)
        @php
            $line = $row['request_line'];
            $progress = $detail['progress']['lines'][$line->id];
        @endphp
        <li class="order-operation-line">
            <div>
                <strong>{{ $line->item?->sku ?? 'Artículo eliminado' }}</strong>
                <p>{{ $line->item?->description }}</p>
                <small>{{ $line->lineTypeLabel() }}{{ $line->isPeakLine() && $line->stock_peak_index ? ' '.$line->stock_peak_index : '' }} · {{ $line->unitsLabel() }}</small>
                @if ($line->fill_truck)
                    <span class="wms-line-type-pill wms-line-type-pill--peak">PARA RELLENAR CAMION</span>
                @endif
            </div>
            <dl class="order-operation-grid">
                <div>
                    <dt>Solicitadas</dt>
                    <dd>{{ number_format($line->requestedUnitsTotal(), 0, ',', '.') }} uds.</dd>
                    <small>{{ $line->requestedQuantityLabel() }}</small>
                    @if ($line->requiredUnits())
                        <small>{{ $line->requiredUnitsLabel() }}</small>
                    @endif
                    @if (isset($line->logistics_authorization['authorized_units']) && $progress['target_units'] !== ($line->requiredUnits() ?? $progress['requested_units']))
                        <small>Objetivo autorizado: {{ number_format($progress['target_units'], 0, ',', '.') }} uds.</small>
                    @endif
                </div>
                <div><dt>Reservadas</dt><dd>{{ number_format($progress['reserved_units'], 0, ',', '.') }} uds.</dd></div>
                <div><dt>Preparadas</dt><dd>{{ $progress['prepared_units'] === null ? 'Sin registro' : number_format($progress['prepared_units'], 0, ',', '.').' uds.' }}</dd></div>
                <div><dt>Expedidas</dt><dd>{{ number_format($progress['served_units'], 0, ',', '.') }} uds.</dd></div>
                <div><dt>{{ $progress['unserved_units'] > 0 ? 'Sin servir' : 'Pendientes' }}</dt><dd>{{ number_format($progress['unserved_units'] ?: $progress['pending_units'], 0, ',', '.') }} uds.</dd></div>
            </dl>
            @if (filled($line->lot) || filled($line->destination_location) || $row['locations']->isNotEmpty() || $row['actual_lots']->isNotEmpty() || $row['requested_location'])
                <div class="order-operation-trace">
                    @if (filled($line->lot)) <small>Lote solicitado {{ $line->lot }}</small> @endif
                    @if (filled($line->destination_location)) <small>Destino {{ $line->destination_location }}</small> @endif
                    @if ($row['actual_lots']->isNotEmpty()) <small>Lotes de carga {{ $row['actual_lots']->join(', ') }}</small> @endif
                    @if ($row['requested_location']) <small>Ubicación vinculada al pedido {{ $row['requested_location'] }}</small> @endif
                    @foreach ($row['locations'] as $location)
                        <small>{{ $location['location'] }}{{ filled($location['lot'] ?? null) ? ' · Lote '.$location['lot'] : '' }}</small>
                    @endforeach
                </div>
            @endif
        </li>
    @empty
        <li>El pedido aún no tiene líneas.</li>
    @endforelse
</ul>
