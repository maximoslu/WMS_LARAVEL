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
                'Almacén visual' => 'warehouse-visual.index',
                'Preparación' => 'picking.index',
                'Excepciones de preparación' => 'picking.exceptions.index',
                'Packing' => 'packing.index',
                'Expedición' => 'dispatch-manifests.index',
                'Transporte' => 'carrier-deliveries.index',
                'Inventarios' => 'stock.counts.index',
                'Devoluciones' => 'returns.index',
                'Calidad' => 'returns.quality',
                'Preliquidación logística' => 'logistics-billing.index',
                'Incidencias de preliquidación' => 'logistics-billing.incidents',
                'Configuración logística de cliente' => 'clients.create',
            ] as $label => $routeName)
                <a class="button-secondary" href="{{ route($routeName) }}">{{ $label }}</a>
            @endforeach
            @can('manage-warehouse-structures')
                <a class="button-secondary" href="{{ route('locations.index') }}">Ubicaciones</a>
            @endcan
            <a class="button-secondary" href="{{ route('shift-board.index', ['queue' => 'open']) }}">Pendientes del turno</a>
            <a class="button-secondary" href="{{ route('shift-board.index', ['queue' => 'exceptions']) }}">Excepciones del turno</a>
            @if (\App\Http\Middleware\IntegrationLabEnabled::enabled())
                <a class="button-secondary" href="{{ route('integration-admin.index') }}">Integraciones simuladas</a>
            @endif
        </nav>
        <p>Para consultar las entregas asignadas, entra en Transporte con la cuenta de transportista de ensayo. Para ver el seguimiento de pedidos, entra en <a class="underline" href="{{ route('dashboard') }}">Inicio</a> con la cuenta de cliente de ensayo.</p>
    </section>
@endsection
