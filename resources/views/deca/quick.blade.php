@extends(($driverPortal ?? false) ? 'layouts.deca-driver' : 'layouts.dashboard')

@section('title', 'DECA rápido | MAXIMO WMS')
@section('topbar_title', 'DECA rápido')

@section('content')
    @unless($driverPortal ?? false)
<x-breadcrumbs :items="[
        ['label' => 'Panel de control', 'href' => route('dashboard'), 'icon' => 'dashboard'],
        ['label' => 'DECA', 'href' => route('deca.index')],
        ['label' => 'DECA rápido'],
    ]" />
@endunless

    <div class="deca-home deca-form-page">
        <section class="surface-card deca-intro" aria-labelledby="deca-quick-title">
            <span class="module-tag">Transportes habituales</span>
            <h1 id="deca-quick-title">DECA rápido</h1>
            <p>Aquí encontrarás tus servicios habituales con el origen, el destino y la carga ya preparados.</p>
            @if (($driverPortal ?? false) && \App\Http\Middleware\TrainingLabEnabled::enabled())
                <a class="button-secondary" href="{{ route('driver.training-guide') }}">Guía de formación para conductores</a>
            @endif
        </section>

        @foreach($templates as $key => $preset)
            <section class="surface-card deca-action">
                <h2>{{ $preset['title'] }}</h2>
                <p>{{ $preset['goods'] }} · {{ number_format($preset['weight_kg'], 0, ',', '.') }} kg aprox.</p>
                <a href="{{ route(($driverPortal ?? false) ? 'driver.create' : 'deca.quick.create', $key) }}" class="button-primary">{{ $preset['title'] }} · Elegir vehículo</a>
            </section>
        @endforeach
@unless($driverPortal ?? false)
        <a href="{{ route('deca.create') }}" class="button-secondary">Crear DECA manual</a>

        <a href="{{ route('deca.index') }}" class="button-secondary deca-back">Volver a DECA</a>
@endunless
    </div>
@endsection
