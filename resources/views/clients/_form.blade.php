@php
    $isEditing = $client->exists;
    $clientCode = old('client_code', $client->code);
    $modeValue = old('merchandise_management_mode', $client->merchandise_management_mode?->value ?? 'pallets');
    $rotationValue = old('stock_rotation_policy', $client->stock_rotation_policy?->value);
    $preparationRule = old('logistics_preparation.rule', $client->logistics_preparation['rule'] ?? 'legacy');
    $incompatiblePreparation = 'Selecciona una regla sin palés completos para un cliente exclusivamente por unidades.';
    $breadcrumbs = [
        ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
        ['label' => 'Gestión'],
        ['label' => 'Clientes', 'href' => \App\Support\OperationalTable::returnUrl(request(), 'clients.index')],
        ['label' => $isEditing ? 'Editar' : 'Crear'],
    ];
@endphp
<x-breadcrumbs :items="$breadcrumbs" />

<div class="surface-card item-form-card entity-form compact-card">
    <div class="item-form-header">
        <div class="app-copy">
            <span class="status-chip small-badge badge-compact">{{ $isEditing ? 'Edición' : 'Alta' }}</span>
            <h2 class="ops-page-title page-title-compact">{{ $isEditing ? 'Editar cliente' : 'Nuevo cliente' }}</h2>
            <p>Configura la ficha del cliente, su perfil logístico y la dirección que se utiliza en expediciones y albaranes.</p>
            <nav aria-label="Secciones de la ficha" class="action-buttons">
                <a class="button-secondary compact-button btn-compact" href="#perfil-logistico">Perfil logístico</a>
                <a class="button-secondary compact-button btn-compact" href="#modulos-logisticos">Módulos y dependencias</a>
                @if (! empty($showPortalPilot))
                    <a class="button-secondary compact-button btn-compact" href="#piloto-portal">Piloto de autoservicio</a>
                @endif
            </nav>
        </div>
    </div>

    <form method="POST" action="{{ $isEditing ? route('clients.update', $client) : route('clients.store') }}" class="item-form" data-client-logistics-form>
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        @include('clients._logistics-preview')

        <div class="item-form-grid">
            <label class="auth-field">
                <span>Nombre</span>
                <input type="text" name="name" value="{{ old('name', $client->name) }}" class="auth-input" maxlength="255" required>
                @error('name')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field">
                <span>Código</span>
                <input type="text" name="client_code" value="{{ is_string($clientCode) ? $clientCode : '' }}" class="auth-input" maxlength="60" required>
                @error('code')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field item-form-field--full">
                <span>Dirección de entrega</span>
                <textarea name="delivery_address" class="auth-input" rows="3" maxlength="1000">{{ old('delivery_address', $client->delivery_address) }}</textarea>
                @error('delivery_address')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field">
                <span>Código postal</span>
                <input type="text" name="delivery_postal_code" value="{{ old('delivery_postal_code', $client->delivery_postal_code) }}" class="auth-input" maxlength="20">
                @error('delivery_postal_code')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field">
                <span>Ciudad</span>
                <input type="text" name="delivery_city" value="{{ old('delivery_city', $client->delivery_city) }}" class="auth-input" maxlength="120">
                @error('delivery_city')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field">
                <span>Provincia</span>
                <input type="text" name="delivery_province" value="{{ old('delivery_province', $client->delivery_province) }}" class="auth-input" maxlength="120">
                @error('delivery_province')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>

            <label class="auth-field">
                <span>País</span>
                <input type="text" name="delivery_country" value="{{ old('delivery_country', $client->delivery_country) }}" class="auth-input" maxlength="120">
                @error('delivery_country')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>
        </div>

        <label class="toggle-field">
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" @checked(old('active', $client->active ?? true))>
            <span>Cliente activo para operativa y asignación de usuarios</span>
        </label>

        <label class="toggle-field">
            <input type="hidden" name="show_storage_occupancy_to_client" value="0">
            <input type="checkbox" name="show_storage_occupancy_to_client" value="1" @checked(old('show_storage_occupancy_to_client', $client->show_storage_occupancy_to_client ?? true))>
            <span>
                Mostrar ocupación de almacén al cliente
                <small class="helper-text">Permite que los usuarios de este cliente vean el total de huecos utilizados en el almacén.</small>
            </span>
        </label>

        <label class="toggle-field">
            <input type="hidden" name="show_stock_total_to_client" value="0">
            <input type="checkbox" name="show_stock_total_to_client" value="1" @checked(old('show_stock_total_to_client', $client->show_stock_total_to_client ?? true))>
            <span>
                Mostrar total global de stock al cliente
                <small class="helper-text">Permite que los usuarios de este cliente vean el total global de palés almacenados.</small>
            </span>
        </label>

        <label class="toggle-field">
            <input type="hidden" name="send_order_preparation_pdf_to_client" value="0">
            <input type="checkbox" name="send_order_preparation_pdf_to_client" value="1" @checked(old('send_order_preparation_pdf_to_client', $client->send_order_preparation_pdf_to_client ?? false))>
            <span>
                Enviar preparación del pedido al cliente
                <small class="helper-text">Adjunta el PDF de preparación al correo que recibe el cliente al registrar un pedido.</small>
            </span>
        </label>

        <label class="toggle-field">
            <input type="hidden" name="allow_order_line_required_units" value="0">
            <input type="checkbox" name="allow_order_line_required_units" value="1" @checked(old('allow_order_line_required_units', $client->allow_order_line_required_units ?? false))>
            <span>
                Permitir necesidad a cubrir en las líneas del pedido
                <small class="helper-text">Permite que el cliente indique opcionalmente la cantidad mínima de unidades que necesita recibir.</small>
            </span>
        </label>

        <h2 class="ops-page-title page-title-compact" id="perfil-logistico">Perfil logístico</h2>

        <fieldset class="item-catalog-section">
            <legend>Modalidad de gestión de mercancía</legend>
            <label class="auth-field">
                <span>Modalidad predeterminada</span>
                <select name="merchandise_management_mode" class="auth-input" required>
                    @foreach (\App\Enums\MerchandiseManagementMode::cases() as $mode)
                        <option value="{{ $mode->value }}" @selected($modeValue === $mode->value)>{{ $mode->label() }}</option>
                    @endforeach
                </select>
                @error('merchandise_management_mode')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </label>
            @if ($client->unit_managed_sku_prefix)
                <small class="helper-text">Las referencias que comienzan por {{ $client->unit_managed_sku_prefix }} se gestionan por unidades de forma predeterminada.</small>
            @endif
        </fieldset>

        @if ($isEditing && $client->isCiAuto())
            <label class="toggle-field">
                <input type="hidden" name="allow_unit_stock_deficit" value="0">
                <input type="checkbox" name="allow_unit_stock_deficit" value="1" @checked(old('allow_unit_stock_deficit', $client->allow_unit_stock_deficit))>
                <span>Permitir salidas por unidades con déficit
                    <small class="helper-text">Excepción temporal hasta la conciliación del inventario físico.</small>
                </span>
            </label>
        @endif

        <fieldset class="item-catalog-section">
            <legend>Trazabilidad</legend>
            <label class="auth-field">
                <span>Rotación en preparaciones y expediciones</span>
                <select name="stock_rotation_policy" class="auth-input">
                    <option value="">Operativa actual</option>
                    @foreach (\App\Enums\StockRotationPolicy::cases() as $policy)
                        <option value="{{ $policy->value }}" @selected($rotationValue === $policy->value)>{{ $policy->label() }}</option>
                    @endforeach
                </select>
            </label>
        </fieldset>

        @include('clients._logistics-preparation')
        @include('clients._logistics-modules')

        <div class="item-form-actions action-buttons">
            <a href="{{ \App\Support\OperationalTable::returnUrl(request(), 'clients.index') }}" class="button-secondary compact-button btn-compact">Cancelar</a>
            <button type="submit" class="button-primary compact-button btn-compact">{{ $isEditing ? 'Guardar cambios' : 'Crear cliente' }}</button>
        </div>
    </form>
