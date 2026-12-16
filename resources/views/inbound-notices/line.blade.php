<div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_10rem_auto] sm:items-end" data-inbound-row>
    <label class="field">Artículo
        <select name="lines[{{ $index }}][item_id]" required>
            <option value="">Selecciona un artículo</option>
            @foreach ($items as $item)
                <option value="{{ $item->id }}" @selected((int) ($line['item_id'] ?? 0) === $item->id)>{{ $item->sku }} · {{ $item->description }}</option>
            @endforeach
        </select>
    </label>
    <label class="field">Unidades esperadas
        <input type="number" min="1" max="2147483647" name="lines[{{ $index }}][expected_units]" value="{{ $line['expected_units'] ?? '' }}" required>
    </label>
    <button class="button-secondary compact-button" type="button" data-inbound-remove>Quitar línea</button>
</div>
