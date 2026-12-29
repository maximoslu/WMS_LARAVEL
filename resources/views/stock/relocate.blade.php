@extends('layouts.dashboard')

@section('title', 'Reubicar stock | MAXIMO WMS')
@section('topbar_title', 'Reubicar stock')

@section('content')
    @php
        $breadcrumbs = [
            ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
            ['label' => 'Stock', 'href' => route('stock.index')],
            ['label' => 'Reubicar'],
        ];
        $selectedClient = $clients->firstWhere('id', $filters['client_id']);
        $selectedItem = $items->firstWhere('id', $filters['item_id']);
        $selectedStockPallet = $stockPallets->firstWhere('id', old('stock_pallet_id', $filters['stock_pallet_id']));
        $selectedDestination = $locations->firstWhere('id', old('destination_location_id', $filters['destination_location_id']));
        $singleStockPallet = $stockPallets->count() === 1 ? $stockPallets->first() : null;
        $summaryStockPallet = $selectedStockPallet ?? $singleStockPallet;
        $locationKey = static fn (?\App\Models\Location $location): string => $location === null
            ? ''
            : $location->warehouse_id.':'.\App\Support\Locations\LocationCode::normalize($location->code);
        $originKey = $locationKey($summaryStockPallet?->location);
        $unlocatedWarehouseId = $summaryStockPallet?->unlocated_warehouse_id;
        $excludedDestination = static fn (\App\Models\Location $location): bool => $locationKey($location) === $originKey
            || ($unlocatedWarehouseId !== null && (int) $location->warehouse_id !== (int) $unlocatedWarehouseId);
        if ($selectedDestination !== null && $excludedDestination($selectedDestination)) {
            $selectedDestination = null;
        }
        $relocationMode = old('relocation_mode', $unlocatedWarehouseId === null
            ? \App\Http\Requests\StoreStockRelocationRequest::MODE_SPLIT
            : \App\Http\Requests\StoreStockRelocationRequest::MODE_WHOLE);
        $allocationRows = old('allocations', [['location_id' => null, 'pallets' => 1]]);
        $allocationRows = is_array($allocationRows) && $allocationRows !== []
            ? array_values($allocationRows)
            : [['location_id' => null, 'pallets' => 1]];
        $summaryPeakUnits = $summaryStockPallet
            ? collect(range(1, \App\Models\StockPallet::MAX_PEAK_COLUMNS))->sum(fn (int $peakNumber): int => (int) ($summaryStockPallet->{'peak_'.$peakNumber} ?? 0))
            : 0;
    @endphp

    <x-breadcrumbs :items="$breadcrumbs" />

    <div class="wms-detail-page wms-relocation-page">
        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error">{{ $errors->first() }}</div>
        @endif

        <section class="surface-card compact-card wms-detail-header wms-relocation-header">
            <div class="wms-relocation-title">
                <span>Stock</span>
                <h2>Reubicar stock</h2>
                <p>Cambia la ubicacion fisica de una partida sin modificar cantidades.</p>
            </div>

            <div class="wms-relocation-safe-note">
                <strong>Accion controlada</strong>
                <span>Solo actualiza ubicacion. No descuenta stock, no crea entradas y no crea salidas.</span>
            </div>

            <div class="wms-detail-actions wms-relocation-actions">
                <a href="{{ route('stock.index', array_filter(['client_id' => $filters['client_id'], 'item_id' => $filters['item_id'], 'location_state' => $filters['location_state'], 'warehouse_id' => $filters['origin_warehouse_id']])) }}" class="button-secondary compact-button btn-compact">Volver a stock</a>
                @can('manage-warehouse-structures')
                    <a href="{{ route('locations.index') }}" class="button-secondary compact-button btn-compact">Ubicaciones</a>
                @endcan
            </div>
        </section>

        <section class="surface-card compact-card wms-relocation-picker">
            <form method="GET" action="{{ route('stock.relocations.create') }}" class="wms-relocation-filter-form">
                <label class="auth-field">
                    <span>Cliente</span>
                    <select name="client_id" class="auth-input" required>
                        <option value="">Selecciona cliente</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected((string) $filters['client_id'] === (string) $client->id)>
                                {{ $client->name }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label class="auth-field">
                    <span>Referencia / articulo</span>
                    <select name="item_id" class="auth-input" @disabled($filters['client_id'] === null) required>
                        <option value="">{{ $filters['client_id'] === null ? 'Selecciona primero cliente' : 'Selecciona referencia' }}</option>
                        @foreach ($items as $item)
                            <option value="{{ $item->id }}" @selected((string) $filters['item_id'] === (string) $item->id)>
                                {{ $item->sku }} - {{ $item->description }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label class="auth-field">
                    <span>Nave de origen</span>
                    <select name="origin_warehouse_id" class="auth-input" @disabled($filters['client_id'] === null)>
                        <option value="">Todas</option>
                        @foreach ($originWarehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) $filters['origin_warehouse_id'] === (int) $warehouse->id)>{{ $warehouse->name ?: $warehouse->code }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="auth-field">
                    <span>Ubicación de origen</span>
                    <select name="location_state" class="auth-input">
                        <option value="">Todas</option>
                        <option value="unlocated" @selected($filters['location_state'] === 'unlocated')>SIN UBICAR</option>
                    </select>
                </label>

                <div class="wms-relocation-filter-actions">
                    <button type="submit" class="button-primary compact-button btn-compact">Mostrar stock</button>
                    <a href="{{ route('stock.relocations.create') }}" class="button-secondary compact-button btn-compact">Limpiar</a>
                </div>
            </form>
        </section>

        @if ($filters['client_id'] !== null && $filters['item_id'] !== null)
            <form method="POST" action="{{ route('stock.relocations.store') }}" class="wms-relocation-workflow">
                @csrf
                <input type="hidden" name="client_id" value="{{ $filters['client_id'] }}">
                <input type="hidden" name="item_id" value="{{ $filters['item_id'] }}">
                @if ($filters['location_state'] !== '')
                    <input type="hidden" name="location_state" value="{{ $filters['location_state'] }}">
                @endif
                @if ($filters['origin_warehouse_id'] !== null)
                    <input type="hidden" name="origin_warehouse_id" value="{{ $filters['origin_warehouse_id'] }}">
                @endif

                <section class="surface-card compact-card wms-relocation-summary" aria-label="Resumen previo de reubicacion">
                    <div>
                        <span>Cliente</span>
                        <strong>{{ $selectedClient?->name ?? 'Cliente seleccionado' }}</strong>
                    </div>
                    <div>
                        <span>Referencia</span>
                        <strong>{{ $selectedItem?->sku ?? 'Referencia seleccionada' }}</strong>
                        <small>{{ $selectedItem?->description }}</small>
                    </div>
                    <div>
                        <span>Ubicacion actual</span>
                        <strong>{{ $summaryStockPallet?->fullLocationLabel() ?? 'Selecciona una partida para ver su ubicacion actual.' }}</strong>
                    </div>
                    <div>
                        <span>Destino</span>
                        <strong>{{ $relocationMode === \App\Http\Requests\StoreStockRelocationRequest::MODE_WHOLE ? ($selectedDestination?->fullDisplayLabel() ?? 'Pendiente de seleccionar') : 'Reparto entre varias ubicaciones' }}</strong>
                    </div>
                </section>

                <section class="surface-card compact-card wms-relocation-selected" aria-label="Partida seleccionada para reubicar">
                    <div class="wms-section-head">
                        <div>
                            <strong>Resumen de reubicacion</strong>
                            <p>{{ $summaryStockPallet ? 'Comprueba origen, destino y cantidad antes de reubicar.' : 'Selecciona una partida para ver su ubicacion actual.' }}</p>
                        </div>
                    </div>

                    @if ($summaryStockPallet)
                        <dl class="wms-relocation-selected-grid">
                            <div>
                                <dt>Cliente</dt>
                                <dd>{{ $selectedClient?->name ?? $summaryStockPallet->client?->name ?? 'Cliente seleccionado' }}</dd>
                            </div>
                            <div>
                                <dt>Referencia</dt>
                                <dd>{{ $summaryStockPallet->item?->sku }} - {{ $summaryStockPallet->item?->description }}</dd>
                            </div>
                            <div>
                                <dt>Partida concreta</dt>
                                <dd>#{{ $summaryStockPallet->id }}{{ $summaryStockPallet->pallet_code ? ' / '.$summaryStockPallet->pallet_code : '' }}</dd>
                            </div>
                            <div class="wms-relocation-selected-current">
                                <dt>Ubicacion actual</dt>
                                <dd>{{ $summaryStockPallet->fullLocationLabel() ?? 'Sin ubicacion registrada' }}</dd>
                            </div>
                            <div>
                                <dt>Destino</dt>
                                <dd>{{ $relocationMode === \App\Http\Requests\StoreStockRelocationRequest::MODE_WHOLE ? ($selectedDestination?->fullDisplayLabel() ?? 'Pendiente de seleccionar') : 'Configura los palets por ubicacion debajo' }}</dd>
                            </div>
                            <div>
                                <dt>Cantidad</dt>
                                <dd>
                                    {{ number_format((int) $summaryStockPallet->full_pallets, 0, ',', '.') }} pallets /
                                    {{ number_format((int) $summaryStockPallet->peaks_count, 0, ',', '.') }} picos /
                                    {{ number_format($summaryPeakUnits, 0, ',', '.') }} uds pico /
                                    {{ number_format((int) $summaryStockPallet->quantity_units, 0, ',', '.') }} uds
                                </dd>
                            </div>
                            <div>
                                <dt>Lote</dt>
                                <dd>{{ $summaryStockPallet->lot ?: 'NO LOTE' }}</dd>
                            </div>
                            <div>
                                <dt>Categoria</dt>
                                <dd>{{ $summaryStockPallet->stockCategoryLabel() }}</dd>
                            </div>
                        </dl>
                    @else
                        <div class="wms-empty-state wms-relocation-empty">
                            Selecciona una partida para ver su ubicacion actual.
                        </div>
                    @endif
                </section>

                <section class="surface-card compact-card wms-relocation-stock">
                    <div class="wms-section-head">
                        <div>
                            <strong>Partida a reubicar</strong>
                            <p>{{ $stockPallets->count() === 1 ? 'La referencia tiene una unica partida disponible.' : 'Selecciona la partida concreta. No se mueve todo el stock automaticamente.' }}</p>
                        </div>
                        <span>{{ $stockPallets->count() }} {{ $stockPallets->count() === 1 ? 'partida' : 'partidas' }}</span>
                    </div>

                    @forelse ($stockPallets as $stockPallet)
                        @php
                            $radioId = 'stock_pallet_'.$stockPallet->id;
                            $isSelected = (string) old('stock_pallet_id', $filters['stock_pallet_id'] ?? $singleStockPallet?->id) === (string) $stockPallet->id;
                            $peakUnits = collect(range(1, \App\Models\StockPallet::MAX_PEAK_COLUMNS))
                                ->sum(fn (int $peakNumber): int => (int) ($stockPallet->{'peak_'.$peakNumber} ?? 0));
                        @endphp

                        <label class="wms-relocation-batch" for="{{ $radioId }}">
                            <input id="{{ $radioId }}" type="radio" name="stock_pallet_id" value="{{ $stockPallet->id }}" data-origin-location-key="{{ $locationKey($stockPallet->location) }}" data-unlocated-warehouse="{{ $stockPallet->unlocated_warehouse_id }}" data-full-pallets="{{ (int) $stockPallet->full_pallets }}" data-loose-units="{{ $stockPallet->canSplitLooseUnits() ? (int) $stockPallet->quantity_units : 0 }}" data-serial-tracked="{{ (int) $stockPallet->serial_tracked }}" @checked($isSelected) required>
                            <span class="wms-relocation-batch-main">
                                <strong>{{ $stockPallet->item?->sku }} / Ubicacion actual: {{ $stockPallet->fullLocationLabel() ?? 'Sin ubicacion registrada' }}</strong>
                                <small>{{ $stockPallet->item?->description }}</small>
                            </span>
                            <span class="wms-relocation-batch-meta">
                                <span>Partida #{{ $stockPallet->id }}</span>
                                <span>Lote: {{ $stockPallet->lot ?: 'NO LOTE' }}</span>
                                <x-shelf-life :dates="$stockPallet->shelf_life" />
                                <span>{{ number_format((int) $stockPallet->full_pallets, 0, ',', '.') }} pallets</span>
                                <span>{{ number_format((int) $stockPallet->peaks_count, 0, ',', '.') }} picos</span>
                                <span>{{ number_format($peakUnits, 0, ',', '.') }} uds pico</span>
                                <span>{{ number_format((int) $stockPallet->quantity_units, 0, ',', '.') }} uds</span>
                                <span>{{ $stockPallet->stockCategoryLabel() }}</span>
                            </span>
                        </label>
                    @empty
                        <div class="wms-empty-state wms-relocation-empty">
                            No hay stock activo para reubicar en esta referencia.
                        </div>
                    @endforelse
                </section>

                <section class="surface-card compact-card wms-relocation-destination">
                    <div class="wms-section-head">
                        <div>
                            <strong>Como quieres reubicarla</strong>
                            <p>Reparte palets completos entre varios huecos o mueve la partida entera, incluidos sus picos.</p>
                        </div>
                    </div>

                    <div class="wms-relocation-mode-grid" role="radiogroup" aria-label="Tipo de reubicacion">
                        <label class="wms-relocation-mode-option">
                            <input type="radio" name="relocation_mode" value="{{ \App\Http\Requests\StoreStockRelocationRequest::MODE_SPLIT }}" data-relocation-mode @checked($relocationMode === \App\Http\Requests\StoreStockRelocationRequest::MODE_SPLIT)>
                            <span>
                                <strong data-relocation-split-title>Repartir palets completos</strong>
                                <small>Indica la cantidad para cada ubicación. El resto permanece en origen.</small>
                            </span>
                        </label>
                        <label class="wms-relocation-mode-option">
                            <input type="radio" name="relocation_mode" value="{{ \App\Http\Requests\StoreStockRelocationRequest::MODE_WHOLE }}" data-relocation-mode @checked($relocationMode === \App\Http\Requests\StoreStockRelocationRequest::MODE_WHOLE)>
                            <span>
                                <strong>Mover partida completa</strong>
                                <small>Traslada toda la mercancía y su ocupación a una sola ubicación.</small>
                            </span>
                        </label>
                    </div>

                    <div class="wms-relocation-mode-panel" data-relocation-panel="{{ \App\Http\Requests\StoreStockRelocationRequest::MODE_SPLIT }}">
                        <div class="wms-relocation-split-note">
                            <strong>Reparto entre ubicaciones</strong>
                            <span>Puedes añadir hasta 50 destinos. <span data-relocation-remainder>Los palets que no asignes se quedan en la ubicacion actual.</span></span>
                        </div>

                        <div class="wms-relocation-allocation-list" data-relocation-allocations data-next-index="{{ count($allocationRows) }}">
                            @foreach ($allocationRows as $index => $allocation)
                                <div class="wms-relocation-allocation-row" data-relocation-allocation-row>
                                    <label class="auth-field">
                                        <span>Ubicacion destino</span>
                                        <select name="allocations[{{ $index }}][location_id]" class="auth-input" data-allocation-location>
                                            <option value="">Selecciona ubicacion destino</option>
                                            @foreach ($locations as $location)
                                                <option value="{{ $location->id }}" data-warehouse="{{ $location->warehouse_id }}" data-location-key="{{ $locationKey($location) }}" @disabled($excludedDestination($location)) @selected(! $excludedDestination($location) && (string) ($allocation['location_id'] ?? '') === (string) $location->id)>
                                                    {{ $location->fullDisplayLabel() }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="auth-field wms-relocation-pallet-field">
                                        <span data-allocation-quantity-label>Palets</span>
                                        <input type="number" name="allocations[{{ $index }}][pallets]" value="{{ $allocation['units'] ?? $allocation['pallets'] ?? 1 }}" min="1" step="1" inputmode="numeric" class="auth-input" data-allocation-pallets>
                                    </label>
                                    <label class="auth-field" data-split-serials hidden>
                                        <span>Números de serie (uno por línea)</span>
                                        <textarea class="auth-input" rows="2" name="allocations[{{ $index }}][serial_numbers]" disabled>{{ $allocation['serial_numbers'] ?? '' }}</textarea>
                                    </label>
                                    <button type="button" class="button-secondary compact-button btn-compact" data-remove-allocation>Quitar</button>
                                    <label class="auth-field">
                                        <span>Matrículas del destino (si corresponde)</span>
                                        <textarea class="auth-input" rows="2" name="allocations[{{ $index }}][logistic_unit_codes]">{{ $allocation['logistic_unit_codes'] ?? '' }}</textarea>
                                    </label>
                                    <x-location-recommendations operation="split" />
                                </div>
                            @endforeach
                        </div>

                        <div class="wms-relocation-allocation-actions">
                            <button type="button" class="button-secondary compact-button btn-compact" data-add-allocation>Añadir otro destino</button>
                            <p>
                                Cantidad seleccionada: <strong data-allocation-total>0</strong> de
                                <strong data-allocation-available>0</strong> disponibles.
                            </p>
                        </div>

                        <template data-allocation-template>
                            <div class="wms-relocation-allocation-row" data-relocation-allocation-row>
                                <label class="auth-field">
                                    <span>Ubicacion destino</span>
                                    <select class="auth-input" data-allocation-location data-name-template="allocations[__INDEX__][location_id]">
                                        <option value="">Selecciona ubicacion destino</option>
                                        @foreach ($locations as $location)
                                            <option value="{{ $location->id }}" data-location-key="{{ $locationKey($location) }}" data-warehouse="{{ $location->warehouse_id }}">{{ $location->fullDisplayLabel() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="auth-field wms-relocation-pallet-field">
                                    <span data-allocation-quantity-label>Palets</span>
                                    <input type="number" value="1" min="1" step="1" inputmode="numeric" class="auth-input" data-allocation-pallets data-name-template="allocations[__INDEX__][pallets]">
                                </label>
                                <label class="auth-field" data-split-serials hidden>
                                    <span>Números de serie (uno por línea)</span>
                                    <textarea class="auth-input" rows="2" data-name-template="allocations[__INDEX__][serial_numbers]" disabled></textarea>
                                </label>
                                <button type="button" class="button-secondary compact-button btn-compact" data-remove-allocation>Quitar</button>
                                <label class="auth-field">
                                    <span>Matrículas del destino (si corresponde)</span>
                                    <textarea class="auth-input" rows="2" data-name-template="allocations[__INDEX__][logistic_unit_codes]"></textarea>
                                </label>
                                <x-location-recommendations operation="split" />
                            </div>
                        </template>
                    </div>

                    <div class="wms-relocation-mode-panel" data-relocation-panel="{{ \App\Http\Requests\StoreStockRelocationRequest::MODE_WHOLE }}">
                        <label class="auth-field">
                            <span>Ubicacion destino para toda la partida</span>
                            <select name="destination_location_id" class="auth-input" data-whole-destination>
                                <option value="">Selecciona ubicacion destino</option>
                                @foreach ($locations as $location)
                                    <option value="{{ $location->id }}" data-warehouse="{{ $location->warehouse_id }}" data-location-key="{{ $locationKey($location) }}" @disabled($excludedDestination($location)) @selected($selectedDestination?->id === $location->id)>
                                        {{ $location->fullDisplayLabel() }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <x-location-recommendations operation="whole" />
                    </div>

                    <div class="wms-relocation-confirm">
                        <p>Esta accion no modifica cantidades ni descuenta stock. Solo reparte su ubicacion fisica.</p>
                        <button type="submit" class="button-primary compact-button btn-compact" data-relocation-submit @disabled($stockPallets->isEmpty())>
                            <span data-relocation-submit-label>Repartir palets</span>
                        </button>
                    </div>
                </section>
            </form>
        @else
            <section class="surface-card compact-card wms-empty-state wms-relocation-empty">
                Selecciona cliente y referencia para ver sus partidas y confirmar una reubicacion.
            </section>
        @endif
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const workflow = document.querySelector('.wms-relocation-workflow');

            if (!workflow) {
                return;
            }

            const modeInputs = [...workflow.querySelectorAll('[data-relocation-mode]')];
            const panels = [...workflow.querySelectorAll('[data-relocation-panel]')];
            const allocations = workflow.querySelector('[data-relocation-allocations]');
            const template = workflow.querySelector('[data-allocation-template]');
            const addButton = workflow.querySelector('[data-add-allocation]');
            const totalOutput = workflow.querySelector('[data-allocation-total]');
            const availableOutput = workflow.querySelector('[data-allocation-available]');
            const submit = workflow.querySelector('[data-relocation-submit]');
            const submitLabel = workflow.querySelector('[data-relocation-submit-label]');
            const wholeDestination = workflow.querySelector('[data-whole-destination]');

            const selectedMode = () => modeInputs.find((input) => input.checked)?.value ?? 'split';
            const selectedStock = () => workflow.querySelector('input[name="stock_pallet_id"]:checked');
            const looseUnits = () => Number.parseInt(selectedStock()?.dataset.looseUnits ?? '0', 10) || 0;
            const availableQuantity = () => looseUnits() || Number.parseInt(selectedStock()?.dataset.fullPallets ?? '0', 10) || 0;

            const allocationRows = () => [...allocations.querySelectorAll('[data-relocation-allocation-row]')];

            const updateDestinations = () => {
                const origin = selectedStock()?.dataset.originLocationKey;
                const unlocatedWarehouse = selectedStock()?.dataset.unlocatedWarehouse;
                for (const select of workflow.querySelectorAll('[data-whole-destination], [data-allocation-location]')) {
                    for (const option of select.options) {
                        const excluded = Boolean(option.value && (
                            (origin && option.dataset.locationKey === origin)
                            || (unlocatedWarehouse && option.dataset.warehouse !== unlocatedWarehouse)
                        ));
                        option.disabled = excluded;
                        option.hidden = excluded;
                        if (excluded && option.selected) {
                            select.value = '';
                        }
                    }
                }
            };

            const updateTotals = () => {
                const serialsRequired = selectedMode() === 'split' && selectedStock()?.dataset.serialTracked === '1';
                allocationRows().forEach((row) => {
                    const input = row.querySelector('[data-allocation-pallets]');
                    input.name = input.name.replace(/\[(pallets|units)\]$/, looseUnits() ? '[units]' : '[pallets]');
                    row.querySelector('[data-allocation-quantity-label]').textContent = looseUnits() ? 'Unidades' : 'Palets';
                    const group = row.querySelector('[data-split-serials]');
                    group.hidden = !serialsRequired;
                    group.querySelector('textarea').disabled = !serialsRequired;
                });
                const total = allocationRows().reduce((sum, row) => {
                    const value = Number.parseInt(row.querySelector('[data-allocation-pallets]')?.value ?? '0', 10);

                    return sum + (Number.isFinite(value) && value > 0 ? value : 0);
                }, 0);
                const available = availableQuantity();
                const splitLabel = looseUnits() ? 'Repartir unidades' : 'Repartir palets';
                workflow.querySelector('[data-relocation-split-title]').textContent = splitLabel;
                workflow.querySelector('[data-relocation-remainder]').textContent = looseUnits()
                    ? 'Las unidades que no asignes se quedan en la ubicación actual.'
                    : 'Los palets que no asignes se quedan en la ubicacion actual.';
                submitLabel.textContent = selectedMode() === 'split' ? splitLabel : 'Reubicar partida completa';

                totalOutput.textContent = String(total);
                availableOutput.textContent = String(available);
                totalOutput.dataset.invalid = total > available ? 'true' : 'false';

                if (selectedMode() === 'split') {
                    submit.disabled = total < 1 || total > available || !selectedStock()
                        || allocationRows().some((row) => row.querySelector('[data-allocation-location]').value === '');
                } else {
                    submit.disabled = !selectedStock() || wholeDestination.value === '';
                }
            };

            const bindRow = (row) => {
                row.querySelector('[data-allocation-pallets]')?.addEventListener('input', updateTotals);
                row.querySelector('[data-allocation-location]')?.addEventListener('change', updateTotals);
                row.querySelector('[data-remove-allocation]')?.addEventListener('click', () => {
                    row.remove();
                    updateTotals();
                });
            };

            allocationRows().forEach(bindRow);

            addButton?.addEventListener('click', () => {
                if (!template || allocationRows().length >= 50) {
                    return;
                }

                const index = Number.parseInt(allocations.dataset.nextIndex ?? '0', 10);
                const fragment = template.content.cloneNode(true);
                const row = fragment.querySelector('[data-relocation-allocation-row]');

                row.querySelectorAll('[data-name-template]').forEach((input) => {
                    input.name = input.dataset.nameTemplate.replace('__INDEX__', String(index));
                });
                allocations.dataset.nextIndex = String(index + 1);
                allocations.appendChild(fragment);
                bindRow(allocations.lastElementChild);
                updateMode();
            });

            const updateMode = () => {
                const mode = selectedMode();

                panels.forEach((panel) => {
                    const active = panel.dataset.relocationPanel === mode;
                    panel.hidden = !active;
                    panel.querySelectorAll('select[name], input[name]').forEach((input) => {
                        input.disabled = !active;
                        input.required = active;
                    });
                });

                updateDestinations();
                updateTotals();
            };

            modeInputs.forEach((input) => input.addEventListener('change', updateMode));
            workflow.querySelectorAll('input[name="stock_pallet_id"]').forEach((input) => input.addEventListener('change', updateMode));
            wholeDestination.addEventListener('change', updateTotals);
            workflow.addEventListener('submit', () => {
                submit.disabled = true;
                submitLabel.textContent = 'Procesando reubicacion...';
            });
            updateMode();
        });
    </script>
@endsection
