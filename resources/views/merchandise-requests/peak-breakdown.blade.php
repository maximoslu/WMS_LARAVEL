@if ($peaks !== [])
    <div class="order-peak-breakdown" data-order-peak-breakdown>
        @if (count($peaks) > 3)
            <details>
                <summary>Desglose de picos solicitados ({{ array_sum(array_column($peaks, 'count')) }})</summary>
                @include('merchandise-requests.peak-breakdown-list')
            </details>
        @else
            <strong>Desglose de picos solicitados</strong>
            @include('merchandise-requests.peak-breakdown-list')
        @endif
    </div>
@endif
