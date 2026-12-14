@props(['name', 'codes' => [], 'locked' => false])

@if (! $locked || $codes !== [])
    <details @if ($codes !== []) open @endif>
        <summary>Matrículas de la carga</summary>
        <label class="auth-field">
            <span>Una matrícula por línea</span>
            <textarea class="auth-input" rows="2" name="{{ $name }}" @readonly($locked)>{{ implode("\n", $codes) }}</textarea>
        </label>
    </details>
@endif
