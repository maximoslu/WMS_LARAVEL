<p>Semana desde {{ $metrics['week_start']->format('d/m/Y') }}. Cada fila corresponde a una actividad. «Con evidencia» exige comprobaciones registradas o packing conciliado en la entrega.</p>

<div class="academy-table-wrap">
    <table class="academy-table">
        <thead><tr><th>Actividad</th><th>Cierres</th><th>Con evidencia</th><th>Cierres con corrección</th>@if ($team)<th>Objetivo de equipo</th>@endif</tr></thead>
        <tbody>
            @forelse ($metrics['counts'] as $module => $row)
                @php($recognition = $metrics['recognitions'][$module] ?? null)
                <tr>
                    <th scope="row">
                        {{ $moduleLabels[$module] }}
                        @if (!$team && ($recognition['verified'] ?? 0) > 0)
                            <span class="academy-tag academy-tag--done">Evidencia registrada</span>
                        @endif
                    </th>
                    <td>{{ $row['completed'] ?: 'Sin cierres' }}</td>
                    <td>{{ $row['completed'] ? $row['verified'] : '—' }}</td>
                    <td>{{ $row['completed'] ? $row['corrected'] : '—' }}</td>
                    @if ($team)
                        <td>
                            @if ($recognition['target'] ?? null)
                                {{ $recognition['verified'] }} / {{ $recognition['target'] }}
                                @if ($recognition['achieved'])<span class="academy-tag academy-tag--done">Cumplido</span>@endif
                            @else
                                —
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $team ? 5 : 4 }}">No hay actividades habilitadas.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
