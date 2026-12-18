<div class="bill-admin">
    @unless($period['closed'])
        <section class="surface-card">
            <details>
                <summary>Corregir un extra del borrador</summary>
                <form method="post" action="{{ route('logistics-billing.correct') }}">
                    @csrf
                    @include('daily-operations.billing-scope')
                    <input type="hidden" name="operation_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <label>ID de operación <input type="number" min="1" name="operation_id" required></label>
                    <label>Cantidad medida actual <input name="expected_quantity" inputmode="decimal" maxlength="12" required></label>
                    <label>Cantidad corregida (cero para anular) <input name="quantity" inputmode="decimal" maxlength="12" required></label>
                    <label>Motivo <textarea name="reason" maxlength="1000" required></textarea></label>
                    <button>Corregir extra</button>
                </form>
            </details>
            <h2>Ajustar un cargo consolidado</h2>
            <p>Usa el ID del cargo original. El ajuste aplica su tarifa histórica y registra solo la diferencia en este mes.</p>
            <form method="post" action="{{ route('logistics-billing.adjustments') }}">
                @csrf
                @include('daily-operations.billing-scope')
                <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <label>ID de operación original <input type="number" min="1" name="operation_id" required></label>
                <label>Importe conciliado actual (€) <input name="expected_amount" inputmode="decimal" maxlength="12" required></label>
                <label>Cantidad corregida <input name="quantity" inputmode="decimal" maxlength="12" required></label>
                <label>Motivo <textarea name="reason" maxlength="1000" required></textarea></label>
                <button>Registrar ajuste</button>
            </form>
        </section>
    @endunless

    @php
        $simulation = session('billing_simulation');
        $quote = ($simulation['client'] ?? null) === $client->id && ($simulation['month'] ?? null) === $month
            ? $simulation['quote']
            : null;
        $quotedService = $quote['rows'][0] ?? null;
    @endphp
    <section class="surface-card" id="simular-tarifa">
        <h2>Simular tarifa</h2>
        <form method="post" action="{{ route('logistics-billing.simulate') }}">
            @csrf
            @include('daily-operations.billing-scope')
            <label>Servicio <select name="service_code">@foreach($services as $service)<option value="{{ $service->code }}" @selected(($quotedService['service_code'] ?? null) === $service->code)>{{ $service->name }}</option>@endforeach</select></label>
            <label>Fecha de servicio <input type="date" name="date" value="{{ $quote['date'] ?? $month.'-01' }}" required></label>
            <label>Unidad <select name="unit">@foreach($units as $id => $label)<option value="{{ $id }}" @selected(($quotedService['unit'] ?? null) === $id)>{{ $label }}</option>@endforeach</select></label>
            <label>Cantidad <input name="quantity" value="{{ $quote ? $simulation['quantity'] : '' }}" inputmode="decimal" maxlength="12" required></label>
            <button>Calcular escenario</button>
        </form>
        @if ($quote)
            <p role="status"><strong>{{ $quote['complete'] ? 'Escenario estimado · '.\App\Services\DailyOperations\BillingAmounts::format($quote['total_cents'], 2).' €' : $quotedService['issue'] }}</strong></p>
        @endif
    </section>

    @if($storedPeriod)
        <section class="surface-card">
            <h2>Documento externo y portal</h2>
            <form method="post" action="{{ route('logistics-billing.share') }}">
                @csrf
                @include('daily-operations.billing-scope')
                <input type="hidden" name="document" value="period">
                <input type="hidden" name="visible" value="{{ $storedPeriod->shared_at ? 0 : 1 }}">
                <button>{{ $storedPeriod->shared_at ? 'Retirar liquidación del portal' : 'Compartir liquidación' }}</button>
            </form>
            @if($external)
                <p>{{ $external->issuer }} · {{ $external->series }}/{{ $external->number }} · {{ \App\Services\DailyOperations\BillingAmounts::format($external->total_cents, 2) }} € · Cobrado {{ \App\Services\DailyOperations\BillingAmounts::format($external->paid_cents, 2) }} €</p>
                <details>
                    <summary>Importar cobro acumulado del emisor</summary>
                    <p>Usa el estado de conciliación para preparar un fichero <code>maximo.billing-payment.v1</code> con la revisión vigente y la referencia de origen.</p>
                    <form method="post" enctype="multipart/form-data" action="{{ route('logistics-billing.exchange.payment') }}">
                        @csrf
                        @include('daily-operations.billing-scope')
                        <label>Fichero de cobro JSON <input type="file" name="response" accept="application/json,.json" required></label>
                        <button>Conciliar cobro informado</button>
                    </form>
                </details>
                <form method="post" action="{{ route('logistics-billing.share') }}">
                    @csrf
                    @include('daily-operations.billing-scope')
                    <input type="hidden" name="document" value="invoice">
                    <input type="hidden" name="visible" value="{{ $external->shared_at ? 0 : 1 }}">
                    <button>{{ $external->shared_at ? 'Retirar factura del portal' : 'Compartir factura externa' }}</button>
                </form>
            @else
                <details>
                    <summary>Conciliar factura ya emitida</summary>
                    <form method="post" enctype="multipart/form-data" action="{{ route('logistics-billing.external') }}">
                        @csrf
                        @include('daily-operations.billing-scope')
                        <label>Emisor <input name="issuer" maxlength="90" required></label>
                        <label>Identificador externo <input name="external_key" maxlength="100" required></label>
                        <div class="billing-fields">
                            <label>Serie <input name="series" maxlength="32" required></label>
                            <label>Número <input name="number" maxlength="48" required></label>
                        </div>
                        <div class="billing-fields">
                            <label>Fecha de emisión <input type="date" name="issued_on" required></label>
                            <label>Vencimiento <input type="date" name="due_on"></label>
                        </div>
                        <div class="billing-fields">
                            <label>Base (€) <input name="net" inputmode="decimal" maxlength="12" required value="{{ \App\Services\DailyOperations\BillingAmounts::format($period['total'], 2) }}"></label>
                            <label>Impuesto (€) <input name="tax" inputmode="decimal" maxlength="12" required></label>
                            <label>Total (€) <input name="total" inputmode="decimal" maxlength="12" required></label>
                            <label>Cobrado (€) <input name="paid" inputmode="decimal" maxlength="12" value="0" required></label>
                        </div>
                        <label>Identificador de factura rectificada, si procede <input name="rectifies" maxlength="36"></label>
                        <label>PDF original <input name="pdf" type="file" accept="application/pdf" required></label>
                        <button>Conciliar documento</button>
                    </form>
                </details>
            @endif
        </section>
    @endif

    @if($warehouses->isNotEmpty() && $services->contains('source', 'extra'))
        <section class="surface-card">
            <h2>Tareas de servicios adicionales</h2>
            <p>Envía reetiquetado, packs o manipulación al <a href="{{ route('shift-board.index') }}">panel operativo</a>. Revisa la ejecución al cierre.</p>
            <form method="post" action="{{ route('logistics-billing.work.create') }}">
                @csrf
                @include('daily-operations.billing-scope')
                <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <label>Servicio <select name="service_id" required>@foreach($services->where('source', 'extra') as $service)<option value="{{ $service->id }}">{{ $service->name }} · {{ $units[$service->unit] }}</option>@endforeach</select></label>
                <label>Nave <select name="warehouse_id" required>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>@endforeach</select></label>
                <label>Referencia del trabajo <input name="reference" maxlength="160" required></label>
                <label>Instrucción <textarea name="instruction" maxlength="240" required></textarea></label>
                <button>Crear tarea</button>
            </form>
            @foreach($works as $work)
                <hr><p><strong>{{ $work->reference }}</strong> · Tarea #{{ $work->task_id }}
                    @if($workCharges->has('work:'.$work->id)) · Cargo registrado
                    @elseif($work->status === \App\Models\OperationalTask::CLOSED) · Pendiente de revisión
                    @else · Pendiente de cierre operativo @endif
                </p>
                @if($work->status === \App\Models\OperationalTask::CLOSED && !$workCharges->has('work:'.$work->id))
                    @include('daily-operations.billing-work-review', ['workId' => $work->id])
                @endif
            @endforeach
        </section>
    @endif
</div>
