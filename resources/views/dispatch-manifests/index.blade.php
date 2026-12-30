@extends('dispatch-manifests.layout')

@section('title', 'Expediciones y transporte | MAXIMO WMS')

@section('workbench')
    <div class="manifest-board">
        <header class="manifest-board-header">
            <h1>Expediciones y transporte</h1>
            <div class="manifest-board-actions">
                @if ($canViewAll)
                    <a href="{{ route('dispatch-manifests.index', ['scope' => 'all'] + \Illuminate\Support\Arr::except($filters, ['scope', 'client_id'])) }}" class="manifest-button manifest-button--light">Todos los clientes</a>
                    <a href="{{ route('transport-vehicles.index') }}" class="manifest-button manifest-button--light">Vehículos</a>
                @endif
                <a href="{{ route('dispatches.index') }}" class="manifest-button manifest-button--light">Ir a Salidas</a>
            </div>
        </header>

        <form class="manifest-card manifest-board-filters" method="GET" action="{{ route('dispatch-manifests.index') }}">
            @if ($global)
                <input type="hidden" name="scope" value="all">
            @endif
            <label>Cliente
                <select name="client_id">
                    <option value="">Todos los clientes</option>
                    @foreach ($clients as $id => $name)
                        <option value="{{ $id }}" @selected((int) ($filters['client_id'] ?? 0) === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Nave
                <select name="warehouse_id">
                    <option value="">Todas las naves</option>
                    @foreach ($warehouses as $id => $name)
                        <option value="{{ $id }}" @selected((int) ($filters['warehouse_id'] ?? 0) === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Estado
                <select name="stage">
                    <option value="">Todos los estados</option>
                    @foreach ($states as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['stage'] ?? null) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Desde <input type="date" name="date_from" value="{{ $filters['date_from'] ?? $filters['date'] ?? '' }}"></label>
            <label>Hasta <input type="date" name="date_to" value="{{ $filters['date_to'] ?? $filters['date'] ?? '' }}"></label>
            <label>Referencia <input name="referencia" value="{{ $reference }}" placeholder="Pedido o salida" maxlength="60"></label>
            <div class="manifest-board-actions">
                <button type="submit" class="manifest-button">Filtrar</button>
                <a class="manifest-button manifest-button--secondary" href="{{ route('dispatch-manifests.index', $global ? ['scope' => 'all'] : []) }}">Limpiar</a>
            </div>
            <details class="manifest-board-extra" @if (filled($filters['carrier'] ?? null) || filled($filters['plate'] ?? null) || $load !== null) open @endif>
                <summary>Filtros de transporte</summary>
                <div>
                    <label>Transportista o servicio <input name="carrier" maxlength="120" value="{{ $filters['carrier'] ?? '' }}"></label>
                    <label>Matrícula <input name="plate" maxlength="20" value="{{ $filters['plate'] ?? '' }}"></label>
                    <label>Estado de carga
                        <select name="carga">
                            <option value="">Todas</option>
                            @foreach (['pending' => 'Pendiente', 'loading' => 'En curso', 'complete' => 'Firmada'] as $value => $label)
                                <option value="{{ $value }}" @selected($load === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </details>
        </form>

        <div class="manifest-board-summary">
            <div><span>Salidas en plazo</span><strong>{{ $cutoffs['total'] ? $cutoffs['on_time'].' / '.$cutoffs['total'] : 'Sin datos' }}</strong></div>
            <div><span>Expediciones retrasadas</span><strong>{{ $cutoffs['pending_count'] ? $cutoffs['delayed_count'] : 'Sin datos' }}</strong></div>
            <div><span>Salidas en riesgo <small>Próximos 60 minutos</small></span><strong>{{ $cutoffs['pending_count'] ? $cutoffs['risk_count'] : 'Sin datos' }}</strong></div>
        </div>

        <nav class="manifest-board-nav" aria-label="Ámbitos de expediciones">
            <a href="#pendientes-expediciones">Pendientes</a>
            <a href="#en-curso-expediciones">En curso</a>
            <a href="#historico-expediciones">Histórico de salidas y expediciones</a>
        </nav>

        @if ($documents !== null && $documents->isNotEmpty())
            @include('dispatch-manifests.documents')
        @endif

        @if ($cutoffs['rows']->isNotEmpty())
            <details class="manifest-card manifest-board-risks">
                <summary>Salidas con corte vencido o próximo</summary>
                <ul>
                    @foreach ($cutoffs['rows'] as $risk)
                        <li>
                            @if ($operatingScopes->has($risk->client_id.'-'.$risk->warehouse_id))
                                <a href="{{ route('dispatch-manifests.show', $risk->id) }}">{{ $risk->dispatch_number }} · {{ $risk->vehicle_plate }}</a>
                            @else
                                {{ $risk->dispatch_number }} · {{ $risk->vehicle_plate }}
                            @endif
                            <small>{{ $risk->minutes_remaining > 0 ? $risk->minutes_remaining.' min para el corte' : 'Corte vencido' }}</small>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif

        <div class="manifest-board-queues">
            @include('dispatch-manifests.pending')
            @include('dispatch-manifests.active-manifests')
        </div>

        @include('dispatch-manifests.history')

        @if (auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
            @if ($scope !== null)
                <details class="manifest-card manifest-board-management" @if ($errors->any()) open @endif>
                    <summary>Gestionar manifiestos y servicios de transporte</summary>
                    @include('dispatch-manifests.management')
                </details>
            @elseif (! $global)
                <p class="manifest-muted">Selecciona un cliente y una nave autorizados para crear manifiestos o configurar servicios.</p>
            @endif
        @endif
    </div>
@endsection
