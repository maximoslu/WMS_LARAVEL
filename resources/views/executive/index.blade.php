@extends('layouts.dashboard')

@section('title', 'Cuadro de mando de Dirección | MAXIMO WMS')
@section('topbar_title', 'Dirección')

@section('content')
@php
    use App\Services\DailyOperations\BillingAmounts;
    $money = fn ($value) => $value === null ? 'No disponible' : BillingAmounts::format((int) $value, 2).' €';
    $number = fn ($value) => $value === null ? 'No disponible' : number_format((int) $value, 0, ',', '.');
    $links = collect($filters)->except(['detail', 'queue_state', 'order_state', 'order_attribution', 'receipt_source', 'receipt_state', 'receipt_attribution'])->all();
    $drill = fn ($name) => route('executive.index', ['detail' => $name] + $links).'#detalle';
    $stateNames = ['invoiced' => 'Factura conciliada', 'mismatch' => 'Requiere conciliación', 'unbilled' => 'Consolidado pendiente', 'draft' => 'Borrador'];
    $maxFlow = max(1, ...array_column($data['trend'], 'received_units'), ...array_column($data['trend'], 'shipped_units'));
    $onTime = $data['shipments']['measured'] > 0 ? round(100 * $data['shipments']['on_time'] / $data['shipments']['measured'], 1) : null;
    $cutoffDetail = $detail === 'cutoffs';
    $queueDetail = $detail === 'task_queue';
    $orderDetail = $detail === 'orders';
    $receiptDetail = $detail === 'receipts';
    $noticeDetail = $receiptDetail && ($filters['receipt_source'] ?? 'receipt') === 'notice';
    $queueDrill = fn (array $scopeFilter = []) => route('executive.index', ['detail' => 'task_queue']
        + $scopeFilter + \Illuminate\Support\Arr::only($filters, ['client_id', 'warehouse_id', 'from', 'to'])).'#detalle';
    $orderDrill = fn (array $scopeFilter = []) => route('executive.index', ['detail' => 'orders']
        + $scopeFilter + \Illuminate\Support\Arr::only($filters, ['client_id', 'warehouse_id', 'from', 'to'])).'#detalle';
    $receiptDrill = fn (array $scopeFilter = []) => route('executive.index', ['detail' => 'receipts']
        + $scopeFilter + \Illuminate\Support\Arr::only($filters, ['client_id', 'warehouse_id', 'from', 'to'])).'#detalle';
    $detailColumns = match ($detail) {
        'cutoffs' => ['Día planificado', 'Hora límite', 'Salida acreditada', 'Estado al corte', 'Origen'],
        'task_queue' => ['Alta', 'Estado actual', 'Tipo de tarea', 'Cliente y nave', 'Origen'],
        'orders' => ['Alta', 'Estado actual', 'Cliente', 'Atribución de nave', 'Pedido'],
        'receipts' => [$noticeDetail ? 'Fecha prevista' : 'Fecha registrada', 'Estado actual', 'Cliente', 'Atribución de nave', $noticeDetail ? 'Aviso' : 'Recepción'],
        default => ['Fecha', 'Tipo', 'Concepto', 'Medida', 'Origen'],
    };
    $stackDetail = $cutoffDetail || $queueDetail || $orderDetail || $receiptDetail;
