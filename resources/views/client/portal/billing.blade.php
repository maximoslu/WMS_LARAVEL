@extends('layouts.dashboard')

@section('title', 'Facturación logística | MAXIMO WMS')
@section('topbar_title', 'Mi portal')

@section('content')
@php
    use App\Services\DailyOperations\BillingAmounts;
@endphp
<div class="wms-list-page">
    <section class="surface-card compact-card">
        <a href="{{ route('dashboard') }}">← Mi portal</a>
        <h1>Facturación logística</h1>
        @if ($errors->any())<ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    </section>
    <section class="surface-card compact-card">
        <h2>Facturas compartidas</h2>
        @forelse($invoices as $invoice)
            <p><a href="{{ route('client-portal.billing.pdf', $invoice['public_id']) }}">{{ $invoice['series'] }}/{{ $invoice['number'] }} · Descargar PDF</a>
                · {{ $invoice['issued_on'] }} · {{ BillingAmounts::format($invoice['total_cents'], 2) }} €
                @if($invoice['rectifies']) · Rectifica {{ $invoice['rectifies'] }} @endif</p>
        @empty <p>Aún no hay facturas compartidas.</p> @endforelse
    </section>
    <section class="surface-card compact-card">
        <h2>Liquidaciones compartidas</h2>
        @forelse($liquidations as $period)
            <p><a href="{{ route('client-portal.billing.liquidation', $period['month']) }}">{{ $period['month'] }}</a> · {{ BillingAmounts::format($period['total_cents'], 2) }} €</p>
        @empty <p>Aún no hay preliquidaciones compartidas.</p> @endforelse
        @if ($selected)
            <h3>Actividad de {{ $selected['month'] }}</h3>
            <div style="overflow-x:auto">
                <table class="wms-data-table"><thead><tr><th>Fecha</th><th>Servicio</th><th>Cantidad</th><th>Importe</th></tr></thead>
                    <tbody>@foreach($selected['rows'] as $row)
                        <tr><td>{{ $row['date'] }}</td><td>{{ $row['service'] }}</td>
                            <td>{{ $row['quantity_milli'] === null ? '—' : BillingAmounts::format($row['quantity_milli'], 3).' '.$units[$row['unit']] }}</td>
                            <td>{{ BillingAmounts::format($row['cents'], 2) }} €</td></tr>
                    @endforeach</tbody>
                </table>
            </div>
        @endif
    </section>
    @if($services !== [])
        <section class="surface-card compact-card">
            <h2>Estimador de costes</h2>
            <p>Calcula un escenario con las tarifas vigentes en la fecha elegida.</p>
            <form method="post" action="{{ route('client-portal.billing.estimate') }}">
                @csrf
                <label>Fecha <input type="date" name="date" value="{{ old('date', $quote['date'] ?? today()->toDateString()) }}" required></label>
                @foreach(range(0, 3) as $index)
                    <fieldset style="border:0;padding:.5rem 0;display:flex;flex-wrap:wrap;gap:.6rem">
                        <legend>Servicio {{ $index + 1 }}</legend>
                        <label>Servicio <select name="items[{{ $index }}][service_code]" @required($index === 0)>
                            <option value="">Seleccionar</option>
                            @foreach($services as $service)<option value="{{ $service['code'] }}" @selected(old('items.'.$index.'.service_code', $quote['rows'][$index]['service_code'] ?? '') === $service['code'])>{{ $service['name'] }}</option>@endforeach
                        </select></label>
                        <label>Unidad <select name="items[{{ $index }}][unit]">@foreach($units as $id => $label)
                            <option value="{{ $id }}" @selected(old('items.'.$index.'.unit', $quote['rows'][$index]['unit'] ?? '') === $id)>{{ $label }}</option>
                        @endforeach</select></label>
                        <label>Cantidad <input name="items[{{ $index }}][quantity]" maxlength="12" inputmode="decimal" @required($index === 0)
                            value="{{ old('items.'.$index.'.quantity', isset($quote['rows'][$index]) ? BillingAmounts::format($quote['rows'][$index]['quantity_milli'], 3) : '') }}"></label>
                    </fieldset>
                @endforeach
                <button class="button-primary">Estimar coste</button>
            </form>
        </section>
    @endif
    @if($quote)
        <section class="surface-card compact-card" aria-label="Resultado de la estimación">
                <ul role="status">@foreach($quote['rows'] as $row)
                    <li>{{ collect($services)->firstWhere('code', $row['service_code'])['name'] ?? $row['service_code'] }} ·
                        {{ $row['issue'] ?? BillingAmounts::format((int) $row['cents'], 2).' €' }}</li>
                @endforeach</ul>
                <p><strong>{{ $quote['complete'] ? 'Coste estimado · '.BillingAmounts::format($quote['total_cents'], 2).' €' : 'Estimación pendiente de completar' }}</strong></p>
        </section>
    @endif
</div>
@endsection
