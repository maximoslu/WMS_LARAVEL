<div class="portal-line" data-portal-line>
    <label>
        Artículo
        <select class="auth-input" name="lines[{{ $row }}][item_id]" required>
            <option value="">Selecciona un artículo</option>
            @foreach ($items as $item)
                <option value="{{ $item->id }}" @selected((int) ($line['item_id'] ?? 0) === $item->id)>{{ $item->sku }} · {{ $item->description }}</option>
            @endforeach
        </select>
    </label>
    <label>
        Unidades previstas
        <input class="auth-input" type="number" min="1" max="2147483647" name="lines[{{ $row }}][expected_units]" value="{{ $line['expected_units'] ?? '' }}" required>
    </label>
    <div><button class="portal-row-action" type="button" data-portal-line-remove>Quitar línea</button></div>
</div>