</div>

@if (! empty($showPortalPilot))
    @include('clients._portal-pilot')
@endif

@if ($isEditing)
    <div class="surface-card item-form-card entity-form compact-card">
        <div class="item-form-header">
            <div class="app-copy">
                <h2 class="ops-page-title page-title-compact">Emails para albaranes</h2>
                <p>Estos correos recibirán avisos de nuevos albaranes de entrada, pero no tendrán acceso a WMS.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('clients.receipt-emails.store', $client) }}" class="item-form">
            @csrf

            <div class="item-form-grid">
                <label class="auth-field">
                    <span>Email</span>
                    <input type="email" name="email" value="{{ old('email') }}" class="auth-input" maxlength="255" placeholder="administracion@cliente.com" required>
                    @error('email')
                        <small class="form-error">{{ $message }}</small>
                    @enderror
                </label>

                <label class="auth-field">
                    <span>Nombre (opcional)</span>
                    <input type="text" name="name" value="{{ old('name') }}" class="auth-input" maxlength="255">
                    @error('name')
                        <small class="form-error">{{ $message }}</small>
                    @enderror
                </label>
            </div>

            <div class="item-form-actions action-buttons">
                <button type="submit" class="button-primary compact-button btn-compact">Añadir email</button>
            </div>
        </form>

        @if ($receiptEmailRecipients->isEmpty())
            <p class="helper-text">Todavía no hay emails adicionales configurados para este cliente.</p>
        @else
            <ul class="client-receipt-email-list">
                @foreach ($receiptEmailRecipients as $recipient)
                    <li class="client-receipt-email-item">
                        <span>
                            <strong>{{ $recipient->email }}</strong>
                            @if ($recipient->name)
                                <span class="users-table-email">{{ $recipient->name }}</span>
                            @endif
                        </span>
                        <form
                            method="POST"
                            action="{{ route('clients.receipt-emails.destroy', [$client, $recipient]) }}"
                            onsubmit="return confirm('¿Eliminar este email de la lista de albaranes?');"
                        >
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button-secondary compact-button btn-table">Eliminar</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="surface-card item-form-card entity-form compact-card">
        <div class="item-form-header">
            <div class="app-copy">
                <h2 class="ops-page-title page-title-compact">Emails para albaranes de salida</h2>
                <p>Estos correos recibirán el albarán de salida cuando se envíe un pedido. Sirve para carretilleros, responsables de almacén o contactos sin usuario WMS.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('clients.dispatch-emails.store', $client) }}" class="item-form">
            @csrf

            <div class="item-form-grid">
                <label class="auth-field">
                    <span>Email</span>
                    <input type="email" name="email" value="{{ old('email') }}" class="auth-input" maxlength="255" placeholder="carretillero@cliente.com" required>
                    @error('email')
                        <small class="form-error">{{ $message }}</small>
                    @enderror
                </label>

                <label class="auth-field">
                    <span>Nombre (opcional)</span>
                    <input type="text" name="name" value="{{ old('name') }}" class="auth-input" maxlength="255">
                    @error('name')
                        <small class="form-error">{{ $message }}</small>
                    @enderror
                </label>
            </div>

            <div class="item-form-actions action-buttons">
                <button type="submit" class="button-primary compact-button btn-compact">Añadir email de salida</button>
            </div>
        </form>

        @if ($dispatchEmailRecipients->isEmpty())
            <p class="helper-text">Todavía no hay emails adicionales configurados para albaranes de salida.</p>
        @else
            <ul class="client-receipt-email-list">
                @foreach ($dispatchEmailRecipients as $recipient)
                    <li class="client-receipt-email-item">
                        <span>
                            <strong>{{ $recipient->email }}</strong>
                            @if ($recipient->name)
                                <span class="users-table-email">{{ $recipient->name }}</span>
                            @endif
                        </span>
                        <form
                            method="POST"
                            action="{{ route('clients.dispatch-emails.destroy', [$client, $recipient]) }}"
                            onsubmit="return confirm('¿Eliminar este email de la lista de albaranes de salida?');"
                        >
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button-secondary compact-button btn-table">Eliminar</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="surface-card item-form-card entity-form compact-card">
        <div class="item-form-header">
            <div class="app-copy">
                <h2 class="ops-page-title page-title-compact">Avisos de stock</h2>
                <p>Destinatarios exclusivos para alertas de stock. No se reutilizan los emails de albaranes.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('clients.stock-alert-emails.store', $client) }}" class="item-form">
            @csrf
            <div class="item-form-grid">
                <label class="auth-field">
                    <span>Email</span>
                    <input type="email" name="email" class="auth-input" maxlength="255" placeholder="stock@cliente.com" required>
                </label>
                <label class="toggle-field">
                    <input type="hidden" name="active" value="0">
                    <input type="checkbox" name="active" value="1" checked>
                    <span>Destinatario activo</span>
                </label>
            </div>
            <div class="item-form-actions action-buttons">
                <button type="submit" class="button-primary compact-button btn-compact">Añadir aviso</button>
            </div>
        </form>

        @if ($stockAlertEmailRecipients->isEmpty())
            <p class="helper-text">No hay destinatarios configurados para avisos de stock.</p>
        @else
            <ul class="client-receipt-email-list">
                @foreach ($stockAlertEmailRecipients as $recipient)
                    <li class="client-receipt-email-item">
                        <span><strong>{{ $recipient->email }}</strong> <span class="status-chip small-badge badge-compact">{{ $recipient->active ? 'Activo' : 'Inactivo' }}</span></span>
                        <form method="POST" action="{{ route('clients.stock-alert-emails.destroy', [$client, $recipient]) }}" onsubmit="return confirm('¿Eliminar este destinatario de avisos de stock?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button-secondary compact-button btn-table">Eliminar</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="surface-card item-form-card entity-form compact-card">
        <div class="item-form-header">
            <div class="app-copy">
                <h2 class="ops-page-title page-title-compact">Emails de preparación</h2>
                <p>Estos correos recibirán el detalle de la mercancía a preparar al registrar un pedido. Son útiles para carretilleros o responsables sin acceso a WMS.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('clients.preparation-emails.store', $client) }}" class="item-form">
            @csrf

            <div class="item-form-grid">
                <label class="auth-field">
                    <span>Email</span>
                    <input type="email" name="email" value="{{ old('email') }}" class="auth-input" maxlength="255" placeholder="carretillero@cliente.com" required>
                    @error('email')
                        <small class="form-error">{{ $message }}</small>
                    @enderror
                </label>

                <label class="auth-field">
                    <span>Nombre (opcional)</span>
                    <input type="text" name="name" value="{{ old('name') }}" class="auth-input" maxlength="255">
                    @error('name')
                        <small class="form-error">{{ $message }}</small>
                    @enderror
                </label>
            </div>

            <div class="item-form-actions action-buttons">
                <button type="submit" class="button-primary compact-button btn-compact">Añadir email de preparación</button>
            </div>
        </form>

        @if ($preparationEmailRecipients->isEmpty())
            <p class="helper-text">Todavía no hay destinatarios configurados para la preparación de pedidos.</p>
        @else
            <ul class="client-receipt-email-list">
                @foreach ($preparationEmailRecipients as $recipient)
                    <li class="client-receipt-email-item">
                        <span>
                            <strong>{{ $recipient->email }}</strong>
                            @if ($recipient->name)
                                <span class="users-table-email">{{ $recipient->name }}</span>
                            @endif
                        </span>
                        <form
                            method="POST"
                            action="{{ route('clients.preparation-emails.destroy', [$client, $recipient]) }}"
                            onsubmit="return confirm('¿Eliminar este email de la lista de preparación?');"
                        >
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button-secondary compact-button btn-table">Eliminar</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
