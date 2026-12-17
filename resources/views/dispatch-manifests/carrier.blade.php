<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mis entregas · MAXIMO WMS</title>
    @vite('resources/css/dispatch-manifests.css')
</head>
<body class="manifest-pda-body">
<main class="manifest-pda">
    <header class="manifest-hero">
        <div>
            <p class="manifest-label">Transportista / MAXIMO WMS</p>
            <h1>{{ $delivery ? $delivery->dispatch->dispatchNumber() : 'Mis entregas' }}</h1>
            <p>{{ $delivery ? $delivery->manifest->vehicle_plate : auth()->user()->name }}</p>
        </div>
        @if ($delivery)<a class="manifest-button manifest-button--light" href="{{ route('carrier-deliveries.index') }}">Entregas</a>@endif
    </header>
    @if (session('status'))<p class="manifest-message" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <ul class="manifest-message manifest-message--error" role="alert">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @if ($delivery)
        <section class="manifest-card">
            <h2>Destino</h2>
            <p>{{ $delivery->dispatch->effectiveDeliveryAddress() ?: 'Dirección pendiente de confirmar' }}</p>
            <p class="manifest-pill">{{ $delivery->delivered_at ? 'Entregado' : ($delivery->incidents->isNotEmpty() ? 'Incidencia registrada' : 'Expedido') }}</p>
            @if ($delivery->delivered_at)<p>Recibido por {{ $delivery->delivered_to }}</p>@endif
        </section>
        @if (!$delivery->delivered_at)
            <section class="manifest-card">
                <h2>Registrar entrega</h2>
                <form method="POST" action="{{ route('carrier-deliveries.deliver', $delivery) }}" class="manifest-pda-form">
                    @csrf
                    <label>Nombre y firma nominativa del receptor <input name="delivered_to" value="{{ old('delivered_to') }}" maxlength="120" required></label>
                    <label class="manifest-check"><input type="checkbox" name="attestation" value="1" required> El receptor confirma que ha recibido la mercancía.</label>
                    <button class="manifest-button">Firmar entrega</button>
                </form>
            </section>
            <section class="manifest-card">
                <h2>Comunicar incidencia</h2>
                <form method="POST" action="{{ route('carrier-deliveries.incident', $delivery) }}" class="manifest-pda-form">
                    @csrf
                    <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <label>Tipo
                        <select name="category" required>
                            @foreach (\App\Models\DispatchDeliveryIncident::CATEGORIES as $key => $label)
                                <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Detalle <textarea name="details" maxlength="1500" rows="3" required>{{ old('details') }}</textarea></label>
                    <button class="manifest-button manifest-button--secondary">Registrar incidencia</button>
                </form>
            </section>
        @endif
        <section class="manifest-card">
            <h2>Seguimiento</h2>
            <ol>
                <li>Expedido · {{ $delivery->dispatch->sent_at->setTimezone($delivery->manifest->transportService->timezone)->format('d/m/Y H:i') }}</li>
                @foreach ($delivery->incidents->reverse() as $incident)
                    <li>{{ \App\Models\DispatchDeliveryIncident::CATEGORIES[$incident->category] }} · {{ $incident->details }}</li>
                @endforeach
                @if ($delivery->delivered_at)<li>Entregado · {{ $delivery->delivered_at->setTimezone($delivery->manifest->transportService->timezone)->format('d/m/Y H:i') }}</li>@endif
            </ol>
        </section>
    @else
        <section class="manifest-card">
            <h2>Expediciones asignadas</h2>
            <ul class="manifest-pda-list">
                @forelse ($deliveries as $row)
                    <li><a href="{{ route('carrier-deliveries.show', $row) }}">{{ $row->dispatch->dispatchNumber() }}<small>{{ $row->manifest->vehicle_plate }}</small></a>
                        <span>{{ $row->delivered_at ? 'Entregado' : ($row->incidents->isNotEmpty() ? 'Con incidencia' : 'Expedido') }}</span></li>
                @empty
                    <li>No tienes expediciones asignadas.</li>
                @endforelse
            </ul>
            {{ $deliveries->links() }}
        </section>
    @endif
</main>
</body>
</html>
