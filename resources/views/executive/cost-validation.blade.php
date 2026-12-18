@extends('layouts.dashboard')

@section('title', 'Validación de costes | MAXIMO WMS')
@section('topbar_title', 'Dirección')

@section('content')
    @php
        use App\Services\DailyOperations\BillingAmounts;
    @endphp
    <x-breadcrumbs :items="[['label' => 'Cuadro de mando de Dirección', 'href' => route('executive.index', $filters)], ['label' => 'Validación de costes']]" />
    <section class="surface-card p-4">
        <h1>Costes declarados · fichero válido</h1>
        <p>{{ $client->name }} · {{ $costs['month'] }}</p>
        <dl>
            <dt>Fuente declarada</dt><dd>{{ $costs['source_reference'] }}</dd>
            <dt>Criterio de imputación</dt><dd>{{ $costs['allocation_basis'] }}</dd>
            <dt>Total del fichero</dt><dd><strong>{{ BillingAmounts::format($costs['total_cents'], 2) }} €</strong></dd>
        </dl>
        <p>Pendiente de acreditar por Dirección. El resultado no modifica los indicadores ni calcula un margen.</p>
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th scope="col">Referencia de origen</th><th scope="col">Actividad</th><th scope="col">Coste declarado</th></tr></thead>
                <tbody>
                @foreach ($costs['lines'] as $line)
                    <tr><td>{{ $line['source_line'] }}</td><td>{{ $line['activity'] }}</td><td>{{ BillingAmounts::format($line['cost_cents'], 2) }} €</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
