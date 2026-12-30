@php
    $defaultMode = ! $movement->exists && $movement instanceof \App\Models\GoodsReceipt ? \App\Support\TransportMode::AGENCY : null;
    $mode = old('transport_mode', $movement->transport_mode ?? $defaultMode);
    $data = $movement->transport_data ?? [];
    $orderTransport = $orderTransport ?? false;
@endphp
<div @class(['transport-mode-fields item-form-field--full', 'order-transport-fields' => $orderTransport]) data-transport-mode-fields>
    <div class="transport-mode-service">
        <label class="auth-field"><span>{{ $orderTransport ? 'Modalidad de transporte' : 'Servicio de transporte' }}</span>
            <select name="transport_mode" class="auth-input" data-transport-mode required>
                <option value="">{{ $orderTransport ? 'Selecciona una modalidad' : 'Selecciona quién realiza el servicio' }}</option>
                @foreach (\App\Support\TransportMode::OPTIONS as $value => $label)
                    <option value="{{ $value }}" @selected($mode === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('transport_mode')<small class="form-error">{{ $message }}</small>@enderror
        </label>
        @unless ($orderTransport)
        @if ($compactTransport ?? false)
            <details class="transport-mode-help">
                <summary>Cómo se contabiliza el transporte</summary>
        @else
            <div class="transport-mode-help">
        @endif
            <p data-transport-monge>Selecciona un vehículo activo de Monge. Para un tráiler a cargo de MAXIMO selecciona Subcontratado.</p>
            <p>Monge y subcontratado por MAXIMO suman un servicio de transporte. La agencia y el transporte del cliente no suman viajes de MAXIMO.</p>
            <small class="helper-text" aria-label="Cami&oacute;n propio">Equivalencia anterior: Camión propio MAXIMO corresponde a Monge o subcontratado; Camión externo corresponde al transporte del cliente.</small>
            @if ($movement->exists && $movement->transport_mode === null)
                <p>Registro anterior: {{ \App\Support\TransportMode::label(null, (bool) $movement->camion_propio) }}. Selecciona la modalidad real antes de confirmar.</p>
            @endif
        @if ($compactTransport ?? false)
            </details>
        @else
            </div>
        @endif
        @endunless
    </div>
    <label class="auth-field"><span>{{ $orderTransport ? 'Matrícula' : 'Matrícula del vehículo / tractora' }}</span>
        <input name="transport[tractor_plate]" list="monge-vehicles" maxlength="20" class="auth-input" value="{{ old('transport.tractor_plate', $data['tractor_plate'] ?? '') }}" data-transport-plate>
        <datalist id="monge-vehicles">@foreach (\App\Models\TransportVehicle::mongeOptions() as $plate => $type)<option value="{{ $plate }}" data-type="{{ $type }}">{{ \App\Support\VehicleType::label($type) }} · Monge</option>@endforeach</datalist>
        @error('transport.tractor_plate')<small class="form-error">{{ $message }}</small>@enderror
    </label>
    <div class="transport-mode-external" data-transport-external>
        <label class="auth-field"><span>{{ $orderTransport ? 'Transportista' : 'Razón social del transportista' }}</span><input name="transport[carrier_name]" maxlength="180" class="auth-input" value="{{ old('transport.carrier_name', $data['carrier_name'] ?? '') }}">@error('transport.carrier_name')<small class="form-error">{{ $message }}</small>@enderror</label>
        <label class="auth-field"><span>{{ $orderTransport ? 'NIF' : 'NIF del transportista' }}</span><input name="transport[carrier_tax_id]" maxlength="30" class="auth-input" value="{{ old('transport.carrier_tax_id', $data['carrier_tax_id'] ?? '') }}">@error('transport.carrier_tax_id')<small class="form-error">{{ $message }}</small>@enderror</label>
    </div>
    <label class="auth-field" data-transport-trailer><span>Matrícula del semirremolque</span><input name="transport[trailer_plate]" maxlength="20" class="auth-input" value="{{ old('transport.trailer_plate', $data['trailer_plate'] ?? '') }}">@error('transport.trailer_plate')<small class="form-error">{{ $message }}</small>@enderror</label>
    @if ($orderTransport)
        <p class="helper-text order-transport-note" data-transport-monge @if ($mode !== 'monge') hidden @endif>Selecciona un vehículo activo de Monge. Para un tráiler a cargo de MAXIMO, elige Subcontratado.</p>
        @if ($movement->exists && $movement->transport_mode === null)
            <p class="helper-text order-transport-note">Registro anterior: {{ \App\Support\TransportMode::label(null, (bool) $movement->camion_propio) }}. Selecciona la modalidad real antes de confirmar.</p>
        @endif
        <details class="order-transport-note order-context-help">
            <summary>Cómputo y modalidades anteriores</summary>
            <p>Monge y subcontratado por MAXIMO suman un servicio de transporte. La agencia y el transporte del cliente quedan fuera de ese cómputo.</p>
            <p>Equivalencia anterior: Camión propio MAXIMO corresponde a Monge o subcontratado. Camión externo corresponde al transporte del cliente.</p>
        </details>
    @endif
</div>
