@props(['progress', 'label' => 'Progreso de expedición'])

@if ($progress['target_units'] > 0)
    <div {{ $attributes->class(['shipment-progress']) }}
        data-progress="{{ $progress['served_units'] >= $progress['target_units'] ? 'complete' : ($progress['served_units'] > 0 ? 'partial' : 'pending') }}">
        <p>{{ number_format($progress['served_units'], 0, ',', '.') }} de {{ number_format($progress['target_units'], 0, ',', '.') }} uds. expedidas</p>
        <progress aria-label="{{ $label }}"
            aria-valuetext="{{ number_format($progress['served_units'], 0, ',', '.') }} de {{ number_format($progress['target_units'], 0, ',', '.') }} unidades expedidas"
            value="{{ min($progress['served_units'], $progress['target_units']) }}" max="{{ $progress['target_units'] }}"></progress>
    </div>
@endif
