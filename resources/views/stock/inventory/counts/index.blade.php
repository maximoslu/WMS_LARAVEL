@extends('layouts.dashboard')

@section('title', 'Recuentos físicos | MAXIMO WMS')
@section('topbar_title', 'RECUENTOS FÍSICOS')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Inventario', 'href' => route('stock.inventory.index')], ['label' => 'Recuentos físicos']]" />
    <div class="wms-list-page">
        <section class="surface-card compact-card wms-list-header">
            <div>
                <span class="wms-list-eyebrow">Inventario</span>
                <div class="wms-list-title-row"><h2>Sesiones de recuento</h2></div>
                <p class="wms-list-subtitle">Conteo ciego, recuento de diferencias y ajuste autorizado.</p>
            </div>
            @if ($manager)
                <a class="button-primary" href="{{ route('stock.counts.create') }}">Nuevo recuento y programación</a>
            @else
                <a class="button-primary" href="{{ route('pda.inventory.index') }}">Abrir terminal de recuento</a>
            @endif
        </section>

        <section class="surface-card compact-card p-4">
            <form method="get" class="flex flex-wrap items-end gap-3 mb-4">
                <label class="auth-field"><span>Estado</span>
                    <select class="auth-input" name="status">
                        <option value="">Todas las sesiones</option>
                        <option value="in_progress" @selected(request('status') === 'in_progress')>Abiertas</option>
                        <option value="completed" @selected(request('status') === 'completed')>Cerradas</option>
                    </select>
                </label>
                <button class="button-secondary">Filtrar</button>
            </form>
            <div class="overflow-x-auto ops-table-scroll">
                <table class="data-table table-compact w-full" aria-label="Sesiones de recuento">
                    <thead><tr><th>Sesión</th><th>Cliente y zona</th><th>Operarios</th><th class="wms-table-number">Resueltas</th><th>Estado</th></tr></thead>
                    <tbody>
                        @forelse ($sessions as $inventory)
                            <tr>
                                <td><a class="underline" href="{{ $manager ? route('stock.counts.show', $inventory) : route('pda.inventory.show', $inventory->id) }}">Recuento #{{ $inventory->id }}</a>
                                    <div class="text-sm">{{ $inventory->started_at->format('d/m/Y H:i') }}</div></td>
                                <td>{{ $inventory->client->name }} · {{ $inventory->scope_filters['zone'] }}</td>
                                <td>{{ $inventory->counter?->name ?? 'Pendiente' }} / {{ $inventory->recounter?->name ?? 'Pendiente' }}</td>
                                <td class="wms-table-number">{{ $inventory->resolved_count }} de {{ $inventory->count_lines_count }}</td>
                                <td>{{ $inventory->isInProgress() ? 'Abierta' : 'Cerrada' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">No hay sesiones en esta vista.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $sessions->links() }}
        </section>
    </div>
@endsection
