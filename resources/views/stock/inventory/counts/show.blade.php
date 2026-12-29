@extends('layouts.dashboard')

@section('title', 'Recuento #' . $inventory->id . ' | MAXIMO WMS')
@section('topbar_title', 'RECUENTOS FÍSICOS')

@section('content')
    <x-breadcrumbs :items="[['label' => 'Recuentos físicos', 'href' => route('stock.counts.index')], ['label' => 'Recuento #' . $inventory->id]]" />
    <div class="wms-list-page">
        @if (session('status')) <p class="alert alert-success" role="status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p class="alert alert-error" role="alert">{{ $errors->first() }}</p> @endif

        <section class="surface-card compact-card wms-list-header">
            <div>
                <span class="wms-list-eyebrow">{{ $inventory->isInProgress() ? 'Abierto' : 'Cerrado' }}</span>
                <div class="wms-list-title-row"><h2>Recuento #{{ $inventory->id }} · {{ $inventory->client->name }}</h2></div>
                <p>{{ $inventory->locations()->value('warehouse_name') }} · Zona {{ $inventory->scope_filters['zone'] }}
                    @if (filled($inventory->scope_filters['abc'] ?? null)) · Clase {{ $inventory->scope_filters['abc'] }} @endif
                </p>
                @if (isset($inventory->scope_filters['shortage_reference']))
                    <p class="wms-list-subtitle">Faltante comunicado · {{ $inventory->scope_filters['shortage_reference'] }}</p>
                @endif
                @unless ($inventory->isInProgress())
                    <p class="wms-list-subtitle">Cerrado el {{ $inventory->completed_at?->format('d/m/Y H:i') }}</p>
                @endunless
            </div>
        </section>

        @if (! $inventory->isInProgress() && isset($inventory->scope_filters['shortage_location_id']))
            <section class="surface-card compact-card p-4">
                <h3 class="text-lg font-semibold">Conciliar faltante de picking</h3>
                <form method="post" action="{{ route('stock.counts.reconcile-shortage', $inventory) }}" class="flex flex-wrap items-end gap-3 mt-2">
                    @csrf
                    <label class="auth-field"><span>Motivo de conciliación</span><input class="auth-input" name="reason" maxlength="1000" required></label>
                    <button class="button-primary">Conciliar faltante</button>
                    <button class="button-secondary" formaction="{{ route('stock.counts.repeat-shortage', $inventory) }}">Repetir recuento</button>
                </form>
            </section>
        @endif

        <section class="surface-card compact-card p-4">
            <h3 class="text-lg font-semibold">Asignación</h3>
            @if ($inventory->isInProgress())
                <form method="post" action="{{ route('stock.counts.assign', $inventory) }}" class="flex flex-wrap items-end gap-3 mt-2">
                    @csrf @method('PATCH')
                    @include('stock.inventory.counts.assignment')
                    <button class="button-secondary">Actualizar asignación</button>
                </form>
            @else
                <p>{{ $inventory->counter?->name ?? 'Operario no disponible' }} · {{ $inventory->recounter?->name ?? 'Operario no disponible' }}</p>
            @endif
        </section>

        <section class="surface-card compact-card p-4">
            <h3 class="text-lg font-semibold">Comparación por artículo, ubicación, lote y matrícula</h3>
            <form method="get" class="flex flex-wrap items-end gap-3 mt-2 mb-4">
                <label class="auth-field"><span>Estado de línea</span>
                    <select class="auth-input" name="state">
                        <option value="">Todas las líneas</option>
                        @foreach (\App\Models\StockInventoryCountLine::STATES as $state => $label)
                            <option value="{{ $state }}" @selected(request('state') === $state)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button-secondary">Filtrar</button>
            </form>
            <div class="overflow-x-auto">
                <table class="data-table table-compact w-full">
                    <thead><tr><th>Ubicación y artículo</th><th>Lote y matrícula</th><th>Teórica</th><th>Primera</th><th>Segunda</th><th>Diferencia</th><th>Estado</th></tr></thead>
                    <tbody>
                        @forelse ($lines as $line)
                            @php
                                $current = $line->readings->where('version', $line->version);
                                $first = $current->firstWhere('round', 1);
                                $second = $current->firstWhere('round', 2);
                                $physical = ($second ?? $first)?->physical_units;
                                $delta = $physical === null ? null : $physical - $line->expected_units;
                            @endphp
                            <tr>
                                <td><strong>{{ $line->identity['sku'] }}</strong><div>{{ $line->inventoryLocation->location_code }}</div></td>
                                <td>{{ $line->identity['lot'] }} @if ($line->identity['label'] !== null)<small class="block">{{ $line->identity['label'] }}</small>@endif</td>
                                <td>{{ $line->expected_units }}</td>
                                <td>{{ $first?->physical_units ?? '—' }} @if ($first?->user) <small class="block">{{ $first->user->name }}</small> @endif</td>
                                <td>{{ $second?->physical_units ?? '—' }} @if ($second?->user) <small class="block">{{ $second->user->name }}</small> @endif</td>
                                <td><strong>{{ $delta > 0 ? '+' : '' }}{{ $delta ?? '—' }}</strong></td>
                                <td>{{ \App\Models\StockInventoryCountLine::STATES[$line->state] }}</td>
                            </tr>
                            @if ($line->capturesSerials() && $current->isNotEmpty())
                                <tr>
                                    <td colspan="7">
                                        <details>
                                            <summary>Comparar números de serie</summary>
                                            @php
                                                $expected = $line->identity['expected_serials'];
                                                $expectedByKey = array_combine(array_map(mb_strtoupper(...), $expected), $expected);
                                            @endphp
                                            @foreach ($current as $reading)
                                                @php
                                                    $observed = $reading->scans['serials'] ?? [];
                                                    $observedByKey = array_combine(array_map(mb_strtoupper(...), $observed), $observed);
                                                    $missing = array_diff_key($expectedByKey, $observedByKey);
                                                    $unexpected = array_diff_key($observedByKey, $expectedByKey);
                                                @endphp
                                                <p>Pasada {{ $reading->round }} · {{ $reading->user?->name }}</p>
                                                <dl>
                                                    <dt>Series faltantes</dt><dd>{{ $missing === [] ? 'Ninguna' : implode(', ', $missing) }}</dd>
                                                    <dt>Series sobrantes</dt><dd>{{ $unexpected === [] ? 'Ninguna' : implode(', ', $unexpected) }}</dd>
                                                </dl>
                                            @endforeach
                                        </details>
                                    </td>
                                </tr>
                            @endif
                            @if ($line->state === 'review' || $line->state === 'stale')
                                <tr>
                                    <td colspan="7">
                                        <form method="post" action="{{ route('stock.counts.decide', [$inventory, $line]) }}" class="flex flex-wrap items-end gap-3 py-2">
                                            @csrf
                                            <input type="hidden" name="version" value="{{ $line->version }}">
                                            <label class="form-field flex flex-col gap-1"><span>Motivo de la decisión</span>
                                                <input class="auth-input" name="reason" maxlength="2000" required>
                                            </label>
                                            @if ($line->state === 'review' && $line->capturesSerials())
                                                <p>Concilia las series en el circuito de trazabilidad y registra aquí el motivo de cierre.</p>
                                            @elseif ($line->state === 'review' && $first?->physical_units === $second?->physical_units)
                                                <button class="button-primary" name="decision" value="approve">Aprobar y ajustar</button>
                                            @endif
                                            <button class="button-secondary" name="decision" value="restart">Repetir conteos</button>
                                            <button class="button-secondary" name="decision" value="dismiss">Cerrar sin ajuste</button>
                                        </form>
                                    </td>
                                </tr>
                            @endif
                            @if ($line->decision_reason || $line->version > 1)
                                <tr>
                                    <td colspan="7">
                                        @if ($line->decision_reason)
                                            <p>{{ $line->decider?->name }} · {{ $line->decision_reason }} @if ($line->movement_id) · Movimiento #{{ $line->movement_id }} @endif</p>
                                        @endif
                                        @if ($line->version > 1)
                                            <details>
                                                <summary>Lecturas anteriores</summary>
                                                @foreach ($line->readings->where('version', '<', $line->version) as $reading)
                                                    <p>{{ $reading->created_at->format('d/m/Y H:i') }} · Versión {{ $reading->version }}, pasada {{ $reading->round }} · {{ $reading->physical_units }} unidades · {{ $reading->user?->name }}</p>
                                                    @if (! empty($reading->scans['serials']))
                                                        <p>Series observadas: {{ implode(', ', $reading->scans['serials']) }}</p>
                                                    @endif
                                                @endforeach
                                            </details>
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr><td colspan="7">No hay líneas con ese estado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $lines->links() }}
        </section>
    </div>
@endsection
