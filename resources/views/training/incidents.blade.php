<section class="academy-panel">
    <h2>{{ $supervision ? 'Incidencias del turno' : 'Repaso de mis incidencias' }}</h2>
    <p>Tramo de revisión {{ $metrics['shift_start']->format('d/m H:i') }}–{{ $metrics['shift_end']->format('d/m H:i') }} (Madrid).</p>
    <ul class="academy-incidents">
        @forelse ($metrics['incidents'] as $incident)
            <li>
                <strong>{{ $moduleLabels[$incident['module']] }}</strong>
                <span class="academy-tag">{{ $incident['open'] ? 'Abierta' : 'Atendida' }} · {{ $incident['time']->format('H:i') }}</span>
                <p>{{ $incident['help'] }}</p>
            </li>
        @empty
            <li>Sin incidencias registradas en este tramo.</li>
        @endforelse
    </ul>
</section>
