@php
    $loadKey = $unitDispatchLine ? 'line_'.$unitDispatchLine->id : null;
@endphp
<article class="warehouse-prep-line wms-load-line" data-prep-line data-line-type="unit"
    data-requested-units="{{ $unitRequested }}" data-served-units="{{ $unitServed }}"
    data-recorded-units="{{ $unitLoaded }}">
    <header class="warehouse-prep-line-head">
        <div>
            <strong>{{ $unitSku }}</strong>
            <p>{{ $unitDescription }}</p>
        </div>
    </header>
    <div class="warehouse-prep-line-grid">
        <aside class="warehouse-prep-summary wms-load-quantity">
            @isset($unitProgress)
                @php
                    $requested = $unitProgress->sum('requested_units');
                    $target = $unitProgress->sum('target_units');
                    $unserved = $unitProgress->sum('unserved_units');
                    $prepared = $unitProgress->contains(fn ($row) => $row['prepared_units'] !== null) ? $unitProgress->sum('prepared_units') : null;
                @endphp
                <dl>
                    <div class="wms-load-progress-item wms-load-progress-item--requested">
                        <dt>Solicitadas</dt>
                        <dd>{{ number_format($requested, 0, ',', '.') }} uds</dd>
                        @if ($requested !== $target)
                            <dd>{{ number_format($target, 0, ',', '.') }} uds a servir</dd>
                        @endif
                    </div>
                    <div class="wms-load-progress-item wms-load-progress-item--loaded">
                        <dt>Preparación</dt>
                        <dd>{{ $prepared === null ? 'Sin carga registrada' : number_format($prepared, 0, ',', '.').' uds preparadas' }}</dd>
                        <dd>{{ number_format($unitProgress->sum('reserved_units'), 0, ',', '.') }} uds reservadas</dd>
                    </div>
                    <div class="wms-load-progress-item wms-load-progress-item--pending">
                        <dt>Expedición</dt>
                        <dd>{{ number_format($unitProgress->sum('served_units'), 0, ',', '.') }} uds expedidas</dd>
                        <dd>{{ number_format($unserved ?: $unitProgress->sum('pending_units'), 0, ',', '.') }} uds {{ $unserved > 0 ? 'sin servir al cierre' : 'pendientes de expedir' }}</dd>
                    </div>
                    @if ($unitEditable && $loadKey !== null)
                        <div class="wms-load-units-detail">
                            <dt>Pendientes con esta carga</dt>
                            <dd>{{ number_format($unitPending, 0, ',', '.') }} uds</dd>
                        </div>
                    @endif
                </dl>
                @if ($unitProgress->count() > 1)
                    <a href="{{ route('merchandise-requests.show', $merchandiseRequest) }}#order-lines-title">Consultar desglose por línea</a>
                @endif
            @else
                <dl>
                    <div class="wms-load-progress-item wms-load-progress-item--requested">
                        <dt>Solicitado</dt>
                        <dd>{{ number_format($unitRequested, 0, ',', '.') }} uds</dd>
                    </div>
                    <div class="wms-load-progress-item wms-load-progress-item--loaded">
                        <dt>Ya cargado</dt>
                        <dd>{{ number_format($unitServed + $unitLoaded, 0, ',', '.') }} uds</dd>
                    </div>
                    <div class="wms-load-progress-item wms-load-progress-item--pending">
                        <dt>Pendiente</dt>
                        <dd>{{ number_format($unitPending, 0, ',', '.') }} uds</dd>
                    </div>
                </dl>
            @endisset
        </aside>
        @if ($unitEditable && $loadKey !== null)
            <div class="warehouse-prep-assignments wms-load-picking">
                <input type="hidden" name="lines[{{ $loadKey }}][line_id]" value="{{ $unitDispatchLine->id }}">
                <label class="auth-field">
                    <span>Cantidad a cargar (uds)</span>
                    <input type="number" min="0" max="2147483647" step="1" class="auth-input"
                        name="lines[{{ $loadKey }}][automatic_units]"
                        value="{{ old('lines.'.$loadKey.'.automatic_units', $unitConfirmed ? $unitLoaded : $unitLoaded + $unitPending) }}"
                        data-automatic-unit-load required>
                </label>
            </div>
        @endif
    </div>
</article>
