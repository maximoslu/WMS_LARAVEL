@if ($canFilterClients)
    @php($codes = collect($row['logistic_codes'] ?? [])->push($row['pallet_code'] ?? null)->filter()->unique())
    @if ($codes->isNotEmpty())
        <details class="stock-peak-detail">
            <summary>{{ $codes->count() }} {{ $codes->count() === 1 ? 'matrícula' : 'matrículas' }}</summary>
            <ul class="stock-client-peak-list">
                @foreach ($codes as $code)
                    <li>{{ $code }}</li>
                @endforeach
            </ul>
        </details>
    @endif
@endif
