@php
    $document = $dispatch->decaDocument;
    $origin = $document ? ($document->snapshot['origin'] ?? null) : config('deca.dispatch.origin');
    $destination = $document ? ($document->snapshot['destination'] ?? null) : $dispatch->effectiveDeliveryAddress();
    $missingAddress = $document ? 'Sin dato' : 'Dirección pendiente';
@endphp

<dl class="order-deca-summary">
    <div>
        <dt>Origen</dt>
        <dd>{{ $origin ?: $missingAddress }}</dd>
    </div>
    <div>
        <dt>Destino</dt>
        <dd>{{ $destination ?: $missingAddress }}</dd>
    </div>
    <div>
        <dt>Estado documental</dt>
        <dd>{{ $document ? 'Emitido · '.$document->number : 'Pendiente de emisión' }}</dd>
    </div>
</dl>
