<section id="cola-tareas" class="exec-card" aria-labelledby="queue-title">
    <h2 id="queue-title">Cola operativa actual</h2>
    <p class="exec-sub">{{ $queue['at']->format('d/m/Y H:i') }} Madrid · Estado actual según el cliente y la nave seleccionados.</p>
    <p><a href="{{ $queueDrill() }}"><strong>{{ $number($queue['total']) }}</strong> {{ $queue['total'] === 1 ? 'tarea abierta' : 'tareas abiertas' }}</a>.</p>

    @if($queue['total'] > 0)
        <ul class="exec-kpis mb-4" aria-label="Cola por estado">
            @foreach($queue['states'] as $state => $label)
                <li class="exec-card">
                    <a href="{{ $queueDrill(['queue_state' => $state]) }}">
                        {{ $label }} <strong class="exec-value">{{ $number($queue['counts'][$state]) }}</strong>
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="exec-scroll" role="region" aria-label="Cola por cliente y nave" tabindex="0">
            <table class="exec-table exec-stack-table" role="table">
                <thead role="rowgroup">
                    <tr role="row"><th scope="col">Cliente y nave</th>
                        @foreach($queue['states'] as $label)<th scope="col" class="num">{{ $label }}</th>@endforeach
                        <th scope="col" class="num">Total</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach($queue['sites'] as $site)
                        @php($siteScope = \Illuminate\Support\Arr::only($site, ['client_id', 'warehouse_id']))
                        <tr role="row">
                            <td role="cell"><strong>{{ $site['client_name'] }}</strong><br><span>{{ $site['warehouse_name'] }}</span></td>
                            @foreach($queue['states'] as $state => $label)
                                <td role="cell" class="num"><small class="exec-cell-label" aria-hidden="true">{{ $label }}</small>{{ $number($site['counts'][$state]) }}</td>
                            @endforeach
                            <td role="cell" class="num">
                                <small class="exec-cell-label" aria-hidden="true">Total</small>
                                <a href="{{ $queueDrill($siteScope) }}" aria-label="Ver {{ $site['total'] }} tareas de {{ $site['client_name'] }} en {{ $site['warehouse_name'] }}">{{ $number($site['total']) }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p>Sin tareas abiertas en este ámbito.</p>
    @endif
</section>
