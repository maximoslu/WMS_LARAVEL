@extends('layouts.dashboard')

@section('title', 'Recorrido integrado Ubika')

@section('content')
    <section class="surface-card ops-section-card grid gap-4">
        <h1 class="ops-page-title">Recorrido integrado Ubika</h1>
        <p>Laboratorio con datos ficticios.</p>
        <nav aria-label="Módulos del recorrido" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ([
                'Recepción' => 'goods-receipts.index',
                'Stock' => 'stock.index',
                'Ubicaciones' => 'locations.index',
                'Preparación' => 'picking.index',
                'Packing' => 'packing.index',
                'Expedición' => 'dispatch-manifests.index',
                'Inventarios' => 'stock.counts.index',
            ] as $label => $routeName)
                <a class="button-secondary" href="{{ route($routeName) }}">{{ $label }}</a>
            @endforeach
        </nav>
        <p>Para consultar el portal de clientes, abre otra sesión con la cuenta de cliente de ensayo y entra en <a class="underline" href="{{ route('dashboard') }}">Inicio</a>.</p>
    </section>
@endsection
