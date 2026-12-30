<section id="historico-expediciones" class="manifest-card manifest-board-section" aria-labelledby="historico-expediciones-titulo">
    <h2 id="historico-expediciones-titulo">Histórico de salidas y expediciones</h2>
    <div class="manifest-table-wrap" role="region" aria-label="Histórico de salidas y expediciones" tabindex="0">
        <table class="manifest-table manifest-board-table manifest-history-table">
            <thead><tr><th scope="col">Fecha y hora</th><th scope="col">Salida y pedido</th><th scope="col">Cliente y nave</th><th scope="col">Destino</th>
                <th scope="col">Cantidades</th><th scope="col">Transporte</th><th scope="col">Estado</th><th scope="col">Documentos</th></tr></thead>
            <tbody>
                @forelse ($history as $dispatch)
                    @php
                        $manifest = $dispatch->manifestShipment?->manifest;
                        $warehouseId = $dispatch->board_warehouse_id;
                        $hasScope = $operatingScopes->has($dispatch->client_id.'-'.$warehouseId);
                        $maySeeDetails = $hasScope || (auth()->user()->isSuperAdmin() && auth()->user()->client_id === null);
                        $deca = \App\Services\GoodsDispatches\TransportDispatchLookup::linkedDeca($dispatch);
                        $validLink = $dispatch->decaDocument === null || $deca !== null;
                        $date = $dispatch->board_date === null ? null : \Illuminate\Support\Carbon::parse($dispatch->board_date)->timezone('Europe/Madrid');
                        $confirmedLoading = $dispatch->hasConfirmedLoading();
                        $units = $dispatch->board_units ?? ($confirmedLoading ? $dispatch->loadedUnitsCount() : null);
                        $plate = $manifest?->vehicle_plate ?? ($deca?->snapshot['tractor_plate'] ?? ($dispatch->transport_data['tractor_plate'] ?? null));
                        $destination = $deca?->snapshot['destination'] ?? $dispatch->effectiveDeliveryAddress();
                    @endphp
                    <tr>
                        <td data-label="Fecha y hora">
                            @if ($date)
                                <time datetime="{{ $date->toIso8601String() }}">{{ $date->format('d/m/Y H:i') }}</time>
                            @else
                                Sin acreditar
                            @endif
                        </td>
                        <td data-label="Salida y pedido">
                            @if ($maySeeDetails && $validLink)
                                <a class="manifest-document-reference" href="{{ route('dispatches.show', $dispatch) }}">{{ $dispatch->dispatchNumber() }}</a>
                            @else
                                <strong>{{ $dispatch->dispatchNumber() }}</strong>
                            @endif
                            @if ($dispatch->merchandiseRequest)
                                <small>{{ $dispatch->merchandiseRequest->referenceCode() }} · {{ $dispatch->shipmentLabel() }}</small>
                            @endif
                        </td>
                        <td data-label="Cliente y nave">
                            {{ $dispatch->client->name }}
                            <small>{{ $dispatch->board_warehouse_name ?? ($dispatch->board_warehouse_count > 1 ? 'Varias naves' : 'Nave sin acreditar') }}</small>
                        </td>
                        <td data-label="Destino"><span class="manifest-board-destination" title="{{ $destination }}">{{ $destination ?: 'Sin destino acreditado' }}</span></td>
                        <td data-label="Cantidades">
                            {{ $units === null ? 'Sin acreditar' : number_format((int) $units, 0, ',', '.').' uds.' }}
                            @if ($confirmedLoading)
                                <small>{{ number_format($dispatch->loadedPalletsCount(), 0, ',', '.') }} palés</small>
                            @endif
                        </td>
                        <td data-label="Transporte">
                            {{ \App\Support\TransportMode::label($dispatch->transport_mode ?? $manifest?->transportService?->mode, $dispatch->camion_propio) }}
                            @if ($plate)
                                <small>
                                    @if ($manifest && $hasScope)
                                        <a href="{{ route('dispatch-manifests.show', $manifest) }}">{{ $plate }}</a>
                                    @else
                                        {{ $plate }}
                                    @endif
                                </small>
                            @endif
                        </td>
                        <td data-label="Estado"><span class="manifest-pill">{{ $dispatch->manifestShipment?->delivered_at ? 'Entregada' : $dispatch->statusLabel() }}</span></td>
                        <td data-label="Documentos">
                            @if ($hasScope && ($manifest !== null || $dispatch->hasStockApplied()))
                                @include('dispatch-manifests.document-links', ['clientId' => $dispatch->client_id, 'warehouseId' => $warehouseId, 'issued' => true])
                            @elseif ($maySeeDetails && $validLink)
                                <a href="{{ route('dispatches.show', $dispatch) }}">Ver salida</a>
                            @else
                                <small>Consulta restringida al ámbito operativo</small>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="manifest-board-empty" colspan="8">No hay salidas confirmadas para estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $history->links() }}
</section>
