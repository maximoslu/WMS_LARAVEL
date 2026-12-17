<label class="auth-field"><span>Partida de la expedición original</span><select class="auth-input" name="movement_id">
    <option value="">Sin identificar</option>
    @foreach ($movements as $movement)
        <option value="{{ $movement->id }}">{{ $movement->sku }} · {{ $movement->lot }} · {{ abs($movement->units_delta) }} expedidas · mov. #{{ $movement->id }}</option>
    @endforeach
</select></label>
