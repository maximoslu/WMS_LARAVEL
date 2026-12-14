<form method="POST" action="{{ route('merchandise-requests.reservations.store', $merchandiseRequest) }}" class="auth-form">
    @csrf
    <input type="hidden" name="line_id" value="{{ $line->id }}">
    <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">

    @if ($entry)
        <input type="hidden" name="reservation_id" value="{{ $entry->id }}">
        <input type="hidden" name="batch_id" value="{{ $entry->stock_pallet_id }}">
        <input type="hidden" name="logistic_unit_id" value="{{ $entry->logistic_unit_id }}">
    @else
        <label class="auth-field">Partida
            <select name="batch_id" class="auth-input" required>
                <option value="">Selecciona la partida</option>
                @foreach ($choices as $batch)
                    <option value="{{ $batch->id }}">{{ $batch->lot }} · {{ $batch->pickingLocationLabel() ?? 'Sin ubicación' }} · {{ $batchAvailability[$batch->id]['available'] }} uds disponibles</option>
                @endforeach
            </select>
        </label>
        @if ($choices->contains(fn ($batch) => $batch->logisticUnits->isNotEmpty()))
            <label class="auth-field">Matrícula
                <select name="logistic_unit_id" class="auth-input">
                    <option value="">Mercancía sin matrícula</option>
                    @foreach ($choices as $batch)
                        <optgroup label="{{ $batch->lot }} · {{ $batch->pickingLocationLabel() ?? 'Sin ubicación' }}">
                            @foreach ($batch->logisticUnits as $unit)
                                <option value="{{ $unit->id }}">{{ $unit->code }} · {{ $unit->quantity() }} uds</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
        @endif
    @endif

    <label class="auth-field">{{ $entry ? 'Unidades que deben seguir reservadas' : 'Unidades a reservar' }}
        <input name="quantity" type="number" min="{{ $entry ? 0 : 1 }}" step="1" value="{{ $entry?->remaining_units }}" class="auth-input" required>
    </label>
    @if ($entry?->batch?->serial_tracked || (! $entry && $choices->contains('serial_tracked', true)))
        <label class="auth-field">Series que deben quedar reservadas, una por línea
            <textarea name="serials" class="auth-input" rows="3">{{ implode("\n", $entry?->serials ?? []) }}</textarea>
        </label>
    @endif
    <label class="auth-field">Caducidad de la reserva (hora de Madrid)
        <input name="expires_at" type="datetime-local" value="{{ $entry?->expires_at?->timezone('Europe/Madrid')->format('Y-m-d\TH:i') }}" class="auth-input">
    </label>
    @if ($entry)
        <label class="auth-field">Motivo si liberas unidades
            <input name="reason" type="text" maxlength="255" class="auth-input">
        </label>
    @endif
    <button type="submit" class="button-primary compact-button">{{ $entry ? 'Guardar o liberar' : 'Reservar' }}</button>
</form>