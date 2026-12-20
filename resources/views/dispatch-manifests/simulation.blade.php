@extends('dispatch-manifests.layout')

@section('title', 'Simulación de expedición')

@section('workbench')
    <header class="manifest-heading">
        <div>
            <h1>Simulación de expedición</h1>
            <p>{{ $shipment->dispatch->dispatchNumber() }} · {{ $manifest->vehicle_plate }}</p>
        </div>
        <a class="manifest-button manifest-button--light" href="{{ route('dispatch-manifests.show', $manifest) }}">Volver al manifiesto</a>
    </header>

    @if ($profile['carrier_label'])
        <section class="manifest-card">
            <h2>Etiqueta de transportista de laboratorio</h2>
            <p><strong>Simulación · No válida para transporte</strong></p>
            @if ($label)
                <p>Seguimiento de prueba {{ $label->tracking }}</p>
                <a class="manifest-button" href="{{ route('dispatch-manifests.simulation.label', [$manifest, $shipment->dispatch]) }}">Descargar etiqueta de prueba</a>
            @else
                <p>No hay una etiqueta de laboratorio vigente para esta salida.</p>
            @endif
        </section>
    @endif

    @if ($profile['notice_events'] !== [])
        <section class="manifest-card">
            <h2>Avisos al destinatario</h2>
            <p><strong>Vista previa de laboratorio · Sin envío</strong></p>
            @if ($contacts->isEmpty())
                <p>No hay contactos de expedición autorizados para este ámbito.</p>
            @else
                <p>Contactos autorizados para la simulación</p>
                <ul>
                    @foreach ($contacts as $contact)
                        <li>{{ $contact->name ?: 'Contacto de expedición' }} · {{ $contact->email }}</li>
                    @endforeach
                </ul>
            @endif
            @forelse ($notices as $notice)
                <article class="manifest-card">
                    <h3>{{ $notice['title'] }}</h3>
                    <p>Salida {{ $shipment->dispatch->dispatchNumber() }} · {{ $notice['occurred_at']->setTimezone($manifest->transportService->timezone)->format('d/m/Y H:i') }}</p>
                </article>
            @empty
                <p>Todavía no se ha registrado un hito de expedición o entrega habilitado en este ámbito.</p>
            @endforelse
        </section>
    @endif
@endsection
