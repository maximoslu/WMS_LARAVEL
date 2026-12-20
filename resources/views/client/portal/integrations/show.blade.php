@extends('layouts.dashboard')

@section('title', 'Detalle de integración | MAXIMO WMS')
@section('topbar_title', 'Detalle de integración')

@section('content')
    @php
        $date = fn (string $iso) => \Carbon\CarbonImmutable::parse($iso)->timezone('Europe/Madrid')->format('d/m/Y H:i');
        $syncStates = ['pending' => 'Pendiente', 'succeeded' => 'Procesado', 'failed' => 'Con incidencia'];
        $statusLabels = ['active' => 'Disponible', 'revoked' => 'Revocada', 'expired' => 'Caducada', 'unavailable' => 'No disponible'];
    @endphp
    <div class="client-portal">
        <a class="portal-row-action" href="{{ route('client-portal.integrations.index') }}">← Tiendas e integraciones</a>
        <section class="portal-panel">
            <h1>{{ $connection['store_name'] ?: $connection['name'] }}</h1>
            @if(session('status')) <p role="status">{{ session('status') }}</p> @endif
            <dl class="portal-form">
                <div><dt>Proveedor</dt><dd>{{ $connection['provider_name'] }}</dd></div>
                <div><dt>Contrato de integración</dt><dd>{{ $connection['contract'] }}</dd></div>
                <div><dt>Estado de la conexión</dt><dd>{{ $statusLabels[$connection['availability']] }}</dd></div>
                @if ($connection['store_code'])
                    <div><dt>Código de tienda</dt><dd>{{ $connection['store_code'] }}</dd></div>
                @endif
                @if ($connection['simulated'])
                    <div><dt>Entorno</dt><dd>Simulación de laboratorio</dd></div>
                @endif
                <div><dt>Última sincronización</dt><dd>{{ $connection['last_synced_at'] ? $date($connection['last_synced_at']) : 'Sin sincronizaciones registradas' }}</dd></div>
            </dl>
        </section>

        @if ($canConfigure)
            <form class="portal-panel portal-form" method="POST" action="{{ route('client-portal.integrations.update', $connection['id']) }}">
                @csrf
                @method('PUT')
                <h2>Preferencias de tienda</h2>
                <label for="store-name">Nombre</label>
                <input id="store-name" class="auth-input" name="store_name" value="{{ old('store_name', $connection['store_name'] ?: $connection['name']) }}" maxlength="100" required>
                @error('store_name') <p role="alert">{{ $message }}</p> @enderror
                <input type="hidden" name="sync_enabled" value="0">
                <label class="portal-choice"><input type="checkbox" name="sync_enabled" value="1" @checked(old('sync_enabled', $connection['sync_enabled']))> Habilitar sincronización de laboratorio</label>
                @error('sync_enabled') <p role="alert">{{ $message }}</p> @enderror
                <button class="portal-row-action" type="submit">Guardar preferencias</button>
            </form>
        @endif

        <section class="portal-panel">
            <h2>Sincronización de pedidos</h2>
            <ul class="portal-list">
                @forelse ($orders as $order)
                    <li>
                        <span class="portal-list-title">
                            <strong>{{ $order['external_id'] }}</strong>
                            <small>{{ $date($order['updated_at']) }}</small>
                        </span>
                        @isset($syncStates[$order['status']])
                            <span class="portal-status">{{ $syncStates[$order['status']] }}</span>
                        @endisset
                    </li>
                @empty
                    <li class="portal-empty">Todavía no hay pedidos sincronizados en esta conexión.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
