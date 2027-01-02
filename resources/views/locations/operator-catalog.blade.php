@extends('layouts.dashboard')

@section('title', 'Ubicaciones | MAXIMO WMS')
@section('topbar_title', 'Ubicaciones')

@section('content')
    <section class="ops-page-headline">
        <h2 class="ops-page-title">Ubicaciones</h2>
    </section>
    <div class="surface-card compact-card">
        <form class="item-filter-form" method="GET" action="{{ route('locations.index') }}">
            <label class="auth-field">
                <span>Nave</span>
                <select class="auth-input" name="warehouse_id">
                    <option value="">Todas las naves autorizadas</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected($warehouse->id === $filters['warehouse_id'])>{{ $warehouse->filterLabel() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="auth-field">
                <span>Código o nombre</span>
                <input class="auth-input" type="search" name="search" value="{{ $filters['search'] }}" maxlength="100">
            </label>
            <button type="submit" class="button-primary compact-button">Filtrar</button>
        </form>
        <div class="data-table-wrap">
            <table class="data-table table-compact" aria-label="Ubicaciones autorizadas">
                <thead><tr><th>Nave</th><th>Código</th><th>Ubicación</th></tr></thead>
                <tbody>
                    @forelse ($locations as $location)
                        <tr>
                            <td>{{ $location->warehouse->filterLabel() }}</td>
                            <td>{{ $location->code }}</td>
                            <td>{{ $location->name ?: $location->code }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No hay ubicaciones activas para este filtro.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $locations->links() }}
    </div>
@endsection
