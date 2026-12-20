<section class="exec-card">
    <h2>Facturación logística</h2>
    @if(!$finance['available'])
        <p>La facturación U09 se registra por cliente. Selecciona todas las naves para consultar sus importes.</p>
    @else
        <p class="exec-sub">Importes netos por mes de servicio. El cobrado informado procede del documento externo y carece de fecha de cobro para imputarlo a caja del período.</p>
        <div class="exec-kpis">
            <div class="exec-card">Consolidado pendiente<strong class="exec-value">{{ $money($finance['unbilled']) }}</strong></div>
            <div class="exec-card">Borrador valorado<strong class="exec-value">{{ $money($finance['draft']) }}</strong></div>
            <div class="exec-card">Cobrado informado<strong class="exec-value">{{ $money($finance['paid']) }}</strong></div>
            <div class="exec-card">Servicios pendientes<strong class="exec-value">{{ $finance['period_count'] ? $number($finance['unbilled_services']) : 'No disponible' }}</strong><small>Operaciones de períodos capturados por U09</small></div>
        </div>
        <div class="exec-grid" style="margin-top:1rem">
            <div class="exec-scroll">
                <h3>Importes por cliente</h3>
                <table class="exec-table"><thead><tr><th>Cliente</th><th class="num">Conciliado</th><th class="num">Pendiente</th><th class="num">Borrador</th></tr></thead>
                    <tbody>@forelse($finance['clients'] as $row)
                        <tr><td>{{ $row['name'] }}</td><td class="num">{{ $money($row['invoiced']) }}</td><td class="num">{{ $money($row['unbilled']) }}</td><td class="num">{{ $money($row['draft']) }}</td></tr>
                    @empty<tr><td colspan="4">U09 aún no tiene períodos capturados para este ámbito.</td></tr>@endforelse</tbody>
                </table>
            </div>
            <div class="exec-scroll">
                <h3>Ingresos conciliados y pendientes por servicio</h3>
                <table class="exec-table"><thead><tr><th>Servicio</th><th class="num">Conciliado</th><th class="num">Pendiente</th><th class="num">Borrador</th></tr></thead>
                    <tbody>@forelse($finance['services'] as $row)
                        <tr><td>{{ $row['service'] }}</td><td class="num">{{ $money($row['invoiced']) }}</td><td class="num">{{ $money($row['unbilled']) }}</td><td class="num">{{ $money($row['draft']) }}</td></tr>
                    @empty<tr><td colspan="4">Sin operaciones valoradas por servicio.</td></tr>@endforelse</tbody>
                </table>
            </div>
        </div>
        <div class="exec-scroll" style="margin-top:1rem">
            <h3>Evolución económica</h3>
            <table class="exec-table"><thead><tr><th>Mes</th><th class="num">Conciliado</th><th class="num">Pendiente</th><th class="num">Borrador</th></tr></thead>
                <tbody>@foreach($finance['months'] as $month => $row)
                    <tr><td>{{ $month }}</td><td class="num">{{ $money($row['invoiced']) }}</td><td class="num">{{ $money($row['unbilled']) }}</td><td class="num">{{ $money($row['draft']) }}</td></tr>
                @endforeach</tbody>
            </table>
        </div>
        <p><a href="{{ $drill('billing') }}">Conciliar con períodos y documentos de U09</a></p>
    @endif
    <p class="exec-sub"><strong>Ingresos reales contabilizados, costes operativos y margen por cliente · No disponible.</strong> Falta una fuente contable acreditada para el ámbito. Las estimaciones se consultan aparte en <a href="{{ route('logistics-billing.index', array_filter(['client_id' => $scope->clientId, 'month' => $filters['to']])).'#simular-tarifa' }}">el simulador de U09</a>.</p>
    <details @if($errors->get('costs*')) open @endif>
        <summary>Validar fichero de coste de servir</summary>
        @if ($scope->clientId !== null && $scope->warehouseId === null && $filters['from'] === $filters['to'])
            @php
                $template = [
                    'format' => \App\Services\Executive\ExecutiveCostValidation::FORMAT,
                    'client_id' => $scope->clientId, 'month' => $filters['from'], 'currency' => 'EUR',
                    'source_reference' => '', 'allocation_basis' => '',
                    'lines' => [['source_line' => '', 'activity' => '', 'cost_cents' => null]],
                ];
            @endphp
            <p>Indica la referencia de la fuente, el criterio de reparto y los importes imputados al cliente en céntimos enteros. La comprobación no guarda el fichero ni acredita el coste.</p>
            <form class="exec-filters" method="post" enctype="multipart/form-data" action="{{ route('executive.costs.validate') }}">
                @csrf
                <input type="hidden" name="client_id" value="{{ $scope->clientId }}">
                <input type="hidden" name="from" value="{{ $filters['from'] }}">
                <input type="hidden" name="to" value="{{ $filters['to'] }}">
                <label>Fichero JSON <input type="file" name="costs" accept="application/json,.json" required></label>
                <button>Validar costes declarados</button>
            </form>
            <details>
                <summary>Ver estructura del fichero</summary>
                <pre style="overflow:auto">{{ json_encode($template, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}</pre>
            </details>
        @else
            <p>Selecciona un cliente, un único mes y todas las naves.</p>
        @endif
    </details>
</section>
