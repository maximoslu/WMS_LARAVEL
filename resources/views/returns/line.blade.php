@if ($line->defect || $line->evidence_path || $line->decision_reason)
    <div class="flex flex-wrap gap-3 py-1">
        @if ($line->defect)<span>{{ $line->defect }}</span>@endif
        @if ($line->evidence_path)<a class="underline" href="{{ route('returns.evidence', [$case, $line]) }}">Descargar evidencia privada</a>@endif
        @if ($line->decision_reason)<span>Decisión · {{ $line->decision_reason }}</span>@endif
    </div>
@endif
@if ($open && $case->arrived_at && $line->state === 'expected')
    <form method="post" class="flex flex-wrap items-end gap-3 py-2" action="{{ route('returns.act', [$case, 'receive']) }}">
        @csrf @include('returns.key')
        <input type="hidden" name="line_id" value="{{ $line->id }}">
        <label class="auth-field"><span>Unidades recibidas</span><input type="number" name="received" min="0" class="auth-input" required></label>
        @include('returns.reason', ['reasonLabel' => 'Observación de recepción'])
        <button class="button-primary">Registrar recepción física</button>
    </form>
@endif
@if ($open && ! $line->inventory_movement_id && $movements->isNotEmpty() && in_array($line->state, ['expected', 'pending', 'inspected', 'missing'], true))
    <form method="post" class="flex flex-wrap items-end gap-3 py-2" action="{{ route('returns.act', [$case, 'link_line']) }}">
        @csrf @include('returns.key')
        <input type="hidden" name="line_id" value="{{ $line->id }}">
        @include('returns.original')
        @include('returns.reason')
        <button class="button-secondary">Vincular partida</button>
    </form>
@endif
@if ($open && (($line->state === 'pending' && $line->received_units > 1) || ($line->state === 'expected' && $line->expected_units > 1)))
    <details class="py-2">
        <summary>Separar en otra línea</summary>
        <form method="post" class="flex flex-wrap items-end gap-3 py-2" action="{{ route('returns.act', [$case, 'split']) }}">
            @csrf @include('returns.key')
            <input type="hidden" name="line_id" value="{{ $line->id }}">
            <label class="auth-field"><span>Esperadas en la nueva línea</span><input type="number" name="expected" min="{{ $line->state === 'pending' ? 0 : 1 }}" max="{{ $line->state === 'pending' ? $line->expected_units : $line->expected_units - 1 }}" class="auth-input" required></label>
            @if ($line->state === 'pending')
                <label class="auth-field"><span>Recibidas en la nueva línea</span><input type="number" name="received" min="1" max="{{ $line->received_units - 1 }}" class="auth-input" required></label>
            @else
                <input type="hidden" name="received" value="0">
            @endif
            @include('returns.reason')
            <button class="button-secondary">Separar línea</button>
        </form>
    </details>
@endif
@if (($open && in_array($line->state, ['pending', 'inspected'], true)) || $line->state === 'held')
    <details class="py-2" @if($line->state === 'pending') open @endif>
        <summary>{{ $line->state === 'pending' ? 'Registrar inspección' : 'Registrar nueva inspección' }}</summary>
        <form method="post" enctype="multipart/form-data" action="{{ route('returns.act', [$case, 'inspect']) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 py-3">
            @csrf @include('returns.key')
            <input type="hidden" name="line_id" value="{{ $line->id }}">
            <label class="auth-field"><span>Clasificación</span><select name="classification" class="auth-input">
                @foreach (\App\Models\ReturnLine::CLASSIFICATIONS as $code => $caption)<option value="{{ $code }}" @selected($line->classification === $code)>{{ $caption }}</option>@endforeach
            </select></label>
            @include('returns.reason', ['reasonLabel' => 'Defecto o resultado de inspección'])
            <label class="auth-field"><span>Foto o informe privado</span><input type="file" name="evidence" accept="image/jpeg,image/png,application/pdf" class="auth-input"></label>
            <label class="auth-field"><span>Lote físico</span><input name="lot" value="{{ $line->observations['lot'] ?? '' }}" maxlength="120" class="auth-input"></label>
            @foreach (['expiry' => 'Caducidad', 'best_before' => 'Consumo preferente'] as $date => $label)
                @php($currentDate = $line->observations['dates'][$date] ?? null)
                <div class="grid gap-1">
                    <label class="auth-field"><span>{{ $label }}</span><input type="date" name="{{ $date }}_date" value="{{ $currentDate === 'unknown' ? null : $currentDate }}" class="auth-input"></label>
                    <label class="flex gap-2 items-center"><input type="checkbox" name="{{ $date }}_unknown" value="1" @checked($currentDate === 'unknown')><span>Desconocida</span></label>
                </div>
            @endforeach
            <label class="auth-field"><span>Series · una por línea</span><textarea name="serials" class="auth-input" rows="2">{{ implode("\n", $line->observations['serials'] ?? []) }}</textarea></label>
            <label class="auth-field"><span>Matrícula original del bulto completo</span><input name="original_label" maxlength="191" class="auth-input" value="{{ $line->observations['original_label'] ?? '' }}"></label>
            <label class="auth-field"><span>Unidades por palé si aplica</span><input type="number" name="units_per_pallet" class="auth-input" min="0" value="{{ $line->observations['units_per_pallet'] ?? null }}"></label>
            <label class="auth-field"><span>Palés completos</span><input type="number" name="pallet_count" class="auth-input" min="0" value="{{ $line->observations['pallet_count'] ?? null }}"></label>
            <label class="auth-field"><span>Unidades de cada pico, separadas por coma</span><input name="peak_quantities" maxlength="240" class="auth-input" value="{{ implode(', ', $line->observations['peaks'] ?? []) }}"></label>
            <div class="self-end"><button class="button-primary">Guardar inspección</button></div>
        </form>
    </details>
@endif
@if ($manager && (($open && $line->state === 'inspected') || $line->state === 'held'))
    <form method="post" action="{{ route('returns.act', [$case, 'decide']) }}" class="flex flex-wrap items-end gap-3 py-2">
        @csrf @include('returns.key')
        <input type="hidden" name="line_id" value="{{ $line->id }}">
        <label class="auth-field"><span>Ubicación de destino</span><select name="location_id" class="auth-input">
            <option value="">Sin traslado</option>
            @foreach ($locations as $location)<option value="{{ $location->id }}">{{ $location->code }} · {{ $location->name }}</option>@endforeach
        </select></label>
        @include('returns.reason', ['reasonLabel' => 'Motivo de la decisión administrativa'])
        @if ($case->authorized_at && $line->inventory_movement_id && $line->classification === 'conforming')
            <button class="button-primary" name="outcome" value="accept">{{ $line->state === 'held' ? 'Liberar y reincorporar' : 'Aceptar y reincorporar' }}</button>
        @endif
        @if ($case->authorized_at && $line->inventory_movement_id && $line->state !== 'held')
            <button class="button-secondary" name="outcome" value="hold">Retener en cuarentena</button>
        @endif
        <button class="button-secondary" name="outcome" value="reject">Rechazar mercancía</button>
    </form>
@endif
