@extends('layouts.dashboard')

@section('title', 'Control de actividad de operarios | MAXIMO WMS')
@section('topbar_title', 'Control de actividad de operarios')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Control de actividad de operarios']]" />

    <section class="surface-card item-filter-card compact-card" aria-label="Filtros de actividad">
        <form method="GET" action="{{ route('operators.activity.index') }}" class="stock-filters compact-filters filters-compact">
            <label class="auth-field"><span>Trabajador</span>
                <select name="worker_id" class="auth-input">
                    <option value="">Todos</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((int) ($filters['worker_id'] ?? 0) === $user->id)>{{ $user->name }}{{ $user->active ? '' : ' (inactivo)' }}</option>
                    @endforeach
                </select>
            </label>
            <label class="auth-field"><span>Desde</span><input name="date_from" type="date" class="auth-input" value="{{ $filters['date_from'] }}"></label>
            <label class="auth-field"><span>Hasta</span><input name="date_to" type="date" class="auth-input" value="{{ $filters['date_to'] }}"></label>
            <label class="auth-field"><span>Nave</span>
                <select name="warehouse_id" class="auth-input">
                    <option value="">Todas</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected((int) ($filters['warehouse_id'] ?? 0) === $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="auth-field"><span>Cliente</span>
                <select name="client_id" class="auth-input">
                    <option value="">Todos</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected((int) ($filters['client_id'] ?? 0) === $client->id)>{{ $client->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="auth-field"><span>Operación</span>
                <select name="category" class="auth-input">
                    <option value="">Todas</option>
                    @foreach ($categories as $value => $category)
                        <option value="{{ $value }}" @selected(($filters['category'] ?? '') === $value)>{{ $category }}</option>
                    @endforeach
                </select>
            </label>
            <label class="auth-field"><span>Referencia</span><input name="reference" type="search" class="auth-input" value="{{ $filters['reference'] ?? '' }}"></label>
            <label class="auth-field"><span>Pedido o entrada</span><input name="document" type="search" class="auth-input" value="{{ $filters['document'] ?? '' }}"></label>
            <div class="stock-filter-actions action-buttons">
                <button class="button-primary compact-button btn-compact">Filtrar</button>
                <a href="{{ route('operators.activity.index') }}" class="button-secondary compact-button btn-compact">Limpiar</a>
            </div>
        </form>
    </section>

    @if ($summary->isNotEmpty())
        <section class="surface-card stock-table-shell compact-card">
            <h2>Resumen del periodo</h2>
            <p>Las entradas y los pedidos se cuentan una vez por trabajador. Las asignaciones se consultan en el historial.</p>
            <div class="data-table-wrap ops-table-scroll">
                <table class="data-table table-compact" aria-label="Resumen del periodo">
                    <thead><tr><th>Trabajador</th><th>Entradas gestionadas</th><th>Palés completos reubicados</th><th>Líneas preparadas</th><th>Pedidos atendidos</th><th>Inventarios con intervención</th><th>Incidencias</th></tr></thead>
                    <tbody>
                    @foreach ($summary as $worker)
                        <tr>
                            <th scope="row">{{ $users->firstWhere('id', $worker->actor_id)?->name ?? $worker->actor_name ?? 'Usuario #'.$worker->actor_id }}</th>
                            <td>{{ number_format($worker->receipts, 0, ',', '.') }}</td>
                            <td>{{ number_format($worker->pallets, 0, ',', '.') }}</td>
                            <td>{{ number_format($worker->picked_lines, 0, ',', '.') }}</td>
                            <td>{{ number_format($worker->orders, 0, ',', '.') }}</td>
                            <td>{{ number_format($worker->inventories, 0, ',', '.') }}</td>
                            <td>{{ number_format($worker->incidents, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="surface-card stock-table-shell compact-card">
        <h2>Historial de operaciones</h2>
        <div class="data-table-wrap ops-table-scroll">
            <table class="data-table table-compact" aria-label="Historial cronológico de operaciones">
                <thead><tr><th>Fecha y hora</th><th>Actor</th><th>Operación</th><th>Ámbito</th><th>Referencia</th><th>Resultado</th><th>Detalle</th></tr></thead>
                <tbody>
                @forelse ($activities as $activity)
                    @php
                        $date = \Illuminate\Support\Carbon::parse($activity->happened_at, 'UTC')->tz('Europe/Madrid');
                        $actor = $activity->actor_name ?: ($activity->actor_id ? 'Usuario #'.$activity->actor_id : (in_array($activity->channel, ['system', 'scheduler', 'queue'], true) ? 'Sistema' : 'Sin actor registrado'));
                        $ref = collect([$activity->reference, $activity->document, $activity->order_code])->filter()->unique()->implode(' · ');
                        $origin = $warehouseNames->get($activity->origin_warehouse_id);
                        $destination = $warehouseNames->get($activity->warehouse_id);
                    @endphp
                    <tr>
                        <td><time datetime="{{ $date->toIso8601String() }}">{{ $date->format('d/m/Y H:i') }}</time></td>
                        <td><strong>{{ $actor }}</strong></td>
                        <td>{{ $categories[$activity->category] }}</td>
                        <td>{{ $clientNames->get($activity->client_id, '—') }}<small class="table-subline">{{ collect([$origin, $destination])->filter()->unique()->implode(' → ') }}</small></td>
                        <td>{{ $ref ?: '—' }}</td>
                        <td>{{ $activity->category === 'relocation' ? 'Mercancía reubicada' : $activity->description }}
                            @if ($activity->units !== null)
                                <small class="table-subline">{{ number_format($activity->units, 0, ',', '.') }} uds.</small>
                            @endif
                        </td>
                        <td><a href="{{ route('operators.activity.show', [$activity->record_source, $activity->id]) }}">Ver detalle</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7">No hay operaciones con estos filtros.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $activities->links() }}
    </section>
@endsection