@endphp
<style>
    .exec{display:grid;gap:1rem;color:#153245}
    .exec h1,.exec h2,.exec h3{margin:0 0 .45rem;font-weight:750;line-height:1.18}
    .exec h2{font-size:clamp(1.05rem,2vw,1.3rem)}.exec p{margin:.25rem 0 .65rem}
    .exec-hero{padding:clamp(1.15rem,4vw,2.4rem);background:#102e41;color:#fff;border-radius:15px}
    .exec-hero h1{font-size:clamp(1.75rem,4vw,2.75rem);letter-spacing:-.04em}.exec-hero p{color:#d7e9ef}
    .exec-card{padding:clamp(.85rem,2vw,1.3rem);background:#fff;border:1px solid #dfe7ed;border-radius:12px;min-width:0}
    .exec-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(345px,100%),1fr));gap:1rem}
    .exec-overview{grid-template-columns:repeat(2,minmax(0,1fr))}
    .exec-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(158px,100%),1fr));gap:.75rem}
    .exec-kpis .exec-card{border-top:3px solid #147b7b}.exec-value{display:block;color:#123e52;font-size:clamp(1.14rem,2.5vw,1.65rem);font-weight:770;margin:.22rem 0}
    .exec-sub,.exec small{color:#4d6574}.exec-warning{color:#963d25}
    .exec-filters{display:flex;flex-wrap:wrap;gap:.7rem;align-items:end}
    .exec label{display:grid;gap:.2rem;font-weight:600;min-width:0}
    .exec input,.exec select{min-height:42px;min-width:0;width:100%;max-width:100%;box-sizing:border-box;font:inherit;color:#153245;background:#fff;border:1px solid #aebdc6;border-radius:7px;padding:.4rem .55rem}
    .exec .exec-button{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:.45rem .8rem;border:1px solid #116b70;border-radius:7px;background:#116b70;color:#fff;text-decoration:none;font-weight:650;cursor:pointer}
    .exec a:not(.exec-button){color:#12666b;text-decoration:underline;text-underline-offset:.2em}
    .exec-scroll{overflow-x:auto}.exec-table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
    .exec-table th,.exec-table td{padding:.52rem .42rem;text-align:left;border-bottom:1px solid #e1e9ee;vertical-align:top}
    .exec-table th{color:#28516a}.exec-table .num{text-align:right;white-space:nowrap}
    .exec #detalle{scroll-margin-block-start:6.5rem}
    .exec .exec-scroll:focus-visible{outline:2px solid #116b70;outline-offset:3px}
    .exec-cell-label{display:none}
    .exec-bars{display:grid;gap:.52rem;margin:.75rem 0}.exec-barrow{display:grid;grid-template-columns:min(5.2rem,24%) 1fr 1fr;gap:.6rem;align-items:center}
    .exec-bar{display:block;height:.5rem;border-radius:4px;background:#e6eff3;overflow:hidden}.exec-bar i{display:block;height:100%;background:#167c7d}
    .exec-bar.out i{background:#527cc3}.exec-list{padding-left:1.2rem;margin:.4rem 0}.exec-alert{background:#fff7ed;border-color:#f0d7b9}
    @media(max-width:1023px){.exec #detalle{scroll-margin-block-start:12rem}}
    @media(max-width:1000px){.exec-overview{grid-template-columns:minmax(0,1fr)}}
    @media(max-width:640px){
        .exec #detalle{scroll-margin-block-start:9rem}
        .exec-stack-table,.exec-stack-table tbody{display:block}
        .exec-stack-table thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
        .exec-stack-table tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.5rem;padding:.65rem .45rem;border-bottom:1px solid #e1e9ee}
        .exec-stack-table td{display:block;min-width:0;padding:0;border-bottom:0}
        .exec-stack-table td:last-child{grid-column:1/-1}
        .exec-stack-table .exec-cell-label{display:block;font-weight:650;margin-bottom:.12rem}
    }
    @media(max-width:480px){.exec-filters label{min-width:min(100%,8.6rem);flex:1}.exec-filters .exec-date{flex-basis:100%}.exec-scroll{margin-inline:-.35rem}.exec-table{font-size:.85rem}}
</style>
<div class="exec">
    <header class="exec-hero">
        <h1>Cuadro de mando de Dirección</h1>
        <p>{{ $scope->from->format('d/m/Y') }} a {{ $scope->until->subDay()->format('d/m/Y') }} · Comparación con {{ $previous->from->format('m/Y') }} a {{ $previous->until->subDay()->format('m/Y') }}</p>
    </header>

    @if($errors->any())<section class="exec-card exec-alert" role="alert"><ul class="exec-list">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
    <section class="exec-card">
        <form class="exec-filters" method="get" action="{{ route('executive.index') }}">
            <label>Cliente <select name="client_id">
                @if(auth()->user()->client_id === null)<option value="">Todos los clientes</option>@endif
                @foreach($clients as $client)<option value="{{ $client->id }}" @selected($scope->clientId === $client->id)>{{ $client->name }}</option>@endforeach
            </select></label>
            <label>Nave <select name="warehouse_id"><option value="">Todas las naves</option>
                @foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected($scope->warehouseId === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach
            </select></label>
            <label class="exec-date">Desde <input type="month" name="from" value="{{ $filters['from'] }}" required></label>
            <label class="exec-date">Hasta <input type="month" name="to" value="{{ $filters['to'] }}" required></label>
            <button type="submit" class="exec-button">Aplicar filtros</button>
            <a class="exec-button" href="{{ route('executive.export', $links) }}">Exportar CSV</a>
        </form>
    </section>

    <section class="exec-kpis" aria-label="Indicadores del período">
        <div class="exec-card">Unidades recibidas<strong class="exec-value">{{ $number($data['totals']['received_units']) }}</strong><small>Anterior {{ $number($previousOps['received_units']) }} · {{ $data['totals']['receipts'] }} entradas con asiento</small><br><a href="{{ $drill('movements') }}">Ver movimientos</a></div>
        <div class="exec-card">Unidades expedidas<strong class="exec-value">{{ $number($data['totals']['shipped_units']) }}</strong><small>Anterior {{ $number($previousOps['shipped_units']) }} · {{ $data['totals']['dispatches'] }} albaranes con asiento</small><br><a href="{{ $drill('movements') }}">Ver salidas</a></div>
        <div class="exec-card">Cumplimiento de corte<strong class="exec-value">{{ $onTime === null ? 'No disponible' : number_format($onTime, 1, ',', '.').' %' }}</strong><small>{{ $data['shipments']['on_time'] }} de {{ $data['shipments']['measured'] }} salidas con evidencia · {{ $data['shipments']['scheduled'] }} planificadas</small><br><a href="{{ $drill('cutoffs') }}">Ver manifiestos</a></div>
        <div class="exec-card">Tareas cerradas<strong class="exec-value">{{ $number($data['tasks']['count']) }}</strong><small>Productividad por tipo en el período</small><br><a href="{{ $drill('tasks') }}">Ver tareas</a></div>
        <div class="exec-card">Facturas conciliadas · neto<strong class="exec-value">{{ $money($finance['invoiced'] ?? null) }}</strong><small>Anterior {{ $money($previousFinance['invoiced'] ?? null) }}</small><br><a href="{{ $drill('billing') }}">Ver períodos</a></div>
    </section>

    <div class="exec-grid exec-overview">
        <section class="exec-card">
            <h2>Entradas y salidas por mes</h2>
            <p class="exec-sub">Unidades con movimiento externo acreditado, excluidas las reversadas al fin del período.</p>
            <figure class="exec-bars" aria-label="Entradas y salidas por mes">
                <div class="exec-barrow"><small>Mes</small><small>Entradas</small><small>Salidas</small></div>
                @foreach($data['trend'] as $point)
                    <div class="exec-barrow"><strong>{{ $point['month'] }}</strong>
                        <div>{{ $number($point['received_units']) }}<span class="exec-bar" aria-hidden="true"><i style="width:{{ min(100, 100 * $point['received_units'] / $maxFlow) }}%"></i></span></div>
                        <div>{{ $number($point['shipped_units']) }}<span class="exec-bar out" aria-hidden="true"><i style="width:{{ min(100, 100 * $point['shipped_units'] / $maxFlow) }}%"></i></span></div>
                    </div>
                @endforeach
            </figure>
        </section>

        <section class="exec-card">
            <h2>Ocupación registrada</h2>
            <p><strong>{{ $number($data['occupancy']['locations']) }}</strong> {{ $data['occupancy']['locations'] === 1 ? 'ubicación' : 'ubicaciones' }} con existencias hoy · {{ $number($data['occupancy']['units']) }} unidades. <a href="{{ $drill('occupied_locations') }}">Ver ubicaciones</a></p>
            @if($data['occupancy']['history'] !== [])
                <div class="exec-scroll"><table class="exec-table"><thead><tr><th>Último registro del mes</th><th class="num">Palés de cierre</th><th class="num">Clientes con registro</th></tr></thead>
                    <tbody>@foreach($data['occupancy']['history'] as $day)
                        <tr><td>{{ substr($day->date, 0, 10) }}</td><td class="num">{{ $number($day->pallets) }}</td><td class="num">{{ $day->clients }}</td></tr>
                    @endforeach</tbody></table></div>
                <p class="exec-sub">Saldo de cierre calculado con los clientes que tienen registro ese día.</p><a href="{{ $drill('stock_days') }}">Ver registros de Operaciones diarias</a>
            @else
                <p class="exec-sub">{{ $scope->warehouseId === null ? 'Histórico diario no disponible en este período.' : 'La ocupación diaria histórica se registra por cliente. Selecciona todas las naves para consultarla.' }}</p>
            @endif
            <p class="exec-sub">El aforo y las previsiones de plazas se consultan en escenarios por nave.</p>
            <a href="{{ route('capacity-planning.index') }}">Abrir planificación de capacidad</a>
        </section>

        <section class="exec-card">
            <h2>Actividad por cliente y nave</h2>
            <div class="exec-scroll"><table class="exec-table"><thead><tr><th>Cliente y nave</th><th class="num">Entradas</th><th class="num">Salidas</th></tr></thead>
                <tbody>@forelse($data['sites'] as $row)
                    <tr><td>{{ $row->client_name ?? 'Cliente sin ficha' }}<small> · {{ $row->warehouse_name ?? 'Nave sin imputar' }}</small></td>
                        <td class="num">{{ $number($row->received_units) }}</td><td class="num">{{ $number($row->shipped_units) }}</td></tr>
                @empty<tr><td colspan="3">Sin movimientos acreditados en este ámbito.</td></tr>@endforelse</tbody>
            </table></div>
        </section>

        <section class="exec-card">
            <h2>Productividad por tarea</h2>
            <div class="exec-scroll"><table class="exec-table"><thead><tr><th>Tipo</th><th class="num">Cerradas</th><th class="num">Minutos medios</th></tr></thead>
                <tbody>@forelse($data['tasks']['by_kind'] as $group)
                    <tr><td>{{ str_replace(['-', '_'], ' ', $group['kind']) }}</td><td class="num">{{ $group['count'] }}</td>
                        <td class="num">{{ $group['measured'] ? number_format($group['seconds'] / $group['measured'] / 60, 1, ',', '.') : '—' }} <small>({{ $group['measured'] }} medidas)</small></td></tr>
                @empty<tr><td colspan="3">Sin tareas cerradas en este ámbito.</td></tr>@endforelse</tbody>
            </table></div>
            <p class="exec-sub">Tareas operativas cerradas. El tiempo entre inicio y cierre incluye pausas y esperas.</p>
        </section>
    </div>

    <section class="exec-card {{ $data['shipments']['overdue'] || $data['incidents']['tasks'] || $data['incidents']['delivery'] || ($finance['issue_count'] ?? 0) ? 'exec-alert' : '' }}">
        <h2>Alertas e incidencias</h2>
        <ul class="exec-list">
            <li><a href="{{ $drill('cutoffs') }}">{{ $data['shipments']['overdue'] }} expediciones con corte vencido y sin salida al cierre consultado</a>.</li>
            <li><a href="{{ $drill('task_incidents') }}">{{ $data['incidents']['tasks'] }} incidencias registradas en tareas</a> y <a href="{{ $drill('delivery_incidents') }}">{{ $data['incidents']['delivery'] }} de entrega</a>.</li>
            <li>Merma documentada en devoluciones resueltas · <a href="{{ $drill('returns') }}">{{ $number($data['incidents']['discard_units']) }}{{ $data['incidents']['discard_units'] === null ? '' : ' unidades' }}</a>.</li>
            @if($finance['available'])
                <li><a href="{{ $drill('billing') }}">{{ $finance['issue_count'] }} operaciones con tarifa o medición pendiente</a> · {{ $finance['missing_days'] }} días de almacenaje pendientes.</li>
                @if($finance['mismatches'])<li class="exec-warning">{{ $finance['mismatches'] }} documentos requieren conciliar su base con U09.</li>@endif
            @endif
        </ul>
    </section>

    @include('executive.task-queue')
    @include('executive.orders')
    @include('executive.receipts')

    @include('executive.finance')
    @include('executive.forecast')
    @if($detail)
        <section id="detalle" class="exec-card">
            <h2>{{ $detailTitle }}</h2>
            @if($queueDetail)
                <p class="exec-sub">{{ $detailRows->total() }} {{ $detailRows->total() === 1 ? 'tarea' : 'tareas' }} · {{ $queue['states'][$filters['queue_state'] ?? ''] ?? 'Todos los estados abiertos' }} · {{ $queue['at']->format('d/m/Y H:i') }} Madrid.</p>
                @if(isset($filters['queue_state']))<a href="{{ $queueDrill() }}">Ver todos los estados de este ámbito</a>@endif
            @elseif($orderDetail)
                <p class="exec-sub">
                    @if($orders['total'] === null)
                        No disponible
                    @else
                        {{ $number($detailRows->total()) }} {{ $detailRows->total() === 1 ? 'pedido' : 'pedidos' }}
                    @endif ·
                    {{ $orders['states'][$filters['order_state'] ?? ''] ?? 'Todos los estados' }}
                    @if(isset($filters['order_attribution'])) · Sin nave única acreditada @endif
                </p>
                @if(isset($filters['order_state']) || isset($filters['order_attribution']))
                    <a href="{{ $orderDrill() }}">Ver todos los pedidos de este ámbito</a>
                @endif
            @elseif($receiptDetail)
                <p class="exec-sub">
                    @if($noticeDetail)
                        {{ $number($detailRows->total()) }} {{ $detailRows->total() === 1 ? 'aviso con unidades pendientes' : 'avisos con unidades pendientes' }}
                    @else
                        {{ $receipts['total'] === null ? 'No disponible' : $number($detailRows->total()).' '.($detailRows->total() === 1 ? 'recepción' : 'recepciones') }}
                        · {{ $receipts['states'][$filters['receipt_state'] ?? ''] ?? 'Todos los estados' }}
                        @if(isset($filters['receipt_attribution'])) · Sin nave única acreditada @endif
                    @endif
                </p>
                @if(isset($filters['receipt_state']) || isset($filters['receipt_attribution']))
                    <a href="{{ $receiptDrill() }}">Ver todas las recepciones de este ámbito</a>
                @endif
            @else
                <p class="exec-sub">Hasta 40 registros del ámbito seleccionado, con acceso al expediente si está disponible.</p>
            @endif
            @if($cutoffDetail)
                <p class="exec-sub">Manifiestos vigentes por fecha planificada. Se usa la evidencia hasta fin del período o hasta ahora si sigue abierto. Horas de Madrid. El expediente muestra el estado actual.</p>
            @endif
            <div class="exec-scroll" role="region" aria-label="{{ $detailTitle }}" tabindex="0">
                <table class="exec-table {{ $stackDetail ? 'exec-stack-table' : '' }}" role="table">
                    <thead role="rowgroup">
                        <tr role="row">
                            @foreach($detailColumns as $column)<th scope="col">{{ $column }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @forelse($detailRows as $row)
                            <tr role="row">
                                <td role="cell">
                                    @if($stackDetail)<small class="exec-cell-label" aria-hidden="true">{{ $detailColumns[0] }}</small>@endif
                                    {{ $row->date }}
                                </td>
                                <td role="cell">
                                    @if($stackDetail)<small class="exec-cell-label" aria-hidden="true">{{ $detailColumns[1] }}</small>@endif
                                    {{ $stateNames[$row->type] ?? str_replace('_', ' ', $row->type ?? '—') }}
                                </td>
                                <td role="cell">
                                    @if($stackDetail)<small class="exec-cell-label" aria-hidden="true">{{ $detailColumns[2] }}</small>@endif
                                    <span>{{ $row->concept ?? '—' }}</span>
                                </td>
                                <td role="cell">
                                    @if($stackDetail)<small class="exec-cell-label" aria-hidden="true">{{ $detailColumns[3] }}</small>@endif
                                    <span>{{ $row->measure ?? '—' }}</span>
                                </td>
                                <td role="cell">
                                    @if($stackDetail)<small class="exec-cell-label" aria-hidden="true">{{ $detailColumns[4] }}</small>@endif
                                    @if(isset($row->href))
                                        <a href="{{ $row->href }}">{{ in_array($detail, ['cutoffs', 'delivery_incidents'], true) ? 'Manifiesto '.$row->reference : ($row->reference ?? 'Consultar') }}</a>
                                    @else
                                        {{ $row->reference ?? '—' }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr role="row"><td role="cell" colspan="5">Sin registros disponibles con estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($queueDetail || $orderDetail || $receiptDetail)
                <div class="mt-4">{{ $detailRows->links() }}</div>
            @endif
        </section>
    @endif
</div>
@endsection
