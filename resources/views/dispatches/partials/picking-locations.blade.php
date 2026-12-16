@php($pickingLocationSummaries = $line->pickingLocationSummaries(fullLocation: true))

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
        @foreach ($allocation->logistic_unit_codes ?? [] as $code)
            <a href="{{ route('traceability.logistic-units.show', $code) }}">{{ $code }}</a>
        @endforeach
    @endforeach
</div>
