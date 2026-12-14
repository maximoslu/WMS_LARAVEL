@extends('layouts.dashboard')

@section('title', 'Matrículas de partida | MAXIMO WMS')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Stock', 'href' => route('stock.index', ['client_id' => $batch->client_id])], ['label' => 'Matrículas']]" />
    <section class="surface-card item-form-card entity-form compact-card">
        <h1 class="ops-page-title">Matrículas de la partida {{ $batch->id }}</h1>
        <p>{{ $batch->client?->name }} · {{ $batch->item?->sku }} · Lote {{ $batch->lot }} · {{ $batch->pickingLocationLabel() ?? 'Sin ubicación' }}</p>
        <x-shelf-life :dates="$batch->shelf_life" />
        @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        @foreach ($errors->all() as $error)<p class="form-error">{{ $error }}</p>@endforeach

        @php
            $active = $batch->logisticUnits->where('status', \App\Models\LogisticUnit::ACTIVE);
            $pieces = $active->flatMap(fn ($unit) => $unit->contents['pieces']);
            $fullAvailable = $composition->fullPallets - $pieces->where('slot', 0)->count();
            $peaksAvailable = array_diff_key($composition->peaksBySlot, $pieces->where('slot', '>', 0)->keyBy('slot')->all());
        @endphp
        <p>{{ $batch->quantity_units - $active->sum(fn ($unit) => $unit->quantity()) }} unidades sin matrícula activa.</p>
        @if ($fullAvailable > 0 || $peaksAvailable !== [])
            <form method="post" action="{{ route('stock.logistic-units.store', $batch) }}" class="item-form-grid">
                @csrf
                <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <input type="hidden" name="composition_reference" value="{{ $composition->reference }}">
                <label class="auth-field"><span>Posición física</span>
                    <select class="auth-input" name="slot" required>
                        @if ($fullAvailable > 0)
                            <option value="0" @selected((string) old('slot') === '0')>Palé completo · {{ $batch->units_per_pallet }} uds · {{ $fullAvailable }} sin matrícula</option>
                        @endif
                        @foreach ($peaksAvailable as $slot => $quantity)
                            <option value="{{ $slot }}" @selected((string) old('slot') === (string) $slot)>Pico {{ $slot }} · {{ $quantity }} uds</option>
                        @endforeach
                    </select>
                </label>
                @if ($batch->serial_tracked)
                    <label class="auth-field"><span>Series observadas, una por línea</span><textarea class="auth-input" name="serials" rows="3" required>{{ old('serials') }}</textarea></label>
                @endif
                <label><input type="checkbox" name="observed" value="1" required> He comprobado el contenido físico de esta unidad</label>
                <div><button class="button-primary" type="submit">Registrar matrícula</button></div>
            </form>
        @endif

        @if ($active->isNotEmpty())
            <form method="post" action="{{ route('stock.logistic-units.regroup', $batch) }}" class="item-form">
                @csrf
                <input type="hidden" name="operation_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <fieldset class="item-catalog-section">
                    <legend>Composición logística</legend>
                    <p>Agrupa varias matrículas de esta partida o divide un bulto en sus posiciones registradas.</p>
                    @foreach ($active as $unit)
                        <div>
                            <label><input type="checkbox" name="codes[]" value="{{ $unit->code }}"> {{ $unit->code }}</label>
                            · {{ $unit->quantity() }} uds · <a href="{{ route('traceability.logistic-units.show', $unit) }}">Ver matrícula</a>
                        </div>
                    @endforeach
                    <div class="action-buttons">
                        <button class="button-secondary" name="action" value="group">Agrupar selección</button>
                        <button class="button-secondary" name="action" value="split">Dividir bulto</button>
                    </div>
                    <details>
                        <summary>Dividir físicamente una posición en dos picos</summary>
                        <p>Selecciona una sola matrícula. Introduce el contenido del primer pico. Las unidades restantes forman el segundo.</p>
                        <label class="auth-field"><span>Unidades del primer pico</span><input type="number" class="auth-input" min="1" name="first_quantity" value="{{ old('first_quantity') }}"></label>
                        @if ($batch->serial_tracked)
                            <label class="auth-field"><span>Series del primer pico, una por línea</span><textarea class="auth-input" name="first_serials" rows="3">{{ old('first_serials') }}</textarea></label>
                        @endif
                        <button class="button-secondary" name="action" value="split_piece">Registrar división física</button>
                    </details>
                </fieldset>
            </form>
        @endif
        @if ($batch->logisticUnits->count() > $active->count())
            <h2>Historial de matrículas</h2>
            <ul>
                @foreach ($batch->logisticUnits->where('status', '!=', \App\Models\LogisticUnit::ACTIVE) as $unit)
                    <li><a href="{{ route('traceability.logistic-units.show', $unit) }}">{{ $unit->code }}</a> · {{ $unit->statusLabel() }}</li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
