@extends('dispatch-manifests.layout')

@section('title', 'Expediciones de todos los clientes | MAXIMO WMS')

@section('workbench')
    <header class="manifest-hero">
        <div><h1>Expediciones de todos los clientes</h1><p>Consulta de manifiestos y salidas. Las acciones de carga requieren un ámbito operativo.</p></div>
        <a href="{{ route('dispatch-manifests.index') }}" class="manifest-button manifest-button--light">Ámbitos operativos</a>
    </header>
    <form class="manifest-card manifest-form" method="get" action="{{ route('dispatch-manifests.index') }}">
        <input type="hidden" name="scope" value="all">
        <label>Cliente
            <select name="client_id">
                <option value="">Todos los clientes</option>
                @foreach ($clients as $id => $name)
                    <option value="{{ $id }}" @selected((int) ($filters['client_id'] ?? 0) === $id)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>Nave
            <select name="warehouse_id">
                <option value="">Todas las naves</option>
                @foreach ($warehouses as $id => $name)
                    <option value="{{ $id }}" @selected((int) ($filters['warehouse_id'] ?? 0) === $id)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>Transportista o servicio <input name="carrier" maxlength="120" value="{{ $filters['carrier'] ?? '' }}"></label>
        <label>Matrícula <input name="plate" maxlength="20" value="{{ $filters['plate'] ?? '' }}"></label>
        <label>Fecha de salida <input name="date" type="date" value="{{ $filters['date'] ?? '' }}"></label>
        <label>Estado
            <select name="stage">
                <option value="">Todos los estados</option>
                @foreach ($states as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['stage'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Pedido o salida <input name="referencia" maxlength="60" value="{{ $filters['referencia'] ?? '' }}"></label>
        <div><button class="manifest-button" type="submit">Filtrar</button> <a href="{{ route('dispatch-manifests.index', ['scope' => 'all']) }}">Limpiar</a></div>
    </form>
    <section class="manifest-card">
        <div class="manifest-table-wrap" role="region" aria-label="Expediciones de todos los clientes" tabindex="0">
            <table class="manifest-table">
                <thead><tr><th scope="col">Fecha</th><th scope="col">Cliente y nave</th><th scope="col">Vehículo</th><th scope="col">Pedido y salida</th><th scope="col">Estado</th></tr></thead>
                <tbody>
                    @forelse ($shipments as $row)
                        <tr>
                            <td><time datetime="{{ $row->departure_date }}">{{ \Illuminate\Support\Carbon::parse($row->departure_date)->format('d/m/Y') }}</time></td>
                            <td>{{ $row->client_name }}<small>{{ $row->warehouse_name }}</small></td>
                            <td>
                                @if ($operatingScopes->has($row->client_id.'-'.$row->warehouse_id))
                                    <a href="{{ route('dispatch-manifests.show', $row->manifest_id) }}">{{ $row->vehicle_plate }}</a>
                                @else
                                    {{ $row->vehicle_plate }}
                                @endif
                                <small>{{ $row->carrier_name ?? \App\Support\TransportMode::label($row->mode) }}</small>
                            </td>
                            <td>{{ $row->request_id ? 'SOL-'.str_pad((string) $row->request_id, 6, '0', STR_PAD_LEFT) : '—' }}<small>{{ $row->dispatch_number ?? '—' }}</small></td>
                            <td>{{ $states[$row->stage] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No hay expediciones para estos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $shipments->links() }}
    </section>
@endsection
