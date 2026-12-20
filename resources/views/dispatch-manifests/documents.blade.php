<section class="manifest-card" aria-labelledby="transport-documents-title">
    <h2 id="transport-documents-title" class="manifest-documents-title">Buscar albaranes de salida</h2>
    <form class="manifest-filters" method="GET" action="{{ route('dispatch-manifests.index') }}#transport-documents-title">
        <input type="hidden" name="scope" value="{{ $scope['key'] }}">
        @if ($load !== null)
            <input type="hidden" name="carga" value="{{ $load }}">
        @endif
        <label for="transport-document-reference">Código de pedido o de salida
            <input id="transport-document-reference" name="referencia" value="{{ $reference }}" placeholder="SOL-000001 o SAL-000001" maxlength="60" required>
        </label>
        <button type="submit" class="manifest-button">Buscar</button>
        @if ($reference !== '')
            <a class="manifest-button manifest-button--secondary" href="{{ route('dispatch-manifests.index', ['scope' => $scope['key'], 'carga' => $load]) }}#transport-documents-title">Limpiar</a>
        @endif
    </form>
    @if ($documents !== null)
        @if ($documents->isEmpty())
            <p class="manifest-muted">No se han encontrado albaranes para esta referencia en el cliente y la nave seleccionados.</p>
        @else
            <div class="manifest-table-wrap" role="region" aria-label="Albaranes encontrados" tabindex="0">
                <table class="manifest-table manifest-documents-table">
                    <thead><tr><th scope="col">Salida y pedido</th><th scope="col">Estado</th><th scope="col">Unidades</th><th scope="col">Documentos</th></tr></thead>
                    <tbody>
                        @foreach ($documents as $dispatch)
                            @php
                                $manifest = $dispatch->manifestShipment?->manifest;
                                $issued = in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_SENT, \App\Models\GoodsDispatch::STATUS_COMPLETED], true);
                            @endphp
                            <tr>
                                <td>
                                    @if ($dispatch->decaDocument === null || \App\Services\GoodsDispatches\TransportDispatchLookup::linkedDeca($dispatch) !== null)
                                        <a class="manifest-document-reference" href="{{ route('dispatches.show', $dispatch) }}">{{ $dispatch->dispatchNumber() }}</a>
                                    @else
                                        <strong>{{ $dispatch->dispatchNumber() }}</strong>
                                    @endif
                                    @if ($dispatch->merchandiseRequest)
                                        <small><a class="manifest-document-reference" href="{{ route('dispatches.requests.show', $dispatch->merchandiseRequest) }}">{{ $dispatch->merchandiseRequest->referenceCode() }}</a> · {{ $dispatch->shipmentLabel() }}</small>
                                    @endif
                                </td>
                                <td>
                                    <span class="manifest-pill">{{ $dispatch->manifestShipment?->stage() ?? ($issued ? 'Expedido' : 'Preparado') }}</span>
                                    @if ($manifest)
                                        <small><a href="{{ route('dispatch-manifests.show', $manifest) }}">{{ $manifest->vehicle_plate }}</a></small>
                                    @else
                                        <small>{{ \App\Support\TransportMode::label($dispatch->transport_mode, (bool) $dispatch->camion_propio) }}</small>
                                    @endif
                                </td>
                                <td>{{ $dispatch->loadedUnitsCount() }}</td>
                                <td>
                                    @include('dispatch-manifests.document-links', ['clientId' => $scope['client_id'], 'warehouseId' => $scope['warehouse_id']])
                                    @unless ($issued)
                                        <small>Albarán disponible al expedir</small>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $documents->fragment('transport-documents-title')->links() }}
        @endif
    @endif
</section>
