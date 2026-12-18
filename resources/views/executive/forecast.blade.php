<section class="exec-card">
    <h2>Previsión y reposición</h2>
    @if ($scope->clientId !== null && $scope->warehouseId === null)
        <form class="exec-filters" method="get" action="{{ route('executive.index') }}">
            @foreach(collect($filters)->except(['item_id', 'lead_days', 'detail']) as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
            <label>Artículo <select name="item_id" required><option value="">Seleccionar</option>
                @foreach($items as $item)<option value="{{ $item->id }}" @selected($selected?->id === $item->id)>{{ $item->sku }} · {{ $item->description }}</option>@endforeach
            </select></label>
            <label>Plazo de reposición supuesto (días)<input type="number" min="0" max="90" name="lead_days" value="{{ $filters['lead_days'] ?? 0 }}"></label>
            <button type="submit" class="exec-button">Consultar previsión</button>
        </form>
        @if ($projection)
            @php($quality = ['high' => 'Alta', 'medium' => 'Media', 'low' => 'Baja', 'insufficient' => 'Insuficiente'])
            <p><strong>{{ $selected->sku }}</strong> · {{ $number($projection['available_units']) }} unidades disponibles tras reservas · {{ $number($projection['pending_demand_units']) }} de demanda pendiente · {{ $number($projection['net_available_units']) }} netas.</p>
            <p>Histórico de {{ $projection['history_days'] }} días · Confianza {{ $quality[$projection['confidence']] ?? $projection['confidence'] }}. {{ $projection['reason'] }}</p>
            @if ($projection['confidence'] !== 'insufficient' && $projection['coverage_days'] !== null)
                <p>Cobertura estimada {{ number_format($projection['coverage_days'], 1, ',', '.') }} días.
                    @if ($projection['lead_time_days'] > 0 && $projection['coverage_days'] <= $projection['lead_time_days'])
                        <strong class="exec-warning">Revisar reposición frente al plazo supuesto de {{ $projection['lead_time_days'] }} días.</strong>
                    @endif</p>
            @endif
        @endif
        <a href="{{ route('merchandise-requests.forecast.index', ['client_id' => $scope->clientId]) }}">Abrir previsión operativa</a>
    @else
        <p>Selecciona un cliente y todas sus naves para consultar la previsión por artículo.</p>
    @endif
    <p class="exec-sub">Valor de mercancía de cliente y capital propio de MAXIMO · No disponibles como importes acreditados.</p>
</section>
