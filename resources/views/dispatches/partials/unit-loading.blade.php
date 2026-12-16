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
