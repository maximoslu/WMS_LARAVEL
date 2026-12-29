<section id="recepciones-actuales" class="exec-card" aria-labelledby="executive-receipts-title">
    <h2 id="executive-receipts-title">Recepciones por estado actual</h2>
    <p class="exec-sub">{{ $receipts['at']->format('d/m/Y H:i') }} Madrid · Estado administrativo al consultar, de todas las fechas de alta.</p>
    <p class="exec-sub">La nave del albarán se acredita cuando las ubicaciones de todas sus líneas corresponden a una misma nave compatible.</p>

    @if($receipts['unattributed'] > 0)
        <p><a href="{{ $receiptDrill(['warehouse_id' => null, 'receipt_attribution' => 'unattributed']) }}">
            {{ $number($receipts['unattributed']) }} {{ $receipts['unattributed'] === 1 ? 'recepción' : 'recepciones' }} sin nave única acreditada</a> en el ámbito de clientes.</p>
    @endif

    @if($receipts['counts'] === null)
        <p><strong>No disponible.</strong> La nave seleccionada carece de albaranes de recepción con atribución acreditada.</p>
    @elseif($receipts['total'] === 0)
        <p>Sin albaranes de recepción en este ámbito.</p>
    @else
        <div class="exec-scroll" role="region" aria-label="Recepciones por cliente y estado" tabindex="0">
            <table class="exec-table exec-stack-table" role="table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col">Cliente</th>
                        @foreach($receipts['states'] as $label)<th scope="col" class="num">{{ $label }}</th>@endforeach
                        <th scope="col" class="num">Total recepciones</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach([['id' => null, 'name' => 'Total del ámbito', 'receipts' => $receipts['counts'], 'receipt_total' => $receipts['total']], ...array_filter($receipts['clients'], fn ($row) => $row['receipt_total'] > 0)] as $row)
                        @php($clientFilter = $row['id'] === null ? [] : ['client_id' => $row['id']])
                        <tr role="row">
                            <td role="cell"><strong>{{ $row['name'] }}</strong></td>
                            @foreach($receipts['states'] as $state => $label)
                                <td role="cell" class="num">
                                    <small class="exec-cell-label" aria-hidden="true">{{ $label }}</small>
                                    @if($row['receipts'][$state] > 0)
                                        <a href="{{ $receiptDrill($clientFilter + ['receipt_state' => $state]) }}" aria-label="Ver recepciones en estado {{ $label }} · {{ $row['name'] }}">{{ $number($row['receipts'][$state]) }}</a>
                                    @else
                                        {{ $number(0) }}
                                    @endif
                                </td>
                            @endforeach
                            <td role="cell" class="num">
                                <small class="exec-cell-label" aria-hidden="true">Total recepciones</small>
                                <a href="{{ $receiptDrill($clientFilter) }}" aria-label="Ver recepciones · {{ $row['name'] }}">{{ $number($row['receipt_total']) }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h3 class="mt-4" id="executive-receipts-notices">Avisos de entrada con unidades pendientes</h3>
    <p class="exec-sub">Avisos con cantidades pendientes por artículo, incluidas fechas futuras y avisos sin fecha prevista.</p>
    @if($receipts['notices'] === 0)
        <p>Sin avisos pendientes en este ámbito.</p>
    @else
        <div class="exec-scroll" role="region" aria-labelledby="executive-receipts-notices" tabindex="0">
            <table class="exec-table exec-stack-table" role="table">
                <thead role="rowgroup"><tr role="row"><th scope="col">Cliente</th><th scope="col" class="num">Avisos pendientes</th></tr></thead>
                <tbody role="rowgroup">
                    @foreach([['id' => null, 'name' => 'Total del ámbito', 'notices' => $receipts['notices']], ...array_filter($receipts['clients'], fn ($row) => $row['notices'] > 0)] as $row)
                        @php($clientFilter = $row['id'] === null ? [] : ['client_id' => $row['id']])
                        <tr role="row">
                            <td role="cell"><strong>{{ $row['name'] }}</strong></td>
                            <td role="cell" class="num">
                                <small class="exec-cell-label" aria-hidden="true">Avisos pendientes</small>
                                <a href="{{ $receiptDrill($clientFilter + ['receipt_source' => 'notice']) }}" aria-label="Ver avisos pendientes · {{ $row['name'] }}">{{ $number($row['notices']) }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
