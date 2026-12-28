<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reposición · MAXIMO WMS</title>
    @vite(['resources/css/pda-terminal.css', 'resources/js/pda-terminal.js'])
</head>
<body class="pda-body">
<header class="pda-topbar">
    <img src="{{ asset('brand/maximo-logo-horizontal.png') }}" width="108" height="46" alt="Máximo Servicios Logísticos">
    <span class="pda-product">Reposición de picking</span>
</header>
<main class="pda-main">
    @if (session('status'))<p class="pda-notice" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="pda-notice" role="alert">{{ $errors->first() }}</p>@endif
    @isset($record)
        <nav class="pda-task-nav"><a class="pda-button pda-button--secondary pda-button--small" href="{{ route('pda.replenishments.index') }}">Volver a reposiciones</a></nav>
        <section class="pda-card pda-form">
            <h1>Reposición {{ $record->id }}</h1>
            <strong>{{ $record->rule->item->sku }} · {{ $record->rule->item->description }}</strong>
            <span class="pda-quantity">{{ $record->quantity_units }} unidades</span>
            <span>Lote {{ $record->batch->lot }}</span>
            <span>Origen · {{ $record->rule->reserve->fullDisplayLabel() }} · {{ $record->rule->reserve->code }}</span>
            <span>Destino · {{ $record->rule->picking->fullDisplayLabel() }} · {{ $record->rule->picking->code }}</span>
            @if ($record->closed_at)
                <p>{{ $record->inventory_movement_id ? 'Comprobante '.$record->inventory_movement_id : 'Reposición cerrada' }}</p>
            @elseif($record->incident_reason)
                <p role="status">Con incidencia. Mantén la mercancía bajo custodia hasta la conciliación.</p>
            @elseif($record->pda_device_id && $record->pda_device_id !== $deviceId)
                <p role="status">Acción física iniciada desde otra PDA. Consulta con Administración.</p>
            @else
                <form method="post" class="pda-form" action="{{ route('pda.replenishments.execute', $record) }}" data-pda-operation>
                    @csrf
                    <input type="hidden" name="action" value="{{ $record->started_at ? 'confirm' : 'start' }}">
                    <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) Str::uuid()) }}">
                    <label>Código {{ $record->started_at ? 'del destino' : 'del origen' }}
                        <input name="location" value="{{ old('location') }}" required maxlength="120" autocomplete="off" autofocus data-pda-operation-code>
                    </label>
                    @if ($record->started_at)
                        <p role="status">La instrucción está abierta. Comprueba el resultado físico antes de registrar la entrega.</p>
                        <label>Unidades entregadas <input name="quantity" type="number" min="1" inputmode="numeric" required></label>
                    @else
                        <label>Código de artículo <input name="sku" value="{{ old('sku') }}" required maxlength="191" autocomplete="off" data-pda-operation-code></label>
                        @if ($record->batch->lot !== \App\Support\Stock\LotNormalizer::NO_LOT)
                            <label>Lote <input name="lot" value="{{ old('lot') }}" required maxlength="191" autocomplete="off" data-pda-operation-code></label>
                        @endif
                    @endif
                    <button class="pda-button pda-button--primary">{{ $record->started_at ? 'Confirmar en destino' : 'Iniciar traslado' }}</button>
                </form>
                @if ($record->started_at)
                    <details class="pda-disclosure pda-exception">
                        <summary>Comunicar incidencia</summary>
                        <form method="post" class="pda-form" action="{{ route('pda.replenishments.execute', $record) }}" data-pda-operation>
                            @csrf
                            <input type="hidden" name="action" value="incident">
                            <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                            <label>Motivo <textarea name="reason" maxlength="500" required></textarea></label>
                            <button class="pda-button pda-button--alert">Registrar incidencia</button>
                        </form>
                    </details>
                @endif
            @endif
        </section>
    @else
        <nav class="pda-task-nav"><a class="pda-button pda-button--secondary pda-button--small" href="{{ route('pda.terminal') }}">Volver al terminal</a></nav>
        <h1>Reposiciones asignadas</h1>
        <div class="pda-list">
            @forelse ($jobs as $job)
                <a class="pda-task-row" data-state="{{ $job->incident_reason ? 'incident' : ($job->started_at ? 'in_progress' : 'reserved') }}" href="{{ route('pda.replenishments.show', $job) }}">
                    <strong>{{ $job->rule->item->sku }} · {{ $job->quantity_units }} uds.</strong>
                    <span class="pda-tag">{{ $job->incident_reason ? 'Incidencia' : ($job->started_at ? 'En curso' : 'Asignada') }}</span>
                </a>
            @empty
                <p>No tienes reposiciones pendientes.</p>
            @endforelse
        </div>
        {{ $jobs->links() }}
    @endisset
</main>
</body>
</html>
