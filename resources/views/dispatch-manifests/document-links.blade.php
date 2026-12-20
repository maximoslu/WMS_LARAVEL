@if ($issued)
    @if ($dispatch->hasConfirmedLoading() && $dispatch->hasDeliveredLine())
        <small><a href="{{ route('dispatch-manifests.documents.delivery-note', [$clientId, $warehouseId, $dispatch->id]) }}">Albarán PDF</a></small>
    @endif
    @if ($dispatch->decaDocument && auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
        <small><a href="{{ route('dispatch-manifests.documents.deca', [$clientId, $warehouseId, $dispatch->id]) }}">DECA PDF</a></small>
    @endif
@endif
