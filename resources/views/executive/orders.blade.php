<section id="pedidos-actuales" class="exec-card" aria-labelledby="executive-orders-title">
    <h2 id="executive-orders-title">Pedidos por estado actual</h2>
    <p class="exec-sub">{{ $orders['at']->format('d/m/Y H:i') }} Madrid · Estado administrativo al consultar, de todas las fechas de alta.</p>
    <p class="exec-sub">La nave se acredita cuando todas las salidas vigentes del pedido tienen manifiesto en una misma nave compatible.</p>
    @if($orders['unattributed'] > 0)
        <p><a href="{{ $orderDrill(['warehouse_id' => null, 'order_attribution' => 'unattributed']) }}">{{ $number($orders['unattributed']) }} {{ $orders['unattributed'] === 1 ? 'pedido' : 'pedidos' }} sin nave única acreditada</a> en el ámbito de clientes.</p>
    @endif

    @if($orders['counts'] === null)
        <p><strong>No disponible.</strong> La nave seleccionada carece de pedidos con atribución acreditada.</p>
    @elseif($orders['total'] === 0)
        <p>Sin pedidos en este ámbito.</p>
    @else
        <div class="exec-scroll" role="region" aria-label="Pedidos por cliente y estado" tabindex="0">
            <table class="exec-table exec-stack-table" role="table">
                <thead role="rowgroup">
                    <tr role="row"><th scope="col">Cliente</th>
                        @foreach($orders['states'] as $label)<th scope="col" class="num">{{ $label }}</th>@endforeach
                        <th scope="col" class="num">Total</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach([['id' => null, 'name' => 'Total del ámbito', 'counts' => $orders['counts'], 'total' => $orders['total']], ...$orders['clients']] as $row)
                        @php($clientFilter = $row['id'] === null ? [] : ['client_id' => $row['id']])
                        <tr role="row">
                            <td role="cell"><strong>{{ $row['name'] }}</strong></td>
                            @foreach($orders['states'] as $state => $label)
                                <td role="cell" class="num">
                                    <small class="exec-cell-label" aria-hidden="true">{{ $label }}</small>
                                    @if($row['counts'][$state] > 0)
                                        <a href="{{ $orderDrill($clientFilter + ['order_state' => $state]) }}" aria-label="Ver pedidos en estado {{ $label }} · {{ $row['name'] }}">{{ $number($row['counts'][$state]) }}</a>
                                    @else
                                        {{ $number(0) }}
                                    @endif
                                </td>
                            @endforeach
                            <td role="cell" class="num">
                                <small class="exec-cell-label" aria-hidden="true">Total</small>
                                <a href="{{ $orderDrill($clientFilter) }}" aria-label="Ver pedidos · {{ $row['name'] }}">{{ $number($row['total']) }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
