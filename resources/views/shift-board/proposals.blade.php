@extends('layouts.dashboard')

@section('title', 'Propuestas del turno | MAXIMO WMS')

@section('content')
    <div class="page-header">
        <h1>Propuestas del turno</h1>
        <a class="button-secondary" href="{{ route('shift-board.index', \Illuminate\Support\Arr::only($filters, ['client_id', 'warehouse_id'])) }}">Volver al panel de turno</a>
    </div>

    <form method="get" action="{{ route('shift-board.proposals') }}" class="surface-card compact-card mb-4 flex flex-wrap items-end gap-3 p-4">
        @foreach ([
            'client_id' => ['Cliente', 'Todos los clientes', $clients],
            'warehouse_id' => ['Nave', 'Todas las naves', $warehouses],
            'type' => ['Operación', 'Todas las operaciones', $types],
        ] as $field => [$label, $all, $options])
            <div class="min-w-36">
                <label for="proposal-{{ $field }}" class="mb-1 block">{{ $label }}</label>
                <select class="auth-input" name="{{ $field }}" id="proposal-{{ $field }}">
                    <option value="">{{ $all }}</option>
                    @foreach ($options as $value => $name)
                        <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <button type="submit" class="button-primary">Filtrar</button>
        @if ($filters !== [])
            <a class="button-secondary" href="{{ route('shift-board.proposals') }}">Limpiar filtros</a>
        @endif
    </form>

    @if ($proposals->isEmpty())
        <p class="surface-card compact-card p-4">No hay propuestas pendientes en este ámbito.</p>
    @else
        <ul class="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
            @foreach ($proposals as $proposal)
                @php
                    $isUnlocated = $proposal->type === 'ubicacion';
                    $label = match ($proposal->type) {
                        'ubicacion' => $proposal->reference.' · Partida #'.$proposal->source_id,
                        'preparacion' => 'Pedido #'.$proposal->source_id,
                        'reposicion' => $proposal->reference.' · Regla #'.$proposal->source_id,
                        default => $proposal->reference ?? 'Recuento #'.$proposal->source_id,
                    };
                    [$origin, $action] = match ($proposal->type) {
                        'recepcion' => ['goods-receipts.show', 'Revisar entrada'],
                        'preparacion' => ['merchandise-requests.show', 'Revisar pedido'],
                        'carga' => ['dispatch-manifests.show', 'Abrir carga'],
                        'expedicion' => ['dispatch-manifests.show', 'Abrir expedición'],
                        'recuento' => ['stock.counts.show', 'Abrir recuento'],
                        'ubicacion' => ['stock.relocations.create', 'Abrir Reubicar stock'],
                        'reposicion' => ['picking.index', 'Revisar reposición'],
                    };
                    $originParameters = match ($proposal->type) {
                        'ubicacion' => [
                            'client_id' => $proposal->client_id,
                            'item_id' => $proposal->item_id,
                            'stock_pallet_id' => $proposal->source_id,
                        ],
                        'reposicion' => [
                            'scope' => $proposal->client_id.':'.$proposal->warehouse_id,
                            'stage' => 'replenishment',
                            'replenishment_rule' => $proposal->source_id,
                        ],
                        default => [$proposal->source_id],
                    };
                @endphp
                <li class="surface-card compact-card grid content-start gap-2 p-4">
                    <p class="font-semibold">{{ $types[$proposal->type] }}</p>
                    <h2 class="break-words text-lg font-semibold">{{ $label }}</h2>
                    <p>{{ $proposal->client_name }} · {{ $proposal->warehouse_name }}</p>
                    @if ($proposal->type === 'preparacion')
                        <p>{{ number_format((int) $proposal->quantity_units, 0, ',', '.') }} unidades reservadas en esta nave</p>
                    @endif
                    @if ($proposal->type === 'reposicion')
                        <dl class="grid gap-1">
                            <div><dt class="inline font-medium">Origen</dt> <dd class="inline">{{ $proposal->replenishment['origin'] }}</dd></div>
                            <div><dt class="inline font-medium">Destino</dt> <dd class="inline">{{ $proposal->replenishment['destination'] }}</dd></div>
                        </dl>
                        <p>
                            {{ number_format($proposal->replenishment['quantity_units'], 0, ',', '.') }} {{ $proposal->replenishment['quantity_units'] === 1 ? 'unidad propuesta' : 'unidades propuestas' }}
                            @unless (\App\Support\Stock\LotNormalizer::isNoLotAlias($proposal->replenishment['lot']))
                                · Lote {{ $proposal->replenishment['lot'] }}
                            @endunless
                        </p>
                    @endif
                    @if ($isUnlocated)
                        <p>
                            @unless (\App\Support\Stock\LotNormalizer::isNoLotAlias($proposal->lot))
                                Lote {{ $proposal->lot }} ·
                            @endunless
                            {{ number_format((int) $proposal->quantity_units, 0, ',', '.') }} unidades registradas
                        </p>
                        @unless ($canOpenStockRelocation)
                            <p>Comprueba la ubicación física y facilita la referencia de la partida a un responsable con acceso a Reubicar stock.</p>
                        @endunless
                    @endif
                    @if ($proposal->reference_date)
                        <time datetime="{{ \Illuminate\Support\Carbon::parse($proposal->reference_date)->toDateString() }}">
                            {{ \Illuminate\Support\Carbon::parse($proposal->reference_date)->format('d/m/Y') }}
                        </time>
                    @endif
                    @if (!$isUnlocated || $canOpenStockRelocation)
                        <div class="mt-1">
                            <a class="button-secondary" href="{{ route($origin, $originParameters) }}" aria-label="{{ $action }} {{ $label }}">{{ $action }}</a>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $proposals->links() }}</div>
    @endif
@endsection
