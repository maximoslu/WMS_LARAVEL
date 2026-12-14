@php($pickingLocationSummaries = $line->pickingLocationSummaries())

<div class="wms-picking-location-list">
    <strong>Ubicación de recogida</strong>
    @forelse ($pickingLocationSummaries as $pickingSummary)
        <span>
            Recoger en: {{ $pickingSummary['location'] }}
            @if (filled($pickingSummary['lot'] ?? null))
                · Lote {{ $pickingSummary['lot'] }}
            @endif
            @if ($pickingSummary['quantity'])
                · {{ $pickingSummary['quantity'] }}
            @endif
        </span>
    @empty
        <span>Pendiente de asignar ubicación</span>
    @endforelse
    @foreach ($line->allocations as $allocation)
        <x-shelf-life :dates="$allocation->stockPallet?->shelf_life" />
        <x-stock-serials :numbers="$allocation->serial_numbers" />
    @endforeach
</div>
