<section class="surface-card ops-section-card grid gap-4">
    <h2 class="ops-page-title">Regla de reposición</h2>
    <p>Define el origen de reserva, la ubicación de picking y sus límites para un artículo unitario.</p>
    @if ($replenishmentItems->isNotEmpty() && $replenishmentLocations->count() >= 2)
        <form method="post" action="{{ route('picking.replenishment.store') }}" class="grid gap-4">
            @csrf
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">
            <div class="grid gap-3 md:grid-cols-3">
                <label class="grid gap-1">Artículo
                    <select class="auth-input" name="item_id" required>
                        <option value="">Selecciona un artículo</option>
                        @foreach ($replenishmentItems as $item)
                            <option value="{{ $item->id }}" @selected(old('item_id') == $item->id)>{{ $item->sku }} · {{ $item->description }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach (['reserve_location_id' => 'Reserva', 'picking_location_id' => 'Picking'] as $field => $label)
                    <label class="grid gap-1">{{ $label }}
                        <select class="auth-input" name="{{ $field }}" required>
                            <option value="">Selecciona una ubicación</option>
                            @foreach ($replenishmentLocations as $location)
                                <option value="{{ $location->id }}" @selected(old($field) == $location->id)>{{ $location->code }} · {{ $location->fullDisplayLabel() }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label class="grid gap-1">Operario de PDA
                    <select class="auth-input" name="operator_id">
                        <option value="">Asignación posterior</option>
                        @foreach ($operators as $operator)
                            <option value="{{ $operator->id }}" @selected(old('operator_id') == $operator->id)>{{ $operator->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="inline-actions"><input type="checkbox" name="automatic" value="1" @checked(old('automatic'))> Planificar automáticamente</label>
                <label class="grid gap-1">Mínimo de unidades
                    <input class="auth-input" type="number" name="minimum_units" value="{{ old('minimum_units') }}" required min="0">
                </label>
                <label class="grid gap-1">Máximo de unidades
                    <input class="auth-input" type="number" name="maximum_units" value="{{ old('maximum_units') }}" required min="1">
                </label>
            </div>
            <div><button class="button-primary" type="submit">Guardar regla</button></div>
        </form>
    @else
        <p>Para configurar la reserva se necesita un artículo unitario y dos ubicaciones habilitadas.</p>
    @endif
</section>

<section class="surface-card ops-section-card grid gap-4">
    <h2 class="ops-page-title">Reposiciones de picking</h2>
    @forelse ($replenishmentRules as $rule)
        @php
            $job = $rule->open;
        @endphp
        <article class="surface-card compact-card grid gap-3 p-4" id="reposicion-{{ $job?->id ?? 'regla-'.$rule->id }}">
            <h3 class="font-semibold">{{ $rule->item->sku }} · {{ $rule->item->description }}</h3>
            <p>{{ $rule->reserve->fullDisplayLabel() }} → {{ $rule->picking->fullDisplayLabel() }} · {{ $rule->minimum_units }}–{{ $rule->maximum_units }} uds.</p>
            @if ($job)
                <p><strong>Reposición {{ $job->id }} · {{ $job->quantity_units }} uds. del lote {{ $job->batch->lot }}</strong>
                    · {{ $job->assessment['priority'] === 'urgent' ? 'Urgente' : 'Normal' }} · {{ strtoupper($job->assessment['rotation']) }}</p>
                <p>{{ $job->assessment['demand_units'] }} uds. de demanda en reserva · {{ $job->assessment['free_units'] }} uds. libres en picking.</p>
                @if (($job->assessment['uncovered_units'] ?? 0) > 0)
                    <p>Quedan {{ $job->assessment['uncovered_units'] }} uds. por cubrir después de esta propuesta.</p>
                @endif
                @if ($job->operator)
                    <p>PDA · {{ $job->operator->name }} @if($job->incident_reason) · {{ $job->incident_reason }} @elseif($job->started_at) · En traslado @endif</p>
                @endif
                @if (! $job->started_at && $operators->isNotEmpty())
                    <form method="post" action="{{ route('picking.replenishment.assign', $job) }}" class="inline-actions">
                        @csrf
                        <label>Operario de PDA
                            <select class="auth-input" name="operator_id" required>
                                <option value="">Selecciona el operario</option>
                                @foreach ($operators as $operator)
                                    <option value="{{ $operator->id }}" @selected($job->operator_id === $operator->id)>{{ $operator->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="button-secondary">Asignar a PDA</button>
                    </form>
                @endif
                <div class="inline-actions">
                    @if (! $job->started_at || $job->incident_reason)
                    <a class="button-secondary" href="{{ route('stock.relocations.create', ['client_id' => $client->id, 'item_id' => $rule->item_id, 'stock_pallet_id' => $job->stock_pallet_id, 'destination_location_id' => $rule->picking_location_id]) }}">Abrir reubicación</a>
                    @endif
                    <a class="button-secondary" href="{{ request()->fullUrlWithQuery(['receipts_for' => $job->id]) }}#reposicion-{{ $job->id }}">Buscar comprobante</a>
                </div>
                @if ($receiptJob?->is($job))
                    @if ($replenishmentReceipts->isNotEmpty())
                        <form method="post" action="{{ route('picking.replenishment.close', $job) }}" class="inline-actions">
                            @csrf
                            <input type="hidden" name="action" value="verify">
                            <label class="inline-actions">Comprobante de reubicación
                                <select class="auth-input" name="movement_id" required>
                                    <option value="">Selecciona el movimiento</option>
                                    @foreach ($replenishmentReceipts as $receipt)
                                        <option value="{{ $receipt->id }}">Movimiento {{ $receipt->id }} · {{ $receipt->recorded_at->format('d/m/Y H:i') }} · {{ $receipt->units_after }} uds.</option>
                                    @endforeach
                                </select>
                            </label>
                            <button class="button-primary" type="submit">Conciliar traslado</button>
                        </form>
                    @else
                        <p role="status">Todavía no consta un comprobante que cuadre con esta reposición.</p>
                    @endif
                @endif
                @if (! $job->started_at || $job->incident_reason)
                <details>
                    <summary>{{ $job->started_at ? 'Acreditar retorno a origen' : 'Cancelar reposición' }}</summary>
                    <form method="post" action="{{ route('picking.replenishment.close', $job) }}" class="inline-actions">
                        @csrf
                        <input type="hidden" name="action" value="{{ $job->started_at ? 'recovered_at_origin' : 'cancel' }}">
                        <label class="inline-actions">Motivo <input class="auth-input" name="reason" maxlength="500" required></label>
                        <button class="button-secondary" type="submit">Cancelar</button>
                    </form>
                </details>
                @endif
            @else
                <form method="post" action="{{ route('picking.replenishment.plan', $rule) }}">
                    @csrf
                    <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                    <button class="button-primary" type="submit">Calcular reposición</button>
                </form>
            @endif
        </article>
    @empty
        <p>Este cliente y nave aún no tienen rutas de reposición.</p>
    @endforelse
    {{ $replenishmentRules->links() }}
</section>

@if ($replenishmentHistory->isNotEmpty())
    <section class="surface-card ops-section-card grid gap-4">
        <h2 class="ops-page-title">Últimas reposiciones cerradas</h2>
        <ul class="grid gap-2">
            @foreach ($replenishmentHistory as $entry)
                <li>{{ $entry->id }} · {{ $entry->rule->item->sku }} · {{ $entry->quantity_units }} uds.
                    · @if ($entry->inventory_movement_id)
                        Comprobante {{ $entry->inventory_movement_id }}
                    @else
                        Cancelada · {{ $entry->cancellation_reason }}
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
