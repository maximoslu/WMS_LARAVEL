<section class="surface-card ops-section-card grid gap-4">
    <div>
        <h2 class="ops-page-title">Crear oleada</h2>
        <p>Selecciona pedidos unitarios del mismo corte y reserva una cubeta por pedido.</p>
    </div>
    @if ($orders->isNotEmpty() && $operators->isNotEmpty() && $waveLocations->isNotEmpty())
        <form method="post" action="{{ route('picking.waves.store') }}" class="grid gap-4">
            @csrf
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">
            <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) Str::uuid()) }}">
            <div class="grid gap-3 md:grid-cols-3">
                <label class="grid gap-1">Fecha de corte
                    <input class="auth-input" type="date" name="cutoff_date" value="{{ old('cutoff_date', today()->toDateString()) }}" required>
                </label>
                <label class="grid gap-1">Zona de inicio
                    <select class="auth-input" name="starting_zone" required>
                        <option value="">Selecciona la zona</option>
                        @foreach ($waveLocations->pluck('zone')->unique() as $zone)
                            <option @selected(old('starting_zone') === $zone)>{{ $zone }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1">Puesto de consolidación
                    <select class="auth-input" name="consolidation_location_id" required>
                        <option value="">Selecciona el puesto</option>
                        @foreach ($waveLocations as $location)
                            <option value="{{ $location->id }}" @selected(old('consolidation_location_id') == $location->id)>{{ $location->code }} · {{ $location->zone }} · {{ $location->fullDisplayLabel() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1">Código del carro
                    <input class="auth-input" name="cart" maxlength="32" value="{{ old('cart') }}" required>
                </label>
                <label class="grid gap-1">Plazas de cubeta
                    <input class="auth-input" type="number" name="capacity" min="1" max="20" value="{{ old('capacity', 2) }}" required>
                </label>
                <label class="grid gap-1">Operario
                    <select class="auth-input" name="operator_id" required>
                        <option value="">Selecciona el operario</option>
                        @foreach ($operators as $operator)
                            <option value="{{ $operator->id }}" @selected(old('operator_id') == $operator->id)>{{ $operator->name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <fieldset class="grid gap-2">
                <legend class="font-semibold">Pedidos del corte</legend>
                @foreach ($orders as $order)
                    <label class="inline-actions">
                        <input type="checkbox" name="order_ids[]" value="{{ $order->id }}" @checked(in_array($order->id, (array) old('order_ids', [])))>
                        <strong>{{ $order->referenceCode() }}</strong>
                        <span>{{ $order->requested_date?->format('d/m/Y') }} · {{ $order->lines_count }} líneas</span>
                    </label>
                @endforeach
            </fieldset>
            <div><button class="button-primary" type="submit">Asignar oleada</button></div>
        </form>
        {{ $orders->links() }}
    @else
        <p>Para crear una oleada deben existir pedidos unitarios fechados, ubicaciones con zona y un operario habilitado.</p>
    @endif
</section>

<section class="surface-card ops-section-card grid gap-4">
    <h2 class="ops-page-title">Seguimiento de oleadas</h2>
    @forelse ($waves as $wave)
        <article class="surface-card compact-card grid gap-3 p-4">
            <div class="inline-actions">
                <h3 class="font-semibold">Oleada {{ $wave->id }} · Carro {{ $wave->cart }}</h3>
                <a class="button-secondary" href="{{ route('picking.waves.labels', $wave) }}">Etiquetas de cubeta</a>
            </div>
            <p>{{ $warehouse->name }} · {{ $wave->starting_zone }} · Corte {{ $wave->cutoff_date->format('d/m/Y') }} · {{ $wave->orders->count() }}/{{ $wave->capacity }} plazas</p>
            <p>Consolidación en {{ $wave->consolidationLocation->fullDisplayLabel() }}</p>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead><tr><th>Pedido</th><th>Cubeta</th><th>Operario</th><th>Custodia</th><th>Preparadas</th><th>Por comprobar</th><th>Faltantes</th></tr></thead>
                    <tbody>
                        @foreach ($wave->orders as $member)
                            @php
                                $run = $member->picking;
                                $lines = $run->lines->partition(fn ($line) => $line->picked_units === null);
                                $event = $member->latestEvent;
                            @endphp
                            <tr>
                                <td><strong>{{ $run->order->referenceCode() }}</strong></td>
                                <td>{{ $member->tote }}</td>
                                <td>{{ $run->task->assignedTo?->name }}</td>
                                <td>
                                    @if ($run->cancelled_at) Cancelada
                                    @elseif ($run->handed_off_at) Entregada
                                    @elseif ($event?->kind === 'consolidation') Consolidada
                                    @else {{ $event?->zone ?? 'Pendiente de lectura' }}
                                    @endif
                                    @if ($run->task->status === 'incident') · Incidencia @endif
                                </td>
                                <td>{{ $run->lines->sum('picked_units') }}</td>
                                <td>{{ $lines[0]->sum('planned_units') }}</td>
                                <td>{{ $lines[1]->sum('planned_units') - $lines[1]->sum('picked_units') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </article>
    @empty
        <p>Este cliente y nave aún no tienen oleadas.</p>
    @endforelse
    {{ $waves->links() }}
</section>
