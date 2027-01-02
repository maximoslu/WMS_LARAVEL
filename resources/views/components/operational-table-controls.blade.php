@props(['table', 'list', 'counts', 'filters', 'label' => 'Estado', 'statusParam' => 'status', 'allowCsv' => true])

@php
    $query = array_filter(
        [...$filters, $statusParam => $list->status, 'sort' => $list->sort],
        fn ($value) => is_scalar($value) && $value !== ''
    );
@endphp

<div class="ops-table-controls" data-operational-controls="{{ $table }}">
    <nav aria-label="{{ $label }}" class="ops-table-states">
        @foreach (['all' => 'Todos', ...$list->statuses] as $key => $name)
            @php
                $tone = match ($key) {
                    'draft', 'without_stock' => 'pending',
                    'preparing', 'pending_review' => 'process',
                    'pending' => 'review',
                    'partially_fulfilled' => 'partial',
                    'completed', 'confirmed', 'active', 'with_stock' => 'success',
                    'cancelled', 'inactive' => 'error',
                    'sent' => 'reserved',
                    default => null,
                };
            @endphp
            <a href="{{ request()->url() }}?{{ http_build_query([...$query, $statusParam => $key]) }}"
                @if ($tone) class="ops-table-state--{{ $tone }}" @endif
                @if ($list->status === $key) aria-current="true" @endif>
                @if ($tone)<i aria-hidden="true"></i>@endif
                {{ $name }} <span>{{ $counts[$key] ?? 0 }}</span>
            </a>
        @endforeach
    </nav>
    <div class="ops-table-tools">
        <form method="GET" action="{{ request()->url() }}">
            @foreach (array_diff_key($query, ['sort' => true]) as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <label for="{{ $table }}-sort">Orden</label>
            <select id="{{ $table }}-sort" name="sort">
                <option value="">Predeterminado</option>
                @foreach ($list->sorts as $key => [$name])
                    <option value="{{ $key }}" @selected($list->sort === $key)>{{ $name }}</option>
                @endforeach
            </select>
            <button type="submit" class="button-secondary">Ordenar</button>
        </form>
        @if ($allowCsv)
            <a class="button-secondary" href="{{ request()->url() }}?{{ http_build_query([...$query, 'export' => 'csv']) }}">CSV filtrado</a>
        @endif
        <button type="button" class="button-secondary" data-operational-columns hidden
            aria-expanded="false" aria-controls="{{ $table }}-columns">Columnas</button>
        @if ($list->sort !== '')
            <p class="ops-table-order">Orden actual: <strong>{{ $list->sorts[$list->sort][0] }}</strong></p>
        @endif
        <div id="{{ $table }}-columns" data-operational-options role="group" aria-label="Columnas visibles" hidden></div>
    </div>
</div>
