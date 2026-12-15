@php
    $manualRotationLines = $dispatch->lines->reject(fn ($line) => $line->lineType() === \App\Support\WmsLineType::UNIT);
@endphp
@if ($dispatch->client->stock_rotation_policy && ! $dispatch->hasStockApplied() && $manualRotationLines->isNotEmpty())
    <section class="surface-card compact-card" aria-label="Rotación del stock">
        <h3>Propuesta {{ $dispatch->client->stock_rotation_policy->label() }}</h3>
        <p>Selecciona la primera partida compatible con el formato y la cantidad que se han cargado.</p>
        @if ($dispatch->client->stock_rotation_policy === \App\Enums\StockRotationPolicy::Fefo)
            <p>Las partidas sin caducidad válida se proponen después de las fechadas.</p>
        @endif
        @foreach ($manualRotationLines as $rotationLine)
            @php
                $candidates = $rotationOptions[$rotationLine->id] ?? collect();
            @endphp
            <details>
                <summary>{{ $rotationLine->sku }} · {{ $rotationLine->description }}</summary>
                <ol>
                    @forelse ($candidates as $candidate)
                        <li>
                            {{ $candidate['batch']->lot }} · {{ $candidate['batch']->pickingLocationLabel() ?? 'Sin ubicación' }}
                            · {{ $candidate['capacity']['units'] }} uds disponibles
                            · {{ $candidate['capacity']['pallets'] }} palés de {{ $candidate['batch']->units_per_pallet }} uds y {{ count($candidate['capacity']['peaks']) }} picos
                            <x-shelf-life :dates="$candidate['batch']->shelf_life" />
                            @if ($candidate['capacity']['codes']->isNotEmpty())
                                <small>{{ $candidate['capacity']['codes']->keys()->join(', ') }}</small>
                            @endif
                        </li>
                    @empty
                        <li>Sin partidas elegibles para esta línea.</li>
                    @endforelse
                </ol>
            </details>
        @endforeach
        @if (auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION))
            <label class="auth-field">
                <span>Motivo si autorizas una excepción de rotación</span>
                <textarea class="auth-input" name="stock_rotation_reason" rows="2" maxlength="1000">{{ old('stock_rotation_reason') }}</textarea>
            </label>
        @endif
    </section>
@endif