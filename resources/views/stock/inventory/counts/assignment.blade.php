@foreach (['counter_id' => 'Primer conteo', 'recounter_id' => 'Segundo recuento'] as $field => $caption)
    <label class="form-field flex flex-col gap-1">
        <span>{{ $caption }}</span>
        <select class="auth-input" name="{{ $field }}" required>
            <option value="">Elegir operario</option>
            @foreach ($operators as $operator)
                <option value="{{ $operator->id }}" @selected((int) old($field, isset($inventory) ? $inventory->{$field} : null) === $operator->id)>{{ $operator->name }}</option>
            @endforeach
        </select>
    </label>
@endforeach
