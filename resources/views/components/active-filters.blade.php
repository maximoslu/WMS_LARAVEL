@props(['filters', 'context' => []])

@php($activeFilters = collect($filters)->filter())

<div class="wms-filter-summary wms-active-filters" role="group" aria-label="Filtros aplicados">
    @forelse ($activeFilters as $filter)
        <span class="wms-filter-token">{{ $filter }}</span>
    @empty
        <span class="wms-filter-muted">Sin filtros aplicados</span>
    @endforelse

    @foreach ($context as $detail)
        <span class="wms-filter-muted">{{ $detail }}</span>
    @endforeach
</div>
