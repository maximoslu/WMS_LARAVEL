@extends('dispatch-manifests.layout')

@section('title', 'Manifiesto '.$manifest->vehicle_plate.' | MAXIMO WMS')

@section('workbench')
    @php
        $total = $manifest->shipments->sum(fn ($shipment) => $shipment->units->count());
        $verified = $manifest->shipments->sum(fn ($shipment) => $shipment->units->whereNotNull('verified_at')->count());
        $manage = auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION);
        $service = $manifest->transportService;
    @endphp
    <header class="manifest-hero">
        <div>
            <p class="manifest-label">Manifiesto {{ $manifest->id }} / {{ $service->warehouse->name }}</p>
            <h1>{{ $manifest->vehicle_plate }} @if ($manifest->trailer_plate)<small>{{ $manifest->trailer_plate }}</small>@endif</h1>
            <p>{{ $service->service }} · {{ $service->zone }} · {{ $service->carrier_name ?? 'Transporte propio' }}</p>
        </div>
        <a href="{{ route('dispatch-manifests.index', ['scope' => $manifest->client_id.'-'.$manifest->warehouse_id]) }}" class="manifest-button manifest-button--light">Volver a Expediciones</a>
    </header>

    <div class="manifest-summary">
        <section class="manifest-card">
            <h2>Verificación de carga</h2>
            <p class="manifest-number">{{ $verified }} / {{ $total }}</p>
            <p class="manifest-muted">Identificadores verificados en la PDA</p>
            <progress value="{{ $verified }}" max="{{ max(1, $total) }}" aria-label="Progreso de carga"></progress>
        </section>
        <section class="manifest-card">
            <h2>Corte de expedición</h2>
            <p class="manifest-number">{{ $manifest->cutoff_at->setTimezone($service->timezone)->format('H:i') }}</p>
            <p>{{ $manifest->departure_date->format('d/m/Y') }} · {{ $service->timezone }}</p>
            @if ($manifest->signed_at === null && $manifest->cutoff_at->isPast())
                <p class="manifest-risk">Corte vencido</p>
            @endif
        </section>
        <section class="manifest-card">
            <h2>Firma de carga</h2>
            @if ($manifest->signed_at)
                <p class="manifest-number">Firmado</p>
                <p>{{ $manifest->signed_name }} · {{ $manifest->signed_at->setTimezone($service->timezone)->format('d/m/Y H:i') }}</p>
            @elseif ($manage && $total > 0 && $total === $verified)
                <form method="POST" action="{{ route('dispatch-manifests.sign', $manifest) }}">
                    @csrf
                    <label>Nombre de quien recibe la carga <input name="signed_name" maxlength="120" required></label>
                    <label class="manifest-check"><input type="checkbox" name="attestation" value="1" required> Confirmo la recepción de los bultos verificados.</label>
                    <button class="manifest-button" type="submit">Registrar firma</button>
                </form>
            @else
                <p class="manifest-muted">La firma se habilita tras verificar todas las lecturas.</p>
            @endif
        </section>
    </div>

    <section class="manifest-card">
        <h2>Expediciones del vehículo</h2>
        @if ($manage && $manifest->signed_at === null)
            <form class="manifest-filters" method="POST" action="{{ route('dispatch-manifests.assign', $manifest) }}">
                @csrf
                <label for="assign-dispatch">Salida preparada</label>
                <select id="assign-dispatch" name="dispatch_id" required>
                    <option value="">Selecciona un albarán</option>
                    @foreach ($pending as $dispatch)
                        <option value="{{ $dispatch->id }}">{{ $dispatch->dispatchNumber() }} · {{ $dispatch->loadedUnitsCount() }} uds</option>
                    @endforeach
                </select>
                @if (config('deca.dispatch.enabled'))
                    <label>Peso real en kg <input name="weight_kg" type="number" step="0.001" min="0.001" max="9999999" placeholder="Si falta en la salida"></label>
                @endif
                <button class="manifest-button" type="submit" @disabled($pending->isEmpty())>Asignar expedición</button>
            </form>
            {{ $pending->links() }}
        @endif
        <div class="manifest-table-wrap">
            <table class="manifest-table">
                <thead><tr><th>Salida / documentos</th><th>Estado</th><th>Carga</th><th>Acción</th></tr></thead>
                <tbody>
                    @forelse ($manifest->shipments as $shipment)
                        @php($dispatch = $shipment->dispatch)
                        <tr>
                            <td>
                                <a href="{{ route('dispatches.show', $dispatch) }}">{{ $dispatch->dispatchNumber() }}</a>
                                @if ($dispatch->sent_at)
                                    <small><a href="{{ route('dispatches.delivery-note', $dispatch) }}">Albarán PDF</a>
                                        @if ($dispatch->decaDocument && $manage)
                                            · <a href="{{ route('deca.show', $dispatch->decaDocument) }}">DECA</a>
                                        @endif
                                    </small>
                                @endif
                                @if ($manage && $simulationEnabled && ! in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_DRAFT, \App\Models\GoodsDispatch::STATUS_CANCELLED], true))
                                    <small><a href="{{ route('dispatch-manifests.simulation', [$manifest, $dispatch]) }}">Ver simulación</a></small>
                                @endif
                            </td>
                            <td><span class="manifest-pill">{{ $shipment->stage() }}</span>
                                @if ($shipment->delivered_at)<small>{{ $shipment->delivered_to }}</small>@endif
                                @if ($shipment->carrier)<small>Transportista · {{ $shipment->carrier->name }}</small>@endif
                                @foreach ($shipment->incidents as $incident)
                                    <small>{{ \App\Models\DispatchDeliveryIncident::CATEGORIES[$incident->category] }} · {{ $incident->details }}</small>
                                @endforeach
                            </td>
                            <td>{{ $shipment->units->whereNotNull('verified_at')->count() }} / {{ $shipment->units->count() }}
                                <details><summary>Ver identificadores</summary>
                                    <ul>
                                        @foreach ($shipment->units as $unit)
                                            <li>{{ $unit->code }} · {{ $unit->quantity_units }} uds · {{ $unit->verified_at ? 'Leído' : 'Pendiente' }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            </td>
                            <td>
                                @if ($manage && $shipment->delivered_at === null)
                                    @if ($dispatch->sent_at)
                                        <form method="POST" action="{{ route('dispatch-manifests.deliver', [$manifest, $dispatch]) }}">
                                            @csrf
                                            <label>Recibido por <input name="delivered_to" maxlength="120" required></label>
                                            <button class="manifest-button" type="submit">Registrar entrega</button>
                                        </form>
                                    @elseif ($manifest->signed_at)
                                        <form method="POST" action="{{ route('dispatch-manifests.depart', [$manifest, $dispatch]) }}">
                                            @csrf
                                            <button class="manifest-button" type="submit">Expedir salida</button>
                                        </form>
                                    @elseif ($shipment->units->whereNotNull('verified_at')->isEmpty())
                                        <form method="POST" action="{{ route('dispatch-manifests.unassign', [$manifest, $dispatch]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="manifest-button manifest-button--secondary" type="submit">Retirar del manifiesto</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                        @if ($manage && !$shipment->delivered_at)
                            <tr><td colspan="4">
                                @if ($carriers->isNotEmpty())
                                    <form class="manifest-filters" method="POST" action="{{ route('dispatch-manifests.carrier', [$manifest, $dispatch]) }}">
                                        @csrf
                                        <label>Transportista
                                            <select name="carrier_user_id" required>
                                                <option value="">Selecciona un transportista</option>
                                                @foreach ($carriers as $carrier)
                                                    <option value="{{ $carrier->id }}" @selected($shipment->carrier_user_id === $carrier->id)>{{ $carrier->name }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <button class="manifest-button manifest-button--secondary">Asignar transportista</button>
                                    </form>
                                @endif
                                @if (!$manifest->signed_at && !$dispatch->sent_at && $destinations->isNotEmpty())
                                    <details>
                                        <summary>Reasignar a otro vehículo</summary>
                                        <form class="manifest-form" method="POST" action="{{ route('dispatch-manifests.reassign', [$manifest, $dispatch]) }}">
                                            @csrf
                                            <label>Vehículo de destino <select name="destination_id" required>
                                                @foreach ($destinations as $target)<option value="{{ $target->id }}">{{ $target->vehicle_plate }} · {{ $target->departure_date->format('d/m/Y') }}</option>@endforeach
                                            </select></label>
                                            <label>Motivo <input name="reason" maxlength="500" required></label>
                                            @if ($shipment->units->whereNotNull('verified_at')->isNotEmpty())
                                                <p class="manifest-span">Lecturas a conciliar: {{ $shipment->units->whereNotNull('verified_at')->pluck('code')->implode(', ') }}</p>
                                                <label class="manifest-span">Códigos descargados y cotejados <textarea name="reconciled_codes" rows="2" required></textarea></label>
                                            @endif
                                            <label class="manifest-check manifest-span"><input type="checkbox" name="attestation" value="1" required> Confirmo la conciliación física de los bultos del vehículo de origen.</label>
                                            <div><button class="manifest-button">Confirmar reasignación</button></div>
                                        </form>
                                    </details>
                                @endif
                            </td></tr>
                        @endif
                    @empty
                        <tr><td colspan="4">Asigna una expedición preparada para iniciar la verificación.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
