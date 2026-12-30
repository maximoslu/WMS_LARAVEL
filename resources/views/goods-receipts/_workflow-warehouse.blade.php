@php
    $currentWarehouse = $row['unlocated_warehouse_id'] ?? $locations->firstWhere('id', $row['location_id'] ?? 0)?->warehouse_id;
@endphp
<label class="auth-field receipt-line-warehouse">
    <span>Nave</span>
    <select class="auth-input" data-line-warehouse>
        <option value="">Elige nave</option>
        @foreach ($warehouseOptions ?? [] as $warehouse)
            <option value="{{ $warehouse->id }}" data-warehouse-client="{{ $warehouse->client_id }}" @selected((int) $currentWarehouse === $warehouse->id)>
                {{ $warehouse->name }} · {{ $warehouse->code }}
            </option>
        @endforeach
    </select>
</label>
