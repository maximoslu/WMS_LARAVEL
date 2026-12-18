@extends('layouts.dashboard')

@section('title', 'Preliquidación logística | MAXIMO WMS')
@section('topbar_title', 'Actividad facturable')

@section('content')
@php
    use App\Services\DailyOperations\BillingAmounts;
@endphp
<style>
    .billing{display:grid;gap:1rem}
    .billing .surface-card{padding:clamp(.85rem,2vw,1.5rem)}
    .billing h1,.billing h2,.billing h3{margin:0 0 .45rem}
    .billing p{margin:.25rem 0 .75rem}
    .billing-hero{background:#102e41;color:#fff;border-radius:14px;padding:clamp(1rem,3vw,2rem)}
    .billing-hero a{color:#d3fbff}.billing-hero h1{font-size:clamp(1.55rem,3vw,2.25rem)}
    .billing-filter,.billing-actions,.billing-fields{display:flex;flex-wrap:wrap;gap:.8rem;align-items:end}
    .billing label{display:grid;gap:.25rem;font-weight:600;min-width:0}
    .billing input,.billing select,.billing textarea{min-height:42px;width:100%;max-width:100%;font:inherit;border:1px solid #acbac4;border-radius:7px;padding:.42rem .58rem;color:#153342;background:#fff}
    .billing textarea{resize:vertical;min-height:72px}
    .billing button,.billing .bill-button{min-height:42px;display:inline-flex;align-items:center;justify-content:center;padding:.5rem .85rem;border:1px solid #116b70;border-radius:7px;background:#116b70;color:#fff;font-weight:650;cursor:pointer;text-decoration:none}
    .billing button:disabled{opacity:.55;cursor:default}
    .bill-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(150px,100%),1fr));gap:.75rem;margin:0}
    .bill-metrics div{background:#edf5f6;padding:.8rem 1rem;border-radius:9px}
    .bill-metrics dd{margin:.15rem 0 0;font-size:1.55rem;color:#103e46;font-weight:720}
    .bill-scroller{overflow-x:auto}.bill-table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
    .bill-table th,.bill-table td{padding:.62rem .5rem;border-bottom:1px solid #dfe7ed;text-align:left;vertical-align:top}
    .bill-table th{color:#244656}.bill-table small{display:block;color:#546a75;overflow-wrap:anywhere}
    .bill-table .money{text-align:right;white-space:nowrap}.bill-warning{color:#8f2f28}.bill-note{color:#546a75}
    .billing details>summary{cursor:pointer;font-weight:700;color:#19495b;padding:.35rem 0}
    .bill-admin{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(360px,100%),1fr));gap:1rem}.bill-admin form{display:grid;gap:.6rem;align-content:start}
    .bill-admin form button{justify-self:start}.billing .surface-card[role="status"],.billing .surface-card[role="alert"]{padding:.7rem 1rem}
</style>
<div class="billing">
    <header class="billing-hero">
        <a href="{{ route('daily-operations.index') }}">← Operaciones diarias</a>
        <h1>Preliquidación logística</h1>
        <p>Revisa la actividad mensual, su tarifa y el importe antes de facturar.</p>
    </header>
    @if (session('status'))<div class="surface-card" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())
        <div class="surface-card bill-warning" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <section class="surface-card">
        <form class="billing-filter" action="{{ route('logistics-billing.index') }}" method="get">
            <label>Cliente
                <select name="client_id" required>@foreach($clients as $option)<option value="{{ $option->id }}" @selected($client?->id === $option->id)>{{ $option->name }}</option>@endforeach</select>
            </label>
            <label>Período <input type="month" name="month" value="{{ $month }}" required></label>
            <button @disabled($clients->isEmpty())>Consultar</button>
        </form>
    </section>
    @if ($client)
        <section class="surface-card">
            <div class="billing-actions">
                <h2>{{ $period['closed'] ? 'Preliquidación consolidada' : 'Borrador del período' }}</h2>
                @if ($period['closed'])
                    <a class="bill-button" href="{{ route('logistics-billing.export', ['client_id' => $client->id, 'month' => $month]) }}">Exportar CSV</a>
                    <a class="bill-button" href="{{ route('logistics-billing.exchange', ['client_id' => $client->id, 'month' => $month]) }}">Descargar intercambio JSON</a>
                @else
                    <form action="{{ route('logistics-billing.refresh') }}" method="post">
                        @csrf
                        <input type="hidden" name="client_id" value="{{ $client->id }}"><input type="hidden" name="month" value="{{ $month }}">
                        <button>Actualizar desde operaciones</button>
                    </form>
                @endif
            </div>
            @if ($period['closed'])
                <details>
                    <summary>Importar respuesta del emisor</summary>
                    <form class="billing-fields" action="{{ route('logistics-billing.exchange.import') }}" method="post" enctype="multipart/form-data">
                        @csrf
                        @include('daily-operations.billing-scope')
                        <label>Respuesta JSON <input type="file" name="response" accept=".json,application/json" required></label>
                        <label>PDF externo <input type="file" name="pdf" accept="application/pdf" required></label>
                        <button>Conciliar respuesta</button>
                    </form>
                </details>
                <p>Revisada por {{ $period['reviewed_by'] }} · {{ $period['reviewed_at'] }}. {{ $period['review_note'] }}</p>
            @endif
            <dl class="bill-metrics">
                <div><dt>Subtotal calculado</dt><dd>{{ BillingAmounts::format($period['total'], 2) }} €</dd></div>
                <div><dt>Operaciones</dt><dd>{{ count($period['rows']) }}</dd></div>
                <div><dt>Tarifas o medidas pendientes</dt><dd>{{ $period['issues'] }}</dd></div>
                <div><dt>Días de almacenaje verificados</dt><dd>{{ $period['verified_days'] }}</dd></div>
            </dl>
            @if ($period['missing_days'] !== [])
                <details class="bill-warning"><summary>{{ count($period['missing_days']) }} días pendientes de medir</summary>
                    <p>Recalcula esas fechas en Operaciones diarias y actualiza el borrador.</p><p>{{ implode(', ', $period['missing_days']) }}</p>
                </details>
            @endif
        </section>

        @if ($period['rows'] !== [])
            <section class="surface-card">
                <h2>Importes por servicio</h2>
                <div class="bill-scroller" tabindex="0" role="region" aria-label="Resumen por servicio">
                    <table class="bill-table">
                        <thead><tr><th>Servicio</th><th>Medido</th><th>Facturable</th><th class="money">Subtotal</th></tr></thead>
                        <tbody>
                        @foreach (collect($period['rows'])->groupBy(['service', 'unit']) as $serviceName => $serviceRows)
                            @foreach ($serviceRows as $unit => $rows)
                                <tr><td><strong>{{ $serviceName }}</strong><small>{{ $units[$unit] }}</small></td>
                                    <td>{{ BillingAmounts::format($rows->sum('measured'), 3) }}</td>
                                    <td>{{ BillingAmounts::format($rows->sum('quantity'), 3) }}</td>
                                    <td class="money">{{ BillingAmounts::format($rows->sum('cents'), 2) }} €
                                        @if($pending = $rows->whereNotNull('issue')->count())<small>{{ $pending }} pendientes</small>@endif
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="surface-card">
            <h2>Detalle conciliable</h2>
            <div class="bill-scroller" tabindex="0" role="region" aria-label="Detalle de actividad facturable">
                <table class="bill-table">
                    <thead><tr><th>Fecha y servicio</th><th>Origen</th><th>Medido</th><th>Facturable</th><th class="money">Tarifa</th><th class="money">Importe</th></tr></thead>
                    <tbody>
                    @forelse ($period['rows'] as $row)
                        <tr>
                            <td><strong>{{ $row['service'] }}</strong><small>{{ $row['date'] }}</small></td>
                            <td>{{ $row['reference'] }}<small>{{ $row['source'] }} @if($row['id'] > 0) · Operación #{{ $row['id'] }} @endif</small>
                                @if($row['evidence'])<small>{{ $row['evidence'] }}</small>@endif
                            </td>
                            <td>{{ $row['measured'] === null ? '—' : BillingAmounts::format($row['measured'], 3) }}<small>{{ $units[$row['unit']] }}</small></td>
                            <td>{{ $row['quantity'] === null ? '—' : BillingAmounts::format($row['quantity'], 3) }}</td>
                            <td class="money">
                                @if ($row['rate_id'])
                                    {{ BillingAmounts::format($row['price'], 4) }} €<small>Desde {{ $row['valid_from'] }} · #{{ $row['rate_id'] }}</small>
                                    @if($row['surcharge'])<small>Recargo {{ BillingAmounts::format($row['surcharge'], 2) }} %</small>@endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="money">
                                @if ($row['issue'])<span class="bill-warning">{{ $row['issue'] }}</span>
                                @else <strong>{{ BillingAmounts::format($row['cents'], 2) }} €</strong>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">Actualiza el período para recuperar la actividad del cliente.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @if (!$period['closed'])
            <section class="surface-card">
                <h2>Revisión de Administración</h2>
                <p>Se guardará un desglose inmutable para facturación. Este documento es una preliquidación.</p>
                <form method="post" class="billing-fields" action="{{ route('logistics-billing.close') }}">
                    @csrf
                    <input type="hidden" name="client_id" value="{{ $client->id }}"><input type="hidden" name="month" value="{{ $month }}">
                    <input type="hidden" name="review_key" value="{{ $period['review_key'] }}">
                    <label>Nota de revisión <textarea name="review_note" required maxlength="1000">{{ old('review_note') }}</textarea></label>
                    <button @disabled($period['issues'] > 0 || count($period['missing_days']) > 0 || $period['rows'] === [])>Consolidar preliquidación</button>
                </form>
            </section>
        @endif

        <section class="surface-card">
            <h2>Catálogo y tarifas de {{ $client->name }}</h2>
            <div class="bill-scroller" tabindex="0" role="region" aria-label="Catálogo y versiones de tarifa">
                <table class="bill-table">
                    <thead><tr><th>Servicio</th><th>Unidad</th><th>Tarifas y vigencias</th></tr></thead>
                    <tbody>
                    @foreach($services as $service)
                        <tr><td><strong>{{ $service->name }}</strong><small>{{ $service->code }}</small></td>
                            <td>{{ implode(', ', array_map(fn ($unit) => $units[$unit], $rateUnits[$service->source] ?? [$service->unit])) }}</td>
                            <td>@forelse($rates->get($service->id, collect()) as $rate)
                                    <div>{{ BillingAmounts::format($rate->price_ticks, 4) }} €/{{ $units[$rate->unit] }} · desde {{ $rate->valid_from }}</div>
                               @empty <span class="bill-warning">Sin tarifa</span> @endforelse</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="bill-admin">
            <section class="surface-card">
                <h3>Añadir versión de tarifa</h3>
                <form method="post" action="{{ route('logistics-billing.rates') }}">
                    @csrf
                    <input type="hidden" name="client_id" value="{{ $client->id }}"><input type="hidden" name="month" value="{{ $month }}">
                    <label>Servicio <select name="service_id" required>@foreach($services as $service)<option value="{{ $service->id }}">{{ $service->name }}</option>@endforeach</select></label>
                    <div class="billing-fields">
                        <label>Desde <input type="date" name="valid_from" value="{{ $month }}-01" required></label>
                        <label>Unidad de cobro <select name="unit">@foreach($units as $id => $unit)<option value="{{ $id }}">{{ $unit }}</option>@endforeach</select></label>
                    </div>
                    <div class="billing-fields">
                        <label>Precio € <input name="price" inputmode="decimal" placeholder="0,0000" required maxlength="12"></label>
                        <label>Mínimo de unidades por operación <input name="minimum" inputmode="decimal" value="0" required maxlength="12"></label>
                        <label>Incremento de redondeo <input name="round_step" inputmode="decimal" value="0,001" required maxlength="12"></label>
                        <label>Recargo % <input name="surcharge" inputmode="decimal" value="0" required maxlength="12"></label>
                    </div>
                    <button>Guardar tarifa</button>
                </form>
            </section>
            @if ($catalogAdmin)
                <section class="surface-card">
                    <h3>Alta de servicio adicional</h3>
                    <form method="post" action="{{ route('logistics-billing.services') }}">
                        @csrf
                        <input type="hidden" name="client_id" value="{{ $client->id }}"><input type="hidden" name="month" value="{{ $month }}">
                        <label>Código <input name="code" maxlength="32" pattern="[A-Z0-9_\-]{2,32}" required placeholder="REETIQUETADO"></label>
                        <label>Nombre <input name="name" maxlength="120" required></label>
                        <label>Unidad <select name="unit">@foreach($units as $id => $unit)<option value="{{ $id }}">{{ $unit }}</option>@endforeach</select></label>
                        <button>Añadir al catálogo</button>
                    </form>
                </section>
            @endif
            @if (!$period['closed'] && $services->contains('source', 'extra'))
                <section class="surface-card">
                    <h3>Registrar servicio adicional realizado</h3>
                    <form method="post" action="{{ route('logistics-billing.extras') }}">
                        @csrf
                        <input type="hidden" name="client_id" value="{{ $client->id }}"><input type="hidden" name="month" value="{{ $month }}">
                        <input type="hidden" name="operation_key" value="{{ old('operation_key', (string) \Illuminate\Support\Str::uuid()) }}">
                        <label>Servicio <select name="service_id" required>@foreach($services->where('source','extra') as $service)<option value="{{ $service->id }}">{{ $service->name }} · {{ $units[$service->unit] }}</option>@endforeach</select></label>
                        <div class="billing-fields">
                            <label>Realizado el <input name="performed_on" type="date" value="{{ old('performed_on', $month.'-01') }}" required></label>
                            <label>Cantidad <input name="quantity" inputmode="decimal" value="{{ old('quantity') }}" maxlength="12" required></label>
                        </div>
                        <label>Referencia de trabajo <input name="reference" value="{{ old('reference') }}" maxlength="160" required></label>
                        <label>Evidencia o parte de trabajo <textarea name="evidence" maxlength="1000" required>{{ old('evidence') }}</textarea></label>
                        <label>ID de línea manual en Operaciones diarias, si existe <input name="daily_line_id" value="{{ old('daily_line_id') }}" type="number" min="1"></label>
                        <button>Registrar actividad</button>
                    </form>
                </section>
            @endif
        </div>
        @include('daily-operations.billing-controls')
    @endif
</div>
@endsection
