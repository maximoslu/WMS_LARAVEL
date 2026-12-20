<section class="exec-card">
    <h2>Previsión de demanda y reposición</h2>
    <p class="exec-sub">Consulta a fecha de hoy para todas las naves del cliente. El cálculo usa salidas registradas y supuestos de reposición.</p>
    @if ($scope->clientId !== null && $scope->warehouseId === null)
        <form class="exec-filters" method="get" action="{{ route('executive.index') }}">
            @foreach(collect($filters)->except(['item_id', 'lead_days', 'safety_units', 'detail']) as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
            <label>Artículo <select name="item_id" required><option value="">Seleccionar</option>
                @foreach($items as $item)<option value="{{ $item->id }}" @selected($selected?->id === $item->id)>{{ $item->sku }} · {{ $item->description }}</option>@endforeach
            </select></label>
            <label>Plazo de reposición supuesto (días)<input type="number" min="0" max="90" name="lead_days" value="{{ $filters['lead_days'] ?? 0 }}"></label>
            <label>Stock de seguridad supuesto (unidades)<input type="number" min="0" max="1000000" name="safety_units" value="{{ $filters['safety_units'] ?? 0 }}"></label>
            <button type="submit" class="exec-button">Consultar previsión</button>
        </form>
        @if ($projection)
            @php($quality = ['high' => 'Alta', 'medium' => 'Media', 'low' => 'Baja', 'insufficient' => 'Insuficiente'])
            <p><strong>{{ $selected->sku }}</strong> · {{ $number($projection['available_units']) }} unidades disponibles tras reservas · {{ $number($projection['pending_demand_units']) }} de demanda pendiente · {{ $number($projection['reserved_for_pending_units']) }} cubiertas por reservas · {{ $number($projection['uncovered_demand_units']) }} pendientes de cubrir · {{ $number($projection['net_available_units']) }} netas.</p>
            <p>Histórico de {{ $projection['history_days'] }} días · Confianza {{ $quality[$projection['confidence']] ?? $projection['confidence'] }}. {{ $projection['reason'] }}</p>
            @if ($projection['confidence'] !== 'insufficient')
                <p>Consumo medio a 7, 30 y 90 días (unidades/día).</p>
                <ul class="exec-list">
                    @foreach ([7, 30, 90] as $days)
                        <li>{{ $days }} días · {{ $projection['history_days'] >= $days ? number_format($projection['average_daily_'.$days], 1, ',', '.') : 'Histórico insuficiente' }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($projection['suggested_replenishment_units'] !== null)
                <p><strong>Reposición orientativa {{ $number($projection['suggested_replenishment_units']) }} unidades.</strong>
                    Plazo supuesto {{ $projection['lead_time_days'] }} días y {{ $number($projection['safety_stock_units']) }} unidades de seguridad.</p>
            @endif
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
    <p class="exec-sub">Rotación de inventario pendiente de un historial comparable de saldos medios.</p>
    <dl class="exec-list">
        <dt>Valor de mercancía de clientes</dt><dd>No disponible sin valoración de su titular.</dd>
        <dt>Capital propio de MAXIMO</dt><dd>No disponible sin fuente contable acreditada.</dd>
    </dl>
</section>
