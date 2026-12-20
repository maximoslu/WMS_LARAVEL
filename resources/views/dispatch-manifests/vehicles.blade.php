@extends('dispatch-manifests.layout')

@section('title', 'Vehículos de transporte | MAXIMO WMS')

@section('workbench')
    <header class="manifest-hero">
        <h1>Vehículos de transporte</h1>
        <a href="{{ route('dispatch-manifests.index') }}" class="manifest-button manifest-button--light">Expediciones</a>
    </header>
    <section class="manifest-card">
        <h2>{{ $vehicle->exists ? 'Editar vehículo' : 'Añadir vehículo' }}</h2>
        <form method="post" class="manifest-form" action="{{ $vehicle->exists ? route('transport-vehicles.update', $vehicle) : route('transport-vehicles.store') }}">
            @csrf
            @if ($vehicle->exists) @method('PUT') @endif
            <label>Matrícula <input name="plate" maxlength="20" required value="{{ old('plate', $vehicle->plate) }}"></label>
            <label>Tipo
                <select name="vehicle_type" required>
                    @foreach (\App\Support\VehicleType::OPTIONS as $key => $label)
                        <option value="{{ $key }}" @selected(old('vehicle_type', $vehicle->vehicle_type) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Empresa titular <input name="owner_name" maxlength="180" required value="{{ old('owner_name', $vehicle->owner_name) }}"></label>
            <label>NIF de la empresa <input name="owner_tax_id" maxlength="30" value="{{ old('owner_tax_id', $vehicle->owner_tax_id) }}"></label>
            <label>Capacidad en pallets <input type="number" min="1" max="65535" name="pallet_capacity" value="{{ old('pallet_capacity', $vehicle->pallet_capacity) }}"></label>
            <label>Carga útil en kg <input type="number" min="1" max="1000000" name="payload_kg" value="{{ old('payload_kg', $vehicle->payload_kg) }}"></label>
            <label>Flota
                <select name="monge"><option value="0">Otra empresa</option><option value="1" @selected((bool) old('monge', $vehicle->monge))>Transportes Monge</option></select>
            </label>
            <label>Estado
                <select name="active"><option value="1" @selected((bool) old('active', $vehicle->active))>Activo</option><option value="0" @selected(! (bool) old('active', $vehicle->active))>Inactivo</option></select>
            </label>
            <div><button type="submit" class="manifest-button">Guardar</button>
                @if ($vehicle->exists) <a href="{{ route('transport-vehicles.index') }}">Volver al listado</a> @endif
            </div>
        </form>
    </section>
    @if ($vehicles)
        <section class="manifest-card">
            <h2>Flota registrada</h2>
            <div class="manifest-table-wrap">
                <table class="manifest-table"><thead><tr><th>Matrícula</th><th>Titular</th><th>Tipo</th><th>Capacidad</th><th>Estado</th><th>Acción</th></tr></thead>
                    <tbody>
                        @forelse ($vehicles as $record)
                            <tr><td>{{ $record->plate }}</td><td>{{ $record->owner_name }}</td><td>{{ \App\Support\VehicleType::label($record->vehicle_type) }}</td>
                                <td>{{ $record->pallet_capacity ?? '—' }} pallets · {{ $record->payload_kg ?? '—' }} kg</td>
                                <td>{{ $record->active ? 'Activo' : 'Inactivo' }}</td>
                                <td><a href="{{ route('transport-vehicles.edit', $record) }}">Editar e historial</a></td></tr>
                        @empty
                            <tr><td colspan="6">Todavía no hay vehículos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $vehicles->links() }}
        </section>
    @else
        <section class="manifest-card">
            <h2>Historial de la ficha</h2>
            <ul>@forelse ($history as $event)
                <li>{{ $event->occurred_at?->format('d/m/Y H:i') }} · {{ $event->user_name }} · {{ $event->description }}
                    <small>{{ $event->new_values['plate'] ?? '' }} · {{ ($event->new_values['active'] ?? false) ? 'Activo' : 'Inactivo' }}</small>
                </li>
            @empty <li>Sin modificaciones registradas.</li> @endforelse</ul>
            {{ $history->links() }}
        </section>
    @endif
@endsection
