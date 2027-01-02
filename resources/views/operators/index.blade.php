@extends('layouts.dashboard')

@section('title', 'Operarios de almacén | MAXIMO WMS')
@section('topbar_title', 'Operarios de almacén')

@section('content')
    <div class="wms-list-page wms-admin-page">
        <section class="surface-card compact-card ops-page-header">
            <div class="ops-page-headline">
                <h2 class="ops-page-title page-title-compact">Operarios de almacén</h2>
                <div class="action-buttons">
                    <a class="button-secondary compact-button" href="{{ route('operators.activity.index') }}">Control de actividad</a>
                    <a class="button-primary compact-button" href="{{ route('operators.create') }}">Crear operario</a>
                </div>
            </div>
        </section>

        <section class="surface-card compact-card">
            <form method="GET" action="{{ route('operators.index') }}" class="item-filter-form compact-filters filters-compact">
                <label class="auth-field">
                    <span>Nombre o usuario</span>
                    <input class="auth-input" type="search" name="search" value="{{ $search }}">
                </label>
                <label class="auth-field">
                    <span>Estado</span>
                    <select class="auth-input" name="status">
                        <option value="all" @selected($status === 'all')>Todos</option>
                        <option value="active" @selected($status === 'active')>Activos</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactivos</option>
                    </select>
                </label>
                <div class="action-buttons">
                    <button class="button-primary compact-button" type="submit">Filtrar</button>
                    <a class="button-secondary compact-button" href="{{ route('operators.index') }}">Limpiar</a>
                </div>
            </form>
        </section>

        <section class="surface-card compact-card">
            <div class="data-table-wrap">
                <table class="data-table table-compact" aria-label="Operarios de almacén">
                    <thead>
                        <tr><th>Operario</th><th>Naves autorizadas</th><th>Estado</th><th>Acciones</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($operators as $worker)
                            <tr>
                                <td><strong>{{ $worker->name }}</strong><br>{{ $worker->username }}</td>
                                <td>
                                    @forelse ($worker->operatorWarehouses->sortBy('name') as $warehouse)
                                        <div>{{ $warehouse->filterLabel() }}</div>
                                    @empty
                                        Sin naves asignadas
                                    @endforelse
                                </td>
                                <td><span class="status-badge {{ $worker->active ? 'status-badge--active' : 'status-badge--inactive' }}">{{ $worker->active ? 'Activo' : 'Inactivo' }}</span></td>
                                <td>
                                    <div class="action-buttons">
                                        <a class="button-secondary compact-button" href="{{ route('operators.edit', $worker) }}">Editar</a>
                                        <a class="button-secondary compact-button" href="{{ route('operators.activity.index', ['worker_id' => $worker->id]) }}">Ver actividad</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4">No hay operarios para estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $operators->links() }}
        </section>
    </div>
@endsection
