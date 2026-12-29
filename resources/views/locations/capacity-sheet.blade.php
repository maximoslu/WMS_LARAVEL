<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ficha para Almacén · {{ $locationLabel }}</title>
    <style>
        @page { margin: 12mm; }
        body { font: 14px/1.4 system-ui, sans-serif; color: #172436; max-width: 62rem; margin: 2rem auto; padding: 0 1rem; }
        h1 { margin: 0 0 .4rem; }
        p { margin: .4rem 0 1rem; }
        table { border-collapse: collapse; width: 100%; margin: 1rem 0; }
        caption { text-align: left; font-weight: 700; margin: .5rem 0; }
        th, td { border: 1px solid #aeb8c3; padding: .45rem; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        thead { background-color: #edf2f7; }
        td:last-child, th:last-child { width: 30%; }
        tr { break-inside: avoid; }
        @media print {
            body { max-width: none; margin: 0; padding: 0; font-size: 10pt; color: #000; }
            .screen-only { display: none; }
        }
    </style>
</head>
<body>
    @php
        use App\Services\Locations\Eligibility\LocationAccreditation;

        $states = ['pending' => 'Pendiente', 'accredited' => 'Acreditado', 'not_applicable' => 'No aplicable acreditado'];
        $facts = $setting?->facts ?? [];
    @endphp
    <main>
        <p class="screen-only">
            @can('manage-warehouse-structures')
                <a href="{{ route('locations.capacity.edit', $location) }}">Volver a capacidad</a> ·
            @endcan
            Usa Imprimir en el navegador para papel o PDF.
        </p>
        <h1>Ficha para Almacén</h1>
        <h2>{{ $locationLabel }}</h2>
        <p>ID {{ $location->id }} · Código {{ $location->code }} · Nave {{ $location->warehouse->code }} · {{ $location->active && $location->warehouse->active ? 'Activa en catálogo' : 'Inactiva en catálogo' }}</p>
        @if ($location->warehouse->client_id !== null)
            <p>Cliente asociado a la nave en catálogo · ID {{ $location->warehouse->client_id }}</p>
        @endif
        <p><strong>{{ $profileAccredited ? 'Perfil acreditado' : 'Perfil pendiente' }}</strong> · Activación operativa inactiva</p>
        <p>Registrar la medida en la unidad indicada y anotar fuente, fecha y responsable. Si se desconoce, dejar el valor en blanco. Si el criterio no aplica, justificarlo con evidencia.</p>

        <table>
            <caption>Datos registrados y validación física</caption>
            <thead>
                <tr><th scope="col">Criterio</th><th scope="col">Valor registrado</th><th scope="col">Estado y evidencia</th><th scope="col">Medición o evidencia de Almacén</th></tr>
            </thead>
            <tbody>
                @foreach (LocationAccreditation::FIELDS as $key => $label)
                    @php
                        $fact = $facts[$key] ?? [];
                        $value = ($fact['status'] ?? null) === 'accredited' ? ($fact['value'] ?? null) : null;
                        $display = match ($key) {
                            'dimensions' => $value === null ? '' : implode(' × ', [$value['length_mm'], $value['width_mm'], $value['height_mm']]).' mm · '.(LocationAccreditation::ORIENTATIONS[$value['orientation']] ?? $value['orientation']),
                            'type' => $types[$value] ?? $value,
                            'use' => LocationAccreditation::USE_OPTIONS[$value] ?? $value,
                            'families', 'clients' => is_array($value) ? implode(', ', $value) : '',
                            default => $value,
                        };
                    @endphp
                    <tr>
                        <th scope="row">{{ $label }}</th>
                        <td data-field="{{ $key }}">{{ $display }}</td>
                        <td>
                            {{ $states[$fact['status'] ?? 'pending'] }}
                            @if (isset($fact['source']))
                                <br>{{ $fact['source'] }} · {{ $fact['date'] ?? '' }} · {{ $fact['accredited_name'] ?? '' }}
                            @endif
                        </td>
                        <td></td>
                    </tr>
                @endforeach
                <tr><th scope="row">Estructura compartida y límite aplicable</th><td></td><td></td><td></td></tr>
                <tr><th scope="row">Ocupación física por unidad y hora de corte</th><td></td><td></td><td></td></tr>
            </tbody>
        </table>
        <p>Responsable de Almacén ____________________ Fecha ____________________</p>
        <p>Validación de Administración _______________________________________</p>
    </main>
</body>
</html>
