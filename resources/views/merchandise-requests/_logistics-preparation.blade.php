@php
    $commercialRule = $merchandiseRequest->client->logistics_preparation;
    $authorizedLines = $merchandiseRequest->lines->filter(fn ($line) => $line->logistics_authorization !== null);
    $canAuthorize = ! $isClient && auth()->user()->canAccessRole(\App\Models\Role::ADMINISTRACION)
        && $merchandiseRequest->status === \App\Models\MerchandiseRequest::STATUS_PENDING
        && $commercialRule
        && ! $dispatch;
    $authorizationWarehouses = $canAuthorize
        ? \App\Models\Warehouse::query()->where('active', true)
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $merchandiseRequest->client_id))
            ->orderBy('name')->get()
            ->filter(fn ($warehouse) => app(\App\Services\OperationalTasks\TaskAccess::class)->allows(auth()->user(), $merchandiseRequest->client_id, $warehouse->id))
        : collect();
    $availableLines = $merchandiseRequest->lines->filter(fn ($line) => $line->item && $line->logistics_authorization === null);
    $showAuthorization = $authorizationWarehouses->isNotEmpty() && $availableLines->isNotEmpty()
        && (in_array($commercialRule['rule'] ?? null, ['whole_pallets', 'round_up', 'round_down'], true) || ! ($commercialRule['allow_fractioning'] ?? true));
@endphp

@if ($showAuthorization || $authorizedLines->isNotEmpty())
    <section class="surface-card compact-card">
        <h2 class="ops-page-title page-title-compact">Autorización logística</h2>
        @foreach ($authorizedLines as $line)
            <p>
                <strong>{{ $line->item?->sku ?? $line->sku }}</strong>
                · Solicitadas {{ number_format($line->logistics_authorization['requested_units'], 0, ',', '.') }} ud.
                · Autorizadas {{ number_format($line->logistics_authorization['authorized_units'], 0, ',', '.') }} ud.
                · Expedidas {{ number_format(app(\App\Services\Logistics\PalletPreparationAuthorization::class)->dispatchedUnits($line), 0, ',', '.') }} ud.
            </p>
        @endforeach

        @if ($showAuthorization)
            <form class="item-form" method="POST" action="{{ route('merchandise-requests.logistics-preparation.store', $merchandiseRequest) }}">
                @csrf
                <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <div class="item-form-grid">
                    <label class="auth-field">Línea
                        <select class="auth-input" name="line_id" required>
                            @foreach ($availableLines as $line)
                                <option value="{{ $line->id }}" @selected((int) old('line_id') === $line->id)>{{ $line->item->sku }} · {{ $line->requiredUnits() ?? $line->requestedUnitsTotal() }} ud.</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="auth-field">Nave
                        <select class="auth-input" name="warehouse_id" required>
                            @foreach ($authorizationWarehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="auth-field">Matrículas de palés
                        <textarea class="auth-input" name="pallet_codes" maxlength="3500" required>{{ old('pallet_codes') }}</textarea>
                    </label>
                    <label class="auth-field">Motivo
                        <input class="auth-input" name="reason" maxlength="500" required value="{{ old('reason') }}">
                    </label>
                    @if ($commercialRule['rule'] === 'manual')
                        <label class="auth-field">Unidades autorizadas
                            <input class="auth-input" name="manual_units" type="number" step="1" min="1" required value="{{ old('manual_units') }}">
                        </label>
                    @endif
                </div>
                @foreach (['line_id', 'warehouse_id', 'pallet_codes', 'reason', 'operation_key', 'manual_units', 'requested_units'] as $field)
                    @error($field) <p class="form-error">{{ $message }}</p> @enderror
                @endforeach
                <button class="button-primary" type="submit">Autorizar y reservar</button>
            </form>
        @endif
    </section>
@endif
