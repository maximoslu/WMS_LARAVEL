@php
    $steps = \App\Services\Stock\OrderProcesses::STEPS;
@endphp
@php
    $templates = \App\Services\Stock\OrderProcesses::TEMPLATES;
@endphp
<section class="surface-card ops-section-card grid gap-4">
    <h2 class="ops-page-title">Plantillas de proceso</h2>
    <form method="post" class="grid gap-3" action="{{ route('picking.processes.publish') }}">
        @csrf
        <input type="hidden" name="client_id" value="{{ $client->id }}">
        <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">
        <label class="inline-actions">Plantilla
            <select class="auth-input" name="template">
                @foreach ($templates as $key => $label)<option value="{{ $key }}" @selected(old('template') === $key)>{{ $label }}</option>@endforeach
            </select>
        </label>
        <fieldset class="inline-actions">
            <legend>Pasos del proceso</legend>
            @foreach ($steps as $key => $label)
                <label class="inline-actions"><input type="checkbox" name="steps[]" value="{{ $key }}" @checked(in_array($key, (array) old('steps', [])))> {{ $label }}</label>
            @endforeach
        </fieldset>
        <div><button class="button-primary">Publicar versión</button></div>
    </form>
    @if ($versions->isNotEmpty())
        <ul class="grid gap-2">
            @foreach ($versions as $version)
                <li>{{ $templates[$version->template] }} · v{{ $version->version }} · {{ collect($version->steps)->map(fn ($step) => $steps[$step])->join(' → ') ?: 'Circuito estándar' }}</li>
            @endforeach
        </ul>
        <form method="post" class="inline-actions" action="{{ route('picking.processes.assign') }}">
            @csrf
            <label>Versión
                <select class="auth-input" name="version_id">
                    @foreach ($versions as $version)<option value="{{ $version->id }}">{{ $templates[$version->template] }} · v{{ $version->version }}</option>@endforeach
                </select>
            </label>
            <label>Pedido pendiente
                <select class="auth-input" name="order_id" required>
                    <option value="">Selecciona el pedido</option>
                    @foreach ($orders as $order)<option value="{{ $order->id }}">{{ $order->referenceCode() }}</option>@endforeach
                </select>
            </label>
            <button class="button-primary">Fijar versión en el pedido</button>
        </form>
    @endif
</section>

<section class="surface-card ops-section-card grid gap-4">
    <h2 class="ops-page-title">Cross-docking</h2>
    @forelse ($dockOrders as $dock)
        <article class="surface-card compact-card grid gap-2 p-4">
            <h3 class="font-semibold">{{ $dock->referenceCode() }}</h3>
            @php
                $outgoing = $dock->goodsDispatches->filter(fn ($dispatch) => $dispatch->hasStockApplied()
                    && in_array($dispatch->status, [\App\Models\GoodsDispatch::STATUS_SENT, \App\Models\GoodsDispatch::STATUS_COMPLETED], true))
                    ->flatMap(fn ($dispatch) => $dispatch->lines)->groupBy('source_request_line_id');
                $ready = false;
            @endphp
            @foreach ($dock->lines as $line)
                @php
                    $links = $dockLinks->get($line->id, collect());
                    $served = $outgoing->get($line->id, collect())->sum(fn ($row) => $row->loadedUnitsTotal());
                    $reserved = (int) $links->sum('remaining_units');
                    $pending = max(0, $line->fulfillmentTargetUnits() - $served - $reserved);
                    $ready = $ready || $reserved > 0;
                @endphp
                <p>{{ $line->sku }} · {{ $line->fulfillmentTargetUnits() }} uds. solicitadas · {{ $served }} expedidas ·
                    {{ $reserved }} reservadas · <strong>{{ $pending }} uds. pendientes de entrada</strong></p>
                @if($links->isNotEmpty())
                    <ul>
                        @foreach($links as $link)
                            <li>Entrada {{ $link->receipt_movement_id }} · Lote {{ $link->lot ?: 'Sin lote' }} · {{ $link->quantity_units }} uds. vinculadas</li>
                        @endforeach
                    </ul>
                @endif
                @if($pending > 0)
                    <form method="post" class="inline-actions" action="{{ route('picking.processes.crossdock.link', $dock) }}">
                        @csrf
                        <input type="hidden" name="line_id" value="{{ $line->id }}">
                        <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                        <label>Entrada contabilizada
                            <select class="auth-input" name="movement_id" required>
                                <option value="">Selecciona la partida de entrada</option>
                                @foreach ($receiptsByItem->get($line->item_id, []) as $movement)
                                    <option value="{{ $movement->id }}">{{ $movement->metadata['receipt_number'] ?? $movement->source_id }} · {{ $movement->lot }} · {{ $movement->units_delta }} uds.</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Unidades a reservar <input class="auth-input" name="quantity_units" type="number" inputmode="numeric" min="1" max="{{ $pending }}" required></label>
                        @if($line->isPalletLine() || $line->isPeakLine())
                            <label>Matrícula si está identificada <input class="auth-input" name="pallet_code" autocomplete="off" maxlength="40"></label>
                        @endif
                        <button class="button-secondary">Vincular y reservar</button>
                    </form>
                @endif
            @endforeach
            @if ($ready)
                <form method="post" class="inline-actions" action="{{ route('picking.processes.crossdock.release', $dock) }}">
                    @csrf
                    <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                    <label>Operario de PDA
                        <select class="auth-input" name="operator_id" required>
                            <option value="">Selecciona el operario</option>
                            @foreach ($operators as $worker)<option value="{{ $worker->id }}">{{ $worker->name }}</option>@endforeach
                        </select>
                    </label>
                    <button class="button-primary">Asignar preparación de cross-docking</button>
                </form>
            @endif
        </article>
    @empty
        <p>No hay pedidos pendientes con proceso de cross-docking en este ámbito.</p>
    @endforelse
</section>
