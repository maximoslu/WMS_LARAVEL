@if (config('deca.dispatch.enabled') && $dispatch->canEditDeliveryAddress())
    @php
        $transport = array_replace(app(\App\Services\Deca\DispatchDecaService::class)->defaults($dispatch), $dispatch->transport_data ?? []);
        $orderTransport = $dispatch->merchandise_request_id !== null;
    @endphp
    <fieldset @class(['surface-card compact-card', 'order-deca-panel' => $orderTransport]) data-deca-transport>
        <legend>DECA de esta salida</legend>
        @if ($orderTransport)
            @include('dispatches._order-deca-summary')
            <p class="helper-text">Revisa el vehículo y la carga real. El DECA se emite al confirmar el envío.</p>
        @else
            <p>Origen y cargador: MÁXIMO SERVICIOS LOGÍSTICOS S.L.U. · {{ config('deca.dispatch.origin') }}</p>
            <p>Destino: {{ $dispatch->effectiveDeliveryAddress() ?: 'Completa la dirección de entrega.' }}</p>
            <p>El DECA se emitirá al confirmar el envío, antes de iniciar el transporte. Al confirmar, revisa que estos datos coincidan con el vehículo y la carga real. Puedes guardar la preparación con estos datos pendientes.</p>
        @endif
        <div @class(['wms-filter-grid', 'order-deca-input-grid' => $orderTransport])>
            <label class="auth-field">
                <span>Peso total de la mercancía (kg)</span>
                <input name="transport[weight_kg]" inputmode="decimal" maxlength="15" class="auth-input" value="{{ old('transport.weight_kg', $transport['weight_kg'] ?? '') }}">
                @error('transport.weight_kg')<small class="form-error">{{ $message }}</small>@enderror
            </label>
            <label class="auth-field">
                <span>Fecha del transporte</span>
                <input type="date" name="transport[transport_date]" class="auth-input" value="{{ old('transport.transport_date', $transport['transport_date'] ?? now('Europe/Madrid')->toDateString()) }}">
                @error('transport.transport_date')<small class="form-error">{{ $message }}</small>@enderror
            </label>
        </div>
        <div @class(['order-deca-options' => $orderTransport])>
            @if ($dispatch->client->requiresVehicleType())
                <p @class(['helper-text' => $orderTransport])>El remolque se determina a partir del tipo de vehículo seleccionado.</p>
            @else
                <input type="hidden" name="transport[articulated]" value="0">
                <label>
                    <input type="checkbox" name="transport[articulated]" value="1" data-deca-articulated @checked(old('transport.articulated', $transport['articulated'] ?? false))>
                    Lleva remolque / semirremolque
                </label>
            @endif
            <input type="hidden" name="transport[special_authorization]" value="0">
            <label>
                <input type="checkbox" name="transport[special_authorization]" value="1" data-deca-special @checked(old('transport.special_authorization', $transport['special_authorization'] ?? false))>
                Requiere autorización especial de circulación
            </label>
        </div>
        <label @class(['auth-field', 'order-compact-field' => $orderTransport]) data-deca-authorization>
            <span>Número de autorización</span>
            <input name="transport[authorization_number]" maxlength="100" class="auth-input" value="{{ old('transport.authorization_number', $transport['authorization_number'] ?? '') }}">
            @error('transport.authorization_number')<small class="form-error">{{ $message }}</small>@enderror
        </label>
        <label class="auth-field">
            <span>Observaciones del transporte (opcional)</span>
            <textarea name="transport[notes]" rows="2" maxlength="2000" class="auth-input">{{ old('transport.notes', $transport['notes'] ?? '') }}</textarea>
        </label>
    </fieldset>
@endif
