<label class="form-field flex flex-col gap-1">
    <span>Cliente</span>
    <select class="auth-input" name="client_id" required>
        <option value="">Elegir cliente</option>
        @foreach ($clients as $client)
            <option value="{{ $client->id }}" @selected((int) old('client_id') === $client->id)>{{ $client->name }}</option>
        @endforeach
    </select>
</label>
<label class="form-field flex flex-col gap-1">
    <span>Nave</span>
    <select class="auth-input" name="warehouse_id" required>
        <option value="">Elegir nave</option>
        @foreach ($warehouses as $warehouse)
            <option value="{{ $warehouse->id }}" data-owner="{{ $warehouse->client_id }}" @selected((int) old('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
        @endforeach
    </select>
</label>
<label class="form-field flex flex-col gap-1">
    <span>Zona</span>
    <select class="auth-input" name="zone" required>
        <option value="">Elegir zona</option>
        @foreach ($zones as $zone)
            <option value="{{ $zone->zone }}" data-warehouse="{{ $zone->warehouse_id }}" @selected(old('zone') === $zone->zone && (int) old('warehouse_id') === $zone->warehouse_id)>{{ $zone->zone }} · {{ $warehouses->find($zone->warehouse_id)?->code }}</option>
        @endforeach
    </select>
</label>
@include('stock.inventory.counts.assignment')
