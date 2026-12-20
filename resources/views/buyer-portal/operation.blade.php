@extends('layouts.auth')

@section('title', 'Mi compra | MAXIMO WMS')

@section('content')
    @php
        $orderStates = ['cancelled' => 'Cancelada', 'shipped' => 'Expedida', 'partially_shipped' => 'Expedida parcialmente', 'processing' => 'En preparación'];
        $shipmentStates = ['delivered' => 'Entregada', 'shipped' => 'Expedida'];
        $returnStates = ['pending_review' => 'Pendiente de revisión'] + \App\Models\ReturnCase::STATES;
    @endphp
    <div class="portal-form">
        <h1>Mi compra</h1>
        <dl>
            <dt>Referencia</dt>
            <dd>{{ $order['reference'] }}</dd>
            @isset($orderStates[$order['status']])
                <dt>Estado</dt>
                <dd>{{ $orderStates[$order['status']] }}</dd>
            @endisset
        </dl>

        @if ($order['items'] !== [])
            <section aria-labelledby="buyer-items-heading">
                <h2 id="buyer-items-heading">Artículos de la compra</h2>
                <ul class="portal-list">
                    @foreach ($order['items'] as $item)
                        <li><span>{{ $item['description'] ?? 'Artículo' }}</span><span>{{ $item['units'] }} ud.</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($order['shipments'] !== [])
            <section aria-labelledby="buyer-shipments-heading">
                <h2 id="buyer-shipments-heading">Expediciones</h2>
                <ul class="portal-list">
                    @foreach ($order['shipments'] as $shipment)
                        <li>
                            <strong>{{ $shipment['reference'] }}</strong>
                            @isset($shipmentStates[$shipment['status']])
                                <span class="portal-status">{{ $shipmentStates[$shipment['status']] }}</span>
                            @endisset
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($returns !== null)
            <section aria-labelledby="buyer-returns-heading">
                <h2 id="buyer-returns-heading">Solicitudes de devolución</h2>
                <ul class="portal-list">
                    @forelse ($returns as $entry)
                        <li>
                            <span class="portal-list-title">
                                <strong>Expedición {{ $entry['shipment_reference'] }}</strong>
                                <small class="portal-address">Solicitud {{ $entry['reference'] }}</small>
                                <small>{{ \Carbon\CarbonImmutable::parse($entry['created_at'])->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</small>
                            </span>
                            @isset($returnStates[$entry['status']])
                                <span class="portal-status">{{ $returnStates[$entry['status']] }}</span>
                            @endisset
                        </li>
                    @empty
                        <li class="portal-empty">Todavía no hay solicitudes para esta compra.</li>
                    @endforelse
                </ul>
            </section>
        @endif

        @if ($order['can_request_return'])
            <form class="portal-form" method="POST" action="{{ route('buyer-portal.returns.store') }}">
                @csrf
                <input type="hidden" name="operation_key" value="{{ old('operation_key', $operationKey) }}">
                <h2>Solicitar devolución</h2>
                <label for="buyer-return-shipment">Expedición</label>
                <select id="buyer-return-shipment" class="auth-input" name="shipment_reference" required>
                    <option value="">Selecciona la expedición</option>
                    @foreach ($order['shipments'] as $shipment)
                        <option value="{{ $shipment['reference'] }}" @selected(old('shipment_reference') === $shipment['reference'])>{{ $shipment['reference'] }}</option>
                    @endforeach
                </select>
                <label for="buyer-return-reason">Motivo de la devolución</label>
                <select id="buyer-return-reason" class="auth-input" name="reason" required>
                    <option value="">Selecciona un motivo</option>
                    <option value="damaged" @selected(old('reason') === 'damaged')>Artículo dañado</option>
                    <option value="wrong_item" @selected(old('reason') === 'wrong_item')>Artículo incorrecto</option>
                    <option value="other" @selected(old('reason') === 'other')>Otro motivo</option>
                </select>
                <label for="buyer-return-comment">Comentario (opcional)</label>
                <textarea id="buyer-return-comment" class="auth-input" name="comment" maxlength="1000">{{ old('comment') }}</textarea>
                <button class="button-primary portal-button" type="submit">Enviar solicitud</button>
            </form>
        @endif

        <form method="POST" action="{{ route('buyer-portal.logout') }}">
            @csrf
            <button type="submit" class="portal-row-action">Salir de mi compra</button>
        </form>
    </div>
@endsection
