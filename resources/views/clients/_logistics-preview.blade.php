@php
    $modeLabel = is_string($modeValue) ? \App\Enums\MerchandiseManagementMode::tryFrom($modeValue)?->label() : null;
    $rotationLabel = is_string($rotationValue) ? \App\Enums\StockRotationPolicy::tryFrom($rotationValue)?->label() : null;
    $ruleLabel = is_string($preparationRule) ? (\App\Services\Logistics\ClientLogisticsProfile::RULES[$preparationRule] ?? null) : null;
    $checks = [
        ['active', 'Circuito tradicional y portal', 'Cliente activo. El portal requiere permisos.', 'Cliente inactivo.', true],
        ['show_storage_occupancy_to_client', 'Ocupación del almacén', 'Visible en el portal.', 'Oculta en el portal.', true],
        ['show_stock_total_to_client', 'Total global de stock', 'Visible en el portal.', 'Solo consulta de existencias y partidas.', true],
        ['send_order_preparation_pdf_to_client', 'PDF de preparación', 'Adjunto al correo del pedido.', 'El correo del pedido va sin ese adjunto.', false],
        ['allow_order_line_required_units', 'Mínimo por línea', 'El cliente puede indicar la cantidad mínima que necesita.', 'El pedido usa la cantidad solicitada.', false],
    ];
@endphp

<section class="item-catalog-section" aria-labelledby="perfil-previo">
    <h3 id="perfil-previo">Vista previa al guardar</h3>
    <dl class="item-form-grid" aria-live="polite">
        <div class="auth-field">
            <dt><strong>Modalidad predeterminada</strong></dt>
            <dd>
                <span data-client-summary="mode">{{ $modeLabel ?? 'Selecciona una modalidad' }}</span>
                <small class="helper-text">Se aplica a las referencias sin modalidad específica ni excepción por prefijo.</small>
            </dd>
        </div>
        <div class="auth-field">
            <dt><strong>Regla comercial</strong></dt>
            <dd>
                <span data-client-summary="rule">{{ $ruleLabel ?? 'Operativa actual' }}</span>
                <small class="helper-text" data-client-summary="preparation-detail"></small>
            </dd>
        </div>
        <div class="auth-field">
            <dt><strong>Rotación de stock</strong></dt>
            <dd data-client-summary="rotation">{{ $rotationLabel ?? 'Operativa actual' }}</dd>
        </div>
        @foreach ($checks as [$name, $label, $enabled, $disabled, $default])
            <div class="auth-field">
                <dt><strong>{{ $label }}</strong></dt>
                <dd data-client-option="{{ $name }}" data-enabled="{{ $enabled }}" data-disabled="{{ $disabled }}">
                    {{ old($name, $client->{$name} ?? $default) ? $enabled : $disabled }}
                </dd>
            </div>
        @endforeach
        <div class="auth-field">
            <dt><strong>Reservas de stock</strong></dt>
            <dd>{{ $logisticsCapabilities['stock_reservations'] ? 'Activadas para el cliente.' : 'Sin activar para el cliente.' }}</dd>
        </div>
    </dl>
    <p class="form-error" data-client-preparation-warning role="alert" hidden>{{ $incompatiblePreparation }}</p>
    <a href="#modulos-logisticos">Consultar disponibilidad y requisitos de los módulos</a>
</section>
