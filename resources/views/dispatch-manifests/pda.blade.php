<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Carga de vehículos · MAXIMO WMS</title>
    @vite(['resources/css/dispatch-manifests.css', 'resources/js/pda-terminal.js'])
</head>
<body class="manifest-pda-body">
    <main class="manifest-pda">
        <header class="manifest-hero">
            <div>
                <p class="manifest-label">Terminal PDA / Expedición</p>
                <h1>{{ $manifest ? $manifest->vehicle_plate : 'Carga de vehículos' }}</h1>
                @if ($manifest)<p>{{ $manifest->transportService->service }} · {{ $manifest->transportService->zone }}</p>@endif
            </div>
            <a class="manifest-button manifest-button--light" href="{{ $manifest ? route('pda.dispatch-loading.index') : route('pda.terminal') }}">{{ $manifest ? 'Vehículos' : 'Terminal' }}</a>
        </header>
        @if (session('status'))<p class="manifest-message" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())
            <ul class="manifest-message manifest-message--error" role="alert">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif

        @if ($manifest)
            @php
                $total = $manifest->shipments->sum(fn ($shipment) => $shipment->units->count());
                $verified = $manifest->shipments->sum(fn ($shipment) => $shipment->units->whereNotNull('verified_at')->count());
            @endphp
            <section class="manifest-card">
                <h2>{{ $manifest->signed_at ? 'Carga firmada' : 'Verificar carga' }}</h2>
                <p class="manifest-number">{{ $verified }} / {{ $total }}</p>
                <progress value="{{ $verified }}" max="{{ max(1, $total) }}" aria-label="Progreso de carga"></progress>
                @if ($manifest->signed_at)
                    <p class="manifest-muted">Firma registrada para {{ $manifest->signed_name }}.</p>
                @elseif ($total > 0 && $verified === $total)
                    <form method="POST" action="{{ route('pda.dispatch-loading.sign', $manifest) }}" class="manifest-pda-form" data-pda-operation>
                        @csrf
                        <label>Nombre de quien recibe la carga <input name="signed_name" maxlength="120" autocomplete="off" required></label>
                        <label class="manifest-check"><input type="checkbox" name="attestation" value="1" required> Confirmo la recepción de los bultos verificados.</label>
                        <button class="manifest-button" type="submit">Firmar carga</button>
                    </form>
                @elseif ($total > 0)
                    <form method="POST" action="{{ route('pda.dispatch-loading.scan', $manifest) }}" class="manifest-pda-form" data-pda-operation>
                        @csrf
                        <label for="manifest-scan">Matrícula o código de bulto</label>
                        <input id="manifest-scan" name="code" maxlength="120" autocomplete="off" autocapitalize="characters" spellcheck="false" autofocus data-pda-operation-code data-pda-submit-scan required>
                        <button class="manifest-button" type="submit">Registrar lectura</button>
                    </form>
                @else
                    <p>El manifiesto todavía no tiene expediciones asignadas.</p>
                @endif
            </section>
            <section class="manifest-card">
                <h2>Expediciones</h2>
                <ul class="manifest-pda-list">
                    @foreach ($manifest->shipments as $shipment)
                        <li>
                            <div>
                                <strong>{{ $shipment->dispatch->dispatchNumber() }}</strong>
                                @if ($shipment->dispatch->hasPendingPlacementStock())
                                    <small>{{ \App\Models\StockPallet::PENDING_PLACEMENT_NOTICE }}</small>
                                @endif
                                @if ($orderProgress = $progress[$shipment->id] ?? null)
                                    <small>{{ $orderProgress['reference'] }} · {{ $orderProgress['served'] }} uds. expedidas</small>
                                    @if ($orderProgress['current'] > 0)
                                        <small>{{ $orderProgress['current'] }} uds. en esta tanda</small>
                                    @endif
                                    @if ($orderProgress['pending'] > 0)
                                        <small class="manifest-partial">{{ $orderProgress['pending'] }} uds. pendientes {{ $orderProgress['current'] > 0 ? 'tras esta tanda' : 'del pedido' }}</small>
                                    @endif
                                @endif
                            </div>
                            <span>{{ $shipment->units->whereNotNull('verified_at')->count() }} / {{ $shipment->units->count() }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @else
            <section class="manifest-card">
                <h2>Manifiestos abiertos</h2>
                <ul class="manifest-pda-list">
                    @forelse ($manifests as $vehicle)
                        <li><a href="{{ route('pda.dispatch-loading.show', $vehicle) }}"><strong>{{ $vehicle->vehicle_plate }}</strong>
                            <small>{{ $vehicle->transportService->service }} · {{ $vehicle->departure_date->format('d/m/Y') }}</small></a>
                            <span>{{ $vehicle->verified_count }} / {{ $vehicle->units_count }}</span></li>
                    @empty
                        <li>No hay vehículos pendientes de carga en esta nave.</li>
                    @endforelse
                </ul>
                {{ $manifests->links() }}
            </section>
        @endif
    </main>
</body>
</html>
