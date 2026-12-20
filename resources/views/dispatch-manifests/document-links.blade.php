@if ($issued)
    @if ($dispatch->hasConfirmedLoading() && $dispatch->hasDeliveredLine())
        <small><a href="{{ route('dispatch-manifests.documents.delivery-note', [$clientId, $warehouseId, $dispatch->id]) }}">Albarán PDF</a></small>
    @else
        <small>Albarán no disponible</small>
    @endif
    @if ($dispatch->decaDocument && auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
        @if (\App\Services\GoodsDispatches\TransportDispatchLookup::linkedDeca($dispatch) !== null)
            <small><a href="{{ route('dispatch-manifests.documents.deca', [$clientId, $warehouseId, $dispatch->id]) }}">DECA PDF</a></small>
        @else
            <small>Vínculo DECA sin acreditar</small>
        @endif
    @endif
@endif
