<section id="en-curso-expediciones" class="manifest-card manifest-board-section" aria-labelledby="en-curso-expediciones-titulo">
    <h2 id="en-curso-expediciones-titulo">En curso</h2>
    <div class="manifest-table-wrap" role="region" aria-label="Manifiestos por vehículo" tabindex="0">
        <table class="manifest-table manifest-board-table">
            <thead><tr><th scope="col">Vehículo y servicio</th><th scope="col">Salidas</th><th scope="col">Corte local</th><th scope="col">Lecturas</th></tr></thead>
            <tbody>
                @forelse ($manifests as $manifest)
                    @php
                        $mayOpen = $operatingScopes->has($manifest->client_id.'-'.$manifest->warehouse_id);
                        $status = $manifest->signed_at !== null ? 'Cargada' : ($manifest->verified_count > 0 ? 'Carga en curso' : 'Pendiente de carga');
                        $waiting = $manifest->pending_departure_count > 0;
                    @endphp
                    <tr>
                        <td data-label="Vehículo">
                            @if ($mayOpen)
                                <a href="{{ route('dispatch-manifests.show', $manifest) }}">{{ $manifest->vehicle_plate }}</a>
                            @else
                                <strong>{{ $manifest->vehicle_plate }}</strong>
                            @endif
                            <small>{{ $manifest->transportService->service }} · {{ $manifest->transportService->zone }}</small>
                            <small>{{ $clients[$manifest->client_id] ?? 'Cliente histórico' }} · {{ $manifest->transportService->warehouse->name }}</small>
                        </td>
                        <td data-label="Salidas">
                            @if ($manifest->shipments_count === 0)
                                <small>Sin salida asignada</small>
                            @elseif ($reference !== '' || filled($filters['stage'] ?? null))
                                @foreach ($manifest->shipments as $shipment)
                                    @php
                                        $departure = $shipment->dispatch;
                                        $order = $departure->merchandiseRequest;
                                    @endphp
                                    <div class="manifest-board-assignment">
                                        @if ($mayOpen)
                                            <a class="manifest-document-reference" href="{{ route('dispatches.show', $departure) }}">{{ $departure->dispatchNumber() }}</a>
                                        @else
                                            <strong>{{ $departure->dispatchNumber() }}</strong>
                                        @endif
                                        @if ($order?->client_id === $departure->client_id)
                                            <small>{{ $order->referenceCode() }} · {{ $departure->shipmentLabel() }}</small>
                                        @endif
                                        <small>{{ $states[$departure->status === \App\Models\GoodsDispatch::STATUS_CANCELLED ? 'cancelled' :
                                            ($shipment->delivered_at ? 'delivered' : ($departure->sent_at ? 'sent' : ($manifest->signed_at ? 'loaded' :
                                            ($shipment->units->contains(fn ($unit) => $unit->verified_at !== null) ? 'loading' : 'prepared'))))] }}</small>
                                    </div>
                                @endforeach
                            @else
                                {{ $manifest->shipments_count }}
                            @endif
                        </td>
                        <td data-label="Corte local">
                            {{ $manifest->cutoff_at?->setTimezone($manifest->transportService->timezone)->format('d/m/Y H:i') ?? 'Sin datos' }}
                            @if ($waiting && $manifest->cutoff_at?->isPast())
                                <small class="manifest-risk">Corte vencido</small>
                            @elseif ($waiting && $manifest->cutoff_at?->lte(now()->addHour()))
                                <small class="manifest-risk">Corte en {{ (int) ceil(now()->diffInMinutes($manifest->cutoff_at, false)) }} min</small>
                            @endif
                        </td>
                        <td data-label="Lecturas">{{ $manifest->verified_count }} / {{ $manifest->units_count }}<small>{{ $status }}</small></td>
                    </tr>
                @empty
                    <tr><td class="manifest-board-empty" colspan="4">No hay manifiestos para estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $manifests->links() }}
</section>
