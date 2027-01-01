@php($peaks = collect($row['peak_details'])->where('units', '>', 0))
@php($showPeakLocation = $canSeeStorageOccupancy && $peaks->pluck('location')->unique()->count() > 1)
@if ($peaks->isEmpty())
    <span>Sin picos</span>
@else
    <details class="stock-peak-detail" @if ($peaks->count() <= 3) open @endif>
        <summary>{{ $peaks->count() }} {{ $peaks->count() === 1 ? 'pico' : 'picos' }} · {{ number_format($peaks->sum('units'), 0, ',', '.') }} uds</summary>
        <ul class="stock-client-peak-list">
            @foreach ($peaks as $peak)
                <li>{{ $peak['label'] }}: <strong>{{ number_format($peak['units'], 0, ',', '.') }} uds</strong>@if ($showPeakLocation && $peak['location']) · {{ $peak['location'] }}@endif</li>
            @endforeach
        </ul>
    </details>
@endif
