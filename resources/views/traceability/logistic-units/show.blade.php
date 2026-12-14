@extends('layouts.dashboard')

@section('title', 'Matrícula '.$unit->code.' | MAXIMO WMS')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Stock', 'href' => route('stock.index')], ['label' => $unit->code]]" />
    <section class="surface-card item-form-card entity-form compact-card">
        <h1 class="ops-page-title">{{ $unit->code }}</h1>
        @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        <p>{{ $unit->statusLabel() }} · {{ $unit->kind === 'pallet' ? 'Palé' : 'Bulto' }} · {{ $unit->client?->name }}</p>
        <p>{{ $unit->contents['sku'] }} · Lote {{ $unit->contents['lot'] }} · {{ $unit->quantity() }} uds</p>
        <x-shelf-life :dates="$unit->contents['shelf_life']" />
        @if ($unit->status === \App\Models\LogisticUnit::ACTIVE)
            <p>{{ $unit->stockPallet?->pickingLocationLabel() ?? 'Sin ubicación registrada' }}</p>
            @if (auth()->user()->canAccessRole(\App\Models\Role::ALMACEN))
                <div class="action-buttons">
                    <a class="button-primary" href="{{ route('traceability.logistic-units.label', $unit) }}">Etiqueta imprimible</a>
                    @if ($unit->stockPallet)
                        <a class="button-secondary" href="{{ route('stock.logistic-units.index', $unit->stockPallet) }}">Ver partida</a>
                    @endif
                </div>
            @endif
        @endif
        <h2>Contenido registrado</h2>
        @foreach ($unit->contents['pieces'] as $piece)
            <p>{{ $piece['slot'] === 0 ? 'Palé completo' : 'Pico '.$piece['slot'] }} · {{ $piece['quantity'] }} uds</p>
            <x-stock-serials :numbers="$piece['serials']" />
        @endforeach
        <h2>Historial</h2>
        <ul>
            @foreach ($unit->events as $event)
                <li>
                    {{ $event->created_at->format('d/m/Y H:i') }} · {{ ucfirst($event->event) }}
                    @if (isset($event->detail['movement_id'])) · Movimiento {{ $event->detail['movement_id'] }} @endif
                    @if (isset($event->detail['location'])) · {{ $event->detail['location'] }} @endif
                    @if ($event->event === 'reubicada')
                        · Ubicación {{ $event->detail['from_location_id'] ?? 'sin asignar' }} → {{ $event->detail['to_location_id'] ?? 'sin asignar' }}
                    @endif
                    @if (auth()->user()->canAccessRole(\App\Models\Role::ALMACEN) && filled($event->detail['receipt_ids'] ?? []))
                        · {{ ($event->detail['receipt_scope'] ?? 'batch') === 'serials' ? 'Entradas de las series' : 'Entradas vinculadas a la partida' }}
                        @foreach ($event->detail['receipt_ids'] as $receipt)
                            <a href="{{ route('goods-receipts.show', $receipt) }}">#{{ $receipt }}</a>
                        @endforeach
                    @endif
                    @foreach (['from' => 'Origen', 'to' => 'Destino'] as $direction => $caption)
                        @if (isset($event->detail[$direction]))
                            <div>{{ $caption }}
                                @foreach ($event->detail[$direction] as $code)
                                    <a href="{{ route('traceability.logistic-units.show', $code) }}">{{ $code }}</a>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </li>
            @endforeach
        </ul>
    </section>
@endsection
