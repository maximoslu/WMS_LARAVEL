@extends('integrations.layout')

@section('title', 'Integraciones | MAXIMO WMS')

@section('integration-content')
    @php
        $states = ['pending' => 'Pendientes', 'succeeded' => 'Procesadas', 'failed' => 'Fallidas'];
        $connectionStates = [
            'active' => 'Disponible', 'revoked' => 'Revocada', 'expired' => 'Caducada',
            'client_inactive' => 'Cliente inactivo', 'issuer_unavailable' => 'Emisor sin acceso',
        ];
        $kinds = ['receipt_notice' => 'Aviso de entrada', 'return_request' => 'Solicitud de devolución', 'order' => 'Pedido externo', 'webhook' => 'Evento firmado', 'transport_label' => 'Etiqueta simulada', 'transport_cancel' => 'Anulación simulada', 'transport_return' => 'Etiqueta de devolución', 'shop_change' => 'Cambio de tienda', 'shop_cancel' => 'Anulación de tienda'];
        $errorLabels = [
            'connector_timeout' => 'Tiempo de espera simulado', 'temporary_error' => 'Fallo temporal de proceso',
            'invalid_order_lines' => 'Líneas rechazadas por el WMS', 'shipment_unavailable' => 'Expedición no disponible',
            'connection_unavailable' => 'Conexión inactiva', 'webhook_rejected' => 'Firma rechazada por el receptor',
            'order_unavailable' => 'Pedido externo no disponible', 'order_locked' => 'El pedido ya tiene preparación o reservas',
            'revision_outdated' => 'Revisión de tienda obsoleta', 'return_unavailable' => 'Devolución no autorizada',
            'label_on_other_connection' => 'Etiqueta de otra conexión', 'label_cancelled' => 'Etiqueta anulada',
            'label_unavailable' => 'Etiqueta no disponible', 'shipment_already_sent' => 'La expedición ya se ha enviado',
            'scope_unavailable' => 'Cliente, nave o expedición fuera del ámbito vigente',
            'invalid_receipt_notice' => 'Aviso rechazado por las reglas de entrada',
            'invalid_return_request' => 'Solicitud rechazada por las reglas de devolución',
        ];
    @endphp
    <section class="manifest-card">
        <h2>Cola de operaciones</h2>
        <p>{{ $counts->get('pending', 0) }} pendientes · {{ $counts->get('succeeded', 0) }} procesadas · {{ $counts->get('failed', 0) }} fallidas</p>
        <form class="manifest-filters" method="GET" action="{{ route('integration-admin.index') }}">
            <label for="queue-connection">Conexión</label>
            <select id="queue-connection" name="connection">
                <option value="">Todas</option>
                @foreach ($connections as $connection)
                    <option value="{{ $connection->id }}" @selected($selected?->id === $connection->id)>{{ $connection->name }} · {{ $connection->client->name }}</option>
                @endforeach
            </select>
            <label for="queue-status">Estado</label>
            <select id="queue-status" name="status">
                <option value="">Todos</option>
                @foreach ($states as $state => $label)
                    <option value="{{ $state }}" @selected(($filter['status'] ?? null) === $state)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="manifest-button">Filtrar</button>
        </form>

        <div class="manifest-table-wrap">
            <table class="manifest-table">
                <thead><tr><th>Operación</th><th>Cliente y conexión</th><th>Estado</th><th>Intentos</th><th>Resultado</th></tr></thead>
                <tbody>
                    @forelse ($operations as $operation)
                        <tr>
                            <td><strong>{{ $kinds[$operation->kind] }}</strong><br>{{ $operation->payload['order'] ?? $operation->external_id ?? ($operation->payload['type'] ?? '') }} · #{{ $operation->id }}</td>
                            <td>{{ $operation->connection->client->name }}<br>{{ $operation->connection->name }}</td>
                            <td>{{ ['pending' => 'Pendiente', 'succeeded' => 'Procesada', 'failed' => 'Fallida'][$operation->status] }}</td>
                            <td>{{ $operation->attempts }}</td>
                            <td>
                                @if ($operation->last_error)
                                    {{ $errorLabels[$operation->last_error] ?? $operation->last_error }}
                                @elseif (isset($operation->result['reference']))
                                    <a href="{{ route('merchandise-requests.show', $operation->order_id) }}">{{ $operation->result['reference'] }}</a>
                                @elseif (isset($operation->result['notice_reference']))
                                    {{ $operation->result['notice_reference'] }}
                                @elseif (isset($operation->result['return_reference']))
                                    {{ $operation->result['return_reference'] }}
                                @elseif (isset($operation->result['tracking']))
                                    {{ $operation->result['tracking'] }}
                                @elseif (isset($operation->result['http_status']))
                                    Receptor de laboratorio · {{ $operation->result['http_status'] }}
                                @endif
                                @if ($operation->status === 'pending')
                                    <br>Desde {{ $operation->available_at->format('d/m/Y H:i:s') }}
                                @endif
                                @if ($operation->status === 'failed' && ! $operation->manual_retry && in_array($operation->last_error, ['connector_timeout', 'temporary_error'], true))
                                    <form method="POST" action="{{ route('integration-admin.retry', $operation) }}">
                                        @csrf
                                        <button class="manifest-button" type="submit">Reintentar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Sin operaciones para estos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $operations->links() }}
    </section>

    <div class="manifest-grid">
        <section class="manifest-card">
            <h2>Conexiones</h2>
            <div class="manifest-table-wrap">
                <table class="manifest-table">
                    <thead><tr><th>Conexión</th><th>Disponibilidad y caducidad</th><th>Acción</th></tr></thead>
                    <tbody>
                        @forelse ($connections as $connection)
                            <tr>
                                <td><strong>{{ $connection->name }}</strong><br>{{ $connection->client->name }}<br>{{ $providers[$connection->provider]['name'] }} @if($connection->store_code) · {{ $connection->store_code }} @endif<br>{{ collect($connection->scopes)->map(fn ($scope) => $permissions[$scope])->join(' · ') }}</td>
                                <td>
                                    {{ $connectionStates[$connection->availability()] }}
                                    <br>{{ ($connection->revoked_at ?? $connection->expires_at)->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
                                </td>
                                <td>
                                    @unless ($connection->revoked_at)
                                        <form method="POST" action="{{ route('integration-admin.revoke', $connection) }}">
                                            @csrf
                                            <button class="manifest-button" type="submit" aria-label="Revocar {{ $connection->name }}">Revocar</button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3">Aún no hay conexiones.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="manifest-card">
            <h2>Nueva conexión de laboratorio</h2>
            <form method="POST" action="{{ route('integration-admin.store') }}">
                @csrf
                <p><label for="integration-name">Nombre</label><br><input id="integration-name" name="name" value="{{ old('name') }}" maxlength="100" required></p>
                <p><label for="integration-client">Cliente</label><br><select id="integration-client" name="client_id" required>
                    <option value="">Selecciona un cliente</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected((int) old('client_id') === $client->id)>{{ $client->name }}</option>
                    @endforeach
                </select></p>
                <p><label for="integration-provider">Contrato</label><br><select id="integration-provider" name="provider" required>
                    @foreach ($providers as $provider => $contract)
                        <option value="{{ $provider }}" @selected(old('provider') === $provider)>{{ $contract['name'] }}</option>
                    @endforeach
                </select></p>
                <p><label for="integration-store-code">Identificador de tienda</label><br><input id="integration-store-code" name="store_code"
                    value="{{ old('store_code') }}" maxlength="80" placeholder="Sólo para el contrato de tienda"></p>
                <p><label><input type="checkbox" name="sync_enabled" value="1" @checked(old('sync_enabled'))> Conciliar disponibilidad de la tienda periódicamente</label></p>
                <fieldset>
                    <legend>Permisos</legend>
                    @foreach ($permissions as $scope => $label)
                        <label style="display:block"><input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, old('scopes', []), true))> {{ $label }}</label>
                    @endforeach
                </fieldset>
                <p><label><input type="checkbox" name="simulate_failure" value="1" @checked(old('simulate_failure'))> Simular un fallo en el primer intento</label></p>
                <button class="manifest-button" type="submit">Crear credencial</button>
            </form>
        </section>
    </div>

    <section class="manifest-card">
        <h2>Vincular una solicitud de comprador a una devolución</h2>
        <form class="manifest-filters" method="POST" action="{{ route('integration-admin.buyer-return.link') }}">
            @csrf
            <label for="buyer-reference">Referencia de la solicitud</label>
            <input id="buyer-reference" name="buyer_reference" maxlength="36" required>
            <label for="case-reference">Referencia del expediente</label>
            <input id="case-reference" name="case_reference" maxlength="36" required>
            <button type="submit" class="manifest-button">Vincular</button>
        </form>
    </section>
@endsection
